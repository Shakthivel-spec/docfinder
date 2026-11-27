import 'dart:async';

import 'package:doctor_app/core/providers.dart';
import 'package:doctor_app/core/theme.dart';
import 'package:doctor_app/features/video/video_room_screen.dart';
import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/harness.dart';

/// The room's lobby and waiting-room status, on a scripted backend. The Agora engine is created only when someone
/// previews or joins, so none of this touches the SDK: a real call is NOT tested here (see mobile/README.md).
class FakeVideo extends VideoRepository {
  FakeVideo() : super(ApiClient(baseUrl: 'https://test.invalid', tokenProvider: () async => null));

  JoinStatus status0 = _status();
  Object? error;
  int statusCalls = 0;

  @override
  Future<JoinStatus> status(int appointmentId) async {
    statusCalls++;
    if (error != null) throw error!;
    return status0;
  }
}

JoinStatus _status({
  bool canJoin = true,
  bool configured = true,
  bool present = false,
  String? reason,
}) =>
    JoinStatus.fromJson({
      'can_join': canJoin,
      'reason': reason,
      'opens_at': '2026-11-05T04:20:00+00:00',
      'closes_at': '2026-11-05T04:45:00+00:00',
      'video_configured': configured,
      'other_party_present': present,
      'session_status': present ? 'active' : 'scheduled',
    });

Future<FakeVideo> pumpRoom(WidgetTester tester, {String role = 'patient', JoinStatus? status}) async {
  final video = FakeVideo();
  if (status != null) video.status0 = status;
  final container = ProviderContainer(overrides: [
    videoRepositoryProvider.overrideWithValue(video),
    currentUserProvider.overrideWith((ref) => Stream.value(appUser(role: role))),
  ]);
  addTearDown(container.dispose);

  // A tall surface: the lobby is a scrolling list and we want to see all of it.
  tester.view.physicalSize = const Size(800, 1800);
  tester.view.devicePixelRatio = 2;
  addTearDown(tester.view.reset);

  await tester.pumpWidget(UncontrolledProviderScope(
    container: container,
    child: MaterialApp(
      theme: AppTheme.light(),
      home: const VideoRoomScreen(appointmentId: 42, otherName: 'Dr. Asha Menon'),
    ),
  ));
  await tester.pump();
  await tester.pump(const Duration(milliseconds: 50));
  return video;
}

void main() {
  testWidgets('lobby offers a camera check and says the other person is not here yet', (tester) async {
    await pumpRoom(tester);

    expect(find.text('Ready to join?'), findsOneWidget);
    expect(find.text('Check camera & microphone'), findsOneWidget);
    expect(find.text('Not in the room yet'), findsOneWidget);
    expect(find.text('Join and wait'), findsOneWidget);
    expect(find.textContaining('not recorded'), findsOneWidget);
  });

  testWidgets('waiting room: when the other person is in, the button says Join now', (tester) async {
    await pumpRoom(tester, status: _status(present: true));

    expect(find.text('In the room'), findsOneWidget);
    expect(find.text('Join now'), findsOneWidget);
    expect(find.text('Join and wait'), findsNothing);
  });

  testWidgets('before the window opens the join button is disabled and the reason is shown', (tester) async {
    await pumpRoom(tester, status: _status(canJoin: false, reason: 'The consultation room opens at 9:50 AM.'));

    expect(find.text('The consultation room opens at 9:50 AM.'), findsWidgets);
    final join = tester.widget<FilledButton>(find.widgetWithText(FilledButton, 'Join and wait'));
    expect(join.onPressed, isNull);
    final preview = tester.widget<FilledButton>(find.widgetWithText(FilledButton, 'Check camera & microphone'));
    expect(preview.onPressed, isNull, reason: 'no token (and so no camera) outside the join window');
  });

  testWidgets('provider not configured: says so, never offers a fake call', (tester) async {
    await pumpRoom(tester, status: _status(configured: false));

    expect(find.text('Video is not set up yet'), findsOneWidget);
    expect(find.text('Your appointment is still booked.'), findsOneWidget);
    expect(find.text('Join now'), findsNothing);
    expect(find.text('Check camera & microphone'), findsNothing);
  });

  testWidgets('an API failure shows the message and a retry that re-checks the server', (tester) async {
    final video = FakeVideo()..error = const ApiException(statusCode: 500, message: 'Server is busy.');
    final container = ProviderContainer(overrides: [
      videoRepositoryProvider.overrideWithValue(video),
      currentUserProvider.overrideWith((ref) => Stream.value(appUser())),
    ]);
    addTearDown(container.dispose);
    tester.view.physicalSize = const Size(800, 1800);
    tester.view.devicePixelRatio = 2;
    addTearDown(tester.view.reset);

    await tester.pumpWidget(UncontrolledProviderScope(
      container: container,
      child: MaterialApp(theme: AppTheme.light(), home: const VideoRoomScreen(appointmentId: 42)),
    ));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 50));

    expect(find.text('Server is busy.'), findsOneWidget);
    expect(find.text('Try again'), findsOneWidget);
    // Without a name the waiting room falls back to a generic label for the role.
    expect(find.text('Doctor'), findsOneWidget);

    video.error = null;
    final before = video.statusCalls;
    await tester.tap(find.text('Try again'));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 50));
    expect(video.statusCalls, greaterThan(before));
  });

  testWidgets('a doctor sees the patient label when no name is passed', (tester) async {
    final video = FakeVideo();
    final container = ProviderContainer(overrides: [
      videoRepositoryProvider.overrideWithValue(video),
      currentUserProvider.overrideWith((ref) => Stream.value(appUser(role: 'doctor'))),
    ]);
    addTearDown(container.dispose);
    tester.view.physicalSize = const Size(800, 1800);
    tester.view.devicePixelRatio = 2;
    addTearDown(tester.view.reset);

    await tester.pumpWidget(UncontrolledProviderScope(
      container: container,
      child: MaterialApp(theme: AppTheme.light(), home: const VideoRoomScreen(appointmentId: 42)),
    ));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 50));

    expect(find.text('Patient'), findsOneWidget);
  });

  group('Take notes from the lobby (before or without a connected call)', () {
    testWidgets('a doctor can open the notes editor from the lobby', (tester) async {
      await pumpRoom(tester, role: 'doctor');
      expect(find.text('Take notes'), findsOneWidget);
    });

    testWidgets('and also when video is not set up, so notes never depend on the provider', (tester) async {
      await pumpRoom(tester, role: 'doctor', status: _status(configured: false));
      expect(find.text('Video is not set up yet'), findsOneWidget);
      expect(find.text('Take notes'), findsOneWidget);
    });

    testWidgets('a patient never sees it', (tester) async {
      await pumpRoom(tester, role: 'patient');
      expect(find.text('Take notes'), findsNothing);
    });
  });
}
