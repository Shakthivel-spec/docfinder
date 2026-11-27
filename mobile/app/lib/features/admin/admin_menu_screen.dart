import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../core/providers.dart';
import '../../core/theme.dart';
import '../../core/widgets.dart';

/// The admin's menu tab: account, the sections they can see, help and sign out.
class AdminMenuScreen extends ConsumerWidget {
  const AdminMenuScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final user = ref.watch(currentUserProvider).valueOrNull;
    final permissions = user?.permissions ?? const <String>[];

    return Scaffold(
      appBar: AppBar(leading: const AppBackButton(), title: const Text('Menu')),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(16, 4, 16, 24),
        children: [
          MenuHeader(name: user?.name ?? '', email: user?.email ?? ''),
          MenuGroup(
            title: 'Sections',
            items: [
              MenuItem(
                icon: Icons.dashboard_outlined,
                label: 'Dashboard',
                onTap: () => context.go(Routes.adminHome),
              ),
              MenuItem(
                icon: Icons.event_outlined,
                label: 'Appointments',
                detail: permissions.contains('manage_appointments')
                    ? null
                    : 'No access',
                onTap: () => context.go('${Routes.adminHome}/appointments'),
              ),
            ],
          ),
          MenuGroup(
            title: 'Help & legal',
            items: [
              MenuItem(
                icon: Icons.description_outlined,
                label: 'Terms of service',
                onTap: () => context.push(Routes.terms),
              ),
              MenuItem(
                icon: Icons.privacy_tip_outlined,
                label: 'Privacy policy',
                onTap: () => context.push(Routes.privacy),
              ),
            ],
          ),
          const SizedBox(height: 18),
          MenuGroup(
            items: [
              MenuItem(
                icon: Icons.logout_rounded,
                label: 'Sign out',
                destructive: true,
                onTap: () => ref.read(sessionProvider).signOut(),
              ),
            ],
          ),
          const Padding(
            padding: EdgeInsets.fromLTRB(4, 14, 4, 0),
            child: Text(
              'The app shows a read-only view. Doctors, patients, settings and appointment changes are managed in the web console.',
              style: TextStyle(color: AppTheme.inkMuted, fontSize: 12),
            ),
          ),
        ],
      ),
    );
  }
}
