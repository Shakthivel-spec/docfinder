import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/profile_photo_editor.dart';
import '../../core/providers.dart';
import '../../core/role_theme.dart';
import '../../core/theme.dart';
import '../../core/widgets.dart';
import '../auth/change_password_screen.dart';

/// The doctor's profile is managed by an administrator; doctors can view it and change their password.
class DoctorOwnProfileScreen extends ConsumerWidget {
  const DoctorOwnProfileScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final user = ref.watch(currentUserProvider).valueOrNull;
    final doctor = user?.doctor;

    return Scaffold(
      appBar: AppBar(leading: const AppBackButton(), title: const Text('Profile & settings')),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          SectionCard(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  children: [
                    ProfilePhotoEditor(
                      name: doctor?.displayName ?? user?.name ?? '',
                      url: user?.photoUrl ?? doctor?.photoUrl,
                      radius: 32,
                    ),
                    const SizedBox(width: 14),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            doctor?.displayName ?? user?.name ?? '',
                            style: const TextStyle(
                              fontWeight: FontWeight.w600,
                              fontSize: 15,
                            ),
                          ),
                          Text(
                            doctor?.specialtyName ?? '',
                            style: TextStyle(
                              color: context.palette.brand,
                              fontWeight: FontWeight.w600,
                            ),
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
                const Divider(height: 28),
                InfoRow('Email', user?.email ?? ''),
                if (user?.phone != null) InfoRow('Phone', user!.phone!),
                if (doctor != null) ...[
                  InfoRow('Qualifications', doctor.qualifications),
                  InfoRow('Experience', '${doctor.experienceYears} years'),
                  InfoRow('Session', '${doctor.durationMinutes} minutes'),
                  InfoRow(
                    'Fee',
                    Fmt.money(doctor.consultationFee, doctor.currency),
                  ),
                ],
                InfoRow(
                  'Availability',
                  (user?.canManageAvailability ?? false)
                      ? 'Managed by you'
                      : 'Managed by admin',
                ),
                const SizedBox(height: 8),
                const Text(
                  'To change any of these details, contact an administrator.',
                  style: TextStyle(color: AppTheme.inkMuted, fontSize: 12),
                ),
              ],
            ),
          ),
          const SizedBox(height: 12),
          MenuGroup(
            items: [
              MenuItem(
                icon: Icons.lock_outline_rounded,
                label: 'Change password',
                onTap: () => Navigator.of(context).push(
                  MaterialPageRoute<void>(
                    builder: (_) => const ChangePasswordScreen(),
                  ),
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }
}
