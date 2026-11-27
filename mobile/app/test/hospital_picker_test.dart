import 'package:doctor_app/core/providers.dart';
import 'package:doctor_app/core/theme.dart';
import 'package:doctor_app/features/patient/doctor_search_screen.dart';
import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/catalog.dart';

/// Records the hospital filter the search sends (the real API filters; here we only check the app asks).
class HospitalCatalog extends ScriptedCatalog {
  HospitalCatalog({required super.allDoctors, required super.allSpecialties});

  final hospitalCalls = <int?>[];

  @override
  Future<Paged<Doctor>> doctors({
    String? query,
    int? specialtyId,
    int? hospitalId,
    String? mode,
    int? feeMax,
    String sort = 'name',
    int page = 1,
    int perPage = 12,
  }) {
    hospitalCalls.add(hospitalId);
    return super.doctors(
        query: query, specialtyId: specialtyId, hospitalId: hospitalId, mode: mode, feeMax: feeMax, sort: sort, page: page, perPage: perPage);
  }
}

void main() {
  setUpAll(loadPoppins);

  Future<HospitalCatalog> pump(WidgetTester tester, List<Hospital> hospitals) async {
    tester.view.physicalSize = const Size(720, 1600);
    tester.view.devicePixelRatio = 2;
    addTearDown(tester.view.reset);
    tester.platformDispatcher.accessibilityFeaturesTestValue = const FakeAccessibilityFeatures(disableAnimations: true);
    addTearDown(tester.platformDispatcher.clearAccessibilityFeaturesTestValue);

    final catalog = HospitalCatalog(allDoctors: testDoctors, allSpecialties: testSpecialties);
    final container = ProviderContainer(overrides: [
      catalogRepositoryProvider.overrideWithValue(catalog),
      hospitalsProvider.overrideWith((ref) async => hospitals),
    ]);
    addTearDown(container.dispose);
    await tester.pumpWidget(UncontrolledProviderScope(
      container: container,
      child: MaterialApp(theme: AppTheme.light(), home: const DoctorSearchScreen()),
    ));
    await tester.pumpAndSettle();
    return catalog;
  }

  const alpha = Hospital(id: 1, name: 'Alpha Hospital', city: 'Chennai');
  const beta = Hospital(id: 2, name: 'Beta Clinic', city: 'Madurai');

  testWidgets('with several hospitals the patient picks one first, and the search is filtered by it', (tester) async {
    final catalog = await pump(tester, [alpha, beta]);
    expect(find.text('All hospitals'), findsOneWidget);
    expect(catalog.hospitalCalls.last, isNull);

    await tester.tap(find.text('All hospitals'));
    await tester.pumpAndSettle();
    expect(find.text('Choose a hospital'), findsOneWidget);
    expect(find.text('Beta Clinic'), findsOneWidget);
    expect(find.text('Madurai'), findsOneWidget);

    await tester.tap(find.text('Beta Clinic'));
    await tester.pumpAndSettle();

    expect(catalog.hospitalCalls.last, 2);
    expect(find.text('Beta Clinic'), findsOneWidget, reason: 'the choice is shown');
  });

  testWidgets('choosing "All hospitals" again clears the filter', (tester) async {
    final catalog = await pump(tester, [alpha, beta]);
    await tester.tap(find.text('All hospitals'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Alpha Hospital'));
    await tester.pumpAndSettle();
    expect(catalog.hospitalCalls.last, 1);

    await tester.tap(find.text('Alpha Hospital'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('All hospitals'));
    await tester.pumpAndSettle();

    // Back to the unfiltered list (served from the screen's own results cache, so no new request is needed).
    expect(find.text('Alpha Hospital'), findsNothing);
    expect(find.text('All hospitals'), findsOneWidget);
    expect(catalog.hospitalCalls.where((h) => h == 1), hasLength(1), reason: 'the hospital filter was applied exactly once');
  });

  testWidgets('with a single hospital there is nothing to choose, so no picker is shown', (tester) async {
    await pump(tester, [alpha]);
    expect(find.text('All hospitals'), findsNothing);
    expect(find.text('Alpha Hospital'), findsNothing);
  });

  testWidgets('if hospitals cannot be loaded the search still works without the picker', (tester) async {
    final catalog = await pump(tester, const []);
    expect(find.text('All hospitals'), findsNothing);
    expect(catalog.hospitalCalls, isNotEmpty);
  });
}
