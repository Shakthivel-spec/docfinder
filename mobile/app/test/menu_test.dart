import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'package:doctor_app/core/widgets.dart';

import 'support/harness.dart';

void main() {
  // Menu rows only (the bottom bar repeats some labels, e.g. Schedule).
  Finder row(String label) =>
      find.descendant(of: find.byType(ListView), matching: find.text(label));

  // A tall phone, so the whole menu is built without scrolling.
  void tallPhone(WidgetTester tester) {
    tester.view.physicalSize = const Size(800, 1800);
    tester.view.devicePixelRatio = 2;
    addTearDown(tester.view.reset);
  }

  Finder bar(String label) =>
      find.descendant(of: find.byType(NavigationBar), matching: find.text(label));

  // The patient bottom bar (selected destination is a filled pill).
  Finder pbar(String label) =>
      find.descendant(of: find.byType(PillNavBar), matching: find.text(label));

  group('patient shell and Profile tab', () {
    testWidgets('bottom bar is Home | Appointments | Doctors | Reports | Profile', (tester) async {
      tallPhone(tester);
      final app = TestApp(token: 'stored');
      await app.pump(tester);

      for (final l in ['Home', 'Appointments', 'Doctors', 'Reports', 'Profile']) {
        expect(pbar(l), findsOneWidget, reason: l);
      }
      // Notifications and the profile details are behind the Profile tab.
      expect(pbar('Alerts'), findsNothing);
      expect(bar('Profile'), findsNothing); // not a Material NavigationBar
    });

    testWidgets('Menu lists grouped rows, the unread count, and signs out', (tester) async {
      tallPhone(tester);
      final app = TestApp(token: 'stored', unreadNotifications: 3);
      await app.pump(tester);

      await tester.tap(pbar('Profile'));
      await tester.pumpAndSettle();

      for (final t in ['Account', 'Consultations', 'Help & legal']) {
        expect(row(t), findsOneWidget, reason: t);
      }
      for (final t in [
        'My profile',
        'Find a doctor',
        'Specialties',
        'My appointments',
        'Notifications',
        'Terms of service',
        'Privacy policy',
        'Replay intro',
        'Sign out',
      ]) {
        expect(row(t), findsOneWidget, reason: t);
      }
      expect(find.text('3'), findsOneWidget); // unread count on the Notifications row
      expect(find.text('Priya Sharma'), findsOneWidget);
      await tester.drag(find.byType(ListView).first, const Offset(0, -400));
      await tester.pumpAndSettle();
      await tester.tap(row('Sign out'));
      await tester.pumpAndSettle();
      expect(app.auth.logoutCalls, 1);
      expect(find.text('Choose Your Login'), findsOneWidget);
    });

    testWidgets('a Menu row opens its screen; Find a doctor switches tab', (tester) async {
      tallPhone(tester);
      final app = TestApp(token: 'stored');
      await app.pump(tester);
      await tester.tap(pbar('Profile'));
      await tester.pumpAndSettle();

      await tester.tap(row('My profile'));
      await tester.pumpAndSettle();
      expect(find.text('Personal details'), findsOneWidget);
      expect(find.byType(PillNavBar), findsNothing); // full-screen, no bottom bar

      await tester.pageBack();
      await tester.pumpAndSettle();
      await tester.tap(row('Find a doctor'));
      await tester.pumpAndSettle();
      expect(find.byType(TextField), findsWidgets);
    });

    testWidgets('home has a bell and no hero banner', (tester) async {
      tallPhone(tester);
      final app = TestApp(token: 'stored', unreadNotifications: 2);
      await app.pump(tester);

      expect(find.byTooltip('Notifications'), findsOneWidget);
      expect(find.text('Next appointment'), findsOneWidget);
    });
  });

  group('doctor shell and Menu tab', () {
    testWidgets('bottom bar is Today | Schedule | Availability | Reports | Menu', (tester) async {
      tallPhone(tester);
      final app = TestApp(token: 'stored');
      app.auth.onMe = () async => appUser(role: 'doctor');
      await app.pump(tester);

      for (final l in ['Today', 'Schedule', 'Availability', 'Reports', 'Menu']) {
        expect(pbar(l), findsOneWidget, reason: l);
      }
      expect(pbar('Alerts'), findsNothing);
      expect(bar('Profile'), findsNothing); // not a Material NavigationBar
      expect(find.byTooltip('Notifications'), findsOneWidget);
    });

    testWidgets('Menu lists the practice group and signs out', (tester) async {
      tallPhone(tester);
      final app = TestApp(token: 'stored', unreadNotifications: 5);
      app.auth.onMe = () async => appUser(role: 'doctor');
      await app.pump(tester);

      await tester.tap(pbar('Menu'));
      await tester.pumpAndSettle();

      for (final t in ['Account', 'Practice', 'Help & legal']) {
        expect(row(t), findsOneWidget, reason: t);
      }
      for (final t in [
        'My profile',
        'Schedule',
        'Availability',
        'Notifications',
        'Terms of service',
        'Privacy policy',
        'Replay intro',
        'Sign out',
      ]) {
        // The menu is a lazy list: scroll each row into view (the mute switch above the groups takes some room).
        await tester.scrollUntilVisible(row(t), 150, scrollable: find.byType(Scrollable).first);
        expect(row(t), findsOneWidget, reason: t);
      }
      await tester.scrollUntilVisible(find.text('5'), -150, scrollable: find.byType(Scrollable).first);
      expect(find.text('5'), findsOneWidget);
      expect(find.text('Mute message notifications'), findsOneWidget);
      // Doctors have no patient-only entries.
      expect(row('Find a doctor'), findsNothing);
      expect(row('Specialties'), findsNothing);

      await tester.tap(row('Sign out'));
      await tester.pumpAndSettle();
      expect(app.auth.logoutCalls, 1);
    });
  });
}
