import 'dart:async';

import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import '../shared/check_in_section.dart';
import '../support/support_screens.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../core/providers.dart';
import '../../core/role_theme.dart';
import '../../core/theme.dart';
import '../../core/widgets.dart';
import '../chat/message_button.dart';

class PatientAppointmentScreen extends ConsumerStatefulWidget {
  const PatientAppointmentScreen({super.key, required this.appointmentId});

  final int appointmentId;

  @override
  ConsumerState<PatientAppointmentScreen> createState() =>
      _PatientAppointmentScreenState();
}

class _PatientAppointmentScreenState
    extends ConsumerState<PatientAppointmentScreen> {
  Timer? _poll;
  bool _cancelling = false;

  @override
  void initState() {
    super.initState();
    // Re-check join eligibility so the Join button enables itself when the window opens.
    _poll = Timer.periodic(
      const Duration(seconds: 30),
      (_) => ref.invalidate(patientAppointmentProvider(widget.appointmentId)),
    );
  }

  @override
  void dispose() {
    _poll?.cancel();
    super.dispose();
  }

  Future<void> _cancel(Appointment a) async {
    final result = await confirmDialog(
      context,
      title: 'Cancel this appointment?',
      message: 'This releases your time slot. This can\'t be undone.',
      confirmLabel: 'Yes, cancel appointment',
      reasonLabel: 'Reason (optional)',
    );
    if (result == null || !mounted) return;
    setState(() => _cancelling = true);
    try {
      await ref
          .read(patientAppointmentsProvider)
          .cancel(a.id, reason: result.reason);
      ref.invalidate(patientAppointmentProvider(a.id));
      if (mounted) showSnack(context, 'Your appointment has been cancelled.');
    } catch (e) {
      if (mounted) showSnack(context, errorMessage(e), error: true);
      // The rules may have changed since the screen loaded (deadline passed): show fresh state.
      ref.invalidate(patientAppointmentProvider(a.id));
    } finally {
      if (mounted) setState(() => _cancelling = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final value = ref.watch(patientAppointmentProvider(widget.appointmentId));

    return Scaffold(
      appBar: AppBar(leading: const AppBackButton(), title: const Text('Appointment')),
      body: AsyncView<Appointment>(
        value: value,
        onRetry: () =>
            ref.invalidate(patientAppointmentProvider(widget.appointmentId)),
        loading: const DetailSkeleton(),
        builder: (a) {
          final start = a.startsAt.toIst();
          final end = a.endsAt.toIst();
          return RefreshIndicator(
            onRefresh: () async => ref.invalidate(
              patientAppointmentProvider(widget.appointmentId),
            ),
            child: ListView(
              padding: const EdgeInsets.all(16),
              children: [
                if (a.awaitingPayment) ...[
                  _PaymentDueCard(appointment: a),
                  const SizedBox(height: 12),
                ],
                if (a.delayed && a.status.isActive) ...[
                  _DelayCard(appointment: a),
                  const SizedBox(height: 12),
                ],
                SectionCard(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        children: [
                          PersonAvatar(
                              name: a.doctor?.name ?? 'Doctor',
                              url: a.doctor?.photoUrl,
                              radius: 24),
                          const SizedBox(width: 12),
                          Expanded(
                            child: Text(
                              a.doctor?.name ?? 'Doctor',
                              style: const TextStyle(
                                fontWeight: FontWeight.w600,
                                fontSize: 15,
                              ),
                            ),
                          ),
                          StatusBadge(
                            label: a.overdue ? a.lifecycleLabel : a.statusLabel,
                            badge: a.overdue ? 'amber' : a.statusBadge,
                          ),
                        ],
                      ),
                      if (a.doctor?.specialty != null)
                        Text(
                          a.doctor!.specialty!,
                          style: TextStyle(
                            color: context.palette.brand,
                            fontWeight: FontWeight.w600,
                          ),
                        ),
                      const Divider(height: 28),
                      InfoRow('Date', Fmt.date(start)),
                      InfoRow('Time', Fmt.timeRange(start, end)),
                      InfoRow('Type', a.mode.label),
                      InfoRow('Duration', '${a.durationMinutes} minutes'),
                      InfoRow('Fee', Fmt.money(a.feeAmount, a.currency)),
                      InfoRow('Reference', a.reference),
                      if (a.patientNote != null)
                        InfoRow('Your note', a.patientNote!),
                      if (a.outcome != null)
                        InfoRow('Outcome', a.outcome!.label),
                      if (a.cancellationReason != null)
                        InfoRow('Cancelled', a.cancellationReason!),
                    ],
                  ),
                ),
                if (a.isVideo && a.join != null) ...[
                  const SizedBox(height: 12),
                  _JoinCard(
                    appointment: a,
                    onChanged: () => ref.invalidate(patientAppointmentProvider(widget.appointmentId)),
                  ),
                ],
                if (MessageButton.offeredFor(a)) ...[
                  const SizedBox(height: 12),
                  MessageButton(
                    appointment: a,
                    otherName: a.doctor?.name ?? 'your doctor',
                    asDoctor: false,
                  ),
                ],
                if (a.isActive) ...[
                  const SizedBox(height: 12),
                  SectionCard(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        const Text(
                          'Manage',
                          style: TextStyle(fontWeight: FontWeight.w600),
                        ),
                        const SizedBox(height: 12),
                        BusyButton(
                          label: 'Reschedule',
                          secondary: true,
                          onPressed: a.actions.canReschedule
                              ? () => context.push(
                                  '/patient/appointment/${a.id}/reschedule',
                                )
                              : null,
                        ),
                        if (!a.actions.canReschedule &&
                            a.actions.rescheduleBlockedReason != null)
                          Padding(
                            padding: const EdgeInsets.only(top: 6),
                            child: Text(
                              a.actions.rescheduleBlockedReason!,
                              style: const TextStyle(
                                fontSize: 12,
                                color: AppTheme.inkMuted,
                              ),
                            ),
                          ),
                        const SizedBox(height: 10),
                        BusyButton(
                          label: 'Cancel appointment',
                          secondary: true,
                          busy: _cancelling,
                          onPressed: a.actions.canCancel
                              ? () => _cancel(a)
                              : null,
                        ),
                        const SizedBox(height: 10),
                        // Support, right beside Reschedule / Cancel: a time change or cancellation help from our team.
                        SupportButton(appointmentId: a.id, category: 'reschedule'),
                        if (!a.actions.canCancel &&
                            a.actions.cancelBlockedReason != null)
                          Padding(
                            padding: const EdgeInsets.only(top: 6),
                            child: Text(
                              a.actions.cancelBlockedReason!,
                              style: const TextStyle(
                                fontSize: 12,
                                color: AppTheme.inkMuted,
                              ),
                            ),
                          ),
                      ],
                    ),
                  ),
                ],
                if (a.timeline.isNotEmpty) ...[
                  const SizedBox(height: 12),
                  SectionCard(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        const Text(
                          'Status history',
                          style: TextStyle(fontWeight: FontWeight.w600),
                        ),
                        const SizedBox(height: 10),
                        for (final e in a.timeline)
                          Padding(
                            padding: const EdgeInsets.symmetric(vertical: 5),
                            child: Row(
                              children: [
                                Icon(
                                  Icons.circle,
                                  size: 8,
                                  color: context.palette.brand,
                                ),
                                const SizedBox(width: 10),
                                Expanded(
                                  child: Text(
                                    _label(e),
                                    style: const TextStyle(
                                      fontWeight: FontWeight.w600,
                                    ),
                                  ),
                                ),
                                Text(
                                  Fmt.dateTime(e.at.toIst()),
                                  style: const TextStyle(
                                    fontSize: 11,
                                    color: AppTheme.inkMuted,
                                  ),
                                ),
                              ],
                            ),
                          ),
                      ],
                    ),
                  ),
                ],
              ],
            ),
          );
        },
      ),
    );
  }

  String _label(TimelineEvent e) {
    String nice(String s) => s.isEmpty
        ? s
        : '${s[0].toUpperCase()}${s.substring(1).replaceAll('_', ' ')}';
    return e.to == null ? nice(e.event) : '${nice(e.event)} → ${nice(e.to!)}';
  }
}

class _JoinCard extends StatelessWidget {
  const _JoinCard({required this.appointment, required this.onChanged});

  final Appointment appointment;
  final VoidCallback onChanged;

  @override
  Widget build(BuildContext context) {
    final join = appointment.join!;
    return SectionCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Icon(Icons.videocam_rounded, color: context.palette.brand),
              const SizedBox(width: 8),
              const Text(
                'Video consultation',
                style: TextStyle(fontWeight: FontWeight.w600),
              ),
            ],
          ),
          const SizedBox(height: 8),
          if (join.canJoin)
            const Text(
              'Your room is open. Make sure your camera and microphone are ready.',
              style: TextStyle(color: AppTheme.inkSoft),
            )
          else
            Text(
              join.reason ?? 'Not available right now.',
              style: const TextStyle(color: AppTheme.inkSoft),
            ),
          if (!join.canJoin && appointment.isActive && join.videoConfigured)
            Padding(
              padding: const EdgeInsets.only(top: 6),
              child: Text(
                'Room opens ${Fmt.time(join.opensAt.toIst())} · closes ${Fmt.time(join.closesAt.toIst())} ${Ist.label}',
                style: const TextStyle(fontSize: 12, color: AppTheme.inkMuted),
              ),
            ),
          CheckInSection(appointment: appointment, otherLabel: 'Doctor', onChanged: onChanged),
          const SizedBox(height: 12),
          BusyButton(
            label: 'Join consultation',
            icon: Icons.videocam_rounded,
            onPressed: join.canJoin
                ? () => context.push(
                    '/room/${appointment.id}',
                    extra: appointment.doctor?.name,
                  )
                : null,
          ),
        ],
      ),
    );
  }
}


/// A held appointment: the slot is reserved but not confirmed until the payment is verified.
class _PaymentDueCard extends StatelessWidget {
  const _PaymentDueCard({required this.appointment});

  final Appointment appointment;

  @override
  Widget build(BuildContext context) {
    final left = appointment.expiresAt?.difference(DateTime.now());
    final expired = left != null && left.isNegative;
    return SectionCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(children: [
            const Icon(Icons.payments_outlined, color: AppTheme.warning),
            const SizedBox(width: 10),
            Expanded(
              child: Text(
                expired ? 'The time to pay has passed' : 'Payment pending',
                style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 14),
              ),
            ),
          ]),
          const SizedBox(height: 6),
          Text(
            expired
                ? 'This slot was released. Please choose a time again.'
                : 'Your slot is held${left == null ? '' : ' for ${Fmt.duration(left)}'}. It is confirmed once your payment of ${Fmt.money(appointment.feeAmount, appointment.currency)} goes through.',
            style: const TextStyle(color: AppTheme.inkSoft, fontSize: 13),
          ),
          if (!expired) ...[
            const SizedBox(height: 12),
            BusyButton(
              label: 'Complete payment',
              icon: Icons.lock_outline_rounded,
              onPressed: () => context.push('/patient/appointment/${appointment.id}/pay'),
            ),
          ],
        ],
      ),
    );
  }
}

/// The doctor is running late for this appointment: say so plainly and offer to wait or to pick another time.
class _DelayCard extends StatelessWidget {
  const _DelayCard({required this.appointment});

  final Appointment appointment;

  @override
  Widget build(BuildContext context) {
    final eta = appointment.estimatedStartAt;
    return SectionCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Row(children: [
            Icon(Icons.schedule_rounded, color: AppTheme.warning),
            SizedBox(width: 10),
            Expanded(
              child: Text('Your doctor is running late',
                  style: TextStyle(fontWeight: FontWeight.w600, fontSize: 14)),
            ),
          ]),
          const SizedBox(height: 6),
          Text(
            eta != null
                ? 'The previous consultation is taking longer than planned. You should be seen around ${Fmt.time(eta.toIst())}.'
                : 'The previous consultation is taking longer than planned. We will update this as soon as your doctor has an estimate.',
            style: const TextStyle(color: AppTheme.inkSoft, fontSize: 13),
          ),
          const SizedBox(height: 12),
          Row(children: [
            Expanded(
              child: BusyButton(
                label: 'Choose another time',
                secondary: true,
                onPressed: appointment.actions.canReschedule
                    ? () => context.push('/patient/appointment/${appointment.id}/reschedule')
                    : null,
              ),
            ),
          ]),
          const SizedBox(height: 6),
          const Text('Or just stay: you will be called when your doctor is ready.',
              style: TextStyle(color: AppTheme.inkMuted, fontSize: 12)),
        ],
      ),
    );
  }
}