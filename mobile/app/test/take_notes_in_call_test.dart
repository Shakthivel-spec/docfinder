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

/// The Take Notes button inside the connected-call layout. The Agora engine is NOT involved (the room is laid out
/// as a live call without one, via `debugShowLiveLayout`): this checks what the user sees and can tap, not the media.
void main() {
  late FakeNotes notes;

  Future<void> pumpCall(WidgetTester tester, {required String role, Size size = const Size(360, 740)}) async {
    tester.view.physicalSize = size * 2;
    tester.view.devicePixelRatio = 2;
    addTearDown(tester.view.reset);
    tester.platformDispatcher.accessibilityFeaturesTestValue =
        const FakeAccessibilityFeatures(disableAnimations: true);
    addTearDown(tester.platformDispatcher.clearAccessibilityFeaturesTestValue);

    notes = FakeNotes(isDoctor: role == 'doctor');
    await tester.pumpWidget(ProviderScope(
      overrides: [
        ...notesOverrides(notes),
        currentUserProvider.overrideWith((ref) => Stream.value(appUser(role: role))),
        doctorAppointmentProvider.overrideWith(
            (ref, id) async => Appointment.fromJson(appointmentJson(id: id))),
      ],
      child: MaterialApp(
        theme: AppTheme.light(role: role == 'doctor' ? RoleKind.doctor : RoleKind.patient),
        home: const VideoRoomScreen(
          appointmentId: 42,
          otherName: 'Priya Sharma',
          debugShowLiveLayout: true,
        ),
      ),
    ));
    await tester.pumpAndSettle();
  }

  const controls = [
    'Mute microphone',
    'Turn camera off',
    'Switch camera',
    'Mute speaker',
    'Leave call',
  ];

  testWidgets('the doctor sees Take Notes above the call controls, never on top of them', (tester) async {
    await pumpCall(tester, role: 'doctor');

    final notesButton = find.text('Take Notes');
    expect(notesButton, findsOneWidget);
    final screen = tester.getRect(find.byType(Scaffold).first);
    final button = tester.getRect(find.ancestor(of: notesButton, matching: find.byType(InkWell)).first);

    expect(screen.contains(button.topLeft) && screen.contains(button.bottomRight), isTrue,
        reason: 'fully on screen');
    for (final label in controls) {
      final control = tester.getRect(find.byTooltip(label));
      expect(button.overlaps(control), isFalse, reason: 'Take Notes must not cover "$label"');
      expect(button.bottom, lessThanOrEqualTo(control.top), reason: 'it sits above "$label"');
    }
    // The five controls still fit on a 360 dp phone.
    expect(tester.takeException(), isNull);
  });

  testWidgets('a patient has no Take Notes button (clinical notes are the doctor\'s)', (tester) async {
    await pumpCall(tester, role: 'patient');
    expect(find.text('Take Notes'), findsNothing);
    for (final label in controls) {
      expect(find.byTooltip(label), findsOneWidget, reason: label);
    }
  });

  testWidgets('the layout also holds on the smallest phones (320 dp)', (tester) async {
    await pumpCall(tester, role: 'doctor', size: const Size(320, 640));
    expect(tester.takeException(), isNull);
    final button = tester.getRect(find.text('Take Notes'));
    final leave = tester.getRect(find.byTooltip('Leave call'));
    expect(button.overlaps(leave), isFalse);
  });

  testWidgets('tapping it opens the editor over the call; saving confirms and the button says so', (tester) async {
    await pumpCall(tester, role: 'doctor');

    await tester.tap(find.text('Take Notes'));
    await tester.pumpAndSettle();

    expect(find.text('Consultation details'), findsOneWidget);
    // The call screen is still mounted underneath: nothing was navigated away from or torn down.
    expect(find.byTooltip('Leave call', skipOffstage: false), findsOneWidget);

    await tester.enterText(
        find.ancestor(of: find.text('What brought the patient in?'), matching: find.byType(TextField)),
        'Fever');
    await tester.dragUntilVisible(
      find.text('Working or confirmed diagnosis'),
      find.byType(ListView).last,
      const Offset(0, -200),
    );
    await tester.enterText(
        find.ancestor(of: find.text('Working or confirmed diagnosis'), matching: find.byType(TextField)),
        'Viral fever');
    await tester.pump();
    await tester.tap(find.text('Save notes'));
    await tester.pumpAndSettle();

    expect(notes.saves, hasLength(1));
    expect(find.text('Consultation details'), findsNothing, reason: 'the sheet closed');
    expect(find.text('Consultation notes saved.'), findsOneWidget);
    expect(find.text('Notes saved'), findsOneWidget, reason: 'the button now says so');
  });

  testWidgets('cancelling the editor leaves the call as it was', (tester) async {
    await pumpCall(tester, role: 'doctor');
    await tester.tap(find.text('Take Notes'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Cancel'));
    await tester.pumpAndSettle();

    expect(find.text('Consultation details'), findsNothing);
    expect(find.text('Take Notes'), findsOneWidget);
    expect(notes.saves, isEmpty);
  });
}
