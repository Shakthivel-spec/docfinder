import 'package:doctor_app/core/center_emblem.dart';
import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';

import 'support/harness.dart';
import 'support/load_fonts.dart';

/// The signed-out screens fit the phone without scrolling (keyboard closed), at small, common and large sizes, with
/// status and navigation bars taking their share, and carry the centred animated emblem behind the content.
void main() {
  setUpAll(loadAppFonts);

  const sizes = <Size>[Size(320, 568), Size(360, 640), Size(390, 844), Size(412, 915)];

  void setScreen(WidgetTester tester, Size size) {
    tester.view.devicePixelRatio = 1;
    tester.view.physicalSize = size;
    // Status bar + gesture/navigation bar, as on a real phone.
    tester.view.padding = const FakeViewPadding(top: 24, bottom: 24);
    tester.view.viewPadding = const FakeViewPadding(top: 24, bottom: 24);
    addTearDown(tester.view.reset);
  }

  /// True when no scroll view on screen has anything left to scroll.
  void expectNothingToScroll(WidgetTester tester) {
    final scrollables = find.byType(Scrollable).evaluate();
    expect(scrollables, isNotEmpty);
    for (final element in scrollables) {
      final state = (element as StatefulElement).state as ScrollableState;
      expect(state.position.maxScrollExtent, 0, reason: 'content should fit without scrolling');
    }
  }

  for (final size in sizes) {
    final label = '${size.width.toInt()}x${size.height.toInt()}';

    testWidgets('role picker fits $label without scrolling', (tester) async {
      setScreen(tester, size);
      await TestApp().pump(tester);

      expect(find.text('Choose Your Login'), findsOneWidget);
      expect(find.byKey(const Key('role-patient')), findsOneWidget);
      expect(find.byKey(const Key('role-doctor')), findsOneWidget);
      expect(find.byType(CenterEmblem), findsOneWidget);
      expect(tester.takeException(), isNull);
      expectNothingToScroll(tester);
    });

    for (final role in [UserRole.patient, UserRole.doctor]) {
      testWidgets('${role.name} sign-in fits $label without scrolling', (tester) async {
        setScreen(tester, size);
        await TestApp().pump(tester);
        final context = tester.element(find.byType(Scaffold).first);
        GoRouter.of(context).go(Routes.signInFor(role));
        await tester.pumpAndSettle();

        expect(find.text('${role.name[0].toUpperCase()}${role.name.substring(1)} Login'), findsOneWidget);
        expect(find.byType(CenterEmblem), findsOneWidget);
        expect(find.widgetWithText(FilledButton, 'Sign in'), findsOneWidget);
        expect(tester.takeException(), isNull);
        expectNothingToScroll(tester);

        // Everything the user needs is on screen, not just laid out below the fold.
        final button = tester.getRect(find.widgetWithText(FilledButton, 'Sign in'));
        expect(button.bottom, lessThanOrEqualTo(size.height - 24));
        expect(button.top, greaterThanOrEqualTo(24));
      });
    }
  }

  testWidgets('with the keyboard open the form still works (it may scroll as a fallback)', (tester) async {
    setScreen(tester, const Size(360, 640));
    tester.view.viewInsets = const FakeViewPadding(bottom: 300);
    await TestApp().pump(tester);
    final context = tester.element(find.byType(Scaffold).first);
    GoRouter.of(context).go(Routes.signInFor(UserRole.patient));
    await tester.pumpAndSettle();

    expect(tester.takeException(), isNull);
    await tester.ensureVisible(find.widgetWithText(FilledButton, 'Sign in'));
    expect(find.widgetWithText(FilledButton, 'Sign in'), findsOneWidget);
  });
}
