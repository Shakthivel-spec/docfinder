import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../core/providers.dart';
import '../../core/widgets.dart';

/// "Message NAME" on an appointment. Whether messaging is allowed is decided by the server (an active appointment
/// between the two); when it is not, the person is told in plain words instead of seeing an error.
class MessageButton extends ConsumerStatefulWidget {
  const MessageButton({super.key, required this.appointment, required this.otherName, required this.asDoctor});

  final Appointment appointment;
  final String otherName;
  final bool asDoctor;

  /// Chat is offered once the booking is confirmed (and for a short follow-up window after the visit).
  static bool offeredFor(Appointment a) =>
      a.status == AppointmentStatus.confirmed ||
      a.status == AppointmentStatus.inProgress ||
      a.status == AppointmentStatus.completed;

  @override
  ConsumerState<MessageButton> createState() => _MessageButtonState();
}

class _MessageButtonState extends ConsumerState<MessageButton> {
  bool _busy = false;

  Future<void> _open() async {
    setState(() => _busy = true);
    try {
      final c = await ref.read(chatRepositoryProvider).open(widget.appointment.id);
      if (!mounted) return;
      final base = widget.asDoctor ? '/doctor/chat' : '/patient/chat';
      await context.push('$base/${c.id}', extra: c.other.name);
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) => BusyButton(
        label: 'Message ${widget.otherName}',
        icon: Icons.chat_bubble_outline_rounded,
        secondary: true,
        busy: _busy,
        onPressed: _busy ? null : _open,
      );
}
