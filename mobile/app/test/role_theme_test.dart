import 'dart:async';
import 'dart:math' as math;

import 'package:doctor_app/core/role_backdrop.dart';
import 'package:doctor_app/core/role_theme.dart';
import 'package:doctor_app/core/theme.dart';
import 'package:doctor_app/core/widgets.dart';
import 'package:doctor_app/router.dart';
import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/harness.dart';
import 'support/notes_fakes.dart';

double _luminance(Color c) {
  double ch(double v) =>
      v <= 0.03928 ? v / 12.92 : math.pow((v + 0.055) / 1.055, 2.4).toDouble();
  return 0.2126 * ch(c.r) + 0.7152 * ch(c.g) + 0.0722 * ch(c.b);
}

double contrast(Color a, Color b) {
  final l1 = _luminance(a), l2 = _luminance(b);
  return (math.max(l1, l2) + 0.05) / (math.min(l1, l2) + 0.05);
}

Finder backdrop(RoleKind kind) =>
    find.byWidgetPredicate((w) => w is RoleBackdrop && w.kind == kind);

/// The animated art layers actually being painted (a nested RoleBackdrop wrapper paints nothing).
Finder art() => find.byWidgetPredicate(
    (w) => w is CustomPaint && w.painter.runtimeType.toString() == '_ArtPainter');

void main() {
  group('role palettes', () {
    test('text-bearing colours meet WCAG AA (4.5:1) in every role', () {
      for (final p in [RolePalette.doctor, RolePalette.patient, RolePalette.neutral]) {
        expect(contrast(Colors.white, p.brand), greaterThanOrEqualTo(4.5), reason: '${p.kind} white on brand');
        expect(contrast(p.brandDark, p.brandTint), greaterThanOrEqualTo(4.5), reason: '${p.kind} brandDark on tint');
        expect(contrast(p.brandDark, p.brandSoft), greaterThanOrEqualTo(4.5), reason: '${p.kind} brandDark on soft');
        expect(contrast(p.accentDark, Colors.white), greaterThanOrEqualTo(4.5), reason: '${p.kind} accentDark on white');
      }
    });

    test('the brief\'s swatches are present', () {
      expect(RolePalette.doctor.brand, const Color(0xFF2563EB));
      expect(RolePalette.doctor.accent, const Color(0xFF14B8A6));
      expect(RolePalette.doctor.brandSoft, const Color(0xFFEFF6FF));
      expect(RolePalette.patient.brandLight, const Color(0xFF8B5CF6));
      expect(RolePalette.patient.accent, const Color(0xFFF472B6));
      expect(RolePalette.patient.brandSoft, const Color(0xFFF5F3FF));
    });

    test('every role has its own look', () {
      final brands = {RolePalette.doctor.brand, RolePalette.patient.brand, RolePalette.neutral.brand};
      expect(brands, hasLength(3));
    });

    test('the theme carries the palette and only role themes are transparent', () {
      for (final role in [RoleKind.doctor, RoleKind.patient]) {
        final t = AppTheme.light(role: role);
        expect(t.extension<RolePalette>()?.kind, role);
        expect(t.scaffoldBackgroundColor, Colors.transparent);
        expect(t.colorScheme.primary, RolePalette.of(role).brand);
      }
      final plain = AppTheme.light();
      expect(plain.extension<RolePalette>()?.kind, RoleKind.neutral);
      expect(plain.scaffoldBackgroundColor, AppTheme.background);
    });

    test('lerp blends two palettes (the theme animates when the role changes)', () {
      final mid = RolePalette.doctor.lerp(RolePalette.patient, 0.5);
      expect(mid.brand, Color.lerp(RolePalette.doctor.brand, RolePalette.patient.brand, 0.5));
    });
  });

  group('role-specific backgrounds', () {
    testWidgets('a doctor sees the doctor background and never the patient one', (tester) async {
      final app = TestApp(token: 'stored', overrides: notesOverrides(FakeNotes(isDoctor: true)));
      app.auth.onMe = () async => appUser(role: 'doctor');
      await app.pump(tester);

      expect(backdrop(RoleKind.doctor), findsWidgets);
      expect(art(), findsOneWidget, reason: 'one painted layer, however many pages are nested');
      expect(backdrop(RoleKind.patient), findsNothing);
      expect(backdrop(RoleKind.neutral), findsNothing);
      // The doctor dashboard greets with the doctor badge.
      expect(find.byType(RoleWelcomeCard), findsOneWidget);
      expect(tester.widget<RoleWelcomeCard>(find.byType(RoleWelcomeCard)).kind, RoleKind.doctor);
    });

    testWidgets('a patient sees the patient background and never the doctor one', (tester) async {
      final app = TestApp(token: 'stored');
      await app.pump(tester);

      expect(backdrop(RoleKind.patient), findsWidgets);
      expect(art(), findsOneWidget);
      expect(backdrop(RoleKind.doctor), findsNothing);
      expect(tester.widget<RoleWelcomeCard>(find.byType(RoleWelcomeCard)).kind, RoleKind.patient);
    });

    testWidgets('the role picker (signed out) has neither role\'s artwork', (tester) async {
      final app = TestApp(token: null);
      await app.pump(tester);

      expect(find.text('Choose Your Login'), findsOneWidget);
      expect(backdrop(RoleKind.doctor), findsNothing);
      expect(backdrop(RoleKind.patient), findsNothing);
    });

    testWidgets('each login screen already wears its own role', (tester) async {
      // A phone-sized screen (the default test view is a short landscape box where the badge is deliberately dropped).
      tester.view.devicePixelRatio = 1;
      tester.view.physicalSize = const Size(390, 844);
      addTearDown(tester.view.reset);
      for (final (role, kind) in [(UserRole.doctor, RoleKind.doctor), (UserRole.patient, RoleKind.patient)]) {
        final app = TestApp(token: null);
        await app.pump(tester);
        await openRoleLogin(tester, role);

        expect(backdrop(kind), findsOneWidget, reason: '$role login');
        expect(backdrop(kind == RoleKind.doctor ? RoleKind.patient : RoleKind.doctor), findsNothing);
        final theme = Theme.of(tester.element(find.text('Sign in')));
        expect(theme.extension<RolePalette>()?.kind, kind);
        expect(find.byType(RoleIllustration), findsOneWidget);

        await tester.pumpWidget(const SizedBox());
      }
    });

    testWidgets('pages pushed over a role page keep the role background (no teal flash)', (tester) async {
      final app = TestApp(token: 'stored', overrides: notesOverrides(FakeNotes(isDoctor: true)));
      app.auth.onMe = () async => appUser(role: 'doctor');
      await app.pump(tester);

      unawaited(app.container.read(routerProvider).push('/doctor/appointment/1'));
      await tester.pumpAndSettle();

      expect(find.text('Appointment'), findsWidgets);
      expect(backdrop(RoleKind.doctor), findsWidgets);
      expect(backdrop(RoleKind.patient), findsNothing);
    });
  });

  group('motion', () {
    Widget host(RoleKind kind) => MaterialApp(
          home: Scaffold(body: RoleBackdrop(kind: kind, child: const Center(child: Text('content')))),
        );

    testWidgets('doctor and patient art animate, without throwing, and stay behind the content', (tester) async {
      for (final kind in [RoleKind.doctor, RoleKind.patient]) {
        await tester.pumpWidget(host(kind));
        for (var i = 0; i < 40; i++) {
          await tester.pump(const Duration(milliseconds: 250)); // ten seconds, past an ECG sweep and a heartbeat
        }
        expect(tester.takeException(), isNull, reason: '$kind');
        expect(find.text('content'), findsOneWidget);
        expect(tester.hasRunningAnimations || tester.binding.hasScheduledFrame, isTrue, reason: '$kind keeps animating');
        await tester.pumpWidget(const SizedBox());
      }
    });

    testWidgets('touch passes through the art to the content', (tester) async {
      var taps = 0;
      await tester.pumpWidget(MaterialApp(
        home: Scaffold(
          body: RoleBackdrop(
            kind: RoleKind.doctor,
            child: Center(child: TextButton(onPressed: () => taps++, child: const Text('tap me'))),
          ),
        ),
      ));
      await tester.tap(find.text('tap me'));
      expect(taps, 1);
    });

    testWidgets('with reduce motion nothing moves: one still frame, no scheduled frames', (tester) async {
      tester.platformDispatcher.accessibilityFeaturesTestValue =
          const FakeAccessibilityFeatures(disableAnimations: true);
      addTearDown(tester.platformDispatcher.clearAccessibilityFeaturesTestValue);

      await tester.pumpWidget(host(RoleKind.doctor));
      await tester.pump(const Duration(seconds: 1));
      expect(tester.binding.hasScheduledFrame, isFalse);
      expect(tester.hasRunningAnimations, isFalse);
    });

    testWidgets('the neutral look has no animation at all', (tester) async {
      await tester.pumpWidget(host(RoleKind.neutral));
      await tester.pump(const Duration(seconds: 1));
      expect(tester.binding.hasScheduledFrame, isFalse);
    });

    testWidgets('a nested backdrop does not paint a second layer', (tester) async {
      await tester.pumpWidget(const MaterialApp(
        home: Scaffold(
          body: RoleBackdrop(
            kind: RoleKind.patient,
            child: RoleBackdrop(kind: RoleKind.patient, child: Text('inner')),
          ),
        ),
      ));
      await tester.pump();
      expect(find.byType(CustomPaint).evaluate().where((e) => (e.widget as CustomPaint).painter != null).length, 1);
    });

    testWidgets('the role badge draws for each role', (tester) async {
      for (final kind in [RoleKind.doctor, RoleKind.patient]) {
        await tester.pumpWidget(MaterialApp(home: Scaffold(body: Center(child: RoleIllustration(kind: kind)))));
        await tester.pump(const Duration(seconds: 2));
        expect(tester.takeException(), isNull);
      }
    });
  });
}
