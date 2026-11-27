import 'dart:async';

import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/providers.dart';
import '../../core/role_theme.dart';
import '../../core/theme.dart';
import '../../core/widgets.dart';
import '../../core/app_drawer.dart';

/// Weekly working hours, breaks and time off. When an administrator manages the schedule the screen is
/// read-only. Edits are saved as a whole and validated by the server (overlaps, breaks outside hours...).
class AvailabilityScreen extends ConsumerStatefulWidget {
  const AvailabilityScreen({super.key});

  @override
  ConsumerState<AvailabilityScreen> createState() => _AvailabilityScreenState();
}

class _AvailabilityScreenState extends ConsumerState<AvailabilityScreen> {
  // Display order Monday..Sunday using the backend numbering (0 = Sunday).
  static const _order = [1, 2, 3, 4, 5, 6, 0];

  List<TimeWindow>? _hours;
  List<TimeWindow>? _breaks;
  bool _dirty = false;
  bool _busy = false;
  WeeklyAvailability? _loadedFrom;

  void _adopt(WeeklyAvailability a) {
    if (identical(_loadedFrom, a)) return;
    _loadedFrom = a;
    _hours = [...a.hours];
    _breaks = [...a.breaks];
    _dirty = false;
  }

  Future<String?> _pickTime(String initial) async {
    final parts = initial.split(':');
    final picked = await showTimePicker(
      context: context,
      initialTime: TimeOfDay(
        hour: int.tryParse(parts[0]) ?? 9,
        minute: int.tryParse(parts.length > 1 ? parts[1] : '0') ?? 0,
      ),
    );
    if (picked == null) return null;
    return '${picked.hour.toString().padLeft(2, '0')}:${picked.minute.toString().padLeft(2, '0')}';
  }

  Future<void> _save({bool acknowledgeConflicts = false}) async {
    final bad = [..._hours!, ..._breaks!].where((w) => !w.isValid);
    if (bad.isNotEmpty) {
      showSnack(context, 'Each entry must end after it starts.', error: true);
      return;
    }
    setState(() => _busy = true);
    try {
      final saved = await ref.read(doctorPortalProvider).saveAvailability(
            hours: _hours!,
            breaks: _breaks!,
            acknowledgeConflicts: acknowledgeConflicts,
          );
      _loadedFrom = null;
      ref.invalidate(doctorAvailabilityProvider);
      if (mounted) {
        final extra = [
          if (saved.affectedAppointments > 0)
            '${saved.affectedAppointments} booked appointment(s) outside the new hours were kept; those patients were told.',
          ...saved.warnings,
        ];
        showSnack(
          context,
          'Availability saved. Patients see the change immediately.${extra.isEmpty ? '' : '\n${extra.join('\n')}'}',
        );
      }
    } on ApiException catch (e) {
      if (!mounted) return;
      if (e.isScheduleConflict) {
        // Nothing was saved. Show exactly which bookings the new hours would strand and ask for an explicit decision.
        final conflicts = ScheduleConflict.listFrom(e.details);
        final lines = conflicts.take(8).map((c) =>
            '• ${Fmt.date(c.startsAtLocal)}, ${Fmt.timeRange(c.startsAtLocal, c.endsAtLocal)}${c.patient == null ? '' : ' · ${c.patient}'} (${c.reference})');
        final more = conflicts.length > 8 ? '\n…and ${conflicts.length - 8} more' : '';
        final keep = await confirmDialog(
          context,
          title: 'Bookings outside the new hours',
          message:
              '${e.message}\n\n${lines.join('\n')}$more\n\nKeep these bookings and save the new hours? Nothing is cancelled; those patients are notified. To cancel them instead, do it from the appointment first.',
          confirmLabel: 'Keep bookings and save',
          destructive: false,
        );
        if (keep != null && mounted) {
          await _save(acknowledgeConflicts: true);
          return;
        }
      } else {
        showSnack(context, errorMessage(e), error: true);
      }
    } catch (e) {
      if (mounted) showSnack(context, errorMessage(e), error: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _addTimeOff() async {
    final now = DateTime.now();
    final range = await showDateRangePicker(
      context: context,
      firstDate: now,
      lastDate: now.add(const Duration(days: 365)),
    );
    if (range == null || !mounted) return;
    final reason = await confirmDialog(
      context,
      title: 'Block these dates?',
      message:
          '${Fmt.date(range.start)} to ${Fmt.date(range.end)}. Patients will not be able to book you on these days.',
      confirmLabel: 'Block dates',
      destructive: false,
      reasonLabel: 'Reason (optional)',
    );
    if (reason == null || !mounted) return;
    try {
      await ref.read(doctorPortalProvider).addTimeOff(
            fromDate: Fmt.isoDate(range.start),
            toDate: Fmt.isoDate(range.end),
            reason: reason.reason,
          );
      _loadedFrom = null;
      ref.invalidate(doctorAvailabilityProvider);
      if (mounted) showSnack(context, 'Time off added.');
    } catch (e) {
      // e.g. upcoming appointments exist in that range: the message tells the doctor what to do.
      if (mounted) showSnack(context, errorMessage(e), error: true);
    }
  }

  Future<void> _removeTimeOff(TimeOff t) async {
    try {
      await ref.read(doctorPortalProvider).removeTimeOff(t.id);
      _loadedFrom = null;
      ref.invalidate(doctorAvailabilityProvider);
    } catch (e) {
      if (mounted) showSnack(context, errorMessage(e), error: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final value = ref.watch(doctorAvailabilityProvider);

    return Scaffold(
      appBar: AppBar(leading: const AppBackButton(), title: const Text('Availability'), actions: const [AppMenuButton()]),
      body: AsyncView<WeeklyAvailability>(
        value: value,
        onRetry: () => ref.invalidate(doctorAvailabilityProvider),
        loading: const ListSkeleton(count: 5, itemHeight: 64),
        builder: (a) {
          _adopt(a);
          final editable = a.canManage;
          return ListView(
            padding: const EdgeInsets.all(16),
            children: [
              if (!editable)
                Padding(
                  padding: const EdgeInsets.only(bottom: 12),
                  child: SectionCard(
                    child: Row(
                      children: [
                        Icon(Icons.lock_outline_rounded, color: context.palette.brand),
                        const SizedBox(width: 10),
                        const Expanded(
                          child: Text(
                            'Your availability is managed by an administrator. You can view it here but not change it.',
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
              Text(
                'Times in ${a.timezone} · ${a.durationMinutes ?? '-'}-min sessions. Existing bookings never change.',
                style: const TextStyle(color: AppTheme.inkSoft, fontSize: 13),
              ),
              const SizedBox(height: 12),
              for (final day in _order) _dayCard(day, editable),
              if (editable) ...[
                const SizedBox(height: 4),
                BusyButton(
                  label: 'Save weekly hours',
                  busy: _busy,
                  onPressed: _dirty ? _save : null,
                ),
              ],
              const SectionTitle('Time off'),
              if (editable)
                BusyButton(
                  label: 'Block dates',
                  secondary: true,
                  icon: Icons.event_busy_rounded,
                  onPressed: _addTimeOff,
                ),
              const SizedBox(height: 10),
              if (a.timeOff.isEmpty)
                const Text(
                  'None scheduled.',
                  style: TextStyle(color: AppTheme.inkMuted),
                )
              else
                for (final t in a.timeOff)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 8),
                    child: SectionCard(
                      child: Row(
                        children: [
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(
                                  '${Fmt.dayMonth(t.startsAt.toIst())} – ${Fmt.dayMonth(t.endsAt.toIst())}',
                                  style: const TextStyle(
                                    fontWeight: FontWeight.w600,
                                  ),
                                ),
                                if (t.reason != null)
                                  Text(
                                    t.reason!,
                                    style: const TextStyle(
                                      color: AppTheme.inkSoft,
                                      fontSize: 12,
                                    ),
                                  ),
                              ],
                            ),
                          ),
                          if (editable)
                            IconButton(
                              tooltip: 'Remove time off',
                              icon: const Icon(Icons.delete_outline_rounded),
                              onPressed: () => unawaited(_removeTimeOff(t)),
                            ),
                        ],
                      ),
                    ),
                  ),
            ],
          );
        },
      ),
    );
  }

  Widget _dayCard(int day, bool editable) {
    final hours = _hours!.where((h) => h.weekday == day).toList();
    final breaks = _breaks!.where((b) => b.weekday == day).toList();
    final open = hours.isNotEmpty;

    return Padding(
      padding: const EdgeInsets.only(bottom: 10),
      child: SectionCard(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Expanded(
                  child: Text(
                    Fmt.backendWeekdays[day],
                    style: const TextStyle(fontWeight: FontWeight.w600),
                  ),
                ),
                if (editable)
                  Switch(
                    value: open,
                    onChanged: (v) => setState(() {
                      _dirty = true;
                      if (v) {
                        _hours!.add(
                          TimeWindow(
                            weekday: day,
                            startTime: '09:00',
                            endTime: '17:00',
                          ),
                        );
                      } else {
                        _hours!.removeWhere((h) => h.weekday == day);
                        _breaks!.removeWhere((b) => b.weekday == day);
                      }
                    }),
                  )
                else
                  Text(
                    open ? 'Open' : 'Closed',
                    style: const TextStyle(color: AppTheme.inkMuted),
                  ),
              ],
            ),
            if (open) ...[
              const SizedBox(height: 6),
              const Text(
                'WORKING HOURS',
                style: TextStyle(
                  fontSize: 11,
                  fontWeight: FontWeight.w600,
                  color: AppTheme.inkMuted,
                ),
              ),
              for (final h in hours) _windowRow(h, _hours!, editable),
              if (editable)
                TextButton.icon(
                  onPressed: () => setState(() {
                    _dirty = true;
                    _hours!.add(
                      TimeWindow(
                        weekday: day,
                        startTime: '14:00',
                        endTime: '18:00',
                      ),
                    );
                  }),
                  icon: const Icon(Icons.add_rounded),
                  label: const Text('Add window'),
                ),
              const Text(
                'BREAKS',
                style: TextStyle(
                  fontSize: 11,
                  fontWeight: FontWeight.w600,
                  color: AppTheme.inkMuted,
                ),
              ),
              for (final b in breaks) _windowRow(b, _breaks!, editable),
              if (editable)
                TextButton.icon(
                  onPressed: () => setState(() {
                    _dirty = true;
                    _breaks!.add(
                      TimeWindow(
                        weekday: day,
                        startTime: '13:00',
                        endTime: '14:00',
                      ),
                    );
                  }),
                  icon: const Icon(Icons.add_rounded),
                  label: const Text('Add break'),
                ),
            ],
          ],
        ),
      ),
    );
  }

  Widget _windowRow(TimeWindow w, List<TimeWindow> list, bool editable) {
    Future<void> edit({required bool start}) async {
      if (!editable) return;
      final picked = await _pickTime(start ? w.startTime : w.endTime);
      if (picked == null) return;
      final index = list.indexOf(w);
      setState(() {
        _dirty = true;
        list[index] =
            start ? w.copyWith(startTime: picked) : w.copyWith(endTime: picked);
      });
    }

    final invalid = !w.isValid;
    // Compact time buttons that may shrink (Flexible), so "12:55 PM" next to the remove button never overflows
    // a narrow phone.
    final timeStyle = OutlinedButton.styleFrom(
      minimumSize: const Size(0, 48),
      padding: const EdgeInsets.symmetric(horizontal: 12),
    );
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 4),
      child: Row(
        children: [
          Flexible(
            child: OutlinedButton(
              style: timeStyle,
              onPressed: editable ? () => edit(start: true) : null,
              child: FittedBox(
                  fit: BoxFit.scaleDown,
                  child: Text(Fmt.hmTo12h(w.startTime))),
            ),
          ),
          const Padding(
            padding: EdgeInsets.symmetric(horizontal: 8),
            child: Text('to'),
          ),
          Flexible(
            child: OutlinedButton(
              style: timeStyle,
              onPressed: editable ? () => edit(start: false) : null,
              child: FittedBox(
                  fit: BoxFit.scaleDown,
                  child: Text(Fmt.hmTo12h(w.endTime))),
            ),
          ),
          if (invalid)
            const Padding(
              padding: EdgeInsets.only(left: 8),
              child: Icon(
                Icons.error_outline_rounded,
                color: AppTheme.danger,
                size: 20,
              ),
            ),
          const Spacer(),
          if (editable)
            IconButton(
              tooltip: 'Remove',
              icon: const Icon(Icons.close_rounded),
              onPressed: () => setState(() {
                _dirty = true;
                list.remove(w);
              }),
            ),
        ],
      ),
    );
  }
}
