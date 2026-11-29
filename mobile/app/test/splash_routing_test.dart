import 'package:doctor_core/doctor_core.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/harness.dart';

void main() {
  group('start-up routing (splash decides nothing by itself; the router does)', () {
    testWidgets('first launch, signed out: onboarding, and no network call', (
      tester,
    ) async {
      final app = TestApp(onboardingDone: false);
      await app.pump(tester);

      expect(find.text('Care that comes to you'), findsOneWidget);
      expect(app.auth.meCalls, 0);
    });

    testWidgets('returning visitor who finished onboarding lands on Login', (
      tester,
    ) async {
      final app = TestApp(onboardingDone: true);
      await app.pump(tester);

      expect(find.text('Choose Your Login'), findsOneWidget);
      expect(find.text('Care that comes to you'), findsNothing);
    });

    testWidgets('stored patient session goes straight to the patient app', (
      tester,
    ) async {
      final app = TestApp(token: 'stored');
      await app.pump(tester);

      expect(find.text('Hello, Priya'), findsOneWidget);
      expect(find.text('Choose Your Login'), findsNothing);
      expect(app.auth.meCalls, 1);
    });

    testWidgets('stored doctor session goes to the doctor dashboard', (
      tester,
    ) async {
      final app = TestApp(token: 'stored');
      app.auth.onMe = () async => appUser(role: 'doctor');
      await app.pump(tester);

      expect(find.text('Schedule'), findsWidgets); // doctor bottom navigation
      expect(find.text('Hello, Priya'), findsNothing); // never the patient home
    });

    testWidgets('an admin lands on the admin dashboard, not the patient or doctor app', (
      tester,
    ) async {
      final app = TestApp(token: 'stored');
      app.auth.onMe = () async => appUser(role: 'admin');
      await app.pump(tester);

      expect(find.text('Hello, Priya'), findsNothing);
      expect(find.text('Active doctors'), findsOneWidget);
      expect(find.text('Appointments'), findsWidgets); // admin bottom navigation
    });

    testWidgets(
      'a rejected token is cleared and the user is told the session expired',
      (tester) async {
        final app = TestApp(token: 'revoked');
        app.auth.onMe = () async => throw const ApiException(
          statusCode: 401,
          message: 'Unauthenticated.',
        );
        await app.pump(tester);

        expect(find.text('Choose Your Login'), findsOneWidget);
        expect(find.textContaining('session has expired'), findsOneWidget);
        expect(await app.tokens.read(), isNull);
      },
    );

    testWidgets('offline at start-up: retry is offered, the token is kept, '
        'and retrying continues into the app', (tester) async {
      final app = TestApp(token: 'stored');
      app.auth.onMe = () async => throw const ApiException.network();
      await app.pump(tester);

      expect(find.text('You appear to be offline'), findsOneWidget);
      expect(find.text('Hello, Priya'), findsNothing);
      expect(await app.tokens.read(), 'stored');

      app.auth.onMe = () async => appUser();
      await tester.tap(find.text('Try again'));
      await tester.pumpAndSettle();

      expect(find.text('Hello, Priya'), findsOneWidget);
    });

    testWidgets('the wrong dashboard is never shown while the session loads', (
      tester,
    ) async {
      final app = TestApp(token: 'stored');
      final gate = pending<AppUser>();
      app.auth.onMe = () => gate.future;
      await app.pump(tester, settle: false); // /me is still in flight

      expect(find.text('Doctor Around'), findsOneWidget);
      expect(find.text('Hello, Priya'), findsNothing);
      expect(find.text('Choose Your Login'), findsNothing);

      gate.complete(appUser());
      await tester.pumpAndSettle();
      expect(find.text('Hello, Priya'), findsOneWidget);
    });
  });
}
