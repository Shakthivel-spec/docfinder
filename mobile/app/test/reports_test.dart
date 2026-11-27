import 'dart:async';

import 'package:doctor_app/core/widgets.dart';
import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/harness.dart';
import 'support/notes_fakes.dart';

void main() {
  late FakeNotes notes;
  late FakeExporter exporter;

  // A filter chip (the doctor bottom bar also has a "Today" tab).
  Finder chip(String label) =>
      find.descendant(of: find.byType(CustomScrollView), matching: find.text(label));

  Finder tab(String label) =>
      find.descendant(of: find.byType(PillNavBar), matching: find.text(label));

  /// Boots the real app (router, role theme, shells) on fakes and opens the Reports tab.
  Future<void> openReports(WidgetTester tester, {required bool doctor, double height = 6000}) async {
    // Wide enough for all five filter chips (the chip row scrolls on a phone; see the small-screen test below).
    tester.view.physicalSize = Size(1400, height);
    tester.view.devicePixelRatio = 2;
    addTearDown(tester.view.reset);
    notes = FakeNotes(isDoctor: doctor);
    exporter = FakeExporter();
    notes.onHistory = (_, __) async => notesPage([
          noteJson(id: 2, patient: 'Ravi Kumar', diagnosis: 'Migraine', date: '2026-11-05 15:30', followUp: null, canEdit: doctor),
          noteJson(id: 1, patient: 'Priya Sharma', diagnosis: 'Angina', date: '2026-11-05 10:00', canEdit: doctor),
          noteJson(id: 3, patient: 'Meena Iyer', diagnosis: 'Asthma', date: '2026-11-03 09:00', canEdit: doctor),
        ]);
    final app = TestApp(
      token: 'stored',
      overrides: notesOverrides(notes, exporter: exporter),
    );
    if (doctor) app.auth.onMe = () async => appUser(role: 'doctor');
    await app.pump(tester);
    await tester.tap(tab('Reports'));
    await tester.pumpAndSettle();
  }

  group('Reports: patient', () {
    testWidgets('lists the patient\'s consultations with doctor, diagnosis, treatment and follow-up', (tester) async {
      await openReports(tester, doctor: false);

      expect(find.text('Your consultation reports from your doctors'), findsOneWidget);
      expect(find.text('3 reports'), findsOneWidget);
      expect(find.text('Dr. Asha Rao'), findsNWidgets(3));
      expect(find.textContaining('Cardiology · ID APT-1'), findsOneWidget);
      expect(find.text('Angina'), findsOneWidget);
      expect(find.text('Rest and an ECG'), findsNWidgets(3)); // treatment summary
      expect(find.text('Thu, 12 Nov 2026'), findsNWidgets(2)); // follow-up date (one note has none)
      // Patients never get an edit action.
      expect(find.text('Edit'), findsNothing);
      expect(find.text('PDF'), findsNWidgets(3));
    });

    testWidgets('groups by consultation date as a timeline, newest first', (tester) async {
      await openReports(tester, doctor: false);

      expect(find.text('Thu, 5 Nov 2026'), findsOneWidget, reason: 'two consultations share one date heading');
      expect(find.text('Tue, 3 Nov 2026'), findsOneWidget);
      expect(tester.getTopLeft(find.text('Thu, 5 Nov 2026')).dy,
          lessThan(tester.getTopLeft(find.text('Tue, 3 Nov 2026')).dy));
    });

    testWidgets('empty history explains what will appear', (tester) async {
      await openReports(tester, doctor: false);
      notes.onHistory = (_, __) async => notesPage(const []);
      await tester.tap(chip('All time')); // reload
      await tester.pumpAndSettle();

      expect(find.text('No reports yet'), findsOneWidget);
      expect(find.textContaining('the notes your doctor saves appear here'), findsOneWidget);
    });
  });

  group('Reports: doctor', () {
    testWidgets('lists patients, with Edit for the authoring doctor', (tester) async {
      await openReports(tester, doctor: true);

      expect(find.text('Consultation notes you have written'), findsOneWidget);
      expect(find.text('Ravi Kumar'), findsOneWidget);
      expect(find.text('Priya Sharma'), findsOneWidget);
      expect(find.text('ID APT-2'), findsOneWidget);
      expect(find.text('Edit'), findsNWidgets(3));
      // The doctor's own view does not repeat the treatment (that is the patient's summary).
      expect(find.text('Treatment'), findsNothing);
    });

    testWidgets('a draft is marked as a draft', (tester) async {
      await openReports(tester, doctor: true);
      notes.onHistory = (_, __) async => notesPage([noteJson(id: 4, status: 'draft')]);
      await tester.tap(chip('All time')); // reload
      await tester.pumpAndSettle();

      expect(find.text('Draft'), findsOneWidget);
    });
  });

  group('Reports: filters, search and sort', () {
    testWidgets('period chips send the period; All time clears it', (tester) async {
      await openReports(tester, doctor: true);
      expect(notes.historyCalls.last.period, NotePeriod.all);

      for (final (label, period) in [
        ('Today', NotePeriod.today),
        ('This week', NotePeriod.week),
        ('This month', NotePeriod.month),
      ]) {
        await tester.tap(chip(label));
        await tester.pumpAndSettle();
        expect(notes.historyCalls.last.period, period, reason: label);
      }
      await tester.tap(chip('All time'));
      await tester.pumpAndSettle();
      expect(notes.historyCalls.last.period, NotePeriod.all);
    });

    testWidgets('search is debounced and sent as one query', (tester) async {
      await openReports(tester, doctor: true);
      final before = notes.historyCalls.length;

      await tester.enterText(find.byType(TextField).first, 'Priya');
      await tester.pump(const Duration(milliseconds: 100));
      expect(notes.historyCalls.length, before, reason: 'still typing');
      await tester.pump(const Duration(milliseconds: 500));
      await tester.pumpAndSettle();

      expect(notes.historyCalls.length, before + 1);
      expect(notes.historyCalls.last.query, 'Priya');

      await tester.tap(find.byTooltip('Clear search'));
      await tester.pumpAndSettle();
      expect(notes.historyCalls.last.query, '');
    });

    testWidgets('sorting switches between newest and oldest first', (tester) async {
      await openReports(tester, doctor: false);
      expect(notes.historyCalls.last.oldestFirst, isFalse);

      await tester.tap(find.text('Newest first'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Oldest first').last);
      await tester.pumpAndSettle();

      expect(notes.historyCalls.last.oldestFirst, isTrue);
      expect(find.text('Oldest first'), findsOneWidget);
    });

    testWidgets('a custom date range is applied from the picker', (tester) async {
      await openReports(tester, doctor: true);

      await tester.ensureVisible(find.text('Custom range'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Custom range'));
      await tester.pumpAndSettle();
      // Typed entry (the calendar grid is a long scroll): 3 Nov to 5 Nov 2026.
      await tester.tap(find.byIcon(Icons.edit_outlined));
      await tester.pumpAndSettle();
      final dates = find.descendant(of: find.byType(Dialog), matching: find.byType(TextField));
      await tester.enterText(dates.at(0), '11/03/2026');
      await tester.enterText(dates.at(1), '11/05/2026');
      await tester.pump();
      await tester.tap(find.text('OK')); // input mode shows the standard OK
      await tester.pumpAndSettle();

      final f = notes.historyCalls.last;
      expect(f.period, NotePeriod.custom);
      expect(f.toQuery()['from'], '2026-11-03');
      expect(f.toQuery()['to'], '2026-11-05');
      expect(find.text('3 Nov – 5 Nov'), findsOneWidget,
          reason: 'the chip shows the chosen range');
    });

    testWidgets('no match shows a way out that clears the filters', (tester) async {
      await openReports(tester, doctor: true);
      notes.onHistory = (f, _) async =>
          f.isActive ? notesPage(const []) : notesPage([noteJson(id: 1)]);

      await tester.tap(chip('Today'));
      await tester.pumpAndSettle();
      expect(find.text('No reports match'), findsOneWidget);

      await tester.tap(find.text('Clear filters'));
      await tester.pumpAndSettle();
      expect(find.text('No reports match'), findsNothing);
      expect(notes.historyCalls.last.isActive, isFalse);
    });

    testWidgets('an API failure shows the error with a working retry', (tester) async {
      await openReports(tester, doctor: false);
      notes.onHistory = (_, __) async => throw const ApiException.network();
      await tester.tap(chip('This week'));
      await tester.pumpAndSettle();

      expect(find.text('You appear to be offline'), findsOneWidget);

      notes.onHistory = (_, __) async => notesPage([noteJson(id: 1)]);
      await tester.tap(find.text('Try again'));
      await tester.pumpAndSettle();
      expect(find.text('You appear to be offline'), findsNothing);
      expect(find.text('Angina'), findsOneWidget);
    });

    testWidgets('an answer to an outdated filter never replaces the current results', (tester) async {
      await openReports(tester, doctor: true);
      final slow = Completer<Paged<ConsultationNote>>();
      notes.onHistory = (f, _) => f.period == NotePeriod.today
          ? slow.future
          : Future.value(notesPage([noteJson(id: 8, patient: 'Latest Result', diagnosis: 'Flu')]));

      await tester.tap(chip('Today')); // slow
      await tester.pump();
      await tester.tap(chip('This month')); // fast, newer
      await tester.pumpAndSettle();
      expect(find.text('Latest Result'), findsOneWidget);

      slow.complete(notesPage([noteJson(id: 9, patient: 'Stale Result')]));
      await tester.pumpAndSettle();
      expect(find.text('Stale Result'), findsNothing);
      expect(find.text('Latest Result'), findsOneWidget);
    });

    testWidgets('loads the next page when scrolled to the end', (tester) async {
      await openReports(tester, doctor: true, height: 1500); // short enough that 8 cards need scrolling
      notes.onHistory = (_, page) async => page == 1
          ? notesPage([for (var i = 1; i <= 8; i++) noteJson(id: i, patient: 'Patient $i')], last: 2, total: 9)
          : notesPage([noteJson(id: 99, patient: 'Patient Nine')], page: 2, last: 2, total: 9);
      await tester.tap(chip('This month'));
      await tester.pumpAndSettle();
      expect(find.text('9 reports'), findsOneWidget);

      await tester.drag(find.byType(CustomScrollView), const Offset(0, -6000));
      await tester.pumpAndSettle();
      await tester.drag(find.byType(CustomScrollView), const Offset(0, -6000));
      await tester.pumpAndSettle();

      expect(find.text('Patient Nine'), findsOneWidget);
    });
  });

  group('Report detail and PDF', () {
    testWidgets('the card opens the complete medical report', (tester) async {
      await openReports(tester, doctor: false);
      await tester.tap(find.text('View').first);
      await tester.pumpAndSettle();

      expect(find.text('Consultation report'), findsOneWidget);
      expect(find.text('Consultation Report'), findsOneWidget);
      // Doctor and patient details
      expect(find.text('Dr. Asha Rao'), findsOneWidget);
      expect(find.text('Priya Sharma'), findsOneWidget);
      expect(find.text('36 years · Female'), findsOneWidget);
      expect(find.text('Reg. KMC-1'), findsOneWidget);
      // Every clinical section, including long-form text
      for (final text in [
        'Chest pain since morning',
        'Sweating and breathlessness',
        'Angina',
        'BP 140/90, pulse 88',
        'Rest and an ECG',
        'Return in a week with the ECG',
        'Avoid stairs for now',
        'Aspirin',
        'Atorvastatin',
        '75 mg · Daily · 30 days',
        'After food',
        'Thu, 12 Nov 2026',
      ]) {
        expect(find.text(text), findsOneWidget, reason: text);
      }
      for (final section in ['Chief complaints', 'Symptoms', 'Diagnosis', 'Clinical observations', 'Treatment plan', 'Prescribed medicines', 'Follow-up', 'Additional notes']) {
        expect(find.text(section), findsOneWidget, reason: section);
      }
      // A patient cannot edit.
      expect(find.text('Edit notes'), findsNothing);
    });

    testWidgets('both roles can download the PDF from the report', (tester) async {
      await openReports(tester, doctor: false);
      await tester.tap(find.text('View').first);
      await tester.pumpAndSettle();

      await tester.tap(find.text('Download PDF'));
      await tester.pumpAndSettle();
      expect(exporter.exported, hasLength(1));
      expect(exporter.exported.single.consultationId, startsWith('APT-'));
    });

    testWidgets('the doctor sees Edit notes on the report and PDF works from the list too', (tester) async {
      await openReports(tester, doctor: true);

      await tester.tap(find.text('PDF').first);
      await tester.pumpAndSettle();
      expect(exporter.exported, hasLength(1));

      await tester.tap(find.text('View').first);
      await tester.pumpAndSettle();
      expect(find.text('Edit notes'), findsOneWidget);
      expect(find.text('Download PDF'), findsOneWidget);
    });

    testWidgets('a failed download tells the user and offers nothing fake', (tester) async {
      await openReports(tester, doctor: false);
      exporter.failWith = const ApiException.network();

      await tester.tap(find.text('PDF').first);
      await tester.pumpAndSettle();

      expect(find.textContaining('You are offline'), findsOneWidget);
      expect(exporter.exported, isEmpty);
    });
  });
}
