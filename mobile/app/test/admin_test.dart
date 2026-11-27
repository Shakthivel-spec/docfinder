import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/harness.dart';

void main() {
  void tallPhone(WidgetTester tester) {
    tester.view.physicalSize = const Size(800, 1800);
    tester.view.devicePixelRatio = 2;
    addTearDown(tester.view.reset);
  }

  Finder bar(String label) =>
      find.descendant(of: find.byType(NavigationBar), matching: find.text(label));

  Future<TestApp> adminApp(
    WidgetTester tester, {
    List<String> permissions = const ['manage_appointments'],
    FakeAdminRepository? admin,
  }) async {
    tallPhone(tester);
    final app = TestApp(token: 'stored', admin: admin);
    app.auth.onMe = () async => appUser(role: 'admin', permissions: permissions);
    app.admin.onDashboard = () async => adminDashboard(
      permissions: permissions,
      upcoming: permissions.contains('manage_appointments') ? [appointmentJson(id: 4, patient: 'Meena Iyer')] : [],
    );
    await app.pump(tester);
    return app;
  }

  group('admin shell', () {
    testWidgets('bottom bar is Dashboard | Appointments | Menu', (tester) async {
      await adminApp(tester);

      for (final l in ['Dashboard', 'Appointments', 'Menu']) {
        expect(bar(l), findsOneWidget, reason: l);
      }
      expect(bar('Schedule'), findsNothing);
    });

    testWidgets('dashboard shows the counts and the upcoming consultations', (tester) async {
      await adminApp(tester);

      expect(find.text('Active doctors'), findsOneWidget);
      expect(find.text('Patients'), findsOneWidget);
      expect(find.text('Upcoming consultations'), findsOneWidget);
      expect(find.text('Meena Iyer'), findsOneWidget);
      expect(find.textContaining('Dr Asha Rao'), findsOneWidget);
    });

    testWidgets('without manage_appointments the dashboard hides appointment details', (tester) async {
      await adminApp(tester, permissions: const []);

      expect(find.text('Active doctors'), findsOneWidget); // counts hold no personal data
      expect(find.text('Meena Iyer'), findsNothing);
      expect(find.textContaining('does not include appointment access'), findsOneWidget);
    });

    testWidgets('a dashboard failure offers a retry', (tester) async {
      tallPhone(tester);
      final app = TestApp(token: 'stored');
      app.auth.onMe = () async => appUser(role: 'admin', permissions: const ['manage_appointments']);
      app.admin.onDashboard = () async => throw const ApiException.network();
      await app.pump(tester);

      expect(find.text('Try again'), findsOneWidget);

      app.admin.onDashboard = () async => adminDashboard();
      await tester.tap(find.text('Try again'));
      await tester.pumpAndSettle();
      expect(find.text('Upcoming consultations'), findsOneWidget);
    });

    testWidgets('Menu shows the account and signs out to the role picker', (tester) async {
      final app = await adminApp(tester);

      await tester.tap(bar('Menu'));
      await tester.pumpAndSettle();
      expect(find.text('priya@example.com'), findsOneWidget);

      await tester.tap(find.text('Sign out'));
      await tester.pumpAndSettle();

      expect(app.auth.logoutCalls, 1);
      expect(find.text('Choose Your Login'), findsOneWidget);
    });
  });

  group('admin appointments', () {
    Future<void> openList(WidgetTester tester) async {
      await tester.tap(bar('Appointments'));
      await tester.pumpAndSettle();
    }

    testWidgets('lists appointments with patient and doctor', (tester) async {
      final admin = FakeAdminRepository()
        ..onAppointments = (_, __, ___) async => Paged(
          items: [Appointment.fromJson(appointmentJson(id: 7, patient: 'Ravi Kumar'))],
          currentPage: 1,
          lastPage: 1,
          total: 1,
        );
      await adminApp(tester, admin: admin);
      await openList(tester);

      expect(find.text('Ravi Kumar'), findsOneWidget);
      expect(find.textContaining('Dr Asha Rao'), findsWidgets);
      expect(admin.appointmentCalls.first.page, 1);
    });

    testWidgets('a status filter reloads from page 1 with that status', (tester) async {
      final admin = FakeAdminRepository();
      await adminApp(tester, admin: admin);
      await openList(tester);
      admin.appointmentCalls.clear();

      // The filter chips scroll sideways; bring the one we want into view first.
      await tester.scrollUntilVisible(
        find.text('Cancelled'),
        100,
        scrollable: find.descendant(of: find.byKey(const Key('status-filters')), matching: find.byType(Scrollable)),
      );
      await tester.ensureVisible(find.text('Cancelled'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Cancelled'));
      await tester.pumpAndSettle();

      expect(admin.appointmentCalls.last.status, AppointmentStatus.cancelled);
      expect(admin.appointmentCalls.last.page, 1);
    });

    testWidgets('searching sends the trimmed query', (tester) async {
      final admin = FakeAdminRepository();
      await adminApp(tester, admin: admin);
      await openList(tester);

      await tester.enterText(find.byType(TextField), '  meena ');
      await tester.testTextInput.receiveAction(TextInputAction.search);
      await tester.pumpAndSettle();

      expect(admin.appointmentCalls.last.query, 'meena');
    });

    testWidgets('loads the next page when the list reaches the end', (tester) async {
      final admin = FakeAdminRepository()
        ..onAppointments = (_, __, page) async => Paged(
          items: [for (var i = 0; i < 12; i++) Appointment.fromJson(appointmentJson(id: page * 100 + i))],
          currentPage: page,
          lastPage: 2,
          total: 24,
        );
      await adminApp(tester, admin: admin);
      await openList(tester);

      await tester.fling(find.byType(Scrollable).last, const Offset(0, -3000), 3000);
      await tester.pumpAndSettle();

      expect(admin.appointmentCalls.map((c) => c.page), containsAll([1, 2]));
    });

    testWidgets('a role without appointment access sees an explanation and no request is made', (tester) async {
      final admin = FakeAdminRepository();
      await adminApp(tester, permissions: const [], admin: admin);
      await openList(tester);

      expect(find.text('No access to appointments'), findsOneWidget);
      expect(admin.appointmentCalls, isEmpty);
    });

    testWidgets('a 403 from the server is shown as a message with retry, not a crash', (tester) async {
      final admin = FakeAdminRepository()
        ..onAppointments = (_, __, ___) async => throw const ApiException(
          statusCode: 403,
          message: 'Your admin account does not have permission for this action.',
        );
      await adminApp(tester, admin: admin);
      await openList(tester);

      expect(find.textContaining('does not have permission'), findsOneWidget);
      expect(find.text('Try again'), findsOneWidget);
    });

    testWidgets('tapping a row opens a read-only detail sheet', (tester) async {
      final admin = FakeAdminRepository()
        ..onAppointments = (_, __, ___) async => Paged(
          items: [Appointment.fromJson(appointmentJson(id: 7, patient: 'Ravi Kumar'))],
          currentPage: 1,
          lastPage: 1,
          total: 1,
        );
      await adminApp(tester, admin: admin);
      await openList(tester);

      await tester.tap(find.text('Ravi Kumar'));
      await tester.pumpAndSettle();

      expect(find.text('APT-7'), findsOneWidget);
      expect(find.textContaining('use the web console'), findsOneWidget);
    });
  });
}
