import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/providers.dart';
import '../../core/theme.dart';
import '../../core/widgets.dart';

/// Check-in for a video consultation, shared by the patient's and the doctor's appointment screens. It shows who has checked in
/// (the same state the website shows) and, while the room window is open, a "Check in" button. Check-in never changes the
/// appointment status; joining the call counts as checking in too.
class CheckInSection extends ConsumerStatefulWidget {
  const CheckInSection({super.key, required this.appointment, required this.otherLabel, required this.onChanged});

  final Appointment appointment;

  /// "Doctor" or "Patient": who the other side of the call is.
  final String otherLabel;

  /// Called after a successful check-in so the screen reloads the appointment.
  final VoidCallback onChanged;

  @override
  ConsumerState<CheckInSection> createState() => _CheckInSectionState();
}

class _CheckInSectionState extends ConsumerState<CheckInSection> {
  bool _busy = false;

  Future<void> _checkIn() async {
    setState(() => _busy = true);
    try {
      await ref.read(videoRepositoryProvider).checkIn(widget.appointment.id);
      if (mounted) showSnack(context, 'You are checked in.');
      widget.onChanged();
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final join = widget.appointment.join;
    if (join == null) return const SizedBox.shrink();
    final isDoctor = ref.watch(currentUserProvider).valueOrNull?.isDoctor ?? false;
    final other = isDoctor ? join.patientCheckedInAt : join.doctorCheckedInAt;

    return Column(
      key: const Key('check-in-section'),
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        const SizedBox(height: 10),
        _line('You', join.checkedIn),
        _line(widget.otherLabel, other != null),
        if (join.canCheckIn) ...[
          const SizedBox(height: 10),
          BusyButton(
            key: const Key('check-in-button'),
            label: 'Check in',
            icon: Icons.how_to_reg_rounded,
            busy: _busy,
            secondary: true,
            onPressed: _busy ? null : _checkIn,
          ),
        ] else if (!join.checkedIn && join.checkInReason != null && widget.appointment.isActive)
          Padding(
            padding: const EdgeInsets.only(top: 6),
            child: Text(join.checkInReason!, style: const TextStyle(fontSize: 12, color: AppTheme.inkMuted)),
          ),
      ],
    );
  }

  Widget _line(String who, bool done) => Padding(
        padding: const EdgeInsets.only(top: 2),
        child: Row(
          children: [
            Icon(done ? Icons.check_circle_rounded : Icons.radio_button_unchecked_rounded,
                size: 16, color: done ? Colors.green : AppTheme.inkMuted),
            const SizedBox(width: 6),
            Text('$who: ${done ? 'checked in' : 'not yet'}', style: const TextStyle(fontSize: 13, color: AppTheme.inkSoft)),
          ],
        ),
      );
}
