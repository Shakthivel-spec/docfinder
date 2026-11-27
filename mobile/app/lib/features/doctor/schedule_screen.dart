import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../core/providers.dart';
import '../../core/widgets.dart';
import '../shared/paged_appointments.dart';
import '../../core/app_drawer.dart';

/// Appointments assigned to the signed-in doctor: Today | Upcoming | Past.
class DoctorScheduleScreen extends ConsumerWidget {
  const DoctorScheduleScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final repo = ref.watch(doctorPortalProvider);

    PagedAppointments list(DoctorScope scope, String title, String message) =>
        PagedAppointments(
          showPatient: true,
          loader: (page) => repo.appointments(scope: scope, page: page),
          onOpen: (a) => context.push('/doctor/appointment/${a.id}'),
          emptyTitle: title,
          emptyMessage: message,
        );

    return DefaultTabController(
      length: 3,
      child: Scaffold(
        appBar: AppBar(
          leading: const AppBackButton(),
          title: const Text('Schedule'),
          actions: const [AppMenuButton()],
          bottom: const TabBar(
            tabs: [
              Tab(text: 'Today'),
              Tab(text: 'Upcoming'),
              Tab(text: 'Past'),
            ],
          ),
        ),
        body: TabBarView(
          children: [
            list(
              DoctorScope.today,
              'No sessions today',
              'Appointments scheduled for today appear here.',
            ),
            list(
              DoctorScope.upcoming,
              'No upcoming appointments',
              'When patients book you, sessions appear here.',
            ),
            list(
              DoctorScope.past,
              'No past appointments',
              'Completed and cancelled sessions appear here.',
            ),
          ],
        ),
      ),
    );
  }
}
