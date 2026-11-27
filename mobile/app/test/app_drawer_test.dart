import 'package:doctor_app/core/app_drawer.dart';
import 'package:doctor_app/core/providers.dart';
import 'package:doctor_app/core/theme.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';

import 'support/harness.dart';

/// The side menu: a hamburger opens it, every destination has its own icon tile, tapping one closes it and navigates.
void main() {
  final key = GlobalKey<ScaffoldState>();
  var signedOut = 0;

  Widget app() {
    final router = GoRouter(routes: [
      GoRoute(
        path: '/',
        builder: (_, __) => Scaffold(
          key: key,
          drawer: AppDrawer(subtitle: 'Patient', entries: [
            const DrawerEntry(icon: Icons.home_rounded, label: 'Home', color: Colors.blue, path: '/'),
            const DrawerEntry(icon: Icons.event_available_rounded, label: 'My appointments', color: Colors.orange, path: '/other'),
            const DrawerEntry(icon: Icons.chat_bubble_rounded, label: 'Messages', color: Colors.pink, path: '/other', push: true, badge: 4),
            DrawerEntry(icon: Icons.logout_rounded, label: 'Sign out', color: Colors.red, destructive: true, onTap: () => signedOut++),
          ]),
          body: ShellDrawerScope(scaffoldKey: key, child: Scaffold(appBar: AppBar(title: const Text('Home page'), actions: const [AppMenuButton()]))),
        ),
      ),
      GoRoute(path: '/other', builder: (_, __) => const Scaffold(body: Text('other page'))),
    ]);
    return ProviderScope(
      overrides: [currentUserProvider.overrideWith((ref) => Stream.value(appUser()))],
      child: MaterialApp.router(theme: AppTheme.light(), routerConfig: router),
    );
  }

  testWidgets('the hamburger opens the menu with an icon tile and a label for every entry, and a count', (tester) async {
    await tester.pumpWidget(app());
    await tester.pumpAndSettle();
    expect(find.text('My appointments'), findsNothing);

    await tester.tap(find.byTooltip('Menu'));
    await tester.pumpAndSettle();

    for (final t in ['Home', 'My appointments', 'Messages', 'Sign out', 'Patient']) {
      expect(find.text(t), findsOneWidget, reason: t);
    }
    expect(find.byIcon(Icons.event_available_rounded), findsOneWidget);
    expect(find.byIcon(Icons.chat_bubble_rounded), findsOneWidget);
    expect(find.text('4'), findsOneWidget);
    expect(find.byTooltip('Close menu'), findsOneWidget);
  });

  testWidgets('tapping an entry closes the menu and goes there; sign out runs its action', (tester) async {
    await tester.pumpWidget(app());
    await tester.pumpAndSettle();

    await tester.tap(find.byTooltip('Menu'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('My appointments'));
    await tester.pumpAndSettle();
    expect(find.text('other page'), findsOneWidget);

    GoRouter.of(tester.element(find.text('other page'))).go('/');
    await tester.pumpAndSettle();
    await tester.tap(find.byTooltip('Menu'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Sign out'));
    await tester.pumpAndSettle();
    expect(signedOut, 1);
    expect(find.text('Sign out'), findsNothing, reason: 'the menu closed');
  });

  testWidgets('a screen outside a shell gets no dead hamburger', (tester) async {
    await tester.pumpWidget(MaterialApp(home: Scaffold(appBar: AppBar(actions: const [AppMenuButton()]))));
    expect(find.byTooltip('Menu'), findsNothing);
  });
}
