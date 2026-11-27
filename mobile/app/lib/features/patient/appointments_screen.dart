import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:doctor_core/doctor_core.dart';

import '../../core/providers.dart';
import '../../core/widgets.dart';
import '../shared/paged_appointments.dart';
import '../../core/app_drawer.dart';

/// Upcoming appointments and consultation history.
class AppointmentsScreen extends ConsumerWidget {
  const AppointmentsScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final repo = ref.watch(patientAppointmentsProvider);

    return DefaultTabController(
      length: 2,
      child: Scaffold(
        appBar: AppBar(
          leading: const AppBackButton(),
          title: const Text('Appointments'),
          actions: const [AppMenuButton()],
          bottom: const TabBar(
            tabs: [
              Tab(text: 'Upcoming'),
              Tab(text: 'History'),
            ],
          ),
        ),
        body: TabBarView(
          children: [
            PagedAppointments(
              loader: (page) =>
                  repo.list(scope: AppointmentScope.upcoming, page: page),
              onOpen: (a) => context.push('/patient/appointment/${a.id}'),
              emptyTitle: 'Nothing scheduled',
              emptyMessage: 'Book a consultation and it will show up here.',
              emptyAction: FilledButton(
                onPressed: () => context.go('/patient/doctors'),
                child: const Text('Find a doctor'),
              ),
            ),
            PagedAppointments(
              loader: (page) => repo.history(page: page),
              onOpen: (a) => context.push('/patient/appointment/${a.id}'),
              emptyTitle: 'No past consultations yet',
              emptyMessage:
                  'Completed, cancelled and missed appointments appear here.',
            ),
          ],
        ),
      ),
    );
  }
}
