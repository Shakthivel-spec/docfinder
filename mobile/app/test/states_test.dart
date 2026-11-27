import 'dart:async';

import 'package:doctor_app/core/providers.dart';
import 'package:doctor_app/core/widgets.dart';
import 'package:doctor_app/features/patient/doctor_search_screen.dart';
import 'package:doctor_app/features/shared/notifications_screen.dart';
import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/harness.dart';

class GatedCatalog extends FakeCatalog {
  final gate = Completer<Paged<Doctor>>();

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
  }) => gate.future;
}

class FailingCatalog extends FakeCatalog {
  FailingCatalog(this.error);

  final ApiException error;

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
  }) async => throw error;
}

Widget scoped(Widget child, List<Override> overrides) => ProviderScope(
  overrides: overrides,
  child: MaterialApp(home: child),
);

void main() {
  // Empty and error states float and glow in a loop, which never settles: run as a user who turned animations off
  // (the motion itself is covered in widgets_test.dart).
  setUp(() {
    TestWidgetsFlutterBinding.instance.platformDispatcher.accessibilityFeaturesTestValue =
        const FakeAccessibilityFeatures(disableAnimations: true);
  });
  tearDown(() => TestWidgetsFlutterBinding.instance.platformDispatcher
      .clearAccessibilityFeaturesTestValue());

  group('loading, empty and error states', () {
    testWidgets('doctor search: skeleton while loading, never a bare spinner', (
      tester,
    ) async {
      final catalog = GatedCatalog();
      await tester.pumpWidget(
        scoped(const DoctorSearchScreen(), [
          catalogRepositoryProvider.overrideWithValue(catalog),
        ]),
      );
      await tester.pump();

      expect(find.byType(ListSkeleton), findsOneWidget);
      expect(find.byType(TileSkeleton), findsWidgets);
      expect(find.text('No doctors found'), findsNothing);

      catalog.gate.complete(
        const Paged(items: [], currentPage: 1, lastPage: 1, total: 0),
      );
      await tester.pumpAndSettle();
      expect(find.byType(ListSkeleton), findsNothing);
    });

    testWidgets('doctor search: a search with no matches has a way out', (tester) async {
      await tester.pumpWidget(
        scoped(const DoctorSearchScreen(initialQuery: 'zzz'), [
          catalogRepositoryProvider.overrideWithValue(FakeCatalog()),
        ]),
      );
      await tester.pumpAndSettle();

      expect(find.text('No doctors found'), findsOneWidget);
      expect(find.text('Clear filters'), findsOneWidget);
    });

    testWidgets('doctor search: an empty directory says so and offers no filter reset', (tester) async {
      await tester.pumpWidget(
        scoped(const DoctorSearchScreen(), [
          catalogRepositoryProvider.overrideWithValue(FakeCatalog()),
        ]),
      );
      await tester.pumpAndSettle();

      expect(find.text('No doctors available yet'), findsOneWidget);
      expect(find.text('Clear filters'), findsNothing);
    });

    testWidgets('doctor search: offline error offers retry', (tester) async {
      await tester.pumpWidget(
        scoped(const DoctorSearchScreen(), [
          catalogRepositoryProvider.overrideWithValue(
            FailingCatalog(const ApiException.network()),
          ),
        ]),
      );
      await tester.pumpAndSettle();

      expect(find.text('You appear to be offline'), findsOneWidget);
      expect(find.text('Try again'), findsOneWidget);
    });

    testWidgets('notifications: empty state', (tester) async {
      await tester.pumpWidget(
        scoped(const NotificationsScreen(), [
          notificationRepositoryProvider.overrideWithValue(FakeNotifications()),
        ]),
      );
      await tester.pumpAndSettle();

      expect(find.text('You\'re all caught up'), findsOneWidget);
    });

    testWidgets('timeouts and being offline are described differently', (
      tester,
    ) async {
      await tester.pumpWidget(
        MaterialApp(
          home: Scaffold(
            body: ErrorState(error: const ApiException.timeout(), onRetry: () {}),
          ),
        ),
      );
      expect(find.text('This is taking too long'), findsOneWidget);
      expect(find.text('You appear to be offline'), findsNothing);
    });

    testWidgets('an expired session is not offered a pointless retry', (
      tester,
    ) async {
      await tester.pumpWidget(
        MaterialApp(
          home: Scaffold(
            body: ErrorState(
              error: const ApiException(
                statusCode: 401,
                message: 'Please sign in again.',
              ),
              onRetry: () {},
            ),
          ),
        ),
      );
      expect(find.text('Your session expired'), findsOneWidget);
      expect(find.text('Try again'), findsNothing);
    });

    testWidgets('raw exceptions never reach the user', (tester) async {
      expect(
        errorMessage(StateError('SQLSTATE[HY000]: secret connection string')),
        'Something went wrong. Please try again.',
      );
    });

    testWidgets('a partial failure shows a compact inline retry, not a blank screen', (
      tester,
    ) async {
      var retried = 0;
      await tester.pumpWidget(
        MaterialApp(
          home: Scaffold(
            body: InlineError(
              error: const ApiException.network(),
              what: 'featured doctors',
              onRetry: () => retried++,
            ),
          ),
        ),
      );
      expect(find.textContaining('featured doctors'), findsOneWidget);
      await tester.tap(find.text('Retry'));
      expect(retried, 1);
    });

    testWidgets('AsyncView keeps data visible during a background refresh', (
      tester,
    ) async {
      Widget view(AsyncValue<String> value) => MaterialApp(
        home: Scaffold(
          body: AsyncView<String>(
            value: value,
            onRetry: () {},
            builder: Text.new,
          ),
        ),
      );

      await tester.pumpWidget(view(const AsyncLoading<String>()));
      expect(find.byType(ListSkeleton), findsOneWidget); // initial load

      await tester.pumpWidget(view(const AsyncData('doctor list')));
      expect(find.text('doctor list'), findsOneWidget);
      expect(find.byType(LinearProgressIndicator), findsNothing);

      // Refresh with data already on screen: data stays, a thin bar shows the work.
      await tester.pumpWidget(
        view(
          const AsyncLoading<String>().copyWithPrevious(
            const AsyncData<String>('doctor list'),
            isRefresh: true,
          ),
        ),
      );
      expect(find.text('doctor list'), findsOneWidget);
      expect(find.byType(LinearProgressIndicator), findsOneWidget);
      expect(find.byType(ListSkeleton), findsNothing);
    });
  });
}
