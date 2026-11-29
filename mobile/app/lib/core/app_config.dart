import 'package:flutter/foundation.dart';

/// Build-time configuration, supplied with --dart-define. No secrets belong here: the app never holds
/// provider keys; the backend issues short-lived tokens.
abstract final class AppConfig {
  static const _definedBaseUrl = String.fromEnvironment('API_BASE_URL');

  /// Backend root, with or without `/api/v1`.
  ///
  /// * Debug/profile builds default to `http://127.0.0.1:8000` (what `php artisan serve` listens on).
  ///   Inside an emulator or phone, 127.0.0.1 is the DEVICE itself, so forward the port first:
  ///   `adb reverse tcp:8000 tcp:8000` (works for the emulator and for a USB-connected phone).
  ///   Without adb reverse, use `--dart-define=API_BASE_URL=http://10.0.2.2:8000` on the emulator, or your
  ///   computer's LAN IP on a phone on the same Wi-Fi.
  /// * Release builds have NO default and must be built with an https URL:
  ///   `flutter build apk --release --dart-define=API_BASE_URL=https://api.example.com`
  static String get apiBaseUrl => resolveBaseUrl(
    _definedBaseUrl,
    release: kReleaseMode,
  );

  /// Why the app cannot talk to a server (shown on the splash screen), or null when the config is usable.
  static String? get configurationProblem =>
      validateBaseUrl(apiBaseUrl, release: kReleaseMode);

  /// Register for push notifications. ON by default: a build made without the flag used to silently never register a
  /// device, so no push could ever arrive. Registration needs Firebase configuration (google-services.json on Android,
  /// GoogleService-Info.plist on iOS, see README); without it the attempt is skipped quietly and the app works as before.
  /// Build with --dart-define=PUSH_ENABLED=false to switch it off.
  static const pushEnabled = bool.fromEnvironment('PUSH_ENABLED', defaultValue: true);

  static const appName = 'Doctor Around';

  @visibleForTesting
  static String resolveBaseUrl(String defined, {required bool release}) {
    if (defined.trim().isNotEmpty) return defined.trim();
    return release ? '' : 'http://127.0.0.1:8000';
  }

  @visibleForTesting
  static String? validateBaseUrl(String url, {required bool release}) {
    if (url.isEmpty) {
      return 'This build has no server address. Rebuild it with --dart-define=API_BASE_URL=https://your-server.';
    }
    final uri = Uri.tryParse(url);
    if (uri == null || !uri.hasScheme || uri.host.isEmpty) {
      return 'The configured server address is not a valid URL.';
    }
    if (release && uri.scheme != 'https') {
      return 'Release builds must use an https:// server address.';
    }
    return null;
  }
}
