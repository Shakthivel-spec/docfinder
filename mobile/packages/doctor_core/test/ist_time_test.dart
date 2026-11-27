import 'package:doctor_core/doctor_core.dart';
import 'package:test/test.dart';

void main() {
  group('IST display (Asia/Kolkata, UTC+05:30), whatever the device timezone is', () {
    test('the reference appointment: 14 Nov 2026, 10:00 PM - 10:30 PM IST', () {
      final start = DateTime.parse('2026-11-14T16:30:00+00:00').toIst();
      final end = DateTime.parse('2026-11-14T17:00:00+00:00').toIst();

      expect(Fmt.date(start), 'Sat, 14 Nov 2026');
      expect(Fmt.time(start), '10:00 PM');
      expect(Fmt.timeRange(start, end), '10:00 PM – 10:30 PM IST');
      // The join window: opens 10 minutes before the start, closes at the booked end.
      expect(Fmt.time(DateTime.parse('2026-11-14T16:20:00+00:00').toIst()), '9:50 PM');
      expect(Fmt.time(DateTime.parse('2026-11-14T17:00:00+00:00').toIst()), '10:30 PM');
    });

    test('the same instant gives the same answer for UTC and offset inputs', () {
      final a = DateTime.parse('2026-11-14T16:30:00Z').toIst();
      final b = DateTime.parse('2026-11-14T22:00:00+05:30').toIst();
      final c = DateTime.parse('2026-11-14T11:30:00-05:00').toIst();
      expect(a, b);
      expect(b, c);
    });

    test('crossing midnight moves the date', () {
      final t = DateTime.parse('2026-11-14T19:00:00Z').toIst(); // 00:30 on the 15th in India
      expect(Fmt.date(t), 'Sun, 15 Nov 2026');
      expect(Fmt.time(t), '12:30 AM');
    });
  });
}
