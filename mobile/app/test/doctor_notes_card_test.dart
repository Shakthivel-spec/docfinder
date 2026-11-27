import 'dart:async';

import 'package:doctor_app/router.dart';
import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/harness.dart';
import 'support/notes_fakes.dart';

void main() {
  late FakeNotes notes;

  Future<TestApp> openAppointment(WidgetTester tester) async {
    tester.view.physicalSize = const Size(800, 4000);
    tester.view.devicePixelRatio = 2;
    addTearDown(tester.view.reset);
    final app = TestApp(token: 'stored', overrides: notesOverrides(notes));
    app.auth.onMe = () async => appUser(role: 'doctor');
    await app.pump(tester);
    unawaited(app.container.read(routerProvider).push('/doctor/appointment/1'));
    await tester.pumpAndSettle();
    return app;
  }

  setUp(() => notes = FakeNotes(isDoctor: true));

  testWidgets('no notes yet: the card offers Take notes and it opens the editor', (tester) async {
    await openAppointment(tester);

    expect(find.text('Consultation notes'), findsOneWidget);
    expect(find.textContaining('The patient sees them once you save.'), findsOneWidget);

    await tester.tap(find.text('Take notes'));
    await tester.pumpAndSettle();
    expect(find.text('Consultation details'), findsOneWidget);
    expect(find.text('Save notes'), findsOneWidget);
  });

  testWidgets('notes cannot be started yet: the reason is shown and the button is off', (tester) async {
    notes.lookup = const NoteLookup(
        canWrite: false, blockedReason: 'Notes can be written once the consultation room opens.');
    await openAppointment(tester);

    expect(find.text('Notes can be written once the consultation room opens.'), findsOneWidget);
    final button = tester.widget<FilledButton>(find.ancestor(
        of: find.text('Take notes'), matching: find.byType(FilledButton)));
    expect(button.onPressed, isNull);
  });

  testWidgets('saved notes: the card shows the diagnosis, Edit and View report', (tester) async {
    notes.lookup = NoteLookup(note: ConsultationNote.fromJson(noteJson(id: 9)));
    await openAppointment(tester);

    expect(find.text('Saved'), findsOneWidget);
    expect(find.text('Angina'), findsOneWidget);
    expect(find.text('Edit notes'), findsOneWidget);

    await tester.tap(find.text('View report'));
    await tester.pumpAndSettle();
    expect(find.text('Consultation Report'), findsOneWidget);
  });

  testWidgets('a draft says so and offers to continue it', (tester) async {
    notes.lookup = NoteLookup(note: ConsultationNote.fromJson(noteJson(id: 9, status: 'draft')));
    await openAppointment(tester);

    expect(find.text('Draft'), findsOneWidget);
    expect(find.text('Continue draft'), findsOneWidget);
  });
}
