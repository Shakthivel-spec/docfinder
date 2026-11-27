import 'package:doctor_app/core/social_sign_in.dart';
import 'package:doctor_app/push/push_service.dart';
import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/harness.dart';

void main() {
  group('Google / Microsoft buttons on the app sign-in', () {
    for (final role in [UserRole.patient, UserRole.doctor]) {
      testWidgets('${role.name} login offers Google and Microsoft', (tester) async {
        final app = TestApp();
        await app.pump(tester);
        await openRoleLogin(tester, role);

        await tester.scrollUntilVisible(find.byKey(const Key('social-google')), 200, scrollable: find.byType(Scrollable).first);
        expect(find.byKey(const Key('social-google')), findsOneWidget);
        expect(find.byKey(const Key('social-microsoft')), findsOneWidget);
        expect(find.text('or continue with'), findsOneWidget);
      });
    }
  });

  group('social sign-in plumbing (no provider secret in the app)', () {
    test('the browser URL carries the role, a PKCE challenge and our state, never a secret', () {
      final verifier = 'a' * 43;
      final challenge = SocialSignIn.challengeFor(verifier);
      expect(challenge.length, 43);
      expect(challenge, isNot(contains('=')));

      final url = SocialSignIn.startUrl(provider: 'google', role: UserRole.doctor, challenge: challenge, state: 'st');
      expect(url.path, '/auth/google/redirect');
      expect(url.queryParameters, {'portal': 'doctor', 'client': 'app', 'challenge': challenge, 'app_state': 'st'});
      expect(url.toString().toLowerCase(), isNot(contains('secret')));
    });

    test('the deep link is accepted only with the matching state, and errors come back as messages', () {
      final ok = SocialSignIn.parseCallback(Uri.parse('doctorapp://auth/callback?code=abc&state=st'), state: 'st', verifier: 'v');
      expect(ok.ok, isTrue);
      expect(ok.code, 'abc');
      expect(ok.verifier, 'v');

      final wrongState = SocialSignIn.parseCallback(Uri.parse('doctorapp://auth/callback?code=abc&state=other'), state: 'st', verifier: 'v');
      expect(wrongState.ok, isFalse);
      expect(wrongState.error, isNotNull);

      final denied = SocialSignIn.parseCallback(
          Uri.parse('doctorapp://auth/callback?error=That%20email%20belongs%20to%20a%20patient%20account&state=st'),
          state: 'st',
          verifier: 'v');
      expect(denied.ok, isFalse);
      expect(denied.error, 'That email belongs to a patient account');
    });
  });

  group('push routes for support and appointment changes', () {
    test('a support conversation opens for its own role only', () {
      expect(safePushRoute('/patient/support/5', UserRole.patient), '/patient/support/5');
      expect(safePushRoute('/doctor/support/5', UserRole.doctor), '/doctor/support/5');
      expect(safePushRoute('/doctor/support/5', UserRole.patient), isNull);
      expect(safePushRoute('/admin/support/5', UserRole.doctor), isNull);
      expect(safePushRoute('/patient/support/abc', UserRole.patient), isNull);
    });
  });
}
