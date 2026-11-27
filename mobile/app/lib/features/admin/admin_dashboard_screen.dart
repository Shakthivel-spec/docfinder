import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/providers.dart';
import '../../core/theme.dart';
import '../../core/widgets.dart';
import 'appointment_sheet.dart';

/// Admin home: platform counts and the next consultations. The counts hold no personal data; the appointment
/// rows (patient names) are only returned, and therefore only shown, with the `manage_appointments` permission.
class AdminDashboardScreen extends ConsumerWidget {
  const AdminDashboardScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final value = ref.watch(adminDashboardProvider);

    return Scaffold(
      appBar: AppBar(title: const Text('Dashboard')),
      body: AsyncView<AdminDashboard>(
        value: value,
        onRetry: () => ref.invalidate(adminDashboardProvider),
        loading: const DashboardSkeleton(),
        builder: (d) => RefreshIndicator(
          onRefresh: () async {
            ref.invalidate(adminDashboardProvider);
            await ref.read(adminDashboardProvider.future);
          },
          child: ListView(
            padding: const EdgeInsets.fromLTRB(16, 0, 16, 24),
            children: [
              Padding(
                padding: const EdgeInsets.only(left: 4, bottom: 12),
                child: Text(
                  '${Fmt.date(DateTime.now())}${d.timezone.isEmpty ? '' : ' · ${d.timezone}'}',
                  style: const TextStyle(color: AppTheme.inkSoft),
                ),
              ),
              GridView.count(
                crossAxisCount: 2,
                mainAxisSpacing: 12,
                crossAxisSpacing: 12,
                childAspectRatio: 1.9,
                shrinkWrap: true,
                physics: const NeverScrollableScrollPhysics(),
                children: [
                  _StatTile(
                      label: 'Today',
                      value: d.stats.today,
                      icon: Icons.today_rounded),
                  _StatTile(
                      label: 'Upcoming',
                      value: d.stats.upcoming,
                      icon: Icons.event_rounded),
                  _StatTile(
                      label: 'Active doctors',
                      value: d.stats.activeDoctors,
                      icon: Icons.medical_services_outlined),
                  _StatTile(
                      label: 'Patients',
                      value: d.stats.patients,
                      icon: Icons.groups_outlined),
                  _StatTile(
                      label: 'Completed',
                      value: d.stats.completed,
                      icon: Icons.check_circle_outline_rounded),
                  _StatTile(
                    label: 'Cancelled / no-show',
                    value: d.stats.cancelled + d.stats.noShow,
                    icon: Icons.event_busy_outlined,
                  ),
                ],
              ),
              const SizedBox(height: 12),
              const SectionTitle('Upcoming consultations'),
              if (!d.canSeeAppointments)
                const SectionCard(
                  child: Text(
                    'Your admin role does not include appointment access, so patient and appointment details are hidden.',
                    style: TextStyle(color: AppTheme.inkSoft),
                  ),
                )
              else if (d.upcoming.isEmpty)
                const SectionCard(
                  child: Text('No upcoming consultations.',
                      style: TextStyle(color: AppTheme.inkSoft)),
                )
              else
                for (final a in d.upcoming) ...[
                  AppointmentTile(
                    appointment: a,
                    showPatient: true,
                    subtitle: adminSubtitle(a),
                    onTap: () => showAdminAppointmentSheet(context, a),
                  ),
                  const SizedBox(height: 10),
                ],
            ],
          ),
        ),
      ),
    );
  }
}

class _StatTile extends StatelessWidget {
  const _StatTile(
      {required this.label, required this.value, required this.icon});

  final String label;
  final int value;
  final IconData icon;

  @override
  Widget build(BuildContext context) => SectionCard(
        padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
        child: Row(
          children: [
            Container(
              width: 38,
              height: 38,
              decoration: BoxDecoration(
                  color: AppTheme.brandSoft,
                  borderRadius: BorderRadius.circular(10)),
              child: Icon(icon, size: 20, color: AppTheme.brand),
            ),
            const SizedBox(width: 10),
            Expanded(
              child: Column(
                mainAxisAlignment: MainAxisAlignment.center,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text('$value',
                      style: const TextStyle(
                          fontSize: 17,
                          fontWeight: FontWeight.w700,
                          height: 1.1)),
                  Text(
                    label,
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                    style:
                        const TextStyle(color: AppTheme.inkSoft, fontSize: 12),
                  ),
                ],
              ),
            ),
          ],
        ),
      );
}
