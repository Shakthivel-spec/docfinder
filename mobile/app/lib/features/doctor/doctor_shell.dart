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

/// Bottom navigation for doctors: Today | Schedule | Availability | Reports | Menu.
/// Notifications, profile and the legal pages live behind the Menu tab.
class DoctorShell extends ConsumerStatefulWidget {
  const DoctorShell({super.key, required this.shell});

  final StatefulNavigationShell shell;

  @override
  ConsumerState<DoctorShell> createState() => _DoctorShellState();
}

class _DoctorShellState extends ConsumerState<DoctorShell> {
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
      drawer: const _DoctorDrawer(),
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
              icon: Icon(Icons.today_outlined),
              selectedIcon: Icon(Icons.today_rounded),
              label: 'Today',
            ),
            const PillNavItem(
              icon: Icon(Icons.event_outlined),
              selectedIcon: Icon(Icons.event_rounded),
              label: 'Schedule',
            ),
            const PillNavItem(
              icon: Icon(Icons.schedule_outlined),
              selectedIcon: Icon(Icons.schedule_rounded),
              label: 'Availability',
            ),
            const PillNavItem(
              icon: Icon(Icons.description_outlined),
              selectedIcon: Icon(Icons.description_rounded),
              label: 'Reports',
            ),
            PillNavItem(
              icon: _MenuIcon(unread: unread),
              selectedIcon: _MenuIcon(unread: unread),
              label: 'Menu',
            ),
          ],
        ),
      ),
    );
  }
}

class _MenuIcon extends StatelessWidget {
  const _MenuIcon({required this.unread});

  final int unread;

  @override
  Widget build(BuildContext context) => Semantics(
        label: unread > 0 ? '$unread unread notifications' : null,
        child: Badge(
          isLabelVisible: unread > 0,
          smallSize: 8,
          backgroundColor: AppTheme.danger,
          child: const Icon(Icons.menu_rounded),
        ),
      );
}

/// The side menu: every destination of the app, each with its own coloured icon.
class _DoctorDrawer extends ConsumerWidget {
  const _DoctorDrawer();

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final user = ref.watch(currentUserProvider).valueOrNull;
    final unread = ref.watch(unreadNotificationsProvider).valueOrNull ?? 0;
    return AppDrawer(
      subtitle: user?.doctor?.specialtyName ?? 'Doctor',
      entries: [
        const DrawerEntry(icon: Icons.today_rounded, label: 'Today', color: Color(0xFF2563EB), path: '/doctor'),
        const DrawerEntry(icon: Icons.event_rounded, label: 'Schedule', color: Color(0xFFEA580C), path: '/doctor/schedule'),
        const DrawerEntry(icon: Icons.schedule_rounded, label: 'Availability', color: Color(0xFF0B7F76), path: '/doctor/availability'),
        const DrawerEntry(icon: Icons.description_rounded, label: 'Reports', color: Color(0xFF0891B2), path: '/doctor/reports'),
        DrawerEntry(icon: Icons.chat_bubble_rounded, label: 'Messages', color: const Color(0xFFDB2777), path: '/doctor/chat', push: true, badge: ref.watch(chatUnreadProvider).valueOrNull ?? 0),
        DrawerEntry(icon: Icons.support_agent_rounded, label: 'Support', color: const Color(0xFF16A34A), path: '/doctor/support', push: true, badge: ref.watch(supportUnreadProvider).valueOrNull ?? 0),
        DrawerEntry(icon: Icons.notifications_rounded, label: 'Notifications', color: const Color(0xFFDC2626), path: '/doctor/notifications', push: true, badge: unread),
        const DrawerEntry(icon: Icons.person_rounded, label: 'My profile', color: Color(0xFF4F46E5), path: '/doctor/profile', push: true),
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
