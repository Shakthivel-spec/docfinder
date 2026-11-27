import 'package:doctor_core/doctor_core.dart';
import 'package:test/test.dart';

void main() {
  group('ResetLink.parse', () {
    test('reads token and email from the emailed link', () {
      final link = ResetLink.parse(
          ' https://app.example.com/reset-password/abc123?email=priya%40example.com ');
      expect(link?.token, 'abc123');
      expect(link?.email, 'priya@example.com');
    });

    test('works behind a path prefix', () {
      final link = ResetLink.parse(
          'https://example.com/doctorapp/reset-password/tok?email=a@b.co');
      expect(link?.token, 'tok');
    });

    test('rejects anything that is not a reset link', () {
      for (final bad in [
        '',
        'hello',
        'https://example.com/reset-password/tok', // no email
        'https://example.com/reset-password?email=a@b.co', // no token
        'https://example.com/login?email=a@b.co',
        'https://example.com/reset-password/tok?email=not-an-email',
      ]) {
        expect(ResetLink.parse(bad), isNull, reason: bad);
      }
    });
  });
}
