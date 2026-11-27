import 'dart:async';

import 'package:doctor_app/core/providers.dart';
import 'package:doctor_app/core/theme.dart';
import 'package:doctor_app/features/patient/doctor_search_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/catalog.dart';

void main() {
  setUpAll(loadPoppins);

  late ProviderContainer container;

  Future<ScriptedCatalog> pumpSearch(
    WidgetTester tester, {
    ScriptedCatalog? catalog,
    Size size = const Size(360, 800),
  }) async {
    tester.view.physicalSize = size * 2;
    tester.view.devicePixelRatio = 2;
    addTearDown(tester.view.reset);
    // Looped decoration never settles; run as a user who turned animations off.
    tester.platformDispatcher.accessibilityFeaturesTestValue =
        const FakeAccessibilityFeatures(disableAnimations: true);
    addTearDown(tester.platformDispatcher.clearAccessibilityFeaturesTestValue);

    final c = catalog ??
        ScriptedCatalog(
            allDoctors: testDoctors, allSpecialties: testSpecialties);
    container = ProviderContainer(
        overrides: [catalogRepositoryProvider.overrideWithValue(c)]);
    addTearDown(container.dispose);
    await tester.pumpWidget(
      UncontrolledProviderScope(
        container: container,
        child: MaterialApp(
          theme: AppTheme.light(),
          home: const DoctorSearchScreen(),
        ),
      ),
    );
    await tester.pumpAndSettle();
    return c;
  }

  Finder tile(String name) => find.text('Dr. $name');
  // The filter bar is the only horizontal SingleChildScrollView (a doctor card can show the same text).
  Finder pill(String label) => find.descendant(
      of: find.byType(SingleChildScrollView), matching: find.text(label));

  Future<void> tapPill(WidgetTester tester, String label) async {
    // Like a user, scroll the bar until the pill is on screen first.
    await tester.ensureVisible(pill(label));
    await tester.pumpAndSettle();
    await tester.tap(pill(label));
    await tester.pumpAndSettle();
  }

  Future<void> search(WidgetTester tester, String text) async {
    await tester.enterText(find.byKey(const Key('doctor-search-field')), text);
    await tester.pump(doctorSearchDebounce + const Duration(milliseconds: 10));
    await tester.pumpAndSettle();
  }

  void expectOnly(List<String> names) {
    for (final n in ['Asha Menon', 'Karthik Raja', 'Meera Nair', 'Rohan Iyer', 'Anita Desai']) {
      expect(tile(n), names.contains(n) ? findsOneWidget : findsNothing,
          reason: n);
    }
  }

  group('filters', () {
    testWidgets('All lists every doctor', (tester) async {
      await pumpSearch(tester);
      expectOnly(['Asha Menon', 'Karthik Raja', 'Meera Nair', 'Rohan Iyer', 'Anita Desai']);
      expect(find.text('5 doctors found'), findsOneWidget);
    });

    testWidgets('each specialty shows only its own doctors and switching updates the list', (tester) async {
      await pumpSearch(tester);

      await tapPill(tester, 'Dermatology');
      expectOnly(['Meera Nair', 'Anita Desai']);

      await tapPill(tester, 'General Medicine');
      expectOnly(['Asha Menon']);

      await tapPill(tester, 'Physiotherapy');
      expectOnly(['Karthik Raja']);

      await tapPill(tester, 'Psychiatry & Therapy');
      expectOnly(['Rohan Iyer']);

      await tapPill(tester, 'All');
      expectOnly(['Asha Menon', 'Karthik Raja', 'Meera Nair', 'Rohan Iyer', 'Anita Desai']);
    });

    testWidgets('a specialty with no doctors shows the empty state, All brings the list back', (tester) async {
      await pumpSearch(tester);

      await tapPill(tester, 'Paediatrics');
      expect(find.text('No doctors found'), findsOneWidget);
      expect(find.text('Clear filters'), findsOneWidget);

      await tapPill(tester, 'All');
      expect(find.text('No doctors found'), findsNothing);
      expect(tile('Asha Menon'), findsOneWidget);
    });

    testWidgets('the active filter is clearly selected: solid teal with a check, others plain', (tester) async {
      await pumpSearch(tester);

      Color? fill(String label) {
        final box = tester.widget<AnimatedContainer>(find
            .ancestor(of: find.text(label), matching: find.byType(AnimatedContainer))
            .first);
        return (box.decoration! as BoxDecoration).color;
      }

      expect(fill('All'), AppTheme.brand);
      expect(fill('Dermatology'), Colors.white);

      await tapPill(tester, 'Dermatology');
      expect(fill('Dermatology'), AppTheme.brand);
      expect(fill('All'), Colors.white);
      expect(find.byIcon(Icons.check_rounded), findsOneWidget);
    });

    testWidgets('a speciality chosen off-screen is scrolled into view', (tester) async {
      await pumpSearch(tester); // 360dp wide: "Obstetrics & Gynaecology" starts past the edge

      container.read(doctorFilterProvider.notifier).state =
          DoctorFilter.empty.withSpecialty(obgyn.id);
      await tester.pumpAndSettle();

      final rect = tester.getRect(pill('Obstetrics & Gynaecology'));
      expect(rect.left, greaterThanOrEqualTo(0));
      expect(rect.right, lessThanOrEqualTo(360));
    });
  });

  group('search', () {
    testWidgets('by doctor name', (tester) async {
      await pumpSearch(tester);
      await search(tester, 'meera');
      expectOnly(['Meera Nair']);
    });

    testWidgets('by specialty name', (tester) async {
      await pumpSearch(tester);
      await search(tester, 'dermat');
      expectOnly(['Meera Nair', 'Anita Desai']);
    });

    testWidgets('search and a specialty filter work together; clearing the search restores the category', (tester) async {
      await pumpSearch(tester);

      await tapPill(tester, 'Dermatology');
      await search(tester, 'anita');
      expectOnly(['Anita Desai']);

      // Right name, wrong category: nothing.
      await tapPill(tester, 'Physiotherapy');
      expect(find.text('No doctors found'), findsOneWidget);

      await tapPill(tester, 'Dermatology');
      expectOnly(['Anita Desai']);

      await search(tester, '');
      expectOnly(['Meera Nair', 'Anita Desai']);
      expect(find.text('2 doctors found'), findsOneWidget);
    });

    testWidgets('the clear button empties the box and restores the list straight away', (tester) async {
      final catalog = await pumpSearch(tester);
      await search(tester, 'rohan');
      expectOnly(['Rohan Iyer']);

      await tester.tap(find.byTooltip('Clear search'));
      await tester.pumpAndSettle();

      expectOnly(['Asha Menon', 'Karthik Raja', 'Meera Nair', 'Rohan Iyer', 'Anita Desai']);
      expect(find.widgetWithText(TextField, 'rohan'), findsNothing);
      // The unfiltered list was seen a moment ago, so it comes from the short-lived cache.
      expect(catalog.calls.where((c) => c.query == null).length, 1);
    });

    testWidgets('typing waits 300ms for a pause and sends one request', (tester) async {
      final catalog = await pumpSearch(tester);
      final before = catalog.calls.length;
      final field = find.byKey(const Key('doctor-search-field'));

      await tester.enterText(field, 'm');
      await tester.pump(const Duration(milliseconds: 200));
      await tester.enterText(field, 'me');
      await tester.pump(const Duration(milliseconds: 200));
      await tester.enterText(field, 'mee');
      await tester.pump(const Duration(milliseconds: 299));
      expect(catalog.calls.length, before, reason: 'nothing is sent while the user is still typing');

      await tester.pump(const Duration(milliseconds: 5));
      await tester.pumpAndSettle();
      expect(catalog.calls.length, before + 1);
      expect(catalog.calls.last.query, 'mee');
    });

    testWidgets('a slow, outdated response never replaces a newer search', (tester) async {
      final slow = Completer<void>();
      final catalog = ScriptedCatalog(
          allDoctors: testDoctors, allSpecialties: testSpecialties)
        ..hold = (call) => call.query == 'derm' ? slow.future : null;
      await pumpSearch(tester, catalog: catalog);

      await search(tester, 'derm'); // held: still in flight
      expect(find.byType(ListView), findsWidgets);
      await search(tester, 'rohan'); // answered at once
      expectOnly(['Rohan Iyer']);

      slow.complete(); // the old answer finally arrives
      await tester.pumpAndSettle();
      expectOnly(['Rohan Iyer']);
      expect(find.text('1 doctor found'), findsOneWidget);
    });
  });

  group('requests', () {
    testWidgets('re-selecting the active filter, or flipping back to one already seen, does not call the server again', (tester) async {
      final catalog = await pumpSearch(tester);
      expect(catalog.calls.length, 1);

      await tapPill(tester, 'All'); // already selected
      expect(catalog.calls.length, 1);

      await tapPill(tester, 'Dermatology');
      expect(catalog.calls.length, 2);

      await tapPill(tester, 'All'); // seen a moment ago: served from the short-lived cache
      expect(catalog.calls.length, 2);
      expectOnly(['Asha Menon', 'Karthik Raja', 'Meera Nair', 'Rohan Iyer', 'Anita Desai']);
    });

    testWidgets('specialties are fetched once and shared', (tester) async {
      final catalog = await pumpSearch(tester);
      await tapPill(tester, 'Dermatology');
      await tapPill(tester, 'All');
      expect(catalog.specialtyCalls, 1);
    });

    testWidgets('long lists load the next page when you reach the end', (tester) async {
      final many = [
        for (var i = 1; i <= 25; i++)
          doctor(100 + i, 'Doc ${i.toString().padLeft(2, '0')}', general, 'MBBS'),
      ];
      final catalog = ScriptedCatalog(allDoctors: many, allSpecialties: testSpecialties);
      await pumpSearch(tester, catalog: catalog);

      expect(catalog.calls.map((c) => c.page), [1]);
      expect(find.text('25 doctors found'), findsOneWidget);

      await tester.drag(find.byType(ListView), const Offset(0, -3000));
      await tester.pumpAndSettle();
      expect(catalog.calls.map((c) => c.page), contains(2));
      expect(catalog.calls.every((c) => c.perPage == 10), isTrue);
    });
  });

  group('shared filter state', () {
    testWidgets('a filter set from another screen applies even if it equals the one used before', (tester) async {
      await pumpSearch(tester);
      final notifier = container.read(doctorFilterProvider.notifier);

      // Home -> "Dermatology" ...
      notifier.state = DoctorFilter.empty.withSpecialty(derm.id);
      await tester.pumpAndSettle();
      expectOnly(['Meera Nair', 'Anita Desai']);

      // ... the user taps All on the Doctors tab ...
      await tapPill(tester, 'All');
      expect(tile('Asha Menon'), findsOneWidget);

      // ... and later taps "Dermatology" on Home again. The route is identical; the filter must still apply.
      notifier.state = DoctorFilter.empty.withSpecialty(derm.id);
      await tester.pumpAndSettle();
      expectOnly(['Meera Nair', 'Anita Desai']);
    });

    testWidgets('a search typed on Home appears in the box and filters the list', (tester) async {
      await pumpSearch(tester);
      container.read(doctorFilterProvider.notifier).state =
          DoctorFilter.empty.withQuery('karthik');
      await tester.pumpAndSettle();

      expectOnly(['Karthik Raja']);
      expect(find.widgetWithText(TextField, 'karthik'), findsOneWidget);
    });

    testWidgets('Clear filters resets both the search and the speciality', (tester) async {
      await pumpSearch(tester);
      await tapPill(tester, 'Dermatology');
      await search(tester, 'zzz');
      expect(find.text('No doctors found'), findsOneWidget);

      await tester.tap(find.text('Clear filters'));
      await tester.pumpAndSettle();

      expectOnly(['Asha Menon', 'Karthik Raja', 'Meera Nair', 'Rohan Iyer', 'Anita Desai']);
      expect(find.widgetWithText(TextField, 'zzz'), findsNothing);
    });
  });
}
