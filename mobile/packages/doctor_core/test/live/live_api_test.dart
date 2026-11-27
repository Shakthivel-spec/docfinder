@Tags(['live'])
library;

import 'dart:io';

import 'package:doctor_core/doctor_core.dart';
import 'package:test/test.dart';

/// Drives the REAL Laravel backend with the REAL core client and models.
///
///   LIVE_BASE_URL=http://127.0.0.1:8099 LIVE_PASSWORD=Dev-Pass-12345 dart test -t live
///
/// Needs the development seed (`php artisan migrate:fresh --seed`). Skips itself when not configured.
void main() {
  final base = Platform.environment['LIVE_BASE_URL'];
  final password = Platform.environment['LIVE_PASSWORD'];
  final skip = (base == null || password == null)
      ? 'set LIVE_BASE_URL and LIVE_PASSWORD to run'
      : false;

  ({ApiClient api, Session session, InMemoryTokenStore store}) newClient() {
    final store = InMemoryTokenStore();
    final api = ApiClient(baseUrl: base!, tokenProvider: store.read);
    final session = Session(auth: AuthRepository(api), tokens: store);
    api.onUnauthorized = () => session.expire();
    return (api: api, session: session, store: store);
  }

  group('live backend', skip: skip, () {
    test('public config and catalog parse', () async {
      final c = newClient();
      final catalog = CatalogRepository(c.api);

      final config = await catalog.config();
      expect(config.timezone, isNotEmpty);
      expect(config.paymentsEnabled, isFalse);
      expect(config.emergencyNotice, isNotEmpty);

      final specialties = await catalog.specialties();
      expect(specialties, isNotEmpty);

      final doctors = await catalog.doctors(perPage: 20);
      expect(doctors.items, isNotEmpty);
      expect(doctors.items.first.displayName, isNotEmpty);
      expect(doctors.items.first.modes, isNotEmpty);

      final searched = await catalog.doctors(query: 'Asha');
      expect(searched.items.map((d) => d.name), everyElement(contains('Asha')));
    });

    test(
        'patient journey: sign in, find slot, book, idempotent retry, conflict, cancel',
        () async {
      final c = newClient();
      final user = await c.session.signIn(
          email: 'priya@doctorapp.test',
          password: password!,
          deviceName: 'dart-live-test');
      expect(user.role, UserRole.patient);
      expect(c.session.state.isAuthenticated, isTrue);

      // Rules for the guard come from the server-issued role.
      expect(guardLocation(c.session.state, Routes.signIn), Routes.patientHome);
      expect(guardLocation(c.session.state, '/doctor'), Routes.patientHome);

      final catalog = CatalogRepository(c.api);
      final doctor = (await catalog.doctors(query: 'Asha')).items.first;
      final dates = await catalog.dates(doctor.id);
      expect(dates, isNotEmpty);

      // A few days out so the cancellation deadline does not apply.
      final date = dates[dates.length > 3 ? 3 : dates.length - 1];
      final result = await catalog.slots(doctor.id, date.date);
      final slot = result.slots.firstWhere((s) => s.isAvailable);
      expect(result.durationMinutes, doctor.durationMinutes);
      expect(
          result.slots
              .where((s) => !s.isAvailable)
              .every((s) => s.state != SlotState.available),
          isTrue);

      final repo = PatientAppointmentRepository(c.api);
      final key = 'live-test-${DateTime.now().microsecondsSinceEpoch}';
      final booked = await repo.book(
          doctorId: doctor.id,
          startsAt: slot.startsAt,
          mode: 'video',
          idempotencyKey: key,
          note: 'dart live test');
      expect(booked.status, AppointmentStatus.confirmed);
      expect(booked.feeAmount, doctor.consultationFee,
          reason: 'fee is snapshotted');
      expect(booked.doctor!.id, doctor.id);
      expect(booked.actions.canCancel, isTrue);
      expect(booked.join, isNotNull);

      // Same key: same appointment, no duplicate.
      final retry = await repo.book(
          doctorId: doctor.id,
          startsAt: slot.startsAt,
          mode: 'video',
          idempotencyKey: key);
      expect(retry.id, booked.id);

      // A different patient attempt (new key) for the taken slot conflicts.
      await expectLater(
        repo.book(
            doctorId: doctor.id,
            startsAt: slot.startsAt,
            mode: 'video',
            idempotencyKey: '$key-other'),
        throwsA(isA<ApiException>()
            .having((e) => e.statusCode, 'status', anyOf(409, 422))),
      );

      final detail = await repo.detail(booked.id);
      expect(detail.timeline.first.event, 'created');

      final upcoming = await repo.list();
      expect(upcoming.items.map((a) => a.id), contains(booked.id));

      // Join window is closed days ahead: the server must refuse credentials.
      final video = VideoRepository(c.api);
      await expectLater(
          video.token(booked.id),
          throwsA(isA<ApiException>().having(
              (e) => e.isForbidden || e.isVideoNotConfigured,
              'refused',
              isTrue)));

      final cancelled =
          await repo.cancel(booked.id, reason: 'dart live test cleanup');
      expect(cancelled.status, AppointmentStatus.cancelled);

      final after = await catalog.slots(doctor.id, date.date);
      expect(
          after.slots
              .firstWhere((s) => s.startsAt == slot.startsAt)
              .isAvailable,
          isTrue,
          reason: 'slot released');

      final notifications = await NotificationRepository(c.api).list();
      expect(notifications.items, isNotEmpty);
      await NotificationRepository(c.api).markAllRead();

      await c.session.signOut();
      expect(c.session.state.status, SessionStatus.unauthenticated);
      await expectLater(
          repo.list(),
          throwsA(isA<ApiException>()
              .having((e) => e.isUnauthorized, '401', isTrue)));
    });

    test('a patient session cannot use doctor endpoints', () async {
      final c = newClient();
      await c.session
          .signIn(email: 'priya@doctorapp.test', password: password!);

      await expectLater(
        DoctorPortalRepository(c.api).dashboard(),
        throwsA(
            isA<ApiException>().having((e) => e.isForbidden, '403', isTrue)),
      );
      await c.session.signOut();
    });

    test('doctor session: dashboard, schedule and availability parse',
        () async {
      final c = newClient();
      final user = await c.session
          .signIn(email: 'asha@doctorapp.test', password: password!);
      expect(user.role, UserRole.doctor);
      expect(user.doctor, isNotNull);
      expect(guardLocation(c.session.state, '/patient'), Routes.doctorHome);

      final portal = DoctorPortalRepository(c.api);
      final dash = await portal.dashboard();
      expect(dash.upcomingCount, greaterThanOrEqualTo(0));

      final schedule = await portal.appointments();
      for (final a in schedule.items) {
        expect(a.patient, isNotNull, reason: 'doctor sees the patient name');
      }

      final availability = await portal.availability();
      expect(availability.canManage, isTrue);
      expect(availability.hours, isNotEmpty);

      // Invalid schedules are rejected by the server and leave the schedule untouched.
      await expectLater(
        portal.saveAvailability(hours: const [
          TimeWindow(weekday: 1, startTime: '17:00', endTime: '09:00')
        ], breaks: const []),
        throwsA(isA<ApiException>().having((e) => e.statusCode, 'status', 422)),
      );
      final unchanged = await portal.availability();
      expect(unchanged.hours.length, availability.hours.length);

      // A valid round trip.
      final saved = await portal.saveAvailability(
          hours: availability.hours, breaks: availability.breaks);
      expect(saved.hours.length, availability.hours.length);

      await c.session.signOut();
    });

    test('admin accounts sign in over the API and are routed to the admin area',
        () async {
      final c = newClient();
      final user = await c.session
          .signIn(email: 'admin@doctorapp.test', password: password!);
      expect(user.role, UserRole.admin);
      expect(user.permissions, isNotEmpty);
      expect(guardLocation(c.session.state, '/patient'), Routes.adminHome);
      await c.session.signOut();
    });

    test('role door: each account signs in only through its own role',
        () async {
      const accounts = {
        UserRole.admin: 'admin@doctorapp.test',
        UserRole.patient: 'priya@doctorapp.test',
        UserRole.doctor: 'asha@doctorapp.test',
      };
      for (final door in UserRole.values.where(accounts.containsKey)) {
        for (final entry in accounts.entries) {
          final c = newClient();
          final attempt = c.session
              .signIn(email: entry.value, password: password!, role: door);
          if (entry.key == door) {
            final user = await attempt;
            expect(user.role, door, reason: '${entry.value} via $door');
            await c.session.signOut();
          } else {
            // Same generic message as a wrong password: the door cannot reveal which role an address has.
            await expectLater(
              attempt,
              throwsA(isA<ApiException>().having((e) => e.fieldError('email'),
                  'email error', contains('do not match our records'))),
              reason: '${entry.value} via $door',
            );
            expect(c.session.state.isAuthenticated, isFalse);
          }
        }
      }
    });

    test(
        'admin session: dashboard and appointment list parse; others are refused',
        () async {
      final admin = newClient();
      await admin.session.signIn(
          email: 'admin@doctorapp.test',
          password: password!,
          role: UserRole.admin);
      final repo = AdminRepository(admin.api);

      final dash = await repo.dashboard();
      expect(dash.timezone, isNotEmpty);
      expect(dash.permissions, isNotEmpty);
      expect(dash.stats.activeDoctors, greaterThan(0));
      final list = await repo.appointments(perPage: 5);
      expect(list.items.length, lessThanOrEqualTo(5));
      final filtered =
          await repo.appointments(status: AppointmentStatus.cancelled);
      expect(
          filtered.items.every((a) => a.status == AppointmentStatus.cancelled),
          isTrue);
      await admin.session.signOut();

      for (final email in ['priya@doctorapp.test', 'asha@doctorapp.test']) {
        final other = newClient();
        await other.session.signIn(email: email, password: password);
        await expectLater(
            AdminRepository(other.api).dashboard(),
            throwsA(
                isA<ApiException>().having((e) => e.statusCode, 'status', 403)),
            reason: email);
        await other.session.signOut();
      }
    });

    test('bad credentials surface a field error', () async {
      final c = newClient();
      await expectLater(
        c.session
            .signIn(email: 'priya@doctorapp.test', password: 'wrong-password'),
        throwsA(isA<ApiException>()
            .having((e) => e.fieldError('email'), 'email error', isNotNull)),
      );
      expect(c.session.state.status, SessionStatus.unknown);
    });
  });
}
