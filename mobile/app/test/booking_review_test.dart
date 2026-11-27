import 'dart:async';

import 'package:doctor_app/core/providers.dart';
import 'package:doctor_app/features/patient/booking_review_screen.dart';
import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';

import 'support/harness.dart';

/// Records every booking attempt and answers from a script, so retry safety can be asserted.
class ScriptedBooking extends FakePatientAppointments {
  final keys = <String>[];
  final results = <Future<Appointment> Function()>[];

  @override
  Future<Appointment> book({
    required int doctorId,
    required DateTime startsAt,
    required String mode,
    required String idempotencyKey,
    String? note,
  }) {
    keys.add(idempotencyKey);
    return results.removeAt(0)();
  }
}

Appointment created() => Appointment.fromJson({
  'id': 42,
  'reference': 'DA-TEST0042',
  'status': {'value': 'confirmed', 'label': 'Confirmed', 'badge': 'sky'},
  'payment_status': {'value': 'not_required', 'label': 'Not required'},
  'mode': {'value': 'video', 'label': 'Video consultation'},
  'starts_at': '2026-11-05T04:30:00+00:00',
  'ends_at': '2026-11-05T05:00:00+00:00',
  'timezone': 'Asia/Kolkata',
  'duration_minutes': 30,
  'fee_amount': 600,
  'currency': 'INR',
  'reschedule_count': 0,
});

final draft = BookingDraft(
  doctor: Doctor.fromJson({
    'id': 3,
    'name': 'Dr. Asha Menon',
    'display_name': 'Dr. Asha Menon',
    'qualifications': 'MBBS',
    'experience_years': 9,
    'consultation_fee': 600,
    'currency': 'INR',
    'duration_minutes': 30,
    'consultation_modes': [
      {'value': 'video', 'label': 'Video consultation'},
    ],
    'specialty': {'id': 1, 'name': 'General Medicine'},
  }),
  slot: Slot(
    startsAt: DateTime.utc(2026, 11, 5, 4, 30),
    endsAt: DateTime.utc(2026, 11, 5, 5),
    label: '10:00 AM',
    state: SlotState.available,
  ),
  mode: const ConsultationModeOption(value: 'video', label: 'Video consultation'),
);

void main() {
  Future<ScriptedBooking> open(WidgetTester tester) async {
    final repo = ScriptedBooking();
    final router = GoRouter(
      routes: [
        GoRoute(path: '/', builder: (_, __) => const Scaffold(body: Text('Doctor page'))),
        GoRoute(
          path: '/review',
          builder: (_, __) => BookingReviewScreen(draft: draft),
        ),
        GoRoute(
          path: '/patient/booking/success/:id',
          builder: (_, s) => Scaffold(body: Text('Booked #${s.pathParameters['id']}')),
        ),
      ],
    );
    await tester.pumpWidget(
      ProviderScope(
        overrides: [
          patientAppointmentsProvider.overrideWithValue(repo),
          platformConfigProvider.overrideWith(
            (ref) async => PlatformConfig.fromJson(const {}),
          ),
        ],
        child: MaterialApp.router(routerConfig: router),
      ),
    );
    unawaited(router.push('/review'));
    await tester.pumpAndSettle();
    return repo;
  }

  Future<void> confirm(WidgetTester tester) async {
    final button = find.byType(FilledButton);
    await tester.ensureVisible(button);
    await tester.pump(const Duration(milliseconds: 100));
    await tester.tap(button, warnIfMissed: false);
    await tester.pump();
  }

  testWidgets('shows doctor, date, time, duration, fee and the cancellation policy', (
    tester,
  ) async {
    await open(tester);

    expect(find.text('Dr. Asha Menon'), findsOneWidget);
    expect(find.text('30 minutes'), findsOneWidget);
    expect(find.textContaining('600'), findsWidgets);
    expect(find.text('Cancellation policy'), findsOneWidget);
    expect(find.textContaining('Cancel free of charge'), findsOneWidget);
  });

  testWidgets('success is shown only after the server confirms', (tester) async {
    final repo = await open(tester);
    final gate = pending<Appointment>();
    repo.results.add(() => gate.future);

    await confirm(tester);
    expect(find.textContaining('Booked #'), findsNothing); // still waiting on the server
    expect(find.byType(CircularProgressIndicator), findsOneWidget);

    gate.complete(created());
    await tester.pumpAndSettle();
    expect(find.text('Booked #42'), findsOneWidget);
  });

  testWidgets('double tapping Confirm books once', (tester) async {
    final repo = await open(tester);
    final gate = pending<Appointment>();
    repo.results.add(() => gate.future);

    await confirm(tester);
    await confirm(tester);
    await confirm(tester);
    expect(repo.keys.length, 1);

    gate.complete(created());
    await tester.pumpAndSettle();
    expect(repo.keys.length, 1);
  });

  testWidgets('a timeout keeps the SAME idempotency key so retrying cannot double-book', (
    tester,
  ) async {
    final repo = await open(tester);
    repo.results
      ..add(() async => throw const ApiException.timeout())
      ..add(() async => created());

    await confirm(tester);
    await tester.pumpAndSettle();
    expect(find.textContaining('timed out'), findsOneWidget);
    expect(find.text('Booked #42'), findsNothing);

    await confirm(tester); // the user taps again
    await tester.pumpAndSettle();

    expect(repo.keys.length, 2);
    expect(repo.keys[0], repo.keys[1]);
    expect(find.text('Booked #42'), findsOneWidget);
  });

  testWidgets('a slot that was taken sends the user back with a clear message', (
    tester,
  ) async {
    final repo = await open(tester);
    repo.results.add(
      () async => throw const ApiException(
        statusCode: 409,
        message: 'That time was just booked. Please choose another.',
        code: 'slot_unavailable',
      ),
    );

    await confirm(tester);
    await tester.pumpAndSettle();

    expect(find.text('Doctor page'), findsOneWidget); // popped back to choose again
    expect(find.text('That time was just booked. Please choose another.'), findsOneWidget);
    expect(find.textContaining('Booked #'), findsNothing);
  });

  testWidgets('a validation failure gets a NEW key for the next attempt', (
    tester,
  ) async {
    final repo = await open(tester);
    repo.results
      ..add(
        () async => throw const ApiException(
          statusCode: 422,
          message: 'The selected time is outside working hours.',
        ),
      )
      ..add(() async => created());

    await confirm(tester);
    await tester.pumpAndSettle();
    await confirm(tester);
    await tester.pumpAndSettle();

    expect(repo.keys[0], isNot(repo.keys[1]));
  });
}
