import 'package:doctor_app/push/push_service.dart';
import 'package:doctor_core/doctor_core.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  group('safePushRoute: a notification can only open the screens its role owns', () {
    test('a patient can open their appointment, payment, chat, notifications and reports', () {
      for (final r in ['/patient/appointment/5', '/patient/appointment/5/pay', '/patient/chat/3', '/patient/chat', '/patient/notifications', '/patient/reports']) {
        expect(safePushRoute(r, UserRole.patient), r, reason: r);
      }
    });

    test('a doctor can open their appointment and chat', () {
      expect(safePushRoute('/doctor/appointment/9', UserRole.doctor), '/doctor/appointment/9');
      expect(safePushRoute('/doctor/chat/4', UserRole.doctor), '/doctor/chat/4');
    });

    test('the Join Consultation push opens the video room, for patients and doctors', () {
      expect(safePushRoute('/room/42', UserRole.patient), '/room/42');
      expect(safePushRoute('/room/42', UserRole.doctor), '/room/42');
      expect(safePushRoute('/room/42', UserRole.admin), isNull);
      for (final bad in ['/room', '/room/abc', '/room/42/extra', '/room/42?x=1', '/rooms/42']) {
        expect(safePushRoute(bad, UserRole.patient), isNull, reason: bad);
      }
    });

    test('a route for the other role is dropped', () {
      expect(safePushRoute('/doctor/appointment/9', UserRole.patient), isNull);
      expect(safePushRoute('/patient/chat/3', UserRole.doctor), isNull);
    });

    test('admins are never navigated from a push (the console is the website)', () {
      expect(safePushRoute('/admin/payments', UserRole.admin), isNull);
      expect(safePushRoute('/patient/chat/3', UserRole.admin), isNull);
    });

    test('anything unexpected is dropped', () {
      for (final bad in [
        null, '', 'https://evil.example/x', '/patient/profile', '/patient/appointment/abc', '/patient/appointment/5/../../admin',
        '/patient/appointment/5?x=1', '//evil.example', '/patient/chat/3/extra', 'javascript:alert(1)',
      ]) {
        expect(safePushRoute(bad, UserRole.patient), isNull, reason: '$bad');
      }
    });

    test('no role (signed out) means nothing opens', () {
      expect(safePushRoute('/patient/chat/3', null), isNull);
    });
  });
}
