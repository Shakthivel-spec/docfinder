@Tags(['live'])
library;

import 'dart:io';

import 'package:doctor_core/doctor_core.dart';
import 'package:test/test.dart';

/// The consultation-notes workflow against the REAL Laravel backend, with the REAL core repositories (the code the
/// app uses): doctor writes, patient reads, both export the PDF, strangers get nothing.
///
///   LIVE_BASE_URL=http://127.0.0.1:8001 LIVE_PASSWORD=... LIVE_APPT_LIVE=1 LIVE_APPT_PAST=2 LIVE_APPT_OTHER=3 \
///     flutter test -t live test/live/live_notes_test.dart
///
/// Needs a seeded database with a confirmed video appointment between Dr. Asha and Priya inside its join window
/// (LIVE_APPT_LIVE), a completed one (LIVE_APPT_PAST) and one of Arjun's (LIVE_APPT_OTHER).
void main() {
  final env = Platform.environment;
  final base = env['LIVE_BASE_URL'];
  final password = env['LIVE_PASSWORD'];
  final live = int.tryParse(env['LIVE_APPT_LIVE'] ?? '');
  final past = int.tryParse(env['LIVE_APPT_PAST'] ?? '');
  final other = int.tryParse(env['LIVE_APPT_OTHER'] ?? '');
  final pdfOut = env['LIVE_PDF_OUT'];
  final skip = (base == null || password == null || live == null || past == null || other == null)
      ? 'set LIVE_BASE_URL, LIVE_PASSWORD, LIVE_APPT_LIVE, LIVE_APPT_PAST, LIVE_APPT_OTHER'
      : false;

  Future<ConsultationNoteRepository> signIn(String email, {required bool doctor}) async {
    final store = InMemoryTokenStore();
    final api = ApiClient(baseUrl: base!, tokenProvider: store.read);
    final session = Session(auth: AuthRepository(api), tokens: store);
    final user = await session.signIn(email: email, password: password!, deviceName: 'dart-live-notes');
    expect(user.role, doctor ? UserRole.doctor : UserRole.patient);
    return ConsultationNoteRepository(api, isDoctor: doctor);
  }

  group('live consultation notes', skip: skip, () {
    late ConsultationNoteRepository asha;
    late ConsultationNoteRepository priya;
    late ConsultationNoteRepository arjun;
    late ConsultationNoteRepository karthik;
    int? noteId;

    setUpAll(() async {
      asha = await signIn('asha@doctorapp.test', doctor: true);
      priya = await signIn('priya@doctorapp.test', doctor: false);
      arjun = await signIn('arjun@doctorapp.test', doctor: false);
      karthik = await signIn('karthik@doctorapp.test', doctor: true);
    });

    const full = NoteDraft(
      chiefComplaints: 'Fever and sore throat for 3 days',
      symptoms: 'Temperature 101F, dry cough',
      diagnosis: 'Acute viral pharyngitis',
      clinicalObservations: 'Throat congested, no exudate on video exam',
      treatmentPlan: 'Rest, warm fluids, paracetamol for fever',
      medicines: [
        Medicine(name: 'Paracetamol', dosage: '500 mg', frequency: 'Thrice daily', duration: '3 days', instructions: 'After food'),
        Medicine(name: 'Cetirizine', dosage: '10 mg', frequency: 'Night', duration: '5 days'),
      ],
      followUpInstructions: 'Return if fever persists beyond 3 days',
      additionalNotes: 'Advised steam inhalation twice daily',
    );

    test('1. the doctor opens an empty editor for the live consultation', () async {
      final lookup = await asha.forAppointment(live!);
      expect(lookup.note, isNull);
      expect(lookup.canWrite, isTrue);
    });

    test('2. a draft saves, is the doctor\'s alone, and the patient cannot see it', () async {
      final draft = await asha.save(
        appointmentId: live!,
        draft: const NoteDraft(chiefComplaints: 'Fever'),
        finalize: false,
      );
      noteId = draft.id;
      expect(draft.isDraft, isTrue);
      expect(draft.patient.name, 'Priya Sharma');
      expect(draft.doctor.name, contains('Asha'));

      final mine = await asha.history(const NoteFilter());
      expect(mine.items.map((n) => n.id), contains(draft.id));

      expect((await priya.history(const NoteFilter())).items, isEmpty);
      await expectLater(priya.detail(draft.id),
          throwsA(isA<ApiException>().having((e) => e.isNotFound, 'not found', isTrue)));
    });

    test('3. final save rejects missing required fields with field errors', () async {
      await expectLater(
        asha.save(appointmentId: live!, draft: const NoteDraft(symptoms: 'x'), finalize: true, existingId: noteId),
        throwsA(isA<ApiException>()
            .having((e) => e.isValidation, 'validation', isTrue)
            .having((e) => e.fieldError('chief_complaints'), 'complaints', isNotNull)
            .having((e) => e.fieldError('diagnosis'), 'diagnosis', isNotNull)),
      );
    });

    test('4. Save Notes stores the complete note; a duplicate submit updates it instead of duplicating', () async {
      final withDate = NoteDraft(
        chiefComplaints: full.chiefComplaints,
        symptoms: full.symptoms,
        diagnosis: full.diagnosis,
        clinicalObservations: full.clinicalObservations,
        treatmentPlan: full.treatmentPlan,
        medicines: full.medicines,
        followUpInstructions: full.followUpInstructions,
        followUpDate: DateTime.now().add(const Duration(days: 4)),
        additionalNotes: full.additionalNotes,
      );
      final saved = await asha.save(
        appointmentId: live!,
        draft: withDate,
        finalize: true,
        existingId: noteId,
      );
      expect(saved.id, noteId);
      expect(saved.isFinal, isTrue);
      expect(saved.medicines, hasLength(2));
      expect(saved.revision, greaterThan(1));

      // The "double tap / lost response": the app does not know the id and POSTs again. No duplicate row.
      final again = await asha.save(appointmentId: live, draft: withDate, finalize: true);
      expect(again.id, saved.id);
      final all = await asha.history(const NoteFilter());
      expect(all.items.where((n) => n.appointmentId == live), hasLength(1));
    });

    test('5. the patient now sees exactly their own note, complete', () async {
      final list = await priya.history(const NoteFilter());
      expect(list.items.map((n) => n.id), [noteId]);
      final n = await priya.detail(noteId!);
      expect(n.canEdit, isFalse);
      expect(n.doctor.name, contains('Asha'));
      expect(n.diagnosis, full.diagnosis);
      expect(n.chiefComplaints, full.chiefComplaints);
      expect(n.symptoms, full.symptoms);
      expect(n.clinicalObservations, full.clinicalObservations);
      expect(n.treatmentPlan, full.treatmentPlan);
      expect(n.followUpInstructions, full.followUpInstructions);
      expect(n.additionalNotes, full.additionalNotes);
      expect(n.medicines.map((m) => m.name), ['Paracetamol', 'Cetirizine']);
      expect(n.followUpDate, isNotNull);
    });

    test('6. doctor history: date filters, search and sort', () async {
      expect((await asha.history(const NoteFilter(period: NotePeriod.today))).items, isNotEmpty);
      expect((await asha.history(const NoteFilter(period: NotePeriod.week))).items, isNotEmpty);
      expect((await asha.history(const NoteFilter(period: NotePeriod.month))).items, isNotEmpty);

      final yesterday = DateTime.now().subtract(const Duration(days: 2));
      final pastRange = NoteFilter(period: NotePeriod.custom, from: yesterday.subtract(const Duration(days: 5)), to: yesterday);
      expect((await asha.history(pastRange)).items, isEmpty);
      final todayRange = NoteFilter(period: NotePeriod.custom, from: DateTime.now(), to: DateTime.now().add(const Duration(days: 1)));
      expect((await asha.history(todayRange)).items.map((n) => n.id), contains(noteId));

      expect((await asha.history(const NoteFilter(query: 'Priya'))).items, isNotEmpty);
      expect((await asha.history(const NoteFilter(query: 'pharyngitis'))).items, isNotEmpty);
      expect((await asha.history(const NoteFilter(query: 'Nobody Here'))).items, isEmpty);
      // the patient searches by doctor
      expect((await priya.history(const NoteFilter(query: 'Asha'))).items, isNotEmpty);
      expect((await priya.history(const NoteFilter(query: 'Karthik'))).items, isEmpty);
    });

    test('7. sorting: with two notes the order flips', () async {
      final saved = await asha.save(
        appointmentId: past!,
        draft: const NoteDraft(chiefComplaints: 'Follow-up visit', diagnosis: 'Resolved infection'),
        finalize: true,
      );
      final newest = await asha.history(const NoteFilter());
      final oldest = await asha.history(const NoteFilter(oldestFirst: true));
      expect(newest.items.map((n) => n.id), [noteId, saved.id], reason: 'today before yesterday');
      expect(oldest.items.map((n) => n.id), [saved.id, noteId]);
      expect(newest.items.first.consultationDate.isAfter(newest.items.last.consultationDate), isTrue);
    });

    test('8. both roles download the complete PDF', () async {
      for (final (who, repo) in [('doctor', asha), ('patient', priya)]) {
        final file = await repo.pdf(noteId!);
        final head = String.fromCharCodes(file.bytes.take(5));
        expect(head, '%PDF-', reason: who);
        expect(file.bytes.length, greaterThan(3000), reason: who);
        expect(file.filename, matches(RegExp(r'^Consultation_Report_PriyaSharma_\d{4}-\d{2}-\d{2}\.pdf$')), reason: who);
        expect(file.contentType, contains('application/pdf'));
        if (pdfOut != null && who == 'patient') File('$pdfOut/${file.filename}').writeAsBytesSync(file.bytes);
      }
    });

    test('9. strangers get nothing: other patient, other doctor', () async {
      // Another patient.
      expect((await arjun.history(const NoteFilter())).items, isEmpty);
      for (final call in [() => arjun.detail(noteId!), () => arjun.pdf(noteId!)]) {
        await expectLater(call(),
            throwsA(isA<ApiException>().having((e) => e.isNotFound, 'not found', isTrue)));
      }
      // Another doctor: cannot read, write or export Dr. Asha's consultation.
      expect((await karthik.history(const NoteFilter())).items, isEmpty);
      await expectLater(karthik.detail(noteId!), throwsA(isA<ApiException>().having((e) => e.isNotFound, 'nf', isTrue)));
      await expectLater(karthik.pdf(noteId!), throwsA(isA<ApiException>().having((e) => e.isNotFound, 'nf', isTrue)));
      await expectLater(karthik.forAppointment(live!), throwsA(isA<ApiException>().having((e) => e.isNotFound, 'nf', isTrue)));
      await expectLater(
        karthik.save(appointmentId: live, draft: full, finalize: true, existingId: noteId),
        throwsA(isA<ApiException>().having((e) => e.isNotFound, 'nf', isTrue)),
      );
      await expectLater(
        karthik.save(appointmentId: live, draft: full, finalize: true),
        throwsA(isA<ApiException>().having((e) => e.isNotFound, 'nf', isTrue)),
      );
    });

    test('10. a patient cannot write or edit through the doctor API', () async {
      final api = ApiClient(baseUrl: base!, tokenProvider: () async => null);
      expect(api.baseUrl, contains('/api/v1'));
      // priya's repository pointed at the doctor routes is what a tampered client would do.
      final tampered = ConsultationNoteRepository(
          ApiClient(baseUrl: base, tokenProvider: () async {
            final store = InMemoryTokenStore();
            final a = ApiClient(baseUrl: base, tokenProvider: store.read);
            final s = Session(auth: AuthRepository(a), tokens: store);
            await s.signIn(email: 'priya@doctorapp.test', password: password!, deviceName: 'tamper');
            return store.read();
          }),
          isDoctor: true);
      await expectLater(
        tampered.save(appointmentId: live!, draft: full, finalize: true, existingId: noteId),
        throwsA(isA<ApiException>().having((e) => e.isForbidden, 'forbidden', isTrue)),
      );
    });

    test('11. the doctor can amend a saved note and the patient sees the amendment', () async {
      final amended = await asha.save(
        appointmentId: live!,
        draft: NoteDraft(
          chiefComplaints: full.chiefComplaints,
          diagnosis: full.diagnosis,
          treatmentPlan: 'Rest, warm fluids, paracetamol; review in 3 days',
          medicines: full.medicines,
        ),
        finalize: true,
        existingId: noteId,
      );
      expect(amended.treatmentPlan, contains('review in 3 days'));
      expect((await priya.detail(noteId!)).treatmentPlan, contains('review in 3 days'));
    });
  });
}
