import 'dart:async';

import 'package:doctor_app/core/providers.dart';
import 'package:doctor_app/features/reports/report_exporter.dart';
import 'package:doctor_core/doctor_core.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

Map<String, dynamic> noteJson({
  int id = 9,
  String status = 'final',
  bool canEdit = true,
  String patient = 'Priya Sharma',
  String doctor = 'Dr. Asha Rao',
  String diagnosis = 'Angina',
  String date = '2026-11-05 10:00',
  String? followUp = '2026-11-12',
  Map<String, dynamic> extra = const {},
}) =>
    {
      'id': id,
      'consultation_id': 'APT-$id',
      'appointment_id': 40 + id,
      'status': status,
      'revision': 1,
      'consultation_date': '2026-11-05T04:30:00+00:00',
      'consultation_date_local': date,
      'duration_minutes': 30,
      'doctor': {
        'id': 3,
        'name': doctor,
        'specialty': 'Cardiology',
        'qualifications': 'MD Cardiology',
        'license_number': 'KMC-1',
      },
      'patient': {'id': 7, 'name': patient, 'age': 36, 'gender': 'female'},
      'chief_complaints': 'Chest pain since morning',
      'symptoms': 'Sweating and breathlessness',
      'diagnosis': diagnosis,
      'clinical_observations': 'BP 140/90, pulse 88',
      'treatment_plan': 'Rest and an ECG',
      'prescribed_medicines': [
        {'name': 'Aspirin', 'dosage': '75 mg', 'frequency': 'Daily', 'duration': '30 days', 'instructions': 'After food'},
        {'name': 'Atorvastatin'},
      ],
      'follow_up_instructions': 'Return in a week with the ECG',
      'follow_up_date': followUp,
      'additional_notes': 'Avoid stairs for now',
      'can_edit': canEdit,
      'updated_at': '2026-11-05T05:00:00+00:00',
      ...extra,
    };

Paged<ConsultationNote> notesPage(List<Map<String, dynamic>> items,
        {int page = 1, int last = 1, int? total}) =>
    Paged(
      items: items.map(ConsultationNote.fromJson).toList(),
      currentPage: page,
      lastPage: last,
      total: total ?? items.length,
    );

/// A scriptable notes API. Nothing here touches a network.
class FakeNotes extends ConsultationNoteRepository {
  FakeNotes({required super.isDoctor})
      : super(ApiClient(baseUrl: 'https://test.invalid', tokenProvider: () async => null));

  NoteLookup lookup = const NoteLookup();
  Future<Paged<ConsultationNote>> Function(NoteFilter filter, int page)? onHistory;
  Future<ConsultationNote> Function(int id)? onDetail;
  Future<ConsultationNote> Function(NoteDraft draft, bool finalize, int? existingId)? onSave;

  final historyCalls = <NoteFilter>[];
  final saves = <({NoteDraft draft, bool finalize, int? existingId})>[];

  @override
  Future<NoteLookup> forAppointment(int appointmentId) async => lookup;

  @override
  Future<Paged<ConsultationNote>> history(NoteFilter filter, {int page = 1}) {
    historyCalls.add(filter);
    return onHistory?.call(filter, page) ?? Future.value(notesPage(const []));
  }

  @override
  Future<ConsultationNote> detail(int id) =>
      onDetail?.call(id) ?? Future.value(ConsultationNote.fromJson(noteJson(id: id, canEdit: isDoctor)));

  @override
  Future<ConsultationNote> save({
    required int appointmentId,
    required NoteDraft draft,
    required bool finalize,
    int? existingId,
  }) {
    saves.add((draft: draft, finalize: finalize, existingId: existingId));
    return onSave?.call(draft, finalize, existingId) ??
        Future.value(ConsultationNote.fromJson(
            noteJson(status: finalize ? 'final' : 'draft')));
  }
}

class FakeExporter implements ReportExporter {
  final exported = <ConsultationNote>[];
  Object? failWith;

  @override
  Future<void> exportPdf(ConsultationNote note) async {
    if (failWith != null) throw failWith!;
    exported.add(note);
  }
}

List<Override> notesOverrides(FakeNotes notes,
        {MemoryNoteDraftStore? store, FakeExporter? exporter}) =>
    [
      consultationNotesProvider.overrideWithValue(notes),
      noteDraftStoreProvider.overrideWithValue(store ?? MemoryNoteDraftStore()),
      if (exporter != null) reportExporterProvider.overrideWithValue(exporter),
    ];
