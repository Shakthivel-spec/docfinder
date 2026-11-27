import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import 'package:doctor_core/doctor_core.dart';

import '../../core/app_drawer.dart';
import '../../core/providers.dart';
import '../../core/theme.dart';
import '../../core/widgets.dart';
import '../../push/push_service.dart';
import '../chat/chat_list_screen.dart';
import '../support/support_screens.dart';

/// Bottom navigation for patients: Home | Appointments | Doctors | Reports | Profile.
/// Notifications, the profile details and the legal pages live behind the Profile tab.
class PatientShell extends ConsumerStatefulWidget {
  const PatientShell({super.key, required this.shell});

  final StatefulNavigationShell shell;

  @override
  ConsumerState<PatientShell> createState() => _PatientShellState();
}

class _PatientShellState extends ConsumerState<PatientShell> {
  final _scaffoldKey = GlobalKey<ScaffoldState>();

  @override
  void initState() {
    super.initState();
    ref.read(pushServiceProvider).registerIfEnabled();
  }

  @override
  Widget build(BuildContext context) {
    final unread = ref.watch(unreadNotificationsProvider).valueOrNull ?? 0;
    return Scaffold(
      key: _scaffoldKey,
      drawer: const _PatientDrawer(),
      body: ShellDrawerScope(
        scaffoldKey: _scaffoldKey,
        child: PopScope(
          canPop: widget.shell.currentIndex == 0,
          onPopInvokedWithResult: (didPop, _) {
            if (!didPop) widget.shell.goBranch(0);
          },
          child: widget.shell,
        ),
      ),
      bottomNavigationBar: GlassBottomBar(
        child: PillNavBar(
          selectedIndex: widget.shell.currentIndex,
          onSelected: (i) => widget.shell.goBranch(
            i,
            initialLocation: i == widget.shell.currentIndex,
          ),
          items: [
            const PillNavItem(
              icon: Icon(Icons.home_outlined),
              selectedIcon: Icon(Icons.home_rounded),
              label: 'Home',
            ),
            const PillNavItem(
              icon: Icon(Icons.event_outlined),
              selectedIcon: Icon(Icons.event_rounded),
              label: 'Appointments',
            ),
            const PillNavItem(
              icon: Icon(Icons.groups_outlined),
              selectedIcon: Icon(Icons.groups_rounded),
              label: 'Doctors',
            ),
            const PillNavItem(
              icon: Icon(Icons.description_outlined),
              selectedIcon: Icon(Icons.description_rounded),
              label: 'Reports',
            ),
            PillNavItem(
              icon: _ProfileIcon(unread: unread),
              selectedIcon: _ProfileIcon(unread: unread),
              label: 'Profile',
            ),
          ],
        ),
      ),
    );
  }
}

class _ProfileIcon extends StatelessWidget {
  const _ProfileIcon({required this.unread});

  final int unread;

  @override
  Widget build(BuildContext context) => Semantics(
        label: unread > 0 ? '$unread unread notifications' : null,
        child: Badge(
          isLabelVisible: unread > 0,
          smallSize: 8,
          backgroundColor: AppTheme.danger,
          child: const Icon(Icons.person_outline_rounded),
        ),
      );
}

/// The side menu: every destination of the app, each with its own coloured icon.
class _PatientDrawer extends ConsumerWidget {
  const _PatientDrawer();

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final unread = ref.watch(unreadNotificationsProvider).valueOrNull ?? 0;
    return AppDrawer(
      subtitle: 'Patient',
      entries: [
        const DrawerEntry(icon: Icons.home_rounded, label: 'Home', color: Color(0xFF2563EB), path: '/patient'),
        const DrawerEntry(icon: Icons.search_rounded, label: 'Find a doctor', color: Color(0xFF0B7F76), path: '/patient/doctors'),
        const DrawerEntry(icon: Icons.category_rounded, label: 'Specialties', color: Color(0xFF7C3AED), path: '/patient/specialties', push: true),
        const DrawerEntry(icon: Icons.event_available_rounded, label: 'My appointments', color: Color(0xFFEA580C), path: '/patient/appointments'),
        const DrawerEntry(icon: Icons.description_rounded, label: 'Reports', color: Color(0xFF0891B2), path: '/patient/reports'),
        DrawerEntry(icon: Icons.chat_bubble_rounded, label: 'Messages', color: const Color(0xFFDB2777), path: '/patient/chat', push: true, badge: ref.watch(chatUnreadProvider).valueOrNull ?? 0),
        DrawerEntry(icon: Icons.support_agent_rounded, label: 'Support', color: const Color(0xFF16A34A), path: '/patient/support', push: true, badge: ref.watch(supportUnreadProvider).valueOrNull ?? 0),
        DrawerEntry(icon: Icons.notifications_rounded, label: 'Notifications', color: const Color(0xFFDC2626), path: '/patient/notifications', push: true, badge: unread),
        const DrawerEntry(icon: Icons.person_rounded, label: 'My profile', color: Color(0xFF4F46E5), path: '/patient/profile', push: true),
        const DrawerEntry(icon: Icons.description_outlined, label: 'Terms of service', color: Color(0xFF64748B), path: Routes.terms, push: true),
        const DrawerEntry(icon: Icons.privacy_tip_rounded, label: 'Privacy policy', color: Color(0xFF64748B), path: Routes.privacy, push: true),
        const DrawerEntry(icon: Icons.slideshow_rounded, label: 'Replay intro', color: Color(0xFFD97706), path: Routes.tour, push: true),
        DrawerEntry(
          icon: Icons.logout_rounded,
          label: 'Sign out',
          color: Colors.red,
          destructive: true,
          onTap: () => ref.read(sessionProvider).signOut(deviceToken: ref.read(pushServiceProvider).token),
        ),
      ],
    );
  }
}
