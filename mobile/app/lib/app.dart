import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import 'core/app_config.dart';
import 'core/providers.dart';
import 'core/role_theme.dart';
import 'core/theme.dart';
import 'push/push_service.dart';
import 'router.dart';

class DoctorApp extends ConsumerWidget {
  const DoctorApp({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    // The theme follows the role the SERVER issued: doctors get the blue/teal look with medical art, patients the
    // purple/pink look with wellness art, everyone else (signed out) the plain teal. Doctor graphics can therefore
    // never appear on a patient screen or the reverse.
    final role = ref.watch(currentUserProvider.select((u) => u.valueOrNull?.role));

    // Unsent consultation notes are protected patient data: forget them when the doctor signs out.
    ref.listen(currentUserProvider, (previous, next) {
      if (previous?.valueOrNull != null && next.valueOrNull == null) {
        ref.read(noteDraftStoreProvider).clearAll();
      }
    });

    // A tapped push (or in-app notification) asks for a screen; open it once the user is signed in and only if it is
    // one of the allowed destinations for their role.
    void openPending() {
      final user = ref.read(currentUserProvider).valueOrNull;
      final route = safePushRoute(ref.read(pendingPushRouteProvider), user?.role);
      if (route == null) {
        // Unsafe or wrong-role routes are dropped; a not-yet-signed-in user keeps theirs.
        if (user != null && ref.read(pendingPushRouteProvider) != null) {
          ref.read(pendingPushRouteProvider.notifier).state = null;
        }
        return;
      }
      ref.read(pendingPushRouteProvider.notifier).state = null;
      ref.read(routerProvider).push(route);
    }

    ref.listen(pendingPushRouteProvider, (_, __) => openPending());
    ref.listen(currentUserProvider, (_, next) {
      if (next.valueOrNull != null) openPending();
    });

    return MaterialApp.router(
      title: AppConfig.appName,
      debugShowCheckedModeBanner: false,
      theme: AppTheme.light(
        role: switch (role) {
          UserRole.doctor => RoleKind.doctor,
          UserRole.patient => RoleKind.patient,
          _ => RoleKind.neutral,
        },
      ),
      routerConfig: ref.watch(routerProvider),
    );
  }
}
