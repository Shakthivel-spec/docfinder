import 'package:doctor_app/router.dart';
import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/harness.dart';

void main() {
  /// Boots the app signed out and opens the credentials form for [role] from the "Choose Your Login" picker.
  Future<TestApp> loginScreen(WidgetTester tester, {UserRole role = UserRole.patient}) async {
    final app = TestApp();
    await app.pump(tester);
    expect(find.text('Choose Your Login'), findsOneWidget);
    await openRoleLogin(tester, role);
    return app;
  }

  Future<void> fill(WidgetTester tester, {String email = '', String pw = ''}) async {
    await tester.enterText(find.byType(TextFormField).at(0), email);
    await tester.enterText(find.byType(TextFormField).at(1), pw);
  }

  Future<void> submit(WidgetTester tester) async {
    final button = find.widgetWithText(FilledButton, 'Sign in');
    await tester.ensureVisible(button);
    await tester.tap(button);
    await tester.pump();
  }

  group('role picker ("Choose Your Login")', () {
    testWidgets('offers Patient and Doctor login only, never Admin', (tester) async {
      final app = TestApp();
      await app.pump(tester);

      expect(find.text('Choose Your Login'), findsOneWidget);
      expect(find.text('Select your role to continue'), findsOneWidget);
      // Administrators sign in on the web console: no card, icon, description or route for it in the app.
      expect(find.text('Admin Login'), findsNothing);
      expect(find.text('Manage platform and operations'), findsNothing);
      expect(find.byKey(const Key('role-admin')), findsNothing);
      expect(find.byIcon(Icons.admin_panel_settings_outlined), findsNothing);
      expect(find.byKey(const Key('role-patient')), findsOneWidget);
      expect(find.byKey(const Key('role-doctor')), findsOneWidget);
      expect(find.text('Patient Login'), findsOneWidget);
      expect(find.text('Book appointments, consult & more'), findsOneWidget);
      expect(find.text('Doctor Login'), findsOneWidget);
      expect(find.text('Manage appointments & patients'), findsOneWidget);
    });

    for (final role in [UserRole.patient, UserRole.doctor]) {
      testWidgets('${role.name} card opens that role\'s form and back returns to the picker', (tester) async {
        await loginScreen(tester, role: role);

        final title = '${role.name[0].toUpperCase()}${role.name.substring(1)} Login';
        expect(find.text(title), findsOneWidget);
        expect(find.text('Choose Your Login'), findsNothing);
        expect(find.byType(TextFormField), findsNWidgets(2));
        // Only patients can self-register; doctor accounts are created by an administrator.
        expect(find.text('New patient? Create an account'), role == UserRole.patient ? findsOneWidget : findsNothing);

        await tester.tap(find.byType(BackButton));
        await tester.pumpAndSettle();
        expect(find.text('Choose Your Login'), findsOneWidget);
      });
    }

    testWidgets('a patient can open Create account from the patient form', (tester) async {
      await loginScreen(tester);

      final link = find.text('New patient? Create an account');
      await tester.ensureVisible(link);
      await tester.tap(link);
      await tester.pumpAndSettle();

      expect(find.text('Create your account'), findsOneWidget);
    });
  });

  group('login form', () {
    testWidgets('validates before anything is sent', (tester) async {
      final app = await loginScreen(tester);

      await submit(tester);
      expect(find.text('Email is required'), findsOneWidget);
      expect(find.text('Password is required'), findsOneWidget);

      await fill(tester, email: 'not-an-email', pw: 'x');
      await submit(tester);
      expect(find.text('Enter a valid email address'), findsOneWidget);

      expect(app.auth.loginCalls, 0);
    });

    for (final role in [UserRole.patient, UserRole.doctor]) {
      testWidgets('the ${role.name} form sends role=${role.name} with the sign-in', (tester) async {
        final app = await loginScreen(tester, role: role);
        app.auth.onLogin = (_, __) async => authResult(role: role.name);

        await fill(tester, email: 'user@example.com', pw: 'Secret-123');
        await submit(tester);
        await tester.pumpAndSettle();

        expect(app.auth.lastRole, role);
        expect(app.auth.loginCalls, 1);
      });
    }

    testWidgets('a patient who signs in lands on the patient home', (tester) async {
      final app = await loginScreen(tester);
      app.auth.onLogin = (_, __) async => authResult();

      await fill(tester, email: 'priya@example.com', pw: 'Secret-123');
      await submit(tester);
      await tester.pumpAndSettle();

      expect(find.text('Hello, Priya'), findsOneWidget);
      expect(await app.tokens.read(), 'fresh-token'); // stored via the token store, never plain prefs
    });

    testWidgets('a doctor who signs in lands on the doctor app', (tester) async {
      final app = await loginScreen(tester, role: UserRole.doctor);
      app.auth.onLogin = (_, __) async => authResult(role: 'doctor');

      await fill(tester, email: 'asha@example.com', pw: 'Secret-123');
      await submit(tester);
      await tester.pumpAndSettle();

      expect(find.text('Hello, Priya'), findsNothing);
      expect(find.text('Schedule'), findsWidgets);
    });

    testWidgets('there is no admin sign-in route: a stale /sign-in/admin link goes back to the picker', (tester) async {
      final app = TestApp();
      await app.pump(tester);

      app.container.read(routerProvider).go('/sign-in/admin');
      await tester.pumpAndSettle();

      expect(find.text('Choose Your Login'), findsOneWidget);
      expect(find.byType(TextFormField), findsNothing);
      expect(app.auth.loginCalls, 0);
    });

    testWidgets('the app routes by the role the server returns, not the door that was picked', (tester) async {
      // Defence in depth: the server refuses mismatches, but even if it did not, a patient account
      // entering through the Doctor door must never get the doctor area.
      final app = await loginScreen(tester, role: UserRole.doctor);
      app.auth.onLogin = (_, __) async => authResult(role: 'patient');

      await fill(tester, email: 'priya@example.com', pw: 'Secret-123');
      await submit(tester);
      await tester.pumpAndSettle();

      expect(find.text('Hello, Priya'), findsOneWidget);
      expect(find.text('Schedule'), findsNothing);
    });

    testWidgets('an account with two-step verification is asked for its code after the password', (tester) async {
      final app = await loginScreen(tester, role: UserRole.doctor);
      expect(find.byKey(const Key('otp-field')), findsNothing);
      app.auth.onLogin = (_, __) async {
        if (app.auth.lastOtp == null) {
          throw const ApiException(
              statusCode: 422, message: 'Enter the 6-digit code from your authenticator app.', code: 'mfa_required');
        }
        if (app.auth.lastOtp != '123456') {
          throw const ApiException(
              statusCode: 422,
              message: 'That code is not right. Please try again.',
              fieldErrors: {'otp': ['That code is not right. Please try again.']});
        }
        return authResult(role: 'doctor');
      };

      await fill(tester, email: 'asha@example.com', pw: 'Secret-123');
      await submit(tester);
      await tester.pumpAndSettle();
      // The password step succeeded: the code field appears and nothing alarming is shown.
      expect(find.byKey(const Key('otp-field')), findsOneWidget);
      expect(find.text('That code is not right. Please try again.'), findsNothing);
      expect(find.text('Schedule'), findsNothing);

      await tester.enterText(find.byKey(const Key('otp-field')), '000000');
      await submit(tester);
      await tester.pumpAndSettle();
      expect(find.text('That code is not right. Please try again.'), findsOneWidget);

      await tester.enterText(find.byKey(const Key('otp-field')), '123456');
      await submit(tester);
      await tester.pumpAndSettle();
      expect(app.auth.lastOtp, '123456');
      expect(find.text('Schedule'), findsWidgets);
    });

    testWidgets('wrong credentials show the server message and keep the form', (tester) async {
      final app = await loginScreen(tester);
      app.auth.onLogin = (_, __) async => throw const ApiException(
        statusCode: 422,
        message: 'These credentials do not match our records.',
        fieldErrors: {
          'email': ['These credentials do not match our records.'],
        },
      );

      await fill(tester, email: 'priya@example.com', pw: 'wrong-pass1');
      await submit(tester);
      await tester.pumpAndSettle();

      expect(find.text('These credentials do not match our records.'), findsOneWidget);
      expect(find.text('Patient Login'), findsOneWidget);
      expect(await app.tokens.read(), isNull);
    });

    testWidgets('an offline sign-in explains itself instead of failing silently', (tester) async {
      final app = await loginScreen(tester);
      app.auth.onLogin = (_, __) async => throw const ApiException.network();

      await fill(tester, email: 'priya@example.com', pw: 'Secret-123');
      await submit(tester);
      await tester.pumpAndSettle();

      expect(find.textContaining("We can't connect right now"), findsOneWidget);
    });

    testWidgets('double tapping Sign in sends exactly one request', (tester) async {
      final app = await loginScreen(tester);
      final gate = pending<AuthResult>();
      app.auth.onLogin = (_, __) => gate.future;

      await fill(tester, email: 'priya@example.com', pw: 'Secret-123');
      await submit(tester);
      // The button is now busy; further taps must be ignored.
      final busy = find.byType(FilledButton).first;
      await tester.tap(busy, warnIfMissed: false);
      await tester.tap(busy, warnIfMissed: false);
      await tester.pump();

      expect(app.auth.loginCalls, 1);
      expect(find.byType(CircularProgressIndicator), findsOneWidget);

      gate.complete(authResult());
      await tester.pumpAndSettle();
      expect(app.auth.loginCalls, 1);
      expect(find.text('Hello, Priya'), findsOneWidget);
    });
  });
}
