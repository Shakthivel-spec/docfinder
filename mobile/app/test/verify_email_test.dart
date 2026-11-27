import 'package:doctor_app/core/providers.dart';
import 'package:doctor_app/core/theme.dart';
import 'package:doctor_app/features/auth/verify_email_sheet.dart';
import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/harness.dart';

class _Auth extends FakeAuthRepository {
  String goodCode = '123456';
  int verifies = 0;
  int resends = 0;
  bool verified = false;

  @override
  Future<AppUser> verifyEmail(String code) async {
    verifies++;
    if (code != goodCode) {
      throw const ApiException(statusCode: 422, message: 'The given data was invalid.', fieldErrors: {
        'code': ['That code is not right or has expired. Check the email or ask for a new code.']
      });
    }
    verified = true;
    return appUser();
  }

  @override
  Future<String> resendVerification() async {
    resends++;
    return 'We sent a new code to priya@example.com.';
  }

  @override
  Future<AppUser> me() async => AppUser.fromJson({...userJson(), 'email_verified': verified});
}

void main() {
  Future<_Auth> pump(WidgetTester tester, {required Widget child, bool verified = false}) async {
    tester.view.physicalSize = const Size(800, 1800);
    tester.view.devicePixelRatio = 2;
    addTearDown(tester.view.reset);
    final auth = _Auth()..verified = verified;
    final session = Session(auth: auth, tokens: InMemoryTokenStore('t'));
    await session.restore();
    await tester.pumpWidget(ProviderScope(
      overrides: [
        authRepositoryProvider.overrideWithValue(auth),
        sessionProvider.overrideWithValue(session),
      ],
      child: MaterialApp(theme: AppTheme.light(), home: Scaffold(body: child)),
    ));
    await tester.pump();
    await tester.pump();
    return auth;
  }

  group('banner', () {
    testWidgets('shown while the address is unverified, gone once verified', (tester) async {
      await pump(tester, child: const VerifyEmailBanner());
      expect(find.textContaining('Verify your email to book'), findsOneWidget);
    });

    testWidgets('not shown to a verified patient', (tester) async {
      await pump(tester, child: const VerifyEmailBanner(), verified: true);
      expect(find.textContaining('Verify your email'), findsNothing);
    });
  });

  group('sheet', () {
    testWidgets('a wrong code shows the server\'s plain message and stays open', (tester) async {
      final auth = await pump(tester, child: const VerifyEmailSheet());

      await tester.enterText(find.byType(TextField), '000000');
      await tester.tap(find.text('Verify'));
      await tester.pump();
      await tester.pump();

      expect(auth.verifies, 1);
      expect(find.textContaining('not right or has expired'), findsOneWidget);
      expect(find.textContaining('given data was invalid'), findsNothing);
    });

    testWidgets('an incomplete code is caught before asking the server', (tester) async {
      final auth = await pump(tester, child: const VerifyEmailSheet());

      await tester.enterText(find.byType(TextField), '123');
      await tester.tap(find.text('Verify'));
      await tester.pump();

      expect(auth.verifies, 0);
      expect(find.text('Enter the 6-digit code from the email.'), findsOneWidget);
    });

    testWidgets('the right code verifies and refreshes the signed-in user', (tester) async {
      final auth = await pump(tester, child: const VerifyEmailSheet());
      bool? popped;
      // The sheet pops with true on success; observe it through a Navigator route.
      await tester.pumpWidget(ProviderScope(
        overrides: [
          authRepositoryProvider.overrideWithValue(auth),
          sessionProvider.overrideWithValue(await _session(auth)),
        ],
        child: MaterialApp(
          theme: AppTheme.light(),
          home: Builder(
            builder: (context) => Scaffold(
              body: TextButton(
                onPressed: () async => popped = await showVerifyEmailSheet(context),
                child: const Text('open'),
              ),
            ),
          ),
        ),
      ));
      await tester.tap(find.text('open'));
      await tester.pumpAndSettle();

      await tester.enterText(find.byType(TextField), '123456');
      await tester.tap(find.text('Verify'));
      await tester.pumpAndSettle();

      expect(auth.verified, isTrue);
      expect(popped, isTrue);
    });

    testWidgets('resend asks for a new code and then waits before allowing another', (tester) async {
      final auth = await pump(tester, child: const VerifyEmailSheet());

      await tester.tap(find.text('Send a new code'));
      await tester.pump();
      await tester.pump();

      expect(auth.resends, 1);
      expect(find.text('We sent a new code to priya@example.com.'), findsOneWidget);
      expect(find.textContaining('Send a new code in'), findsOneWidget);

      await tester.pump(const Duration(seconds: 31));
      expect(find.text('Send a new code'), findsOneWidget);
    });
  });

  test('an older server without email_verified is treated as verified, not blocked', () {
    expect(AppUser.fromJson(userJson()).emailVerified, isTrue);
    expect(AppUser.fromJson({...userJson(), 'email_verified': false}).emailVerified, isFalse);
  });
}

Future<Session> _session(AuthRepository auth) async {
  final s = Session(auth: auth, tokens: InMemoryTokenStore('t'));
  await s.restore();
  return s;
}
