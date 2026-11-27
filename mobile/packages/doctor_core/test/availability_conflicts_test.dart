import 'package:doctor_core/doctor_core.dart';
import 'package:test/test.dart';

import 'support/fake_adapter.dart';

const _week = {
  'can_manage': true,
  'timezone': 'Asia/Kolkata',
  'duration_minutes': 30,
  'hours': [
    {'weekday': 6, 'start_time': '07:00', 'end_time': '08:00'},
    {'weekday': 6, 'start_time': '20:34', 'end_time': '21:00'},
  ],
  'breaks': [],
  'time_off': [],
};

void main() {
  group('multiple windows and the consultation length come from the server', () {
    test('a day with two windows parses as two independent windows', () {
      final a = WeeklyAvailability.fromJson(_week);
      expect(a.hours.where((w) => w.weekday == 6).length, 2);
      expect(a.durationMinutes, 30);
    });

    test('the one shared default length is only a fallback for an older server', () {
      expect(defaultSessionMinutes, 30);
    });
  });

  group('saving a schedule that would strand bookings', () {
    final conflictBody = {
      'message': '1 upcoming appointment falls outside the new schedule. They will not be cancelled.',
      'error': {
        'code': 'schedule_conflicts',
        'details': {
          'conflicts': [
            {
              'id': 12,
              'reference': 'DA-ABCD1234',
              'patient': 'Priya Sharma',
              'starts_at': '2026-11-14T16:30:00+00:00',
              'ends_at': '2026-11-14T17:00:00+00:00',
              'starts_at_local': '2026-11-14 22:00',
              'ends_at_local': '2026-11-14 22:30',
            }
          ]
        }
      }
    };

    test('the 409 is surfaced as a schedule conflict with the bookings listed in IST', () async {
      final adapter = FakeAdapter((r) => (status: 409, body: conflictBody));
      final repo = DoctorPortalRepository(clientWith((r) => (status: 409, body: conflictBody), adapterOut: adapter, token: 't'));

      try {
        await repo.saveAvailability(hours: const [TimeWindow(weekday: 1, startTime: '09:00', endTime: '10:00')], breaks: const []);
        fail('expected a conflict');
      } on ApiException catch (e) {
        expect(e.isScheduleConflict, isTrue);
        final conflicts = ScheduleConflict.listFrom(e.details);
        expect(conflicts, hasLength(1));
        expect(conflicts.first.reference, 'DA-ABCD1234');
        expect(Fmt.timeRange(conflicts.first.startsAtLocal, conflicts.first.endsAtLocal), '10:00 PM – 10:30 PM IST');
        expect(Fmt.date(conflicts.first.startsAtLocal), 'Sat, 14 Nov 2026');
      }
      expect(adapter.requests.single.body.toString().contains('acknowledge_conflicts'), isFalse,
          reason: 'the first attempt never acknowledges anything');
    });

    test('after the doctor confirms, the retry carries acknowledge_conflicts and returns warnings and the kept bookings', () async {
      ({int status, Object? body}) ok(RecordedRequest r) => (
            status: 200,
            body: {
              'data': _week,
              'meta': {
                'affected_appointments': 1,
                'warnings': ['Saturday 20:34–21:00 is shorter than the 30-minute consultation, so it offers no slots.'],
              },
            }
          );
      final adapter = FakeAdapter(ok);
      final repo = DoctorPortalRepository(clientWith(ok, adapterOut: adapter, token: 't'));

      final saved = await repo.saveAvailability(
          hours: const [TimeWindow(weekday: 6, startTime: '07:00', endTime: '08:00')], breaks: const [], acknowledgeConflicts: true);

      expect((adapter.requests.single.body as Map)['acknowledge_conflicts'], isTrue);
      expect(saved.affectedAppointments, 1);
      expect(saved.warnings.single, contains('shorter than the 30-minute consultation'));
    });
  });
}
