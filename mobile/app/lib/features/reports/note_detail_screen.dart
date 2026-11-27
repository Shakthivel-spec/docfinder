import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/providers.dart';
import '../../core/role_theme.dart';
import '../../core/theme.dart';
import '../../core/widgets.dart';
import 'report_actions.dart';

/// One saved consultation as a medical report: header band, doctor and patient cards, then each clinical section
/// on its own, medicines as a numbered list, follow-up, and a footer. Doctors can edit (their own notes);
/// both roles can download the complete PDF.
class NoteDetailScreen extends ConsumerStatefulWidget {
  const NoteDetailScreen({super.key, required this.noteId});

  final int noteId;

  @override
  ConsumerState<NoteDetailScreen> createState() => _NoteDetailScreenState();
}

class _NoteDetailScreenState extends ConsumerState<NoteDetailScreen> {
  bool _exporting = false;

  Future<void> _export(ConsultationNote note) async {
    if (_exporting) return;
    setState(() => _exporting = true);
    await exportNotePdf(context, ref, note);
    if (mounted) setState(() => _exporting = false);
  }

  Future<void> _edit(ConsultationNote note) async {
    if (await editNote(context, note)) {
      ref.invalidate(consultationNoteProvider(widget.noteId));
    }
  }

  @override
  Widget build(BuildContext context) {
    final value = ref.watch(consultationNoteProvider(widget.noteId));
    final note = value.valueOrNull;

    return Scaffold(
      appBar: AppBar(
        leading: const AppBackButton(),
        title: const Text('Consultation report'),
        actions: [
          if (note != null)
            IconButton(
              tooltip: 'Download PDF',
              onPressed: _exporting ? null : () => _export(note),
              icon: const Icon(Icons.picture_as_pdf_rounded),
            ),
        ],
      ),
      body: AsyncView<ConsultationNote>(
        value: value,
        onRetry: () => ref.invalidate(consultationNoteProvider(widget.noteId)),
        loading: const DetailSkeleton(),
        builder: (n) => RefreshIndicator(
          onRefresh: () async =>
              ref.invalidate(consultationNoteProvider(widget.noteId)),
          child: _Report(note: n),
        ),
      ),
      bottomNavigationBar: note == null ? null : _bar(note),
    );
  }

  Widget _bar(ConsultationNote note) => DecoratedBox(
        decoration: const BoxDecoration(
          color: Colors.white,
          border: Border(top: BorderSide(color: AppTheme.border)),
          boxShadow: [
            BoxShadow(color: Color(0x1410263F), blurRadius: 16, offset: Offset(0, -4)),
          ],
        ),
        child: SafeArea(
          top: false,
          child: Padding(
            padding: const EdgeInsets.fromLTRB(16, 10, 16, 10),
            child: Row(
              children: [
                if (note.canEdit) ...[
                  Expanded(
                    flex: 2,
                    child: BusyButton(
                      label: 'Edit notes',
                      secondary: true,
                      onPressed: () => _edit(note),
                    ),
                  ),
                  const SizedBox(width: 10),
                ],
                Expanded(
                  flex: 3,
                  child: BusyButton(
                    label: 'Download PDF',
                    icon: Icons.download_rounded,
                    busy: _exporting,
                    onPressed: () => _export(note),
                  ),
                ),
              ],
            ),
          ),
        ),
      );
}

class _Report extends StatelessWidget {
  const _Report({required this.note});

  final ConsultationNote note;

  @override
  Widget build(BuildContext context) {
    final p = context.palette;
    final n = note;
    final d = n.consultationDate;
    final sections = <(String, IconData, Color, Color, String?)>[
      ('Chief complaints', Icons.sick_rounded, AppTheme.clayPeach, const Color(0xFF9A4A12), n.chiefComplaints),
      ('Symptoms', Icons.thermostat_rounded, AppTheme.clayPink, const Color(0xFFB4235C), n.symptoms),
      ('Diagnosis', Icons.fact_check_rounded, p.brandTint, p.brandDark, n.diagnosis),
      ('Clinical observations', Icons.visibility_rounded, AppTheme.claySky, const Color(0xFF1F5A85), n.clinicalObservations),
      ('Treatment plan', Icons.healing_rounded, p.accentSoft, p.accentDark, n.treatmentPlan),
    ];

    var i = 0;
    Widget stagger(Widget w) =>
        FadeSlideIn(delay: Duration(milliseconds: 45 * i++), child: w);

    return ListView(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
      children: [
        stagger(_band(context, p, d)),
        const SizedBox(height: 12),
        stagger(Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Expanded(child: _party(context, 'Doctor', n.doctor, Icons.medical_services_rounded, [
              if (n.doctor.specialty != null) n.doctor.specialty!,
              if (n.doctor.qualifications != null) n.doctor.qualifications!,
              if (n.doctor.licenseNumber != null) 'Reg. ${n.doctor.licenseNumber}',
            ])),
            const SizedBox(width: 10),
            Expanded(child: _party(context, 'Patient', n.patient, Icons.person_rounded, [
              if (n.patient.demographics != null) n.patient.demographics!,
            ])),
          ],
        )),
        for (final s in sections)
          if (s.$5 != null && s.$5!.trim().isNotEmpty)
            stagger(_section(context, s.$1, s.$2, s.$3, s.$4,
                child: SelectableText(s.$5!.trim(), style: _body))),
        if (n.medicines.isNotEmpty)
          stagger(_section(context, 'Prescribed medicines', Icons.medication_rounded,
              AppTheme.clayMint, const Color(0xFF1F7A4D),
              child: Column(children: [
                for (var m = 0; m < n.medicines.length; m++)
                  _medicine(context, m + 1, n.medicines[m], last: m == n.medicines.length - 1),
              ]))),
        if (n.followUpDate != null ||
            (n.followUpInstructions?.trim().isNotEmpty ?? false))
          stagger(_section(context, 'Follow-up', Icons.event_repeat_rounded, p.brandTint, p.brandDark,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  if (n.followUpDate != null)
                    Container(
                      margin: const EdgeInsets.only(bottom: 8),
                      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
                      decoration: BoxDecoration(
                        color: p.brandSoft,
                        borderRadius: BorderRadius.circular(99),
                        border: Border.all(color: p.brandTint),
                      ),
                      child: Row(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          Icon(Icons.calendar_month_rounded, size: 16, color: p.brandDark),
                          const SizedBox(width: 6),
                          Text(Fmt.date(n.followUpDate!),
                              style: TextStyle(
                                  color: p.brandDark, fontWeight: FontWeight.w600, fontSize: 13)),
                        ],
                      ),
                    ),
                  if (n.followUpInstructions?.trim().isNotEmpty ?? false)
                    SelectableText(n.followUpInstructions!.trim(), style: _body),
                ],
              ))),
        if (n.additionalNotes?.trim().isNotEmpty ?? false)
          stagger(_section(context, 'Additional notes', Icons.sticky_note_2_rounded,
              AppTheme.clayPeach, const Color(0xFF9A4A12),
              child: SelectableText(n.additionalNotes!.trim(), style: _body))),
        const SizedBox(height: 14),
        Center(
          child: Text(
            n.revision > 1 && n.updatedAt != null
                ? 'Amended ${Fmt.dateTime(n.updatedAt!.toIst())} · revision ${n.revision}'
                : 'Confidential medical record',
            style: const TextStyle(color: AppTheme.inkMuted, fontSize: 12),
          ),
        ),
      ],
    );
  }

  static const _body = TextStyle(fontSize: 14, height: 1.5, color: AppTheme.ink);

  Widget _band(BuildContext context, RolePalette p, DateTime d) => Container(
        padding: const EdgeInsets.all(18),
        decoration: BoxDecoration(
          gradient: p.signature,
          borderRadius: BorderRadius.circular(AppTheme.radiusCard + 4),
          boxShadow: p.buttonShadow,
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                const Icon(Icons.description_rounded, color: Colors.white, size: 22),
                const SizedBox(width: 8),
                const Expanded(
                  child: Text('Consultation Report',
                      style: TextStyle(
                          color: Colors.white, fontWeight: FontWeight.w700, fontSize: 16)),
                ),
                Container(
                  padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 3),
                  decoration: BoxDecoration(
                    color: Colors.white.withValues(alpha: note.isFinal ? 0.25 : 0.9),
                    borderRadius: BorderRadius.circular(99),
                  ),
                  child: Text(note.isFinal ? 'Final' : 'Draft',
                      style: TextStyle(
                          color: note.isFinal ? Colors.white : AppTheme.warning,
                          fontWeight: FontWeight.w600,
                          fontSize: 12)),
                ),
              ],
            ),
            const SizedBox(height: 12),
            _bandRow(Icons.tag_rounded, 'Consultation ID', note.consultationId),
            _bandRow(Icons.event_rounded, 'Date', Fmt.date(d)),
            _bandRow(Icons.schedule_rounded, 'Time',
                '${Fmt.time(d)}${note.durationMinutes != null ? ' · ${note.durationMinutes} min' : ''}'),
          ],
        ),
      );

  Widget _bandRow(IconData icon, String label, String value) => Padding(
        padding: const EdgeInsets.only(bottom: 4),
        child: Row(
          children: [
            Icon(icon, size: 16, color: Colors.white70),
            const SizedBox(width: 8),
            SizedBox(
              width: 112,
              child: Text(label,
                  style: const TextStyle(color: Colors.white70, fontSize: 12.5)),
            ),
            Expanded(
              child: Text(value,
                  style: const TextStyle(
                      color: Colors.white, fontWeight: FontWeight.w600, fontSize: 13.5)),
            ),
          ],
        ),
      );

  Widget _party(BuildContext context, String role, NoteParty who, IconData icon,
          List<String> lines) =>
      ClayCard(
        padding: const EdgeInsets.all(12),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Icon(icon, size: 15, color: context.palette.brand),
                const SizedBox(width: 6),
                Text(role.toUpperCase(),
                    style: const TextStyle(
                        color: AppTheme.inkMuted,
                        fontSize: 10.5,
                        letterSpacing: 0.8,
                        fontWeight: FontWeight.w600)),
              ],
            ),
            const SizedBox(height: 8),
            Row(
              children: [
                PersonAvatar(name: who.name, url: who.photoUrl, radius: 18),
                const SizedBox(width: 8),
                Expanded(
                  child: Text(who.name,
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                      style: Theme.of(context)
                          .textTheme
                          .titleSmall
                          ?.copyWith(fontWeight: FontWeight.w700)),
                ),
              ],
            ),
            for (final l in lines)
              Padding(
                padding: const EdgeInsets.only(top: 4),
                child: Text(l,
                    style: const TextStyle(color: AppTheme.inkSoft, fontSize: 12)),
              ),
          ],
        ),
      );

  Widget _section(BuildContext context, String title, IconData icon, Color tint,
          Color iconColor,
          {required Widget child}) =>
      Padding(
        padding: const EdgeInsets.only(top: 12),
        child: ClayCard(
          padding: const EdgeInsets.all(14),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  ClayIconTile(icon: icon, tint: tint, color: iconColor, size: 34),
                  const SizedBox(width: 10),
                  Expanded(
                    child: Text(title,
                        style: Theme.of(context)
                            .textTheme
                            .titleSmall
                            ?.copyWith(fontWeight: FontWeight.w700)),
                  ),
                ],
              ),
              const Padding(
                padding: EdgeInsets.symmetric(vertical: 10),
                child: Divider(height: 1),
              ),
              child,
            ],
          ),
        ),
      );

  Widget _medicine(BuildContext context, int number, Medicine m, {required bool last}) {
    final p = context.palette;
    return Container(
      margin: EdgeInsets.only(bottom: last ? 0 : 8),
      padding: const EdgeInsets.all(10),
      decoration: BoxDecoration(
        color: p.brandSoft,
        borderRadius: BorderRadius.circular(AppTheme.radiusControl),
        border: Border.all(color: p.brandTint),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Container(
            width: 24,
            height: 24,
            alignment: Alignment.center,
            decoration: BoxDecoration(color: p.brand, shape: BoxShape.circle),
            child: Text('$number',
                style: const TextStyle(
                    color: Colors.white, fontWeight: FontWeight.w700, fontSize: 12)),
          ),
          const SizedBox(width: 10),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(m.name,
                    style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 14)),
                if (m.summary.isNotEmpty)
                  Text(m.summary,
                      style: const TextStyle(color: AppTheme.inkSoft, fontSize: 12.5)),
                if (m.instructions.trim().isNotEmpty)
                  Text(m.instructions,
                      style: const TextStyle(
                          color: AppTheme.inkMuted,
                          fontSize: 12.5,
                          fontStyle: FontStyle.italic)),
              ],
            ),
          ),
        ],
      ),
    );
  }
}
