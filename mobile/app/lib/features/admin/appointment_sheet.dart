import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';

import '../../core/theme.dart';
import '../../core/widgets.dart';

/// "Dr X · Cardiology" under the patient's name on admin lists.
String adminSubtitle(Appointment a) {
  final doctor = a.doctor?.name ?? 'Doctor';
  final specialty = a.doctor?.specialty;
  return specialty == null ? doctor : '$doctor · $specialty';
}

/// Read-only detail of one appointment for admins. Changes (cancel, status, payments) stay in the web console.
Future<void> showAdminAppointmentSheet(BuildContext context, Appointment a) {
  final start = a.startsAt.toIst();
  final end = a.endsAt.toIst();
  return showModalBottomSheet<void>(
    context: context,
    showDragHandle: true,
    isScrollControlled: true,
    builder: (_) => SafeArea(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(20, 0, 20, 20),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Expanded(
                  child: Text(a.reference,
                      style: const TextStyle(
                          fontSize: 15, fontWeight: FontWeight.w600)),
                ),
                StatusBadge(label: a.statusLabel, badge: a.statusBadge),
              ],
            ),
            const SizedBox(height: 14),
            InfoRow('Patient', a.patient?.name ?? '-'),
            InfoRow('Doctor', adminSubtitle(a)),
            InfoRow('When',
                '${Fmt.date(start)}, ${Fmt.timeRange(start, end)}'),
            InfoRow('Mode', a.mode.label),
            const SizedBox(height: 8),
            const Text(
              'To change or cancel this appointment, use the web console.',
              style: TextStyle(color: AppTheme.inkMuted, fontSize: 12),
            ),
          ],
        ),
      ),
    ),
  );
}
