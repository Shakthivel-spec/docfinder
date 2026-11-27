import 'package:doctor_core/doctor_core.dart';
import 'package:doctor_app/core/providers.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/harness.dart';

void main() {
  group('onboarding', () {
    testWidgets('swipe through three slides, then Get started persists the flag '
        'and goes to Login', (tester) async {
      final app = TestApp(onboardingDone: false);
      await app.pump(tester);

      expect(find.text('Care that comes to you'), findsOneWidget);
      expect(find.text('Skip'), findsOneWidget);

      await tester.tap(find.text('Next'));
      await tester.pumpAndSettle();
      expect(find.text('Run your day with ease'), findsOneWidget);

      await tester.drag(find.byType(PageView), const Offset(-600, 0));
      await tester.pumpAndSettle();
      expect(find.text('Everything for your health'), findsOneWidget);
      expect(find.text('Get started'), findsOneWidget);

      expect(app.prefs.onboardingDone, isFalse);
      await tester.tap(find.text('Get started'));
      await tester.pumpAndSettle();

      expect(app.prefs.onboardingDone, isTrue);
      expect(find.text('Choose Your Login'), findsOneWidget);
    });

    testWidgets('Skip also completes onboarding', (tester) async {
      final app = TestApp(onboardingDone: false);
      await app.pump(tester);

      await tester.tap(find.text('Skip'));
      await tester.pumpAndSettle();

      expect(app.prefs.onboardingDone, isTrue);
      expect(find.text('Choose Your Login'), findsOneWidget);
    });

    testWidgets('signing out returns to Login and never restarts onboarding', (
      tester,
    ) async {
      final app = TestApp(onboardingDone: true, token: 'stored');
      await app.pump(tester);
      expect(find.text('Hello, Priya'), findsOneWidget);

      await app.container.read(sessionProvider).signOut();
      await tester.pumpAndSettle();

      expect(find.text('Choose Your Login'), findsOneWidget);
      expect(find.text('Care that comes to you'), findsNothing);
      expect(app.prefs.onboardingDone, isTrue);
      expect(app.auth.logoutCalls, 1);
    });

    testWidgets('only the patient login offers registration; doctors are told an admin creates the account', (tester) async {
      final app = TestApp(onboardingDone: true);
      await app.pump(tester);

      // Patients can register.
      await openRoleLogin(tester, UserRole.patient);
      expect(find.text('New patient? Create an account'), findsOneWidget);
      await tester.tap(find.byType(BackButton));
      await tester.pumpAndSettle();

      // Doctors are told their account comes from an administrator.
      await openRoleLogin(tester, UserRole.doctor);
      expect(find.text('New patient? Create an account'), findsNothing);
      expect(find.textContaining('created by the clinic admin'), findsOneWidget);
      expect(find.textContaining('Register as a doctor'), findsNothing);
    });
  });
}
