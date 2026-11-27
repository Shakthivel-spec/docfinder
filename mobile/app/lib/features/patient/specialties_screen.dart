import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../core/providers.dart';
import '../../core/widgets.dart';

class SpecialtiesScreen extends ConsumerWidget {
  const SpecialtiesScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final value = ref.watch(specialtiesProvider);
    return Scaffold(
      appBar: AppBar(leading: const AppBackButton(), title: const Text('Specialties')),
      body: AsyncView(
        value: value,
        onRetry: () => ref.invalidate(specialtiesProvider),
        builder: (list) {
          if (list.isEmpty) {
            return const EmptyState(
              icon: Icons.category_rounded,
              title: 'No specialties yet',
              message: 'Please check back soon.',
            );
          }
          return RefreshIndicator(
            onRefresh: () async => ref.invalidate(specialtiesProvider),
            child: ListView(
              padding: const EdgeInsets.all(16),
              children: [
                MenuGroup(
                  items: [
                    for (final s in list)
                      MenuItem(
                        icon: specialtyIcon(s.icon),
                        label: s.name,
                        detail:
                            '${s.doctorsCount} ${s.doctorsCount == 1 ? 'doctor' : 'doctors'}',
                        onTap: () {
                          ref.read(doctorFilterProvider.notifier).state =
                              DoctorFilter.empty.withSpecialty(s.id);
                          context.go('/patient/doctors');
                        },
                      ),
                  ],
                ),
              ],
            ),
          );
        },
      ),
    );
  }
}
