import 'dart:async';

import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/providers.dart';
import '../../core/role_theme.dart';
import '../../core/theme.dart';
import '../../core/widgets.dart';
import '../shared/slot_picker.dart';

/// What the doctor chose in the overdue panel. `continued` and `moved` are done inside the sheet; `complete` asks
/// the call screen to end the consultation (the outcome is then recorded on the appointment page).
enum OverrunAction { continued, moved, complete }

Future<OverrunAction?> showOverrunSheet(
  BuildContext context, {
  required int appointmentId,
}) =>
    showModalBottomSheet<OverrunAction>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      showDragHandle: true,
      backgroundColor: context.palette.pageMid,
      builder: (_) => OverrunSheet(appointmentId: appointmentId),
    );

/// The doctor's overdue-consultation panel: how long it has run over, who is next and whether they are waiting, and
/// the three choices. Nothing is decided for the doctor: the next patient is only moved when the doctor says so.
class OverrunSheet extends ConsumerStatefulWidget {
  const OverrunSheet({super.key, required this.appointmentId});

  final int appointmentId;

  @override
  ConsumerState<OverrunSheet> createState() => _OverrunSheetState();
}

class _OverrunSheetState extends ConsumerState<OverrunSheet> {
  OverrunSnapshot? _snap;
  Object? _error;
  bool _busy = false;
  bool _picking = false;
  Slot? _slot;

  OverrunRepository get _repo => ref.read(overrunRepositoryProvider);

  @override
  void initState() {
    super.initState();
    unawaited(_load());
  }

  Future<void> _load() async {
    setState(() => _error = null);
    try {
      final s = await _repo.snapshot(widget.appointmentId);
      if (mounted) setState(() => _snap = s);
    } catch (e) {
      if (mounted) setState(() => _error = e);
    }
  }

  Future<void> _continue(int minutes) async {
    setState(() => _busy = true);
    try {
      final s = await _repo.continueFor(widget.appointmentId, minutes);
      if (!mounted) return;
      showSnack(context, 'The next patient was told you will be about $minutes more minutes.');
      setState(() => _snap = s);
    } catch (e) {
      if (mounted) showSnack(context, errorMessage(e), error: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _pickMinutes() async {
    final minutes = await showModalBottomSheet<int>(
      context: context,
      showDragHandle: true,
      builder: (ctx) => SafeArea(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            const Padding(
              padding: EdgeInsets.fromLTRB(20, 0, 20, 8),
              child: Text('About how much longer?',
                  style: TextStyle(fontWeight: FontWeight.w600, fontSize: 14)),
            ),
            for (final m in const [5, 10, 15, 20, 30])
              ListTile(
                title: Text('$m minutes'),
                onTap: () => Navigator.pop(ctx, m),
              ),
          ],
        ),
      ),
    );
    if (minutes != null) await _continue(minutes);
  }

  Future<void> _moveNext() async {
    final slot = _slot;
    final next = _snap?.next;
    if (slot == null || next == null) return;
    final ok = await confirmDialog(
      context,
      title: 'Move ${next.patientName}?',
      message:
          'They will be moved to ${Fmt.dateTime(slot.startsAt.toIst())} and notified now. This cannot be undone automatically.',
      confirmLabel: 'Move patient',
    );
    if (ok == null || !mounted) return;
    setState(() => _busy = true);
    try {
      await _repo.rescheduleNext(widget.appointmentId, slot.startsAt);
      if (!mounted) return;
      showSnack(context, '${next.patientName} was moved and notified.');
      Navigator.pop(context, OverrunAction.moved);
    } catch (e) {
      if (mounted) {
        showSnack(context, errorMessage(e), error: true);
        setState(() => _busy = false);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final snap = _snap;
    return SafeArea(
      child: Padding(
        padding: EdgeInsets.fromLTRB(20, 0, 20, 16 + MediaQuery.viewInsetsOf(context).bottom),
        child: SingleChildScrollView(
          child: _error != null && snap == null
              ? ErrorState(error: _error!, onRetry: _load)
              : snap == null
                  ? const Padding(
                      padding: EdgeInsets.all(40),
                      child: Center(child: CircularProgressIndicator()),
                    )
                  : _picking
                      ? _reschedule(snap)
                      : _overview(snap),
        ),
      ),
    );
  }

  Widget _overview(OverrunSnapshot s) {
    final next = s.next;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Row(children: [
          const Icon(Icons.timer_off_rounded, color: AppTheme.warning),
          const SizedBox(width: 10),
          Expanded(
            child: Text(
              s.overdue ? 'This consultation is ${s.minutesOver} min over' : 'This consultation is still within its time',
              style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 14.5),
            ),
          ),
        ]),
        const SizedBox(height: 14),
        if (next == null)
          const SectionCard(
            child: Text('Nobody is booked after this consultation. You can take the time you need.',
                style: TextStyle(color: AppTheme.inkSoft)),
          )
        else
          SectionCard(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Row(children: [
                PersonAvatar(name: next.patientName, radius: 18),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Text('Next: ${next.patientName}', style: const TextStyle(fontWeight: FontWeight.w600)),
                    Text(
                      next.minutesUntilStart >= 0
                          ? 'Starts at ${Fmt.time(next.startsAt.toIst())} · in ${next.minutesUntilStart} min'
                          : 'Was due at ${Fmt.time(next.startsAt.toIst())} · ${-next.minutesUntilStart} min ago',
                      style: const TextStyle(color: AppTheme.inkSoft, fontSize: 13),
                    ),
                  ]),
                ),
              ]),
              const SizedBox(height: 10),
              Row(children: [
                Icon(next.waiting ? Icons.hourglass_top_rounded : Icons.schedule_rounded,
                    size: 16, color: next.waiting ? AppTheme.warning : AppTheme.inkMuted),
                const SizedBox(width: 6),
                Expanded(
                  child: Text(
                    next.waiting ? 'Waiting in the room now' : 'Not in the waiting room yet',
                    style: TextStyle(
                        fontSize: 13,
                        fontWeight: FontWeight.w600,
                        color: next.waiting ? AppTheme.warning : AppTheme.inkSoft),
                  ),
                ),
              ]),
              if (next.delayNotified && next.estimatedStartAt != null) ...[
                const SizedBox(height: 4),
                Text('They were told to expect you around ${Fmt.time(next.estimatedStartAt!.toIst())}.',
                    style: const TextStyle(color: AppTheme.inkSoft, fontSize: 12.5)),
              ],
            ]),
          ),
        const SizedBox(height: 16),
        BusyButton(
          label: 'Continue consultation',
          icon: Icons.play_arrow_rounded,
          busy: _busy,
          onPressed: _busy ? null : _pickMinutes,
        ),
        const SizedBox(height: 10),
        BusyButton(
          label: 'Complete consultation',
          icon: Icons.check_circle_outline_rounded,
          secondary: true,
          onPressed: _busy ? null : () => Navigator.pop(context, OverrunAction.complete),
        ),
        if (next != null) ...[
          const SizedBox(height: 10),
          BusyButton(
            label: 'Reschedule next patient',
            icon: Icons.event_repeat_rounded,
            secondary: true,
            onPressed: _busy ? null : () => setState(() => _picking = true),
          ),
        ],
        const SizedBox(height: 8),
        const Text(
          'Nobody is moved automatically. If you continue, the waiting patient is told roughly how long.',
          textAlign: TextAlign.center,
          style: TextStyle(color: AppTheme.inkMuted, fontSize: 12),
        ),
      ],
    );
  }

  Widget _reschedule(OverrunSnapshot s) {
    final next = s.next!;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Row(children: [
          IconButton(
            tooltip: 'Back',
            onPressed: () => setState(() {
              _picking = false;
              _slot = null;
            }),
            icon: const Icon(Icons.arrow_back_rounded),
          ),
          Expanded(
            child: Text('Move ${next.patientName} to…',
                style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 14.5)),
          ),
        ]),
        const SizedBox(height: 8),
        SlotPicker(
          loadDates: () => _repo.dates(widget.appointmentId),
          loadSlots: (d) => _repo.slots(widget.appointmentId, d),
          onChanged: (slot) => setState(() => _slot = slot),
        ),
        const SizedBox(height: 14),
        BusyButton(
          label: _slot == null ? 'Choose a new time' : 'Move to ${Fmt.dateTime(_slot!.startsAt.toIst())}',
          busy: _busy,
          onPressed: _slot == null || _busy ? null : _moveNext,
        ),
      ],
    );
  }
}
