import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';

import 'package:doctor_app/core/widgets.dart';

Widget _app(String initial) {
  Widget page(String name) => Scaffold(
        appBar: AppBar(leading: const AppBackButton(), title: Text(name)),
        body: Text('body-$name'),
      );
  return MaterialApp.router(
    routerConfig: GoRouter(
      initialLocation: initial,
      routes: [
        GoRoute(path: '/patient', builder: (_, __) => page('patient-home')),
        GoRoute(path: '/doctor', builder: (_, __) => page('doctor-home')),
        GoRoute(
            path: '/patient/appointment/:id',
            builder: (_, __) => page('appt')),
        GoRoute(path: '/doctor/appointment/:id', builder: (_, __) => page('dappt')),
      ],
    ),
  );
}

void main() {
  testWidgets('a screen opened with go() (nothing to pop) goes to the patient home',
      (tester) async {
    await tester.pumpWidget(_app('/patient/appointment/7'));
    await tester.pumpAndSettle();
    expect(find.text('body-appt'), findsOneWidget);
    expect(find.byType(BackButton), findsOneWidget);
    await tester.tap(find.byType(BackButton));
    await tester.pumpAndSettle();
    expect(find.text('body-patient-home'), findsOneWidget);
  });

  testWidgets('a doctor screen falls back to the doctor home', (tester) async {
    await tester.pumpWidget(_app('/doctor/appointment/7'));
    await tester.pumpAndSettle();
    await tester.tap(find.byType(BackButton));
    await tester.pumpAndSettle();
    expect(find.text('body-doctor-home'), findsOneWidget);
  });

  testWidgets('when there is a stack it simply pops', (tester) async {
    await tester.pumpWidget(_app('/patient'));
    await tester.pumpAndSettle();
    final ctx = tester.element(find.text('body-patient-home'));
    unawaited(GoRouter.of(ctx).push('/patient/appointment/3'));
    await tester.pumpAndSettle();
    expect(find.text('body-appt'), findsOneWidget);
    await tester.tap(find.byType(BackButton));
    await tester.pumpAndSettle();
    expect(find.text('body-patient-home'), findsOneWidget);
  });
}
