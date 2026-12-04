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

/// The doctor's menu tab: everything that is not a bottom-bar destination, grouped like an admin menu.
class DoctorMenuScreen extends ConsumerWidget {
  const DoctorMenuScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final user = ref.watch(currentUserProvider).valueOrNull;
    final unread = ref.watch(unreadNotificationsProvider).valueOrNull ?? 0;
    final name = user?.doctor?.displayName ?? user?.name ?? '';

    return Scaffold(
      appBar: AppBar(leading: const AppBackButton(), title: const Text('Menu'), actions: const [AppMenuButton()]),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(16, 4, 16, 24),
        children: [
          MenuHeader(
            name: name,
            email: user?.doctor?.specialtyName ?? user?.email ?? '',
            photoUrl: user?.photoUrl ?? user?.doctor?.photoUrl,
            onTap: () => context.push('/doctor/profile'),
          ),
          MenuGroup(
            title: 'Account',
            items: [
              MenuItem(
                icon: Icons.person_outline_rounded,
                label: 'My profile',
                onTap: () => context.push('/doctor/profile'),
              ),
            ],
          ),
          const _MessageMuteCard(),
          MenuGroup(
            title: 'Practice',
            items: [
              MenuItem(
                icon: Icons.event_outlined,
                label: 'Schedule',
                onTap: () => context.go('/doctor/schedule'),
              ),
              MenuItem(
                icon: Icons.schedule_rounded,
                label: 'Availability',
                onTap: () => context.go('/doctor/availability'),
              ),
              MenuItem(
                icon: Icons.chat_bubble_outline_rounded,
                label: 'Messages',
                badge: ref.watch(chatUnreadProvider).valueOrNull ?? 0,
                onTap: () => context.push('/doctor/chat'),
              ),
              MenuItem(
                icon: Icons.support_agent_rounded,
                label: 'Support',
                badge: ref.watch(supportUnreadProvider).valueOrNull ?? 0,
                onTap: () => context.push('/doctor/support'),
              ),
              MenuItem(
                icon: Icons.person_remove_alt_1_rounded,
                label: 'Delete my account',
                onTap: () => context.push('/doctor/support/new?category=account_deletion'),
              ),
              MenuItem(
                icon: Icons.notifications_none_rounded,
                label: 'Notifications',
                badge: unread,
                onTap: () => context.push('/doctor/notifications'),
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
              'Your profile and fees are managed by the clinic administrator.',
              style: TextStyle(color: AppTheme.inkMuted, fontSize: 12),
            ),
          ),
        ],
      ),
    );
  }
}

/// "Mute message notifications": patients can still write to the doctor (the messages wait in Messages, unread), but the doctor's
/// phone stays quiet. While a video consultation is running the pushes are held back automatically as well.
class _MessageMuteCard extends ConsumerStatefulWidget {
  const _MessageMuteCard();

  @override
  ConsumerState<_MessageMuteCard> createState() => _MessageMuteCardState();
}

class _MessageMuteCardState extends ConsumerState<_MessageMuteCard> {
  bool _busy = false;

  Future<void> _set(bool muted) async {
    setState(() => _busy = true);
    try {
      await ref.read(chatRepositoryProvider).setMessagesMuted(muted);
      ref.invalidate(chatSettingsProvider);
      await ref.read(chatSettingsProvider.future);
    } catch (e) {
      if (mounted) showSnack(context, errorMessage(e), error: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final settings = ref.watch(chatSettingsProvider).valueOrNull;
    final muted = settings?.messagesMuted ?? false;
    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: SectionCard(
        child: SwitchListTile.adaptive(
          contentPadding: EdgeInsets.zero,
          secondary: Icon(muted ? Icons.notifications_off_rounded : Icons.notifications_active_outlined),
          title: const Text('Mute message notifications', style: TextStyle(fontWeight: FontWeight.w600)),
          subtitle: Text(
            muted
                ? 'Patients can still message you. No notification is shown; read them in Messages.'
                : 'Turn on so patient messages do not disturb you. They are still delivered, and notifications are held automatically while you are in a video call.',
            style: const TextStyle(fontSize: 12),
          ),
          value: muted,
          onChanged: settings == null || _busy ? null : _set,
        ),
      ),
    );
  }
}
