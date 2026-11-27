import 'package:doctor_core/doctor_core.dart';
import 'package:test/test.dart';

void main() {
  group('Validators', () {
    test('email', () {
      expect(Validators.email(''), isNotNull);
      expect(Validators.email('nope'), isNotNull);
      expect(Validators.email('a@b'), isNotNull);
      expect(Validators.email(' priya@example.com '), isNull);
    });

    test('new password mirrors the server rule (8+ chars, letters and numbers)',
        () {
      expect(Validators.newPassword(''), isNotNull);
      expect(Validators.newPassword('short1'), contains('8 characters'));
      expect(Validators.newPassword('onlyletters'),
          contains('letters and numbers'));
      expect(
          Validators.newPassword('12345678'), contains('letters and numbers'));
      expect(Validators.newPassword('Secret123'), isNull);
    });

    test('confirmation', () {
      expect(Validators.confirmation('', 'abc'), isNotNull);
      expect(Validators.confirmation('abd', 'abc'), contains('match'));
      expect(Validators.confirmation('abc', 'abc'), isNull);
    });

    test('optional phone', () {
      expect(Validators.phoneOptional(''), isNull);
      expect(Validators.phoneOptional('+91 98765 43210'), isNull);
      expect(Validators.phoneOptional('call me'), isNotNull);
    });

    test('HH:mm times', () {
      expect(Validators.isHm('09:30'), isTrue);
      expect(Validators.isHm('24:00'), isFalse);
      expect(Validators.isHm('9:30'), isFalse);
      expect(Validators.isHm('09:60'), isFalse);
    });
  });

  group('Fmt', () {
    final d = DateTime(2026, 11, 5, 14, 5);

    test('dates and times', () {
      expect(Fmt.date(d), 'Thu, 5 Nov 2026');
      expect(Fmt.time(d), '2:05 PM');
      expect(Fmt.time(DateTime(2026, 1, 1, 0, 0)), '12:00 AM');
      expect(Fmt.time(DateTime(2026, 1, 1, 12, 30)), '12:30 PM');
      expect(Fmt.dateTime(d), 'Thu, 5 Nov 2026 · 2:05 PM');
      expect(Fmt.isoDate(DateTime(2026, 3, 9)), '2026-03-09');
    });

    test('money groups thousands and shows Free', () {
      expect(Fmt.money(0, 'INR'), 'Free');
      expect(Fmt.money(600, 'INR'), 'INR 600');
      expect(Fmt.money(12500, 'INR'), 'INR 12,500');
      expect(Fmt.money(1234567, 'USD'), 'USD 1,234,567');
    });

    test('12-hour conversion of HH:mm', () {
      expect(Fmt.hmTo12h('09:00'), '9:00 AM');
      expect(Fmt.hmTo12h('13:30'), '1:30 PM');
      expect(Fmt.hmTo12h('00:15'), '12:15 AM');
      expect(Fmt.hmTo12h('12:00'), '12:00 PM');
    });

    test('call duration', () {
      expect(Fmt.duration(const Duration(minutes: 5, seconds: 7)), '05:07');
      expect(Fmt.duration(const Duration(hours: 1, minutes: 2, seconds: 3)),
          '1:02:03');
    });

    test('countdown hint', () {
      final now = DateTime(2026, 11, 5, 10);
      expect(
          Fmt.until(now.subtract(const Duration(minutes: 1)), now: now), 'now');
      expect(
          Fmt.until(now.add(const Duration(minutes: 30)), now: now), '30 min');
      expect(
          Fmt.until(now.add(const Duration(hours: 5, minutes: 10)), now: now),
          '5 h 10 min');
      expect(Fmt.until(now.add(const Duration(days: 4)), now: now), '4 days');
    });

    test('backend weekday numbering starts on Sunday', () {
      expect(Fmt.backendWeekdays.first, 'Sunday');
      expect(Fmt.backendWeekdays[1], 'Monday');
      expect(Fmt.backendWeekdays.length, 7);
    });
  });
}
