import 'dart:typed_data';

import 'package:doctor_core/doctor_core.dart';
import 'package:test/test.dart';

import 'support/fake_adapter.dart';

Map<String, dynamic> noteJson({
  int id = 9,
  String status = 'final',
  bool canEdit = true,
  Map<String, dynamic> extra = const {},
}) =>
    {
      'id': id,
      'consultation_id': 'DA-ABCD1234',
      'appointment_id': 42,
      'status': status,
      'revision': 2,
      'consultation_date': '2026-11-05T04:30:00+00:00',
      'consultation_date_local': '2026-11-05 10:00',
      'duration_minutes': 30,
      'doctor': {
        'id': 3,
        'name': 'Dr. Asha Rao',
        'specialty': 'Cardiology',
        'qualifications': 'MD',
        'license_number': 'KMC-1'
      },
      'patient': {'id': 7, 'name': 'Priya Sharma', 'age': 36, 'gender': 'female'},
      'chief_complaints': 'Chest pain\nsince morning',
      'symptoms': 'Sweating',
      'diagnosis': 'Angina',
      'clinical_observations': 'BP 140/90',
      'treatment_plan': 'Rest and ECG',
      'prescribed_medicines': [
        {'name': 'Aspirin', 'dosage': '75 mg', 'frequency': 'Daily', 'duration': '30 days'},
        {'name': 'Atorvastatin'},
      ],
      'follow_up_instructions': 'Return in a week',
      'follow_up_date': '2026-11-12',
      'additional_notes': 'Avoid stairs',
      'can_edit': canEdit,
      'updated_at': '2026-11-05T05:00:00+00:00',
      ...extra,
    };

void main() {
  group('ConsultationNote', () {
    test('reads every field of the complete note', () {
      final n = ConsultationNote.fromJson(noteJson());
      expect(n.consultationId, 'DA-ABCD1234');
      expect(n.isFinal, isTrue);
      // The platform-local wall clock is kept as written, whatever the phone's timezone is.
      expect(n.consultationDate, DateTime(2026, 11, 5, 10, 0));
      expect(n.doctor.specialty, 'Cardiology');
      expect(n.patient.demographics, '36 years · Female');
      expect(n.medicines, hasLength(2));
      expect(n.medicines.first.summary, '75 mg · Daily · 30 days');
      expect(n.followUpDate, DateTime(2026, 11, 12));
      expect(n.diagnosisSummary, 'Angina');
      expect(n.treatmentSummary, 'Rest and ECG');
      expect(n.canEdit, isTrue);
    });

    test('a sparse draft never crashes and summarises sensibly', () {
      final n = ConsultationNote.fromJson({
        'id': 1,
        'status': 'draft',
        'symptoms': 'Headache',
      });
      expect(n.isDraft, isTrue);
      expect(n.medicines, isEmpty);
      expect(n.diagnosisSummary, 'No diagnosis recorded');
      expect(n.treatmentSummary, isNull);
      expect(n.patient.demographics, isNull);
    });
  });

  group('NoteDraft', () {
    test('final needs complaints, a diagnosis and named medicines', () {
      expect(const NoteDraft().finalErrors().keys,
          ['chief_complaints', 'diagnosis']);
      final ok = const NoteDraft(chiefComplaints: 'Cough', diagnosis: 'Cold');
      expect(ok.finalErrors(), isEmpty);
      final bad = const NoteDraft(
          chiefComplaints: 'a',
          diagnosis: 'b',
          medicines: [Medicine(name: '  ')]);
      expect(bad.finalErrors().keys, ['prescribed_medicines']);
    });

    test('round-trips through the locally stored copy and the request body', () {
      final draft = NoteDraft(
        chiefComplaints: ' Cough ',
        medicines: const [Medicine(name: 'Syrup', dosage: '5 ml')],
        followUpDate: DateTime(2026, 11, 9),
      );
      final json = draft.toJson();
      expect(json['chief_complaints'], 'Cough');
      expect(json['follow_up_date'], '2026-11-09');
      expect(json['prescribed_medicines'], [
        {'name': 'Syrup', 'dosage': '5 ml'}
      ]);
      final back = NoteDraft.fromStored(json);
      expect(back.medicines.single.dosage, '5 ml');
      expect(back.followUpDate, DateTime(2026, 11, 9));
      expect(const NoteDraft().isEmpty, isTrue);
      expect(back.isEmpty, isFalse);
    });
  });

  group('NoteFilter', () {
    test('serialises period, custom range, search and sort', () {
      expect(const NoteFilter().toQuery(), {
        'page': 1,
        'per_page': 20,
        'sort': 'newest',
      });
      final f = NoteFilter(
        period: NotePeriod.custom,
        from: DateTime(2026, 11, 1),
        to: DateTime(2026, 11, 7),
        query: ' Priya ',
        oldestFirst: true,
      );
      expect(f.toQuery(page: 2), {
        'page': 2,
        'per_page': 20,
        'sort': 'oldest',
        'from': '2026-11-01',
        'to': '2026-11-07',
        'q': 'Priya',
      });
      expect(const NoteFilter(period: NotePeriod.week).toQuery()['period'], 'week');
      // An unset custom range sends no dates (rather than a half-built filter).
      expect(const NoteFilter(period: NotePeriod.custom).toQuery().containsKey('from'), isFalse);
      expect(f == f.copyWith(), isTrue);
      expect(f.isActive, isTrue);
      expect(const NoteFilter().isActive, isFalse);
    });
  });

  group('ConsultationNoteRepository', () {
    test('first save POSTs, later saves PATCH the known note', () async {
      final adapter = FakeAdapter((r) => (status: r.method == 'POST' ? 201 : 200, body: {'data': noteJson()}));
      final repo = ConsultationNoteRepository(
          clientWith((_) => (status: 200, body: {}), adapterOut: adapter, token: 't'),
          isDoctor: true);

      await repo.save(appointmentId: 42, draft: const NoteDraft(chiefComplaints: 'x'), finalize: false);
      await repo.save(appointmentId: 42, draft: const NoteDraft(chiefComplaints: 'x'), finalize: true, existingId: 9);

      expect(adapter.requests[0].method, 'POST');
      expect(adapter.requests[0].path, endsWith('doctor/appointments/42/notes'));
      expect((adapter.requests[0].body as Map)['status'], 'draft');
      expect(adapter.requests[1].method, 'PATCH');
      expect(adapter.requests[1].path, endsWith('doctor/notes/9'));
      expect((adapter.requests[1].body as Map)['status'], 'final');
    });

    test('a 409 note_exists (lost response, retry) falls back to updating that note: no duplicate, no error', () async {
      final adapter = FakeAdapter((r) => r.method == 'POST'
          ? (status: 409, body: {'message': 'exists', 'error': {'code': 'note_exists', 'id': 77}})
          : (status: 200, body: {'data': noteJson(id: 77)}));
      final repo = ConsultationNoteRepository(
          clientWith((_) => (status: 200, body: {}), adapterOut: adapter), isDoctor: true);

      final saved = await repo.save(appointmentId: 42, draft: const NoteDraft(chiefComplaints: 'x'), finalize: true);

      expect(saved.id, 77);
      expect(adapter.requests.map((r) => '${r.method} ${r.path.split('/api/v1/').last}'),
          ['POST doctor/appointments/42/notes', 'PATCH doctor/notes/77']);
    });

    test('validation errors surface per field and are not swallowed', () async {
      final repo = ConsultationNoteRepository(
          clientWith((_) => (status: 422, body: {'message': 'bad', 'errors': {'diagnosis': ['A diagnosis is required to save the notes.']}})),
          isDoctor: true);
      await expectLater(
        repo.save(appointmentId: 42, draft: const NoteDraft(), finalize: true),
        throwsA(isA<ApiException>().having((e) => e.fieldError('diagnosis'), 'diagnosis', contains('required'))),
      );
    });

    test('roles use their own endpoints', () async {
      final doctor = FakeAdapter((_) => (status: 200, body: {'data': [], 'meta': {}}));
      final patient = FakeAdapter((_) => (status: 200, body: {'data': [], 'meta': {}}));
      await ConsultationNoteRepository(clientWith((_) => (status: 200, body: {}), adapterOut: doctor), isDoctor: true)
          .history(const NoteFilter());
      await ConsultationNoteRepository(clientWith((_) => (status: 200, body: {}), adapterOut: patient), isDoctor: false)
          .history(const NoteFilter(period: NotePeriod.today));
      expect(doctor.requests.single.path, endsWith('/api/v1/doctor/notes'));
      expect(patient.requests.single.path, endsWith('/api/v1/notes'));
      expect(patient.requests.single.query['period'], 'today');
    });

    test('pdf() returns the bytes and the server file name; a failure carries the server message', () async {
      final bytes = Uint8List.fromList([0x25, 0x50, 0x44, 0x46, 0x2d, 1, 2, 3]);
      final ok = ConsultationNoteRepository(
          clientWith((_) => (status: 200, body: bytes), token: 'abc'),
          isDoctor: false);
      final file = await ok.pdf(9);
      expect(file.bytes, bytes);
      expect(file.filename, 'Consultation_Report_Priya_2026-11-05.pdf');

      final failing = ConsultationNoteRepository(
          clientWith((_) => (status: 404, body: {'message': 'Resource not found.', 'error': {'code': 'not_found'}})),
          isDoctor: false);
      await expectLater(failing.pdf(9),
          throwsA(isA<ApiException>().having((e) => e.isNotFound, 'notFound', isTrue).having((e) => e.message, 'message', 'Resource not found.')));
    });

    test('offline surfaces as a network error the editor can keep a local copy for', () async {
      final repo = ConsultationNoteRepository(
          ApiClient(baseUrl: 'https://example.test', tokenProvider: () async => 't', dio: dioWith(ThrowingAdapter())),
          isDoctor: true);
      await expectLater(
        repo.save(appointmentId: 42, draft: const NoteDraft(chiefComplaints: 'x'), finalize: false),
        throwsA(isA<ApiException>().having((e) => e.isNetwork, 'network', isTrue)),
      );
    });
  });
}
