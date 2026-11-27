import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../core/providers.dart';
import '../../core/theme.dart';
import '../../core/widgets.dart';

class BookingSuccessScreen extends ConsumerWidget {
  const BookingSuccessScreen({super.key, required this.appointmentId});

  final int appointmentId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final value = ref.watch(patientAppointmentProvider(appointmentId));
    return Scaffold(
      body: SoftBackdrop(
        child: SafeArea(
          child: AsyncView<Appointment>(
            value: value,
            onRetry: () =>
                ref.invalidate(patientAppointmentProvider(appointmentId)),
            loading: const DetailSkeleton(),
            builder: (a) {
              final start = a.startsAt.toIst();
              final pending = a.status == AppointmentStatus.pendingPayment;
              return ListView(
                padding: const EdgeInsets.all(24),
                children: [
                  const SizedBox(height: 24),
                  const Center(
                    child: FloatingBadge(
                      child: ClayIconTile(
                        icon: Icons.check_rounded,
                        tint: AppTheme.clayMint,
                        color: AppTheme.success,
                        size: 88,
                      ),
                    ),
                  ),
                  const SizedBox(height: 18),
                  Text(
                    pending ? 'Slot reserved' : 'You\'re booked',
                    textAlign: TextAlign.center,
                    style: Theme.of(context)
                        .textTheme
                        .headlineSmall
                        ?.copyWith(fontWeight: FontWeight.w600),
                  ),
                  const SizedBox(height: 6),
                  Text(
                    pending
                        ? 'Pay before the reservation expires to confirm.'
                        : 'We\'ll remind you before the session.',
                    textAlign: TextAlign.center,
                    style: const TextStyle(color: AppTheme.inkSoft),
                  ),
                  const SizedBox(height: 24),
                  SectionCard(
                    child: Column(
                      children: [
                        Row(
                          children: [
                            Expanded(
                              child: Text(
                                a.doctor?.name ?? '',
                                style: const TextStyle(
                                  fontWeight: FontWeight.w600,
                                  fontSize: 14,
                                ),
                              ),
                            ),
                            StatusBadge(
                              label: a.statusLabel,
                              badge: a.statusBadge,
                            ),
                          ],
                        ),
                        const Divider(height: 24),
                        InfoRow('When', Fmt.dateTime(start)),
                        InfoRow('Type', a.mode.label),
                        InfoRow('Reference', a.reference),
                      ],
                    ),
                  ),
                  const SizedBox(height: 24),
                  BusyButton(
                    label: 'View appointment',
                    onPressed: () => context.go('/patient/appointment/${a.id}'),
                  ),
                  const SizedBox(height: 10),
                  BusyButton(
                    label: 'Back to home',
                    secondary: true,
                    onPressed: () => context.go('/patient'),
                  ),
                ],
              );
            },
          ),
        ),
      ),
    );
  }
}
