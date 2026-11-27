import 'package:doctor_core/doctor_core.dart';
import 'package:test/test.dart';

import 'support/fake_adapter.dart';

void main() {
  group('AppUser', () {
    test('parses a patient with profile and no permissions', () {
      final user = AppUser.fromJson(userJson());
      expect(user.role, UserRole.patient);
      expect(user.isPatient, isTrue);
      expect(user.permissions, isEmpty);
      expect(user.dateOfBirth, '1990-05-01');
      expect(user.firstName, 'Priya');
      expect(user.initials, 'PS');
    });

    test('parses admin permissions', () {
      final user = AppUser.fromJson(userJson(
          role: 'admin', permissions: ['manage_doctors', 'view_reports']));
      expect(user.isAdmin, isTrue);
      expect(user.hasPermission('manage_doctors'), isTrue);
      expect(user.hasPermission('manage_settings'), isFalse);
    });

    test('an unknown role falls back to the least privileged role', () {
      expect(UserRole.parse('superuser'), UserRole.patient);
      expect(UserRole.parse(null), UserRole.patient);
    });

    test('first name skips titles', () {
      final user = AppUser.fromJson({...userJson(), 'name': 'Dr. Asha Menon'});
      expect(user.firstName, 'Asha');
    });

    test('parses an embedded doctor profile', () {
      final user = AppUser.fromJson({
        ...userJson(role: 'doctor'),
        'doctor': {
          'id': 3,
          'name': 'Asha Menon',
          'display_name': 'Dr. Asha Menon',
          'specialty': {'id': 1, 'name': 'General Medicine'},
          'qualifications': 'MBBS, MD',
          'experience_years': 12,
          'consultation_fee': 600,
          'currency': 'INR',
          'duration_minutes': 30,
          'consultation_modes': [
            {'value': 'video', 'label': 'Video consultation'}
          ],
        },
        'can_manage_availability': true,
      });
      expect(user.doctor!.displayName, 'Dr. Asha Menon');
      expect(user.doctor!.modes.single.isVideo, isTrue);
      expect(user.canManageAvailability, isTrue);
    });
  });

  group('Appointment', () {
    test('parses status, snapshot fee, actions and join window', () {
      final a = Appointment.fromJson(appointmentJson());
      expect(a.id, 42);
      expect(a.status, AppointmentStatus.confirmed);
      expect(a.isActive, isTrue);
      expect(a.isVideo, isTrue);
      expect(a.feeAmount, 600);
      expect(a.startsAt.isUtc, isTrue);
      expect(a.startsAt, DateTime.utc(2026, 11, 5, 4, 30));
      expect(a.actions.canCancel, isTrue);
      expect(a.join!.canJoin, isFalse);
      expect(a.join!.reason, contains('opens'));
      expect(a.doctor!.name, 'Dr. Asha Menon');
      expect(a.patient, isNull,
          reason: 'patients do not receive a patient block');
      expect(a.sessionNote, isNull);
    });

    test('missing optional blocks do not crash', () {
      final a = Appointment.fromJson(appointmentJson(withJoin: false));
      expect(a.join, isNull);
      expect(a.timeline, isEmpty);
    });

    test('terminal statuses are not active', () {
      for (final s in [
        'completed',
        'no_show',
        'cancelled',
        'expired',
        'rescheduled'
      ]) {
        expect(AppointmentStatus.parse(s).isActive, isFalse, reason: s);
      }
      for (final s in ['confirmed', 'pending_payment', 'in_progress']) {
        expect(AppointmentStatus.parse(s).isActive, isTrue, reason: s);
      }
    });

    test('parses timeline events', () {
      final a = Appointment.fromJson({
        ...appointmentJson(),
        'timeline': [
          {
            'event': 'created',
            'from': null,
            'to': 'confirmed',
            'note': null,
            'at': '2026-11-02T04:00:00+00:00'
          }
        ],
      });
      expect(a.timeline.single.event, 'created');
      expect(a.timeline.single.to, 'confirmed');
    });
  });

  group('Slots and dates', () {
    test('slot parses state and round-trips an ISO instant for booking', () {
      final slot = Slot.fromJson({
        'starts_at': '2026-11-05T04:30:00+00:00',
        'ends_at': '2026-11-05T05:00:00+00:00',
        'start_local': '10:00',
        'end_local': '10:30',
        'label': '10:00 AM',
        'available': true,
        'state': 'available',
      });
      expect(slot.isAvailable, isTrue);
      expect(slot.startsAtIso, '2026-11-05T04:30:00.000Z');
      expect(DateTime.parse(slot.startsAtIso), slot.startsAt);
    });

    test('booked and unknown states are never bookable', () {
      expect(SlotState.parse('booked'), SlotState.booked);
      expect(SlotState.parse('weird'), SlotState.unavailable);
    });

    test('available date exposes a plain calendar date', () {
      final d = AvailableDate.fromJson(
          {'date': '2026-11-05', 'weekday': 'Thu', 'available_slots': 14});
      expect(d.asDate, DateTime(2026, 11, 5));
      expect(d.availableSlots, 14);
    });
  });

  group('Paged', () {
    test('reads Laravel pagination meta', () {
      final page = Paged<Specialty>.fromJson({
        'data': [
          {'id': 1, 'name': 'General'}
        ],
        'meta': {'current_page': 1, 'last_page': 3, 'total': 25},
      }, Specialty.fromJson);
      expect(page.items.single.name, 'General');
      expect(page.hasMore, isTrue);
      expect(page.total, 25);
    });
  });

  group('Video', () {
    test('credentials parse the unix expiry and carry no secrets', () {
      final c = VideoCredentials.fromJson({
        'provider': 'agora',
        'app_id': 'app',
        'channel': 'room_abc',
        'uid': 7,
        'token': 'tok',
        'expires_at': 1790000000,
      });
      expect(c.expiresAt,
          DateTime.fromMillisecondsSinceEpoch(1790000000 * 1000, isUtc: true));
      expect(c.uid, 7);
    });
  });

  group('Availability', () {
    test('time windows validate ordering and serialise for the API', () {
      const ok = TimeWindow(weekday: 1, startTime: '09:00', endTime: '17:00');
      const bad = TimeWindow(weekday: 1, startTime: '17:00', endTime: '09:00');
      expect(ok.isValid, isTrue);
      expect(bad.isValid, isFalse);
      expect(ok.toJson(),
          {'weekday': 1, 'start_time': '09:00', 'end_time': '17:00'});
    });

    test('weekly availability parses hours, breaks and time off', () {
      final a = WeeklyAvailability.fromJson({
        'can_manage': false,
        'timezone': 'Asia/Kolkata',
        'duration_minutes': 30,
        'hours': [
          {'weekday': 1, 'start_time': '09:00', 'end_time': '17:00'}
        ],
        'breaks': [
          {'weekday': 1, 'start_time': '13:00', 'end_time': '14:00'}
        ],
        'time_off': [
          {
            'id': 5,
            'starts_at': '2026-11-20T00:00:00+00:00',
            'ends_at': '2026-11-22T18:29:59+00:00',
            'reason': 'Conference'
          }
        ],
      });
      expect(a.canManage, isFalse);
      expect(a.hours.single.startTime, '09:00');
      expect(a.breaks.single.endTime, '14:00');
      expect(a.timeOff.single.reason, 'Conference');
    });
  });

  group('Doctor dashboard', () {
    test('accepts both wrapped and unwrapped nested resources', () {
      final unwrapped = DoctorDashboard.fromJson({
        'today_count': 1,
        'upcoming_count': 2,
        'completed_count': 3,
        'today': [appointmentJson()],
        'next': appointmentJson(),
      });
      final wrapped = DoctorDashboard.fromJson({
        'today_count': 1,
        'upcoming_count': 2,
        'completed_count': 3,
        'today': {
          'data': [appointmentJson()]
        },
        'next': {'data': appointmentJson()},
      });
      for (final d in [unwrapped, wrapped]) {
        expect(d.today.single.id, 42);
        expect(d.next!.id, 42);
        expect(d.completedCount, 3);
      }
      expect(
          DoctorDashboard.fromJson({'today': [], 'next': null}).next, isNull);
    });
  });

  group('Notifications', () {
    test('page exposes the unread count', () {
      final page = NotificationPage.fromJson({
        'data': [
          {
            'id': 'u1',
            'kind': 'booked',
            'title': 'Appointment confirmed',
            'body': 'x',
            'appointment_id': 42,
            'read': false,
            'created_at': '2026-11-02T04:00:00+00:00'
          }
        ],
        'meta': {'unread': 1, 'current_page': 1, 'last_page': 1, 'total': 1},
      });
      expect(page.unread, 1);
      expect(page.items.single.markRead().read, isTrue);
      expect(page.hasMore, isFalse);
    });
  });
}
