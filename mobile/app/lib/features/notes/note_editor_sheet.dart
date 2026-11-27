import 'dart:async';

import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/providers.dart';
import '../../core/role_theme.dart';
import '../../core/theme.dart';
import '../../core/widgets.dart';

/// Opens the consultation-notes editor as a tall bottom sheet. It is a sheet, not a page, on purpose: the video
/// call screen stays mounted underneath, so audio and video keep running while the doctor types. Resolves to the
/// saved note when "Save Notes" succeeded, otherwise null.
Future<ConsultationNote?> showNoteEditor(
  BuildContext context, {
  required int appointmentId,
}) =>
    showModalBottomSheet<ConsultationNote>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      showDragHandle: true,
      backgroundColor: context.palette.pageMid,
      builder: (_) => NoteEditorSheet(appointmentId: appointmentId),
    );

class NoteEditorSheet extends ConsumerStatefulWidget {
  const NoteEditorSheet({super.key, required this.appointmentId});

  final int appointmentId;

  @override
  ConsumerState<NoteEditorSheet> createState() => _NoteEditorSheetState();
}

/// The five text boxes of one medicine.
class _MedicineRow {
  _MedicineRow([Medicine? m])
      : name = TextEditingController(text: m?.name),
        dosage = TextEditingController(text: m?.dosage),
        frequency = TextEditingController(text: m?.frequency),
        duration = TextEditingController(text: m?.duration),
        instructions = TextEditingController(text: m?.instructions);

  final TextEditingController name;
  final TextEditingController dosage;
  final TextEditingController frequency;
  final TextEditingController duration;
  final TextEditingController instructions;

  Medicine get value => Medicine(
        name: name.text,
        dosage: dosage.text,
        frequency: frequency.text,
        duration: duration.text,
        instructions: instructions.text,
      );

  void dispose() {
    for (final c in [name, dosage, frequency, duration, instructions]) {
      c.dispose();
    }
  }
}

class _NoteEditorSheetState extends ConsumerState<NoteEditorSheet> {
  final _chief = TextEditingController();
  final _symptoms = TextEditingController();
  final _diagnosis = TextEditingController();
  final _observations = TextEditingController();
  final _plan = TextEditingController();
  final _followUpText = TextEditingController();
  final _additional = TextEditingController();
  final _medicines = <_MedicineRow>[];
  DateTime? _followUpDate;

  final _scroll = ScrollController();
  final _keys = <String, GlobalKey>{
    for (final k in ['chief_complaints', 'diagnosis', 'prescribed_medicines'])
      k: GlobalKey(),
  };

  // load state
  bool _loading = true;
  Object? _loadError;
  Appointment? _appointment;
  NoteLookup _lookup = const NoteLookup();
  int? _noteId;
  bool _isFinal = false;
  int _revision = 0;

  // edit state
  String _baseline = '';
  bool _saving = false;

  /// Set when the doctor chose to throw the typing away: the final flush in dispose() must not bring it back.
  bool _discarded = false;
  Map<String, String> _errors = {};
  String? _banner;
  bool _bannerIsError = false;
  DateTime? _restoredFrom;
  DateTime? _savedAt;
  Timer? _persistTimer;
  String? _storeKey;

  // Read once: dispose() needs it too, and a Riverpod ref must not be used while the widget is being torn down.
  late final NoteDraftStore _store = ref.read(noteDraftStoreProvider);

  late final List<TextEditingController> _texts = [
    _chief, _symptoms, _diagnosis, _observations, _plan, _followUpText, _additional,
  ];

  @override
  void initState() {
    super.initState();
    unawaited(_load());
  }

  @override
  void dispose() {
    _persistTimer?.cancel();
    // A last flush so closing the sheet by any route (swipe, back, crash recovery) keeps the typing.
    _persistNow();
    for (final c in _texts) {
      c.dispose();
    }
    for (final m in _medicines) {
      m.dispose();
    }
    _scroll.dispose();
    super.dispose();
  }

  // ---- load ----------------------------------------------------------------------------------------

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _loadError = null;
    });
    try {
      // Awaited, not read: the key must carry the real doctor id even if the user stream has not emitted yet.
      final user = await ref.read(currentUserProvider.future);
      _storeKey = LocalNoteCopy.keyFor(user?.id ?? 0, widget.appointmentId);
      final results = await Future.wait([
        ref.read(consultationNotesProvider).forAppointment(widget.appointmentId),
        ref.read(doctorAppointmentProvider(widget.appointmentId).future),
        _store.read(_storeKey!),
      ]);
      if (!mounted) return;
      _lookup = results[0] as NoteLookup;
      _appointment = results[1] as Appointment;
      final local = LocalNoteCopy.decode(results[2] as String?);
      final saved = _lookup.note;

      if (saved != null) {
        _noteId = saved.id;
        _isFinal = saved.isFinal;
        _revision = saved.revision;
      }
      _apply(saved == null ? const NoteDraft() : NoteDraft.fromNote(saved));
      _baseline = _snapshot();

      // Typing that never reached the server (connection dropped, app closed): offer it back, newer than the server's copy.
      final newer = local != null &&
          !local.draft.isEmpty &&
          (saved?.updatedAt == null || local.savedAt.isAfter(saved!.updatedAt!));
      if (newer) {
        _apply(local.draft);
        _restoredFrom = local.savedAt.toIst();
      } else if (local != null) {
        unawaited(_store.delete(_storeKey!));
      }
      setState(() => _loading = false);
    } catch (e) {
      if (mounted) {
        setState(() {
          _loading = false;
          _loadError = e;
        });
      }
    }
  }

  void _apply(NoteDraft d) {
    _chief.text = d.chiefComplaints;
    _symptoms.text = d.symptoms;
    _diagnosis.text = d.diagnosis;
    _observations.text = d.clinicalObservations;
    _plan.text = d.treatmentPlan;
    _followUpText.text = d.followUpInstructions;
    _additional.text = d.additionalNotes;
    _followUpDate = d.followUpDate;
    for (final m in _medicines) {
      m.dispose();
    }
    _medicines
      ..clear()
      ..addAll(d.medicines.map(_MedicineRow.new));
  }

  NoteDraft _draft() => NoteDraft(
        chiefComplaints: _chief.text,
        symptoms: _symptoms.text,
        diagnosis: _diagnosis.text,
        clinicalObservations: _observations.text,
        treatmentPlan: _plan.text,
        medicines: _medicines.map((m) => m.value).toList(),
        followUpInstructions: _followUpText.text,
        followUpDate: _followUpDate,
        additionalNotes: _additional.text,
      );

  String _snapshot() => _draft().toJson().toString();

  bool get _dirty => !_loading && _snapshot() != _baseline;

  // ---- local safety copy -----------------------------------------------------------------------------

  void _changed() {
    if (_loading) return;
    setState(() {
      _errors = {};
      _banner = null;
      _bannerIsError = false;
    });
    _persistTimer?.cancel();
    _persistTimer = Timer(const Duration(milliseconds: 700), _persistNow);
  }

  void _persistNow() {
    final key = _storeKey;
    if (key == null || _loading || _saving || _discarded) return;
    final draft = _draft();
    if (_snapshot() == _baseline || draft.isEmpty) {
      unawaited(_store.delete(key));
      return;
    }
    unawaited(_store.write(
        key, LocalNoteCopy(draft: draft, savedAt: DateTime.now()).encode()));
  }

  // ---- saving ------------------------------------------------------------------------------------------

  Future<void> _save({required bool finalize}) async {
    // One save at a time: a double tap (or Save Draft then Save Notes) can never send two requests.
    if (_saving) return;
    FocusScope.of(context).unfocus();
    final draft = _draft();

    final errors = finalize || _isFinal
        ? draft.finalErrors()
        : <String, String>{
            if (draft.isEmpty) 'chief_complaints': 'Write something before saving a draft.',
            if (draft.medicines.any((m) => m.name.trim().isEmpty))
              'prescribed_medicines': 'Every medicine needs a name.',
          };
    if (errors.isNotEmpty) {
      setState(() {
        _errors = errors;
        _banner = 'Please fix the highlighted fields.';
        _bannerIsError = true;
      });
      _scrollToFirstError(errors);
      return;
    }

    _persistTimer?.cancel();
    setState(() {
      _saving = true;
      _banner = null;
      _errors = {};
    });
    // Written BEFORE the request, so a lost connection or a crash mid-save loses nothing.
    final key = _storeKey;
    if (key != null) {
      await _store.write(
          key, LocalNoteCopy(draft: draft, savedAt: DateTime.now()).encode());
    }

    try {
      final note = await ref.read(consultationNotesProvider).save(
            appointmentId: widget.appointmentId,
            draft: draft,
            finalize: finalize || _isFinal,
            existingId: _noteId,
          );
      if (key != null) await _store.delete(key);
      ref.invalidate(doctorAppointmentProvider(widget.appointmentId));
      if (!mounted) return;
      unawaited(HapticFeedback.lightImpact());
      _noteId = note.id;
      _isFinal = note.isFinal;
      _revision = note.revision;
      _restoredFrom = null;
      if (note.isFinal) {
        // Leave the sheet with the saved note; the caller confirms with a snackbar over the call/report.
        Navigator.of(context).pop(note);
        return;
      }
      _baseline = _snapshot();
      setState(() {
        _saving = false;
        _savedAt = DateTime.now();
        _banner = 'Draft saved. Only you can see it until you press Save Notes.';
        _bannerIsError = false;
      });
    } on ApiException catch (e) {
      if (!mounted) return;
      final field = <String, String>{
        for (final f in e.fieldErrors.keys)
          f.split('.').first: e.fieldError(f) ?? e.message,
      };
      setState(() {
        _saving = false;
        _errors = field;
        _bannerIsError = true;
        _banner = e.isNetwork
            ? 'No connection. Your notes are kept safely on this phone: tap Save again when you are back online.'
            : (field.isNotEmpty ? 'Please fix the highlighted fields.' : e.message);
      });
      if (field.isNotEmpty) _scrollToFirstError(field);
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _saving = false;
        _bannerIsError = true;
        _banner = 'Could not save the notes. They are kept on this phone: please try again.';
      });
    }
  }

  void _scrollToFirstError(Map<String, String> errors) {
    for (final key in ['chief_complaints', 'diagnosis', 'prescribed_medicines']) {
      if (errors.containsKey(key)) {
        final ctx = _keys[key]?.currentContext;
        if (ctx != null) {
          unawaited(Scrollable.ensureVisible(ctx,
              duration: const Duration(milliseconds: 250), alignment: 0.1));
        }
        return;
      }
    }
  }

  Future<void> _requestClose() async {
    if (_saving) return;
    if (!_dirty) {
      Navigator.of(context).pop();
      return;
    }
    final ok = await confirmDialog(
      context,
      title: 'Discard these changes?',
      message: 'What you typed since the last save will be lost.',
      confirmLabel: 'Discard',
    );
    if (ok == null || !mounted) return;
    _discarded = true;
    _persistTimer?.cancel();
    final key = _storeKey;
    if (key != null) await _store.delete(key);
    if (mounted) Navigator.of(context).pop();
  }

  Future<void> _pickFollowUp() async {
    final start = _appointment?.startsAt.toIst() ?? DateTime.now();
    final first = DateTime(start.year, start.month, start.day);
    final initial = _followUpDate != null && !_followUpDate!.isBefore(first)
        ? _followUpDate!
        : first.add(const Duration(days: 7));
    final picked = await showDatePicker(
      context: context,
      initialDate: initial,
      firstDate: first,
      lastDate: first.add(const Duration(days: 730)),
      helpText: 'Follow-up date',
    );
    if (picked != null) {
      setState(() => _followUpDate = picked);
      _changed();
    }
  }

  // ---- UI ----------------------------------------------------------------------------------------------

  @override
  Widget build(BuildContext context) {
    final media = MediaQuery.of(context);
    final palette = context.palette;
    // Fills the screen minus the status bar, and shrinks as the keyboard opens.
    final height =
        (media.size.height - media.padding.top - 8 - media.viewInsets.bottom)
            .clamp(280.0, media.size.height);

    return PopScope(
      canPop: !_dirty && !_saving,
      onPopInvokedWithResult: (didPop, _) {
        if (!didPop) unawaited(_requestClose());
      },
      child: Padding(
        padding: EdgeInsets.only(bottom: media.viewInsets.bottom),
        child: SizedBox(
          height: height,
          child: Column(
            children: [
              _header(palette),
              Expanded(child: _body(palette)),
              if (!_loading && _loadError == null && _canEdit) _actionBar(palette),
            ],
          ),
        ),
      ),
    );
  }

  bool get _canEdit => _noteId != null || _lookup.canWrite;

  Widget _header(RolePalette palette) => Padding(
        padding: const EdgeInsets.fromLTRB(20, 0, 8, 10),
        child: Row(
          children: [
            Container(
              width: 42,
              height: 42,
              decoration: BoxDecoration(
                gradient: palette.signature,
                borderRadius: BorderRadius.circular(14),
                boxShadow: palette.glowSmall,
              ),
              child: const Icon(Icons.edit_note_rounded, color: Colors.white),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    _isFinal ? 'Edit consultation notes' : 'Consultation notes',
                    style: Theme.of(context).textTheme.titleLarge,
                  ),
                  Text(
                    _savedAt != null
                        ? 'Draft saved at ${Fmt.time(_savedAt!)}'
                        : 'The call keeps running while you write',
                    style: const TextStyle(color: AppTheme.inkMuted, fontSize: 12),
                  ),
                ],
              ),
            ),
            IconButton(
              tooltip: 'Close',
              onPressed: _requestClose,
              icon: const Icon(Icons.close_rounded),
            ),
          ],
        ),
      );

  Widget _body(RolePalette palette) {
    if (_loading) {
      return const Center(child: CircularProgressIndicator());
    }
    if (_loadError != null) {
      return ErrorState(error: _loadError!, onRetry: _load);
    }
    if (!_canEdit) {
      return EmptyState(
        icon: Icons.lock_clock_rounded,
        title: 'Notes are not available yet',
        message: _lookup.blockedReason ??
            'Notes can be written once the consultation room opens.',
      );
    }

    final a = _appointment!;
    final start = a.startsAt.toIst();
    return ListView(
      controller: _scroll,
      keyboardDismissBehavior: ScrollViewKeyboardDismissBehavior.onDrag,
      padding: const EdgeInsets.fromLTRB(16, 4, 16, 24),
      children: [
        if (_restoredFrom != null)
          _Banner(
            icon: Icons.restore_rounded,
            message:
                'Restored your unsaved typing from ${Fmt.time(_restoredFrom!)}. Save to keep it.',
          ),
        if (_banner != null)
          _Banner(
            icon: _bannerIsError
                ? Icons.error_outline_rounded
                : Icons.check_circle_rounded,
            message: _banner!,
            error: _bannerIsError,
          ),
        FadeSlideIn(
          child: _InfoCard(
            palette: palette,
            rows: [
              (Icons.event_rounded, 'Consultation date', '${Fmt.date(start)} · ${Fmt.time(start)}'),
              (Icons.person_rounded, 'Patient', a.patient?.name ?? 'Patient'),
              (Icons.medical_services_rounded, 'Doctor', a.doctor?.name ?? 'Doctor'),
              (Icons.tag_rounded, 'Consultation ID', a.reference),
            ],
            trailing: _isFinal
                ? 'Revision $_revision'
                : (_noteId == null ? 'New notes' : 'Draft'),
          ),
        ),
        _section(
          key: _keys['chief_complaints'],
          index: 1,
          icon: Icons.sick_rounded,
          tint: AppTheme.clayPeach,
          iconColor: const Color(0xFF9A4A12),
          title: 'Chief complaints',
          required: true,
          error: _errors['chief_complaints'],
          child: _field(_chief, 'What brought the patient in?', lines: 3),
        ),
        _section(
          index: 2,
          icon: Icons.thermostat_rounded,
          tint: AppTheme.clayPink,
          iconColor: const Color(0xFFB4235C),
          title: 'Symptoms',
          error: _errors['symptoms'],
          child: _field(_symptoms, 'Onset, duration, severity…', lines: 3),
        ),
        _section(
          key: _keys['diagnosis'],
          index: 3,
          icon: Icons.fact_check_rounded,
          tint: palette.brandTint,
          iconColor: palette.brandDark,
          title: 'Diagnosis',
          required: true,
          error: _errors['diagnosis'],
          child: _field(_diagnosis, 'Working or confirmed diagnosis', lines: 2),
        ),
        _section(
          index: 4,
          icon: Icons.visibility_rounded,
          tint: AppTheme.claySky,
          iconColor: const Color(0xFF1F5A85),
          title: 'Clinical observations',
          error: _errors['clinical_observations'],
          child: _field(_observations, 'Findings, vitals, what you saw on video…', lines: 3),
        ),
        _section(
          index: 5,
          icon: Icons.healing_rounded,
          tint: palette.accentSoft,
          iconColor: palette.accentDark,
          title: 'Treatment plan',
          error: _errors['treatment_plan'],
          child: _field(_plan, 'Advice, investigations, procedures…', lines: 3),
        ),
        _section(
          key: _keys['prescribed_medicines'],
          index: 6,
          icon: Icons.medication_rounded,
          tint: AppTheme.clayMint,
          iconColor: const Color(0xFF1F7A4D),
          title: 'Prescribed medicines',
          error: _errors['prescribed_medicines'],
          child: _medicineList(palette),
        ),
        _section(
          index: 7,
          icon: Icons.event_repeat_rounded,
          tint: palette.brandTint,
          iconColor: palette.brandDark,
          title: 'Follow-up',
          error: _errors['follow_up_date'] ?? _errors['follow_up_instructions'],
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              _field(_followUpText, 'Instructions for the patient', lines: 2),
              const SizedBox(height: 10),
              Row(
                children: [
                  Expanded(
                    child: OutlinedButton.icon(
                      onPressed: _pickFollowUp,
                      icon: const Icon(Icons.calendar_month_rounded, size: 18),
                      label: Text(
                        _followUpDate == null
                            ? 'Set follow-up date'
                            : Fmt.date(_followUpDate!),
                        overflow: TextOverflow.ellipsis,
                      ),
                    ),
                  ),
                  if (_followUpDate != null)
                    IconButton(
                      tooltip: 'Clear follow-up date',
                      onPressed: () {
                        setState(() => _followUpDate = null);
                        _changed();
                      },
                      icon: const Icon(Icons.close_rounded),
                    ),
                ],
              ),
            ],
          ),
        ),
        _section(
          index: 8,
          icon: Icons.sticky_note_2_rounded,
          tint: AppTheme.clayPeach,
          iconColor: const Color(0xFF9A4A12),
          title: 'Additional notes',
          error: _errors['additional_notes'],
          child: _field(_additional, 'Anything else worth recording', lines: 3),
        ),
      ],
    );
  }

  Widget _section({
    Key? key,
    required int index,
    required IconData icon,
    required Color tint,
    required Color iconColor,
    required String title,
    required Widget child,
    bool required = false,
    String? error,
  }) =>
      FadeSlideIn(
        delay: Duration(milliseconds: 40 * index),
        child: Padding(
          key: key,
          padding: const EdgeInsets.only(top: 12),
          child: ClayCard(
            padding: const EdgeInsets.all(14),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  children: [
                    ClayIconTile(icon: icon, tint: tint, color: iconColor, size: 36),
                    const SizedBox(width: 10),
                    Expanded(
                      child: Text.rich(
                        TextSpan(
                          text: title,
                          children: [
                            if (required)
                              const TextSpan(
                                text: ' *',
                                style: TextStyle(color: AppTheme.danger),
                              ),
                          ],
                        ),
                        style: Theme.of(context).textTheme.titleSmall,
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 10),
                child,
                if (error != null)
                  Padding(
                    padding: const EdgeInsets.only(top: 8),
                    child: Row(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        const Icon(Icons.error_outline_rounded,
                            size: 16, color: AppTheme.danger),
                        const SizedBox(width: 6),
                        Expanded(
                          child: Text(
                            error,
                            style: const TextStyle(
                                color: AppTheme.danger, fontSize: 12.5),
                          ),
                        ),
                      ],
                    ),
                  ),
              ],
            ),
          ),
        ),
      );

  InputDecoration _decoration(String hint) {
    final p = context.palette;
    OutlineInputBorder border(Color c, [double w = 1]) => OutlineInputBorder(
          borderRadius: BorderRadius.circular(AppTheme.radiusControl),
          borderSide: BorderSide(color: c, width: w),
        );
    return InputDecoration(
      hintText: hint,
      hintStyle: const TextStyle(color: AppTheme.inkMuted, fontSize: 13.5),
      filled: true,
      fillColor: p.brandSoft,
      isDense: true,
      counterText: '',
      border: border(p.brandTint),
      enabledBorder: border(p.brandTint),
      focusedBorder: border(p.brand, 1.5),
    );
  }

  Widget _field(
    TextEditingController c,
    String hint, {
    int lines = 1,
    int maxLength = 5000,
    String? label,
  }) =>
      TextField(
        controller: c,
        minLines: lines,
        maxLines: lines + 3,
        maxLength: maxLength,
        textCapitalization: TextCapitalization.sentences,
        keyboardType: TextInputType.multiline,
        enabled: !_saving,
        onChanged: (_) => _changed(),
        decoration: _decoration(hint).copyWith(labelText: label),
      );

  Widget _medicineList(RolePalette palette) => Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          if (_medicines.isEmpty)
            const Padding(
              padding: EdgeInsets.only(bottom: 10),
              child: Text(
                'No medicines added. Tap below to add one.',
                style: TextStyle(color: AppTheme.inkMuted, fontSize: 13),
              ),
            ),
          for (var i = 0; i < _medicines.length; i++)
            _medicineCard(i, _medicines[i], palette),
          if (_medicines.length < 30)
            OutlinedButton.icon(
              onPressed: _saving
                  ? null
                  : () {
                      setState(() => _medicines.add(_MedicineRow()));
                      _changed();
                    },
              icon: const Icon(Icons.add_rounded, size: 18),
              label: const Text('Add medicine'),
            ),
        ],
      );

  Widget _medicineCard(int i, _MedicineRow m, RolePalette palette) {
    final blank = _errors.containsKey('prescribed_medicines') &&
        m.name.text.trim().isEmpty;
    return Container(
      margin: const EdgeInsets.only(bottom: 10),
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(AppTheme.radiusControl),
        border: Border.all(color: blank ? AppTheme.danger : palette.brandTint),
      ),
      child: Column(
        children: [
          Row(
            children: [
              Container(
                width: 24,
                height: 24,
                alignment: Alignment.center,
                decoration: BoxDecoration(
                    color: palette.brandTint, shape: BoxShape.circle),
                child: Text('${i + 1}',
                    style: TextStyle(
                        fontSize: 12,
                        fontWeight: FontWeight.w700,
                        color: palette.brandDark)),
              ),
              const SizedBox(width: 8),
              Expanded(
                child: _field(m.name, 'Medicine name *', maxLength: 150),
              ),
              IconButton(
                tooltip: 'Remove medicine ${i + 1}',
                onPressed: _saving
                    ? null
                    : () {
                        setState(() => _medicines.removeAt(i).dispose());
                        _changed();
                      },
                icon: const Icon(Icons.delete_outline_rounded,
                    color: AppTheme.danger),
              ),
            ],
          ),
          const SizedBox(height: 8),
          Row(
            children: [
              Expanded(child: _field(m.dosage, 'Dosage (500 mg)', maxLength: 100)),
              const SizedBox(width: 8),
              Expanded(child: _field(m.frequency, 'Frequency (twice daily)', maxLength: 100)),
            ],
          ),
          const SizedBox(height: 8),
          Row(
            children: [
              Expanded(child: _field(m.duration, 'Duration (5 days)', maxLength: 100)),
              const SizedBox(width: 8),
              Expanded(child: _field(m.instructions, 'Instructions (after food)', maxLength: 255)),
            ],
          ),
        ],
      ),
    );
  }

  Widget _actionBar(RolePalette palette) => DecoratedBox(
        decoration: const BoxDecoration(
          color: Colors.white,
          border: Border(top: BorderSide(color: AppTheme.border)),
          boxShadow: [
            BoxShadow(
                color: Color(0x1410263F), blurRadius: 16, offset: Offset(0, -4)),
          ],
        ),
        child: SafeArea(
          top: false,
          child: Padding(
            padding: const EdgeInsets.fromLTRB(12, 10, 12, 10),
            // Two rows, so every label is shown in full on any phone width or font size: the main action on
            // top, then Cancel and Save draft side by side.
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                BusyButton(
                  label: _isFinal ? 'Save changes' : 'Save notes',
                  icon: Icons.check_circle_rounded,
                  busy: _saving,
                  onPressed: _saving ? null : () => _save(finalize: true),
                ),
                const SizedBox(height: 8),
                Row(
                  children: [
                    Expanded(
                      child: BusyButton(
                        label: 'Cancel',
                        secondary: true,
                        onPressed: _saving ? null : _requestClose,
                      ),
                    ),
                    if (!_isFinal) ...[
                      const SizedBox(width: 8),
                      Expanded(
                        child: BusyButton(
                          label: 'Save draft',
                          icon: Icons.drafts_rounded,
                          secondary: true,
                          onPressed: _saving ? null : () => _save(finalize: false),
                        ),
                      ),
                    ],
                  ],
                ),
              ],
            ),
          ),
        ),
      );
}

class _Banner extends StatelessWidget {
  const _Banner({required this.icon, required this.message, this.error = false});

  final IconData icon;
  final String message;
  final bool error;

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.only(bottom: 4),
        child: Semantics(
          liveRegion: true,
          child: NoticeBanner(message: message, icon: icon, error: error),
        ),
      );
}

class _InfoCard extends StatelessWidget {
  const _InfoCard({required this.palette, required this.rows, this.trailing});

  final RolePalette palette;
  final List<(IconData, String, String)> rows;
  final String? trailing;

  @override
  Widget build(BuildContext context) => Container(
        padding: const EdgeInsets.all(14),
        decoration: BoxDecoration(
          gradient: palette.signature,
          borderRadius: BorderRadius.circular(AppTheme.radiusCard),
          boxShadow: palette.buttonShadow,
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                const Expanded(
                  child: Text(
                    'Consultation details',
                    style: TextStyle(
                        color: Colors.white,
                        fontWeight: FontWeight.w600,
                        fontSize: 14),
                  ),
                ),
                if (trailing != null)
                  Container(
                    padding:
                        const EdgeInsets.symmetric(horizontal: 10, vertical: 3),
                    decoration: BoxDecoration(
                      color: Colors.white.withValues(alpha: 0.22),
                      borderRadius: BorderRadius.circular(99),
                    ),
                    child: Text(trailing!,
                        style: const TextStyle(color: Colors.white, fontSize: 11.5)),
                  ),
              ],
            ),
            const SizedBox(height: 10),
            for (final r in rows)
              Padding(
                padding: const EdgeInsets.only(bottom: 8),
                // Label above value: a long date no longer fights its label for the width.
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Padding(
                      padding: const EdgeInsets.only(top: 2),
                      child: Icon(r.$1, size: 16, color: Colors.white70),
                    ),
                    const SizedBox(width: 10),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(r.$2,
                              style: const TextStyle(color: Colors.white70, fontSize: 11.5, height: 1.2)),
                          Text(r.$3,
                              style: const TextStyle(
                                  color: Colors.white,
                                  fontWeight: FontWeight.w600,
                                  fontSize: 13.5)),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
          ],
        ),
      );
}
