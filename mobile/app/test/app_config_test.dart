import 'package:doctor_app/core/app_config.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  group('AppConfig', () {
    test('debug builds default to http://127.0.0.1:8000 (reached through adb reverse)', () {
      expect(
        AppConfig.resolveBaseUrl('', release: false),
        'http://127.0.0.1:8000',
      );
    });

    test('release builds have no default API URL', () {
      expect(AppConfig.resolveBaseUrl('', release: true), '');
      expect(
        AppConfig.validateBaseUrl('', release: true),
        contains('API_BASE_URL'),
      );
    });

    test('an explicit API_BASE_URL always wins', () {
      expect(
        AppConfig.resolveBaseUrl(' https://api.example.com ', release: true),
        'https://api.example.com',
      );
    });

    test('release builds require https, debug builds allow http', () {
      expect(
        AppConfig.validateBaseUrl('http://192.168.1.20:8000', release: true),
        contains('https'),
      );
      expect(
        AppConfig.validateBaseUrl('http://192.168.1.20:8000', release: false),
        isNull,
      );
      expect(
        AppConfig.validateBaseUrl('https://api.example.com', release: true),
        isNull,
      );
    });

    test('garbage is rejected', () {
      expect(AppConfig.validateBaseUrl('not a url', release: false), isNotNull);
    });
  });
}
