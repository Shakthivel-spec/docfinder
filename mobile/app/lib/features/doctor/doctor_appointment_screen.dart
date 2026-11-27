import 'dart:async';

import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import '../shared/check_in_section.dart';
import '../support/support_screens.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../core/providers.dart';
import '../../core/role_theme.dart';
import '../../core/theme.dart';
import '../../core/widgets.dart';
import '../chat/message_button.dart';
import '../notes/note_editor_sheet.dart';

/// Appointment details for the doctor, with join, session completion (outcome) and cancellation.
/// The patient is shown by name only: the API never sends their email or phone to doctors.
class DoctorAppointmentScreen extends ConsumerStatefulWidget {
  const DoctorAppointmentScreen({super.key, required this.appointmentId});

  final int appointmentId;

  @override
  ConsumerState<DoctorAppointmentScreen> createState() =>
      _DoctorAppointmentScreenState();
}

class _DoctorAppointmentScreenState
    extends ConsumerState<DoctorAppointmentScreen> {
  Timer? _poll;
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    _poll = Timer.periodic(
      const Duration(seconds: 30),
      (_) => ref.invalidate(doctorAppointmentProvider(widget.appointmentId)),
    );
  }

  @override
  void dispose() {
    _poll?.cancel();
    super.dispose();
  }

  void _refresh() {
    ref
      ..invalidate(doctorAppointmentProvider(widget.appointmentId))
      ..invalidate(doctorDashboardProvider);
  }

  Future<void> _recordOutcome(Appointment a) async {
    final result =
        await showModalBottomSheet<
          ({SessionOutcomeChoice outcome, String note, String reason})
        >(
          context: context,
          isScrollControlled: true,
          useSafeArea: true,
          builder: (_) => const _OutcomeSheet(),
        );
    if (result == null || !mounted) return;
    setState(() => _busy = true);
    try {
      await ref
          .read(doctorPortalProvider)
          .recordOutcome(
            a.id,
            outcome: result.outcome,
            note: result.note,
            noShowReason: result.reason,
          );
      _refresh();
      if (mounted) showSnack(context, 'Session outcome recorded.');
    } catch (e) {
      if (mounted) showSnack(context, errorMessage(e), error: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _cancel(Appointment a) async {
    final result = await confirmDialog(
      context,
      title: 'Cancel this appointment?',
      message: 'The patient will be notified. Please give a reason they can understand.',
      confirmLabel: 'Cancel appointment',
      reasonLabel: 'Reason for the patient',
      reasonRequired: true,
    );
    if (result == null || !mounted) return;
    setState(() => _busy = true);
    try {
      await ref.read(doctorPortalProvider).cancel(a.id, reason: result.reason);
      _refresh();
      if (mounted) {
        showSnack(
          context,
          'The appointment was cancelled and the patient notified.',
        );
      }
    } catch (e) {
      if (mounted) showSnack(context, errorMessage(e), error: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final value = ref.watch(doctorAppointmentProvider(widget.appointmentId));

    return Scaffold(
      appBar: AppBar(leading: const AppBackButton(), title: const Text('Appointment')),
      body: AsyncView<Appointment>(
        value: value,
        onRetry: () =>
            ref.invalidate(doctorAppointmentProvider(widget.appointmentId)),
        loading: const DetailSkeleton(),
        builder: (a) {
          final start = a.startsAt.toIst();
          final end = a.endsAt.toIst();
          // Outcome can be recorded once the session time is reached (the server enforces this too).
          final leadMinutes =
              ref
                  .watch(platformConfigProvider)
                  .valueOrNull
                  ?.joinMinutesBefore ??
              10;
          final canRecord =
              (a.status == AppointmentStatus.confirmed ||
                  a.status == AppointmentStatus.inProgress) &&
              !DateTime.now().isBefore(
                a.startsAt.subtract(Duration(minutes: leadMinutes)),
              );

          return RefreshIndicator(
            onRefresh: () async => _refresh(),
            child: ListView(
              padding: const EdgeInsets.all(16),
              children: [
                SectionCard(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        children: [
                          PersonAvatar(
                            name: a.patient?.name ?? 'Patient',
                            url: a.patient?.photoUrl,
                            radius: 26,
                          ),
                          const SizedBox(width: 12),
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(
                                  a.patient?.name ?? 'Patient',
                                  style: const TextStyle(
                                    fontWeight: FontWeight.w600,
                                    fontSize: 15,
                                  ),
                                ),
                                Text(
                                  'Ref ${a.reference}',
                                  style: const TextStyle(
                                    color: AppTheme.inkSoft,
                                    fontSize: 12,
                                  ),
                                ),
                              ],
                            ),
                          ),
                          StatusBadge(
                            label: a.statusLabel,
                            badge: a.statusBadge,
                          ),
                        ],
                      ),
                      const Divider(height: 28),
                      InfoRow('Date', Fmt.date(start)),
                      InfoRow('Time', Fmt.timeRange(start, end)),
                      InfoRow('Type', a.mode.label),
                      InfoRow('Duration', '${a.durationMinutes} minutes'),
                      if (a.patientNote != null)
                        InfoRow('Patient note', a.patientNote!),
                      if (a.outcome != null)
                        InfoRow('Outcome', a.outcome!.label),
                      if (a.sessionNote != null)
                        InfoRow('Session note', a.sessionNote!),
                      if (a.noShowReason != null)
                        InfoRow('No-show', a.noShowReason!),
                      if (a.cancellationReason != null)
                        InfoRow('Cancelled', a.cancellationReason!),
                    ],
                  ),
                ),
                if (MessageButton.offeredFor(a) && a.patient != null) ...[
                  const SizedBox(height: 12),
                  MessageButton(appointment: a, otherName: a.patient!.name, asDoctor: true),
                ],
                if (a.isVideo && a.join != null) ...[
                  const SizedBox(height: 12),
                  SectionCard(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          children: [
                            Icon(Icons.videocam_rounded, color: context.palette.brand),
                            const SizedBox(width: 8),
                            const Text(
                              'Video consultation',
                              style: TextStyle(fontWeight: FontWeight.w600),
                            ),
                          ],
                        ),
                        const SizedBox(height: 8),
                        Text(
                          a.join!.canJoin
                              ? 'The room is open.'
                              : (a.join!.reason ?? 'Not available right now.'),
                          style: const TextStyle(color: AppTheme.inkSoft),
                        ),
                        CheckInSection(
                          appointment: a,
                          otherLabel: 'Patient',
                          onChanged: () => ref.invalidate(doctorAppointmentProvider(widget.appointmentId)),
                        ),
                        const SizedBox(height: 12),
                        BusyButton(
                          label: 'Join consultation',
                          icon: Icons.videocam_rounded,
                          onPressed: a.join!.canJoin
                              ? () => context.push(
                                  '/room/${a.id}',
                                  extra: a.patient?.name,
                                )
                              : null,
                        ),
                      ],
                    ),
                  ),
                ],
                if (a.isActive) ...[
                  const SizedBox(height: 12),
                  // Ask support to change the time or cancel on the doctor's behalf (doctors cannot reschedule themselves).
                  SupportButton(appointmentId: a.id),
                ],
                if (a.isVideo && a.status != AppointmentStatus.cancelled) ...[
                  const SizedBox(height: 12),
                  _NotesCard(appointmentId: a.id),
                ],
                if (canRecord) ...[
                  const SizedBox(height: 12),
                  SectionCard(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        const Text(
                          'Session outcome',
                          style: TextStyle(fontWeight: FontWeight.w600),
                        ),
                        const SizedBox(height: 4),
                        const Text(
                          'Closes the appointment. The patient sees the final status in their history.',
                          style: TextStyle(
                            color: AppTheme.inkSoft,
                            fontSize: 13,
                          ),
                        ),
                        const SizedBox(height: 12),
                        BusyButton(
                          label: 'Record outcome',
                          busy: _busy,
                          onPressed: () => _recordOutcome(a),
                        ),
                      ],
                    ),
                  ),
                ],
                if (a.isActive && a.actions.canCancel) ...[
                  const SizedBox(height: 12),
                  BusyButton(
                    label: 'Cancel appointment',
                    secondary: true,
                    busy: _busy,
                    onPressed: () => _cancel(a),
                  ),
                ],
              ],
            ),
          );
        },
      ),
    );
  }
}

class _OutcomeSheet extends StatefulWidget {
  const _OutcomeSheet();

  @override
  State<_OutcomeSheet> createState() => _OutcomeSheetState();
}

class _OutcomeSheetState extends State<_OutcomeSheet> {
  SessionOutcomeChoice _outcome = SessionOutcomeChoice.completed;
  final _note = TextEditingController();
  final _reason = TextEditingController();
  String? _reasonError;

  @override
  void dispose() {
    _note.dispose();
    _reason.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: EdgeInsets.fromLTRB(
        20,
        20,
        20,
        20 + MediaQuery.of(context).viewInsets.bottom,
      ),
      child: SingleChildScrollView(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const Text(
              'Record session outcome',
              style: TextStyle(fontWeight: FontWeight.w600, fontSize: 15),
            ),
            const SizedBox(height: 14),
            Wrap(
              spacing: 8,
              children: [
                for (final o in SessionOutcomeChoice.values)
                  ChoiceChip(
                    label: Text(o.label),
                    selected: _outcome == o,
                    onSelected: (_) => setState(() => _outcome = o),
                  ),
              ],
            ),
            if (_outcome == SessionOutcomeChoice.noShow) ...[
              const SizedBox(height: 14),
              TextField(
                controller: _reason,
                maxLength: 255,
                decoration: AppTheme.input(
                  'Reason for no-show *',
                  error: _reasonError,
                ),
              ),
            ],
            const SizedBox(height: 10),
            TextField(
              controller: _note,
              maxLines: 3,
              maxLength: 2000,
              decoration: AppTheme.input(
                'Brief session note (optional)',
                hint: 'Visible to you and administrators only',
              ),
            ),
            const SizedBox(height: 12),
            BusyButton(
              label: 'Save outcome',
              onPressed: () {
                if (_outcome == SessionOutcomeChoice.noShow &&
                    _reason.text.trim().isEmpty) {
                  setState(() => _reasonError = 'A reason is required');
                  return;
                }
                Navigator.of(context).pop((
                  outcome: _outcome,
                  note: _note.text.trim(),
                  reason: _reason.text.trim(),
                ));
              },
            ),
          ],
        ),
      ),
    );
  }
}

/// Consultation notes for this appointment: start them, continue a draft, or open / edit the saved report.
class _NotesCard extends ConsumerWidget {
  const _NotesCard({required this.appointmentId});

  final int appointmentId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final lookup = ref.watch(appointmentNoteProvider(appointmentId));
    final p = context.palette;

    Future<void> open() async {
      final saved = await showNoteEditor(context, appointmentId: appointmentId);
      ref.invalidate(appointmentNoteProvider(appointmentId));
      if (saved != null && context.mounted) {
        showSnack(context, 'Consultation notes saved.');
      }
    }

    return SectionCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              ClayIconTile(
                  icon: Icons.edit_note_rounded,
                  size: 40,
                  tint: p.brandTint,
                  color: p.brandDark),
              const SizedBox(width: 12),
              const Expanded(
                child: Text('Consultation notes',
                    style: TextStyle(fontWeight: FontWeight.w600, fontSize: 14)),
              ),
              lookup.maybeWhen(
                data: (l) => l.note == null
                    ? const SizedBox.shrink()
                    : StatusBadge(
                        label: l.note!.isFinal ? 'Saved' : 'Draft',
                        badge: l.note!.isFinal ? 'emerald' : 'amber'),
                orElse: () => const SizedBox.shrink(),
              ),
            ],
          ),
          const SizedBox(height: 10),
          lookup.when(
            loading: () => const LinearProgressIndicator(minHeight: 2),
            error: (e, _) => InlineError(
              error: e,
              what: 'the notes',
              onRetry: () =>
                  ref.invalidate(appointmentNoteProvider(appointmentId)),
            ),
            data: (l) {
              final note = l.note;
              if (note == null) {
                return Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      l.canWrite
                          ? 'Write the diagnosis, treatment and prescription. The patient sees them once you save.'
                          : (l.blockedReason ?? 'Notes are not available yet.'),
                      style: const TextStyle(
                          color: AppTheme.inkSoft, fontSize: 13),
                    ),
                    const SizedBox(height: 12),
                    BusyButton(
                      label: 'Take notes',
                      icon: Icons.edit_note_rounded,
                      onPressed: l.canWrite ? open : null,
                    ),
                  ],
                );
              }
              return Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(note.diagnosisSummary,
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(
                          fontSize: 13.5, fontWeight: FontWeight.w500)),
                  const SizedBox(height: 12),
                  Row(
                    children: [
                      Expanded(
                        child: BusyButton(
                          label: note.isFinal ? 'Edit notes' : 'Continue draft',
                          icon: Icons.edit_rounded,
                          secondary: true,
                          onPressed: open,
                        ),
                      ),
                      const SizedBox(width: 10),
                      Expanded(
                        child: BusyButton(
                          label: 'View report',
                          icon: Icons.description_rounded,
                          onPressed: () =>
                              context.push('/doctor/report/${note.id}'),
                        ),
                      ),
                    ],
                  ),
                ],
              );
            },
          ),
        ],
      ),
    );
  }
}
