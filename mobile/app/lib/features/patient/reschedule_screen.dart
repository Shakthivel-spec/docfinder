import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../core/providers.dart';
import '../../core/widgets.dart';
import '../shared/slot_picker.dart';

/// Move an appointment to another time with the same doctor. The current slot stays reserved until the
/// new one is confirmed (the server reserves the new slot first, then releases the old one).
class RescheduleScreen extends ConsumerStatefulWidget {
  const RescheduleScreen({super.key, required this.appointmentId});

  final int appointmentId;

  @override
  ConsumerState<RescheduleScreen> createState() => _RescheduleScreenState();
}

class _RescheduleScreenState extends ConsumerState<RescheduleScreen> {
  Slot? _slot;
  bool _busy = false;
  int _refresh = 0;

  Future<void> _confirm() async {
    setState(() => _busy = true);
    try {
      final updated = await ref
          .read(patientAppointmentsProvider)
          .reschedule(widget.appointmentId, _slot!.startsAt);
      ref.invalidate(patientAppointmentProvider(widget.appointmentId));
      if (!mounted) return;
      showSnack(context, 'Your appointment has been rescheduled.');
      context.go('/patient/appointment/${updated.id}');
    } on ApiException catch (e) {
      if (!mounted) return;
      showSnack(context, e.message, error: true);
      if (e.isSlotConflict) setState(() => _refresh++);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final repo = ref.watch(patientAppointmentsProvider);
    return Scaffold(
      appBar: AppBar(leading: const AppBackButton(), title: const Text('Reschedule')),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          SectionCard(
            child: SlotPicker(
              refreshToken: _refresh,
              loadDates: () => repo.rescheduleDates(widget.appointmentId),
              loadSlots: (date) =>
                  repo.rescheduleSlots(widget.appointmentId, date),
              onChanged: (s) => setState(() => _slot = s),
            ),
          ),
          const SizedBox(height: 16),
          BusyButton(
            label: 'Confirm new time',
            busy: _busy,
            onPressed: _slot == null ? null : _confirm,
          ),
          const SizedBox(height: 10),
          BusyButton(
            label: 'Keep current time',
            secondary: true,
            onPressed: _busy ? null : () => context.pop(),
          ),
        ],
      ),
    );
  }
}
