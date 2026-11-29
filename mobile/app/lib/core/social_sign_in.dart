import 'dart:convert';
import 'dart:math';

import 'package:crypto/crypto.dart';
import 'package:doctor_core/doctor_core.dart';
import 'package:flutter_web_auth_2/flutter_web_auth_2.dart';

import 'app_config.dart';

/// What came back from the browser part of a Google / Microsoft sign-in.
class SocialAuthResult {
  const SocialAuthResult.success({required this.code, required this.verifier})
      : error = null,
        cancelled = false;
  const SocialAuthResult.failure(this.error)
      : code = null,
        verifier = null,
        cancelled = false;
  const SocialAuthResult.cancelled()
      : code = null,
        verifier = null,
        error = null,
        cancelled = true;

  /// The one-time code to swap for an API token ([Session.signInWithSocial]), with the PKCE [verifier] that proves this app started it.
  final String? code;
  final String? verifier;
  final String? error;
  final bool cancelled;

  bool get ok => code != null;
}

/// Google / Microsoft sign-in for patients and doctors, through the system browser tab (Chrome Custom Tabs / ASWebAuthenticationSession).
///
///  1. The app opens `{server}/auth/{provider}/redirect?portal=...&client=app&challenge=...` in the browser.
///  2. The person signs in with the provider; OUR SERVER (which holds the client secret) verifies the identity and decides
///     which Doctor Around account it is (a patient email on the doctor door is refused, doctors are never created...).
///  3. The server redirects to `doctorapp://auth/callback?code=...&state=...` and the app receives it.
///  4. The app swaps the one-time code (+ PKCE verifier) for its API token. No provider secret is ever in the app.
class SocialSignIn {
  static const scheme = 'doctorapp';

  /// The server's web origin: the API base without `/api/v1`.
  static String get origin => AppConfig.apiBaseUrl.replaceFirst(RegExp(r'/api(/v1)?/?$'), '').replaceFirst(RegExp(r'/+$'), '');

  static String _random(int bytes) {
    final r = Random.secure();
    return base64UrlEncode(List<int>.generate(bytes, (_) => r.nextInt(256))).replaceAll('=', '');
  }

  static String challengeFor(String verifier) => base64UrlEncode(sha256.convert(utf8.encode(verifier)).bytes).replaceAll('=', '');

  /// The browser URL for [provider] ('google' | 'microsoft') and [role]; exposed for tests.
  static Uri startUrl({required String provider, required UserRole role, required String challenge, required String state}) =>
      Uri.parse('$origin/auth/$provider/redirect').replace(queryParameters: {
        'portal': role.name,
        'client': 'app',
        'challenge': challenge,
        'app_state': state,
      });

  /// Interprets the deep link the server redirected to. Exposed for tests.
  static SocialAuthResult parseCallback(Uri uri, {required String state, required String verifier}) {
    final error = uri.queryParameters['error'];
    if (error != null && error.isNotEmpty) return SocialAuthResult.failure(error);
    final code = uri.queryParameters['code'];
    if (code == null || code.isEmpty || uri.queryParameters['state'] != state) {
      return const SocialAuthResult.failure('That sign-in could not be completed. Please try again.');
    }
    return SocialAuthResult.success(code: code, verifier: verifier);
  }

  /// Runs the browser part. Never throws for cancel or an error from the provider: those come back as a result.
  static Future<SocialAuthResult> run({required String provider, required UserRole role}) async {
    final verifier = _random(32);
    final state = _random(16);
    final url = startUrl(provider: provider, role: role, challenge: challengeFor(verifier), state: state);
    try {
      final result = await FlutterWebAuth2.authenticate(url: url.toString(), callbackUrlScheme: scheme);
      return parseCallback(Uri.parse(result), state: state, verifier: verifier);
    } catch (e) {
      final text = e.toString().toLowerCase();
      if (text.contains('cancel')) return const SocialAuthResult.cancelled();
      return const SocialAuthResult.failure('Could not open the sign-in page. Check your connection and try again.');
    }
  }
}
