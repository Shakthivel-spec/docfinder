import 'dart:async';

import 'package:doctor_app/core/providers.dart';
import 'package:doctor_app/core/role_theme.dart';
import 'package:doctor_app/core/theme.dart';
import 'package:doctor_app/features/video/video_room_screen.dart';
import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/harness.dart';
import 'support/notes_fakes.dart';

/// The call screen watching the server (no Agora engine involved, see `debugShowLiveLayout`): when the other side
/// hangs up this screen must close, the time-left banner must count down, and the doctor must get the overdue panel.
class ScriptedVideo extends VideoRepository {
  ScriptedVideo() : super(ApiClient(baseUrl: 'https://test.invalid', tokenProvider: () async => null));

  Map<String, dynamic> next = _status();
  int statusCalls = 0;
  bool failStatus = false;
  final ended = <bool>[];

  @override
  Future<JoinStatus> status(int appointmentId) async {
    statusCalls++;
    if (failStatus) throw const ApiException.network();
    return JoinStatus.fromJson(next);
  }

  @override
  Future<VideoSessionInfo> end(int appointmentId, {bool hangup = false}) async {
    ended.add(hangup);
    return const VideoSessionInfo(status: 'ended');
  }
}

Map<String, dynamic> _status({
  String session = 'active',
  String? endedBy,
  Duration endsIn = const Duration(minutes: 10),
  bool overdue = false,
}) =>
    {
      'can_join': true,
      'opens_at': '2026-11-05T04:20:00+00:00',
      'closes_at': '2026-11-05T04:45:00+00:00',
      'video_configured': true,
      'other_party_present': true,
      'session_status': session,
      'ended_by': endedBy,
      'ends_at': DateTime.now().toUtc().add(endsIn).toIso8601String(),
      'seconds_remaining': endsIn.isNegative ? 0 : endsIn.inSeconds,
      'overdue': overdue,
      'appointment_status': 'in_progress',
    };

class ScriptedOverrun extends OverrunRepository {
  ScriptedOverrun() : super(ApiClient(baseUrl: 'https://test.invalid', tokenProvider: () async => null));

  bool waiting = true;
  final continued = <int>[];
  final moved = <DateTime>[];

  @override
  Future<OverrunSnapshot> snapshot(int appointmentId) async => OverrunSnapshot.fromJson({
        'appointment_id': appointmentId,
        'status': 'in_progress',
        'call_status': 'active',
        'overdue': true,
        'minutes_over': 7,
        'seconds_remaining': 0,
        'ends_at': DateTime.now().toUtc().subtract(const Duration(minutes: 7)).toIso8601String(),
        'next': {
          'appointment_id': 99,
          'starts_at': DateTime.now().toUtc().subtract(const Duration(minutes: 7)).toIso8601String(),
          'minutes_until_start': -7,
          'patient_name': 'Arjun Das',
          'waiting': waiting,
        },
      });

  @override
  Future<OverrunSnapshot> continueFor(int appointmentId, int extraMinutes) async {
    continued.add(extraMinutes);
    return snapshot(appointmentId);
  }

  @override
  Future<List<AvailableDate>> dates(int appointmentId) async =>
      [const AvailableDate(date: '2026-11-20', weekday: 'Fri', availableSlots: 2)];

  @override
  Future<SlotsResult> slots(int appointmentId, String date) async => SlotsResult(
        slots: [
          Slot(
              startsAt: DateTime.utc(2026, 11, 20, 5, 0),
              endsAt: DateTime.utc(2026, 11, 20, 5, 30),
              label: '10:30 AM',
              state: SlotState.available),
        ],
        timezone: 'Asia/Kolkata',
        durationMinutes: 30,
      );

  @override
  Future<Appointment> rescheduleNext(int appointmentId, DateTime startsAt) async {
    moved.add(startsAt);
    return Appointment.fromJson(appointmentJson(id: 99));
  }
}

void main() {
  late ScriptedVideo video;
  late ScriptedOverrun overrun;

  Future<void> pumpCall(WidgetTester tester, {required String role}) async {
    tester.view.physicalSize = const Size(720, 1480);
    tester.view.devicePixelRatio = 2;
    addTearDown(tester.view.reset);
    tester.platformDispatcher.accessibilityFeaturesTestValue =
        const FakeAccessibilityFeatures(disableAnimations: true);
    addTearDown(tester.platformDispatcher.clearAccessibilityFeaturesTestValue);

    await tester.pumpWidget(ProviderScope(
      overrides: [
        ...notesOverrides(FakeNotes(isDoctor: role == 'doctor')),
        videoRepositoryProvider.overrideWithValue(video),
        overrunRepositoryProvider.overrideWithValue(overrun),
        currentUserProvider.overrideWith((ref) => Stream.value(appUser(role: role))),
        doctorAppointmentProvider.overrideWith((ref, id) async => Appointment.fromJson(appointmentJson(id: id))),
      ],
      child: MaterialApp(
        theme: AppTheme.light(role: role == 'doctor' ? RoleKind.doctor : RoleKind.patient),
        home: const VideoRoomScreen(appointmentId: 42, otherName: 'Priya Sharma', debugShowLiveLayout: true),
      ),
    ));
    await tester.pump();
  }

  setUp(() {
    video = ScriptedVideo();
    overrun = ScriptedOverrun();
  });

  testWidgets('the call stays open while the other side is still connected', (tester) async {
    await pumpCall(tester, role: 'doctor');
    await tester.pump(const Duration(seconds: 3));
    await tester.pump(const Duration(seconds: 3));

    expect(video.statusCalls, greaterThanOrEqualTo(2));
    expect(find.text('Consultation ended'), findsNothing);
    expect(find.byTooltip('Leave call'), findsOneWidget);
  });

  testWidgets('doctor ends the call: the PATIENT screen closes and says who ended it', (tester) async {
    await pumpCall(tester, role: 'patient');
    video.next = _status(session: 'ended', endedBy: 'doctor');

    await tester.pump(const Duration(seconds: 3));
    await tester.pump();

    expect(find.text('Consultation ended'), findsOneWidget);
    expect(find.text('Priya Sharma ended the call.'), findsOneWidget);
    expect(find.byTooltip('Leave call'), findsNothing, reason: 'the call controls are gone');
    expect(video.ended, isEmpty, reason: 'the screen that was told must not send a second end-call');
  });

  testWidgets('patient ends the call: the DOCTOR screen closes too', (tester) async {
    await pumpCall(tester, role: 'doctor');
    video.next = _status(session: 'ended', endedBy: 'patient');

    await tester.pump(const Duration(seconds: 3));
    await tester.pump();

    expect(find.text('Consultation ended'), findsOneWidget);
    expect(find.text('Priya Sharma ended the call.'), findsOneWidget);
    expect(find.text('Take notes'), findsOneWidget, reason: 'the doctor can still write notes after the call');
    expect(find.text('Record outcome'), findsOneWidget);
  });

  testWidgets('it closes once: polling stops after the call ended', (tester) async {
    await pumpCall(tester, role: 'doctor');
    video.next = _status(session: 'ended', endedBy: 'patient');
    await tester.pump(const Duration(seconds: 3));
    await tester.pump();
    final calls = video.statusCalls;

    await tester.pump(const Duration(seconds: 9));

    expect(video.statusCalls, calls, reason: 'no more checks, no duplicate end handling');
  });

  testWidgets('the person who presses End hangs up for both and sees no "ended the call" line', (tester) async {
    await pumpCall(tester, role: 'patient');

    await tester.tap(find.byTooltip('Leave call'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('End call'));
    await tester.pumpAndSettle();

    expect(video.ended, [true], reason: 'hangup=true tells the server to end it for the other side too');
    expect(find.text('Consultation ended'), findsOneWidget);
    expect(find.text('Priya Sharma ended the call.'), findsNothing);
  });

  testWidgets('a failed status check never closes the call', (tester) async {
    await pumpCall(tester, role: 'doctor');
    video.failStatus = true;

    await tester.pump(const Duration(seconds: 3));
    await tester.pump(const Duration(seconds: 3));

    expect(video.statusCalls, greaterThanOrEqualTo(2), reason: 'it kept trying');
    expect(find.text('Consultation ended'), findsNothing);
    expect(find.byTooltip('Leave call'), findsOneWidget);

    video.failStatus = false;
    video.next = _status(session: 'ended', endedBy: 'patient');
    await tester.pump(const Duration(seconds: 3));
    await tester.pump();
    expect(find.text('Consultation ended'), findsOneWidget, reason: 'and notices the end once the network is back');
  });

  // --- duration ------------------------------------------------------------------

  testWidgets('with time left the banner counts it down and is not tappable', (tester) async {
    await pumpCall(tester, role: 'doctor');
    video.next = _status(endsIn: const Duration(minutes: 10));
    await tester.pump(const Duration(seconds: 3));
    await tester.pump();

    expect(find.textContaining('left'), findsOneWidget);
    expect(find.textContaining('Time is up'), findsNothing);
  });

  testWidgets('past the booked end the banner turns into "Time is up" and the call is NOT cut', (tester) async {
    await pumpCall(tester, role: 'patient');
    video.next = _status(endsIn: const Duration(minutes: -4), overdue: true);
    await tester.pump(const Duration(seconds: 3));
    await tester.pump();

    expect(find.textContaining('Time is up'), findsOneWidget);
    expect(find.text('Consultation ended'), findsNothing);
    expect(find.byTooltip('Leave call'), findsOneWidget);
    // A patient cannot open the doctor's panel.
    await tester.tap(find.textContaining('Time is up'));
    await tester.pumpAndSettle();
    expect(find.text('Continue consultation'), findsNothing);
  });

  // --- the doctor's overdue panel --------------------------------------------------

  Future<void> overdueDoctor(WidgetTester tester) async {
    await pumpCall(tester, role: 'doctor');
    video.next = _status(endsIn: const Duration(minutes: -7), overdue: true);
    await tester.pump(const Duration(seconds: 3));
    await tester.pump();
    await tester.tap(find.textContaining('Time is up'));
    await tester.pumpAndSettle();
  }

  testWidgets('the overdue panel shows the next patient, their waiting status and the three choices', (tester) async {
    await overdueDoctor(tester);

    expect(find.text('This consultation is 7 min over'), findsOneWidget);
    expect(find.text('Next: Arjun Das'), findsOneWidget);
    expect(find.text('Waiting in the room now'), findsOneWidget);
    expect(find.textContaining('min ago'), findsOneWidget);
    expect(find.text('Continue consultation'), findsOneWidget);
    expect(find.text('Complete consultation'), findsOneWidget);
    expect(find.text('Reschedule next patient'), findsOneWidget);
    expect(find.textContaining('Nobody is moved automatically'), findsOneWidget);
  });

  testWidgets('a next patient who is not in the room yet is shown as such', (tester) async {
    overrun.waiting = false;
    await overdueDoctor(tester);
    expect(find.text('Not in the waiting room yet'), findsOneWidget);
  });

  testWidgets('Continue asks for a duration and tells the server', (tester) async {
    await overdueDoctor(tester);

    await tester.tap(find.text('Continue consultation'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('10 minutes'));
    await tester.pumpAndSettle();

    expect(overrun.continued, [10]);
    expect(find.text('Consultation ended'), findsNothing, reason: 'continuing keeps the call going');
  });

  testWidgets('Complete ends the consultation through the normal hang-up', (tester) async {
    await overdueDoctor(tester);

    await tester.tap(find.text('Complete consultation'));
    await tester.pumpAndSettle();

    expect(video.ended, [true]);
    expect(find.text('Consultation ended'), findsOneWidget);
  });

  testWidgets('moving the next patient needs a chosen slot and a confirmation, then notifies', (tester) async {
    await overdueDoctor(tester);
    // The test runner's fallback font is far wider than Poppins; the shared slot picker needs room (as in its own tests).
    tester.view.physicalSize = const Size(2000, 2200);

    await tester.tap(find.text('Reschedule next patient'));
    await tester.pumpAndSettle();
    expect(find.text('Move Arjun Das to…'), findsOneWidget);
    expect(find.text('Choose a new time'), findsOneWidget);

    await tester.tap(find.textContaining('20').first); // the date chip
    await tester.pumpAndSettle();
    await tester.tap(find.text('10:30 AM'));
    await tester.pumpAndSettle();
    expect(overrun.moved, isEmpty, reason: 'nothing moves until the doctor confirms');

    await tester.tap(find.textContaining('Move to'));
    await tester.pumpAndSettle();
    expect(find.text('Move Arjun Das?'), findsOneWidget);
    await tester.tap(find.text('Move patient'));
    await tester.pumpAndSettle();

    expect(overrun.moved, [DateTime.utc(2026, 11, 20, 5, 0)]);
  });
}

