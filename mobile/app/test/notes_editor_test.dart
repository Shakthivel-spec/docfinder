import 'dart:async';

import 'package:doctor_app/core/providers.dart';
import 'package:doctor_app/core/role_theme.dart';
import 'package:doctor_app/core/theme.dart';
import 'package:doctor_app/features/notes/note_editor_sheet.dart';
import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/harness.dart';
import 'support/notes_fakes.dart';

/// A button that opens the editor the way the video room does and remembers what it returned.
class _Launcher extends StatelessWidget {
  const _Launcher(this.onResult);

  final void Function(ConsultationNote? note) onResult;

  @override
  Widget build(BuildContext context) => Scaffold(
        body: Center(
          child: FilledButton(
            onPressed: () async =>
                onResult(await showNoteEditor(context, appointmentId: 41)),
            child: const Text('open notes'),
          ),
        ),
      );
}

void main() {
  late FakeNotes notes;
  late MemoryNoteDraftStore store;
  ConsultationNote? result;
  var closed = false;

  Finder field(String hint) =>
      find.ancestor(of: find.text(hint), matching: find.byType(TextField));
  const storeKey = 'note_draft_7_41'; // the doctor's id (7) and the appointment (41)

  Future<void> open(WidgetTester tester) async {
    // Tall enough that every section is built (the form is a lazy list).
    tester.view.physicalSize = const Size(800, 5200);
    tester.view.devicePixelRatio = 2;
    addTearDown(tester.view.reset);
    tester.platformDispatcher.accessibilityFeaturesTestValue =
        const FakeAccessibilityFeatures(disableAnimations: true);
    addTearDown(tester.platformDispatcher.clearAccessibilityFeaturesTestValue);

    result = null;
    closed = false;
    await tester.pumpWidget(
      ProviderScope(
        overrides: [
          ...notesOverrides(notes, store: store),
          currentUserProvider.overrideWith((ref) => Stream.value(appUser(role: 'doctor'))),
          doctorAppointmentProvider.overrideWith(
              (ref, id) async => Appointment.fromJson(appointmentJson(id: id))),
        ],
        child: MaterialApp(
          theme: AppTheme.light(role: RoleKind.doctor),
          home: _Launcher((n) {
            result = n;
            closed = true;
          }),
        ),
      ),
    );
    await tester.tap(find.text('open notes'));
    await tester.pumpAndSettle();
  }

  Future<void> fillRequired(WidgetTester tester) async {
    await tester.enterText(field('What brought the patient in?'), 'Fever for 3 days');
    await tester.enterText(field('Working or confirmed diagnosis'), 'Viral fever');
    await tester.pump();
  }

  Future<void> tapButton(WidgetTester tester, String label) async {
    await tester.tap(find.text(label));
    await tester.pumpAndSettle();
  }

  setUp(() {
    notes = FakeNotes(isDoctor: true);
    store = MemoryNoteDraftStore();
  });

  testWidgets('shows the consultation details filled in automatically', (tester) async {
    await open(tester);

    expect(find.text('Consultation details'), findsOneWidget);
    expect(find.text('Priya Sharma'), findsOneWidget); // patient
    expect(find.text('Dr Asha Rao'), findsOneWidget); // doctor
    expect(find.text('APT-41'), findsOneWidget); // consultation id
    for (final section in [
      'Chief complaints',
      'Symptoms',
      'Diagnosis',
      'Clinical observations',
      'Treatment plan',
      'Prescribed medicines',
      'Follow-up',
      'Additional notes',
    ]) {
      // Required sections carry a trailing "*" in a rich title.
      expect(find.textContaining(section, findRichText: true), findsOneWidget,
          reason: section);
    }
    expect(find.text('Cancel'), findsOneWidget);
    expect(find.text('Save draft'), findsOneWidget);
    expect(find.text('Save notes'), findsOneWidget);
  });

  testWidgets('Save notes with the required fields empty shows errors and never calls the server', (tester) async {
    await open(tester);

    await tapButton(tester, 'Save notes');

    expect(find.text('Chief complaints are required.'), findsOneWidget);
    expect(find.text('A diagnosis is required.'), findsOneWidget);
    expect(find.text('Please fix the highlighted fields.'), findsOneWidget);
    expect(notes.saves, isEmpty);
    expect(closed, isFalse);
  });

  testWidgets('Save notes sends the complete form once and closes with the saved note', (tester) async {
    await open(tester);
    await fillRequired(tester);
    await tester.enterText(field('Onset, duration, severity…'), 'High fever, cough');
    await tester.tap(find.text('Add medicine'));
    await tester.pump();
    await tester.enterText(field('Medicine name *'), 'Paracetamol');
    await tester.enterText(field('Dosage (500 mg)'), '500 mg');
    await tester.pump();

    await tapButton(tester, 'Save notes');

    expect(notes.saves, hasLength(1));
    final save = notes.saves.single;
    expect(save.finalize, isTrue);
    expect(save.existingId, isNull);
    final body = save.draft.toJson();
    expect(body['chief_complaints'], 'Fever for 3 days');
    expect(body['diagnosis'], 'Viral fever');
    expect(body['symptoms'], 'High fever, cough');
    expect(body['prescribed_medicines'], [
      {'name': 'Paracetamol', 'dosage': '500 mg'}
    ]);
    expect(closed, isTrue);
    expect(result?.isFinal, isTrue);
    // The device copy is wiped once the server has the notes.
    expect(store.values, isEmpty);
  });

  testWidgets('a double tap on Save notes sends exactly one request', (tester) async {
    final gate = Completer<ConsultationNote>();
    notes.onSave = (_, __, ___) => gate.future;
    await open(tester);
    await fillRequired(tester);

    await tester.tap(find.text('Save notes'));
    await tester.pump();
    await tester.tap(find.text('Save draft'), warnIfMissed: false);
    await tester.tap(find.byType(CircularProgressIndicator), warnIfMissed: false);
    await tester.pump();

    expect(notes.saves, hasLength(1), reason: 'in flight: nothing else may be sent');

    gate.complete(ConsultationNote.fromJson(noteJson()));
    await tester.pumpAndSettle();
    expect(notes.saves, hasLength(1));
    expect(closed, isTrue);
  });

  testWidgets('Save draft keeps the editor open, confirms, and the next save updates the same note', (tester) async {
    notes.onSave = (draft, finalize, id) async =>
        ConsultationNote.fromJson(noteJson(id: 55, status: finalize ? 'final' : 'draft'));
    await open(tester);
    await tester.enterText(field('Onset, duration, severity…'), 'Headache'); // a draft needs no required field
    await tester.pump();

    await tapButton(tester, 'Save draft');

    expect(notes.saves.single.finalize, isFalse);
    expect(find.textContaining('Draft saved'), findsWidgets);
    expect(closed, isFalse);

    await fillRequired(tester);
    await tapButton(tester, 'Save notes');
    expect(notes.saves, hasLength(2));
    expect(notes.saves.last.existingId, 55, reason: 'the second save updates the note the first one created');
    expect(closed, isTrue);
  });

  testWidgets('an empty draft is refused with a clear message', (tester) async {
    await open(tester);
    await tapButton(tester, 'Save draft');
    expect(find.text('Write something before saving a draft.'), findsOneWidget);
    expect(notes.saves, isEmpty);
  });

  testWidgets('a medicine without a name is rejected before sending', (tester) async {
    await open(tester);
    await fillRequired(tester);
    await tester.tap(find.text('Add medicine'));
    await tester.pump();

    await tapButton(tester, 'Save notes');

    expect(find.text('Every medicine needs a name.'), findsOneWidget);
    expect(notes.saves, isEmpty);
  });

  testWidgets('losing the connection keeps the notes on the phone and a retry then succeeds', (tester) async {
    notes.onSave = (_, __, ___) async => throw const ApiException.network();
    await open(tester);
    await fillRequired(tester);

    await tapButton(tester, 'Save notes');

    expect(find.textContaining('kept safely on this phone'), findsOneWidget);
    expect(closed, isFalse, reason: 'the sheet stays open so nothing is lost');
    expect(find.text('Fever for 3 days'), findsOneWidget);
    // The encrypted device copy exists and holds the typing.
    final copy = LocalNoteCopy.decode(store.values[storeKey]);
    expect(copy?.draft.chiefComplaints, 'Fever for 3 days');
    expect(copy?.draft.diagnosis, 'Viral fever');

    // Back online.
    notes.onSave = null;
    await tapButton(tester, 'Save notes');
    expect(notes.saves, hasLength(2));
    expect(closed, isTrue);
    expect(store.values, isEmpty);
  });

  testWidgets('typing that never reached the server is restored next time the editor opens', (tester) async {
    store.values[storeKey] = LocalNoteCopy(
      draft: const NoteDraft(chiefComplaints: 'Cough for a week', diagnosis: 'Bronchitis'),
      savedAt: DateTime.now(),
    ).encode();

    await open(tester);

    expect(find.textContaining('Restored your unsaved typing'), findsOneWidget);
    expect(find.text('Cough for a week'), findsOneWidget);
    expect(find.text('Bronchitis'), findsOneWidget);
  });

  testWidgets('server validation errors are shown under the right field', (tester) async {
    notes.onSave = (_, __, ___) async => throw const ApiException(
          statusCode: 422,
          message: 'invalid',
          fieldErrors: {
            'diagnosis': ['A diagnosis is required to save the notes.']
          },
        );
    await open(tester);
    await fillRequired(tester);

    await tapButton(tester, 'Save notes');

    expect(find.text('A diagnosis is required to save the notes.'), findsOneWidget);
    expect(closed, isFalse);
  });

  testWidgets('editing a saved note loads it and offers Save changes (no draft button)', (tester) async {
    notes.lookup = NoteLookup(note: ConsultationNote.fromJson(noteJson(id: 9)));
    await open(tester);

    expect(find.text('Edit consultation notes'), findsOneWidget);
    expect(find.text('Angina'), findsOneWidget);
    expect(find.text('Aspirin'), findsOneWidget);
    expect(find.text('Save draft'), findsNothing);
    expect(find.text('Save changes'), findsOneWidget);

    await tester.enterText(find.widgetWithText(TextField, 'Angina'), 'Unstable angina');
    await tester.pump();
    await tapButton(tester, 'Save changes');

    expect(notes.saves.single.existingId, 9);
    expect(notes.saves.single.finalize, isTrue);
    expect(notes.saves.single.draft.diagnosis, 'Unstable angina');
  });

  testWidgets('notes that cannot be written yet explain why instead of showing a form', (tester) async {
    notes.lookup = const NoteLookup(
        canWrite: false, blockedReason: 'Notes can be written once the consultation room opens.');
    await open(tester);

    expect(find.text('Notes are not available yet'), findsOneWidget);
    expect(find.text('Notes can be written once the consultation room opens.'), findsOneWidget);
    expect(find.text('Save notes'), findsNothing);
  });

  testWidgets('cancel with unsaved changes asks first; discarding wipes the device copy', (tester) async {
    await open(tester);
    await fillRequired(tester);

    await tester.tap(find.text('Cancel'));
    await tester.pumpAndSettle();
    expect(find.text('Discard these changes?'), findsOneWidget);

    await tester.tap(find.text('Go back')); // keep editing
    await tester.pumpAndSettle();
    expect(find.text('Fever for 3 days'), findsOneWidget);

    await tester.tap(find.text('Cancel'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Discard'));
    await tester.pumpAndSettle();

    expect(closed, isTrue);
    expect(result, isNull);
    expect(store.values, isEmpty);
  });

  testWidgets('cancel with nothing typed just closes', (tester) async {
    await open(tester);
    await tester.tap(find.text('Cancel'));
    await tester.pumpAndSettle();
    expect(find.text('Discard these changes?'), findsNothing);
    expect(closed, isTrue);
  });
}
