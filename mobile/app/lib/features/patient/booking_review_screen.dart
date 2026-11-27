import 'dart:math';

import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../core/providers.dart';
import '../../core/role_theme.dart';
import '../../core/theme.dart';
import '../../core/widgets.dart';
import '../auth/verify_email_sheet.dart';

/// Everything chosen on the doctor screen, passed to the review step in memory.
class BookingDraft {
  const BookingDraft({
    required this.doctor,
    required this.slot,
    required this.mode,
    this.note,
  });

  final Doctor doctor;
  final Slot slot;
  final ConsultationModeOption mode;
  final String? note;
}

class BookingReviewScreen extends ConsumerStatefulWidget {
  const BookingReviewScreen({super.key, required this.draft});

  final BookingDraft draft;

  @override
  ConsumerState<BookingReviewScreen> createState() =>
      _BookingReviewScreenState();
}

class _BookingReviewScreenState extends ConsumerState<BookingReviewScreen> {
  // One key per booking ATTEMPT: a retry after a dropped connection reuses it, so the server returns the
  // appointment it already created instead of booking twice. A new attempt after a conflict gets a new key.
  String _key = _newKey();
  bool _busy = false;

  static String _newKey() {
    final r = Random.secure();
    return List.generate(
      16,
      (_) => r.nextInt(256).toRadixString(16).padLeft(2, '0'),
    ).join();
  }

  Future<void> _confirm() async {
    setState(() => _busy = true);
    final d = widget.draft;
    try {
      final appointment = await ref
          .read(patientAppointmentsProvider)
          .book(
            doctorId: d.doctor.id,
            startsAt: d.slot.startsAt,
            mode: d.mode.value,
            note: d.note,
            idempotencyKey: _key,
          );
      if (!mounted) return;
      // A fee that must be paid first: the slot is only HELD. Go pay; the success screen follows a verified payment.
      context.go(appointment.awaitingPayment
          ? '/patient/appointment/${appointment.id}/pay'
          : '/patient/booking/success/${appointment.id}');
    } on ApiException catch (e) {
      if (!mounted) return;
      if (e.code == 'email_unverified') {
        // Anyone can type any address at sign-up: confirm this one, then carry on with the same booking.
        if (await showVerifyEmailSheet(context) && mounted) await _confirm();
        if (mounted) setState(() => _busy = false);
        return;
      }
      if (e.isSlotConflict || e.code == 'patient_conflict') {
        showSnack(context, e.message, error: true);
        // Back to the doctor screen, which reloads the slot list.
        _key = _newKey();
        context.pop('conflict');
      } else {
        if (e.isNetwork) {
          // The request may or may not have reached the server. The SAME key is kept, so tapping Confirm
          // again returns the appointment if it was created instead of booking a second one.
          showSnack(
            context,
            e.isTimeout
                ? 'The request timed out, so we couldn\'t confirm your booking. Tap Confirm to check again; you won\'t be booked twice.'
                : 'No connection, so we couldn\'t confirm your booking. Tap Confirm to try again; you won\'t be booked twice.',
            error: true,
          );
        } else {
          showSnack(context, e.message, error: true);
          _key = _newKey();
        }
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final d = widget.draft;
    final config = ref.watch(platformConfigProvider).valueOrNull;
    final start = d.slot.startsAt.toIst();
    final end = d.slot.endsAt.toIst();

    return Scaffold(
      appBar: AppBar(leading: const AppBackButton(), title: const Text('Review booking')),
      body: ListView(
        // Bottom room so the floating snackbar never covers the Confirm button.
        padding: const EdgeInsets.fromLTRB(16, 16, 16, 96),
        children: [
          SectionCard(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  children: [
                    PersonAvatar(
                      name: d.doctor.displayName,
                      url: d.doctor.photoUrl,
                      radius: 26,
                    ),
                    const SizedBox(width: 12),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            d.doctor.displayName,
                            style: const TextStyle(
                              fontWeight: FontWeight.w600,
                              fontSize: 14,
                            ),
                          ),
                          Text(
                            d.doctor.specialtyName ?? '',
                            style: TextStyle(color: context.palette.brand),
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
                const Divider(height: 28),
                InfoRow('Date', Fmt.date(start)),
                InfoRow('Time', Fmt.timeRange(start, end)),
                InfoRow('Duration', '${d.doctor.durationMinutes} minutes'),
                InfoRow('Type', d.mode.label),
                InfoRow(
                  'Fee',
                  Fmt.money(d.doctor.consultationFee, d.doctor.currency),
                ),
                if (d.note != null) InfoRow('Your note', d.note!),
              ],
            ),
          ),
          const SizedBox(height: 12),
          SectionCard(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Text(
                  'Cancellation policy',
                  style: TextStyle(fontWeight: FontWeight.w600),
                ),
                const SizedBox(height: 8),
                _Bullet(
                  'Cancel free of charge up to ${config?.cancellationDeadlineHours ?? 24} hours before the start.',
                ),
                _Bullet(
                  'Reschedule up to ${config?.rescheduleDeadlineHours ?? 24} hours before the start.',
                ),
                if (d.mode.isVideo)
                  const _Bullet(
                    'Join from your appointment a few minutes before the start time.',
                  ),
                if (config?.paymentsEnabled ?? false)
                  const _Bullet(
                    'Payment is required to hold this slot; unpaid reservations expire.',
                  ),
              ],
            ),
          ),
          const SizedBox(height: 20),
          BusyButton(
            label: 'Confirm booking',
            busy: _busy,
            onPressed: _confirm,
          ),
          const SizedBox(height: 10),
          BusyButton(
            label: 'Choose a different time',
            secondary: true,
            onPressed: _busy ? null : () => context.pop(),
          ),
        ],
      ),
    );
  }
}

class _Bullet extends StatelessWidget {
  const _Bullet(this.text);

  final String text;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.symmetric(vertical: 3),
    child: Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        const Padding(
          padding: EdgeInsets.only(top: 2, right: 8),
          child: Icon(
            Icons.check_circle_rounded,
            size: 16,
            color: AppTheme.success,
          ),
        ),
        Expanded(
          child: Text(text, style: const TextStyle(color: AppTheme.inkSoft)),
        ),
      ],
    ),
  );
}
