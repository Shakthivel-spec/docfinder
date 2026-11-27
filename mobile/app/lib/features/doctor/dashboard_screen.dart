import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../core/providers.dart';
import '../../core/role_theme.dart';
import '../../core/theme.dart';
import '../../core/widgets.dart';
import '../../core/app_drawer.dart';

/// Today: counts, the day's appointments, and a short menu. A plain list, no banner.
class DoctorDashboardScreen extends ConsumerWidget {
  const DoctorDashboardScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final user = ref.watch(currentUserProvider).valueOrNull;
    final value = ref.watch(doctorDashboardProvider);
    final now = Ist.now();

    return Scaffold(
      appBar: AppBar(
        title: Text(
          'Good ${now.hour < 12 ? 'morning' : (now.hour < 17 ? 'afternoon' : 'evening')}, ${user?.firstName ?? ''}',
        ),
        actions: [
          BellAction(onPressed: () => context.push('/doctor/notifications')),
          const AppMenuButton(),
          const SizedBox(width: 4),
        ],
      ),
      body: AsyncView<DoctorDashboard>(
        value: value,
        onRetry: () => ref.invalidate(doctorDashboardProvider),
        loading: const DashboardSkeleton(),
        builder: (d) => RefreshIndicator(
          onRefresh: () async {
            ref.invalidate(doctorDashboardProvider);
            await ref.read(doctorDashboardProvider.future);
          },
          child: ListView(
            padding: const EdgeInsets.fromLTRB(16, 0, 16, 24),
            children: [
              Padding(
                padding: const EdgeInsets.only(top: 4, bottom: 12),
                child: RoleWelcomeCard(
                  kind: RoleKind.doctor,
                  title: user == null ? 'Welcome' : 'Welcome, ${user.name}',
                  subtitle: '${Fmt.date(now)}\n${d.todayCount == 0 ? 'No sessions scheduled today.' : '${d.todayCount} ${d.todayCount == 1 ? 'session' : 'sessions'} today.'}',
                ),
              ),
              SectionCard(
                padding: EdgeInsets.zero,
                child: IntrinsicHeight(
                  child: Row(
                    children: [
                      _Count(label: 'Today', value: d.todayCount),
                      const VerticalDivider(width: 1),
                      _Count(label: 'Upcoming', value: d.upcomingCount),
                      const VerticalDivider(width: 1),
                      _Count(label: 'Completed', value: d.completedCount),
                    ],
                  ),
                ),
              ),
              const SizedBox(height: 8),
              const SectionTitle('Today\'s appointments'),
              if (d.today.isEmpty)
                const SectionCard(
                  child: Text(
                    'No sessions today.',
                    style: TextStyle(color: AppTheme.inkSoft),
                  ),
                )
              else
                for (final a in d.today) ...[
                  AppointmentTile(
                    appointment: a,
                    showPatient: true,
                    onTap: () => context.push('/doctor/appointment/${a.id}'),
                  ),
                  const SizedBox(height: 10),
                ],
              if (d.next != null) ...[
                const SectionTitle('Next up'),
                AppointmentTile(
                  appointment: d.next!,
                  showPatient: true,
                  onTap: () => context.push('/doctor/appointment/${d.next!.id}'),
                ),
              ],
              MenuGroup(
                title: 'Quick menu',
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
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _Count extends StatelessWidget {
  const _Count({required this.label, required this.value});

  final String label;
  final int value;

  @override
  Widget build(BuildContext context) => Expanded(
    child: Padding(
      padding: const EdgeInsets.symmetric(vertical: 14, horizontal: 14),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            '$value',
            style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w600),
          ),
          Text(
            label,
            style: const TextStyle(color: AppTheme.inkSoft, fontSize: 13),
          ),
        ],
      ),
    ),
  );
}
