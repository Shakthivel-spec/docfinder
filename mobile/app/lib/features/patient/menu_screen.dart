import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import '../support/support_screens.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../core/providers.dart';
import '../../core/theme.dart';
import '../../core/widgets.dart';
import '../../push/push_service.dart';
import '../chat/chat_list_screen.dart';
import '../../core/app_drawer.dart';

/// The patient's menu tab: everything that is not a bottom-bar destination, grouped like an admin menu.
class PatientMenuScreen extends ConsumerWidget {
  const PatientMenuScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final user = ref.watch(currentUserProvider).valueOrNull;
    final unread = ref.watch(unreadNotificationsProvider).valueOrNull ?? 0;

    return Scaffold(
      appBar: AppBar(leading: const AppBackButton(), title: const Text('Profile'), actions: const [AppMenuButton()]),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(16, 4, 16, 24),
        children: [
          MenuHeader(
            name: user?.name ?? '',
            email: user?.email ?? '',
            photoUrl: user?.photoUrl,
            onTap: () => context.push('/patient/profile'),
          ),
          MenuGroup(
            title: 'Account',
            items: [
              MenuItem(
                icon: Icons.person_outline_rounded,
                label: 'My profile',
                onTap: () => context.push('/patient/profile'),
              ),
            ],
          ),
          MenuGroup(
            title: 'Consultations',
            items: [
              MenuItem(
                icon: Icons.search_rounded,
                label: 'Find a doctor',
                onTap: () => context.go('/patient/doctors'),
              ),
              MenuItem(
                icon: Icons.category_outlined,
                label: 'Specialties',
                onTap: () => context.push('/patient/specialties'),
              ),
              MenuItem(
                icon: Icons.event_outlined,
                label: 'My appointments',
                onTap: () => context.go('/patient/appointments'),
              ),
            ],
          ),
          MenuGroup(
            title: 'Help & legal',
            items: [
              MenuItem(
                icon: Icons.chat_bubble_outline_rounded,
                label: 'Messages',
                badge: ref.watch(chatUnreadProvider).valueOrNull ?? 0,
                onTap: () => context.push('/patient/chat'),
              ),
              MenuItem(
                icon: Icons.support_agent_rounded,
                label: 'Support',
                badge: ref.watch(supportUnreadProvider).valueOrNull ?? 0,
                onTap: () => context.push('/patient/support'),
              ),
              MenuItem(
                icon: Icons.person_remove_alt_1_rounded,
                label: 'Delete my account',
                onTap: () => context.push('/patient/support/new?category=account_deletion'),
              ),
              MenuItem(
                icon: Icons.notifications_none_rounded,
                label: 'Notifications',
                badge: unread,
                onTap: () => context.push('/patient/notifications'),
              ),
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
              MenuItem(
                icon: Icons.slideshow_rounded,
                label: 'Replay intro',
                onTap: () => context.push(Routes.tour),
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
                onTap: () => ref
                    .read(sessionProvider)
                    .signOut(deviceToken: ref.read(pushServiceProvider).token),
              ),
            ],
          ),
          const Padding(
            padding: EdgeInsets.fromLTRB(4, 14, 4, 0),
            child: Text(
              'This service is not for emergencies. In an emergency call your local emergency number.',
              style: TextStyle(color: AppTheme.inkMuted, fontSize: 12),
            ),
          ),
        ],
      ),
    );
  }
}
