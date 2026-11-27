import 'dart:async';

import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';

import '../../core/role_theme.dart';
import '../../core/theme.dart';
import '../../core/widgets.dart';

/// Date strip + slot grid. Everything shown comes from the backend; the picker never decides what is
/// bookable. Booked slots stay visible but disabled. Slots the server marks unavailable (already in the past,
/// inside the minimum-notice period, or beyond the booking window) are hidden: they can never be booked, and
/// showing them only made a day look like it still had old times.
class SlotPicker extends StatefulWidget {
  const SlotPicker({
    super.key,
    required this.loadDates,
    required this.loadSlots,
    required this.onChanged,
    this.refreshToken = 0,
  });

  final Future<List<AvailableDate>> Function() loadDates;
  final Future<SlotsResult> Function(String date) loadSlots;
  final ValueChanged<Slot?> onChanged;

  /// Bump this to force a reload (e.g. after the server said the chosen slot was taken).
  final int refreshToken;

  @override
  State<SlotPicker> createState() => _SlotPickerState();
}

class _SlotPickerState extends State<SlotPicker> {
  List<AvailableDate>? _dates;
  SlotsResult? _slots;
  String? _date;
  Slot? _selected;
  Object? _error;
  bool _loadingDates = true;
  bool _loadingSlots = false;

  @override
  void initState() {
    super.initState();
    unawaited(_loadDates());
  }

  @override
  void didUpdateWidget(SlotPicker old) {
    super.didUpdateWidget(old);
    if (old.refreshToken != widget.refreshToken) {
      _select(null);
      unawaited(_loadDates(keepDate: _date));
    }
  }

  void _select(Slot? slot) {
    setState(() => _selected = slot);
    widget.onChanged(slot);
  }

  Future<void> _loadDates({String? keepDate}) async {
    setState(() {
      _loadingDates = true;
      _error = null;
    });
    try {
      final dates = await widget.loadDates();
      if (!mounted) return;
      setState(() {
        _dates = dates;
        _loadingDates = false;
      });
      if (dates.isNotEmpty) {
        final target =
            dates.any((d) => d.date == keepDate) ? keepDate! : dates.first.date;
        await _pickDate(target);
      }
    } catch (e) {
      if (mounted) {
        setState(() {
          _error = e;
          _loadingDates = false;
        });
      }
    }
  }

  Future<void> _pickDate(String date) async {
    _select(null);
    setState(() {
      _date = date;
      _loadingSlots = true;
      _error = null;
    });
    try {
      final result = await widget.loadSlots(date);
      if (mounted && _date == date) setState(() => _slots = result);
    } catch (e) {
      if (mounted) setState(() => _error = e);
    } finally {
      if (mounted) setState(() => _loadingSlots = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_loadingDates) {
      return Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          SizedBox(
            height: 76,
            child: ListView(
              scrollDirection: Axis.horizontal,
              children: List.generate(
                6,
                (_) => const Padding(
                  padding: EdgeInsets.only(right: 8),
                  child: Skeleton(height: 76, width: 62, radius: 8),
                ),
              ),
            ),
          ),
          const SizedBox(height: 16),
          const Skeleton(height: 120, radius: 8),
        ],
      );
    }

    if (_error != null && (_dates == null || _dates!.isEmpty)) {
      return ErrorState(error: _error!, onRetry: _loadDates);
    }

    final dates = _dates ?? const [];
    if (dates.isEmpty) {
      return const EmptyState(
        icon: Icons.event_busy_rounded,
        title: 'No availability right now',
        message:
            'There are no free slots in the booking window. Please check back soon.',
      );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        const Text(
          'Choose a date',
          style: TextStyle(fontWeight: FontWeight.w600),
        ),
        const SizedBox(height: 10),
        // 100 = the 76 px cards plus 12 px above and below for their soft shadow (a tighter box clipped it flat).
        SizedBox(
          height: 100,
          child: ListView.separated(
            padding: const EdgeInsets.symmetric(vertical: 12),
            scrollDirection: Axis.horizontal,
            itemCount: dates.length,
            separatorBuilder: (_, __) => const SizedBox(width: 8),
            itemBuilder: (_, i) {
              final d = dates[i];
              final day = d.asDate;
              final selected = d.date == _date;
              return Semantics(
                button: true,
                selected: selected,
                label: '${Fmt.date(day)}, ${d.availableSlots} slots',
                child: InkWell(
                  borderRadius: BorderRadius.circular(AppTheme.radiusControl),
                  onTap: () => _pickDate(d.date),
                  child: Container(
                    width: 62,
                    decoration: BoxDecoration(
                      color: selected ? context.palette.brand : Colors.white,
                      border: Border.all(
                        color: selected ? context.palette.brand : AppTheme.border,
                      ),
                      borderRadius:
                          BorderRadius.circular(AppTheme.radiusControl),
                      boxShadow: selected
                          ? context.palette.glowSmall
                          : AppTheme.shadowClaySmall,
                    ),
                    child: Column(
                      mainAxisAlignment: MainAxisAlignment.center,
                      children: [
                        Text(
                          Fmt.weekdayShort(day),
                          style: TextStyle(
                            fontSize: 11,
                            fontWeight: FontWeight.w600,
                            color: selected ? Colors.white : AppTheme.inkMuted,
                          ),
                        ),
                        Text(
                          '${day.day}',
                          style: TextStyle(
                            fontSize: 17,
                            fontWeight: FontWeight.w600,
                            color: selected ? Colors.white : AppTheme.ink,
                          ),
                        ),
                        Text(
                          Fmt.monthShort(day),
                          style: TextStyle(
                            fontSize: 11,
                            color: selected
                                ? const Color(0xE6FFFFFF)
                                : AppTheme.inkMuted,
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
              );
            },
          ),
        ),
        const SizedBox(height: 20),
        Row(
          children: [
            const Text(
              'Choose a time',
              style: TextStyle(fontWeight: FontWeight.w600),
            ),
            const Spacer(),
            if (_slots != null)
              Text(
                'Times in ${_slots!.timezone}',
                style: const TextStyle(fontSize: 12, color: AppTheme.inkMuted),
              ),
          ],
        ),
        const SizedBox(height: 10),
        if (_loadingSlots)
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: List.generate(
              8,
              (_) => const Skeleton(height: 44, width: 92, radius: 8),
            ),
          )
        else if (_error != null)
          ErrorState(error: _error!, onRetry: () => _pickDate(_date!))
        else if (_slots == null || _visibleSlots.isEmpty)
          const Padding(
            padding: EdgeInsets.symmetric(vertical: 12),
            child: Text(
              'No times left on this date.',
              style: TextStyle(color: AppTheme.inkSoft),
            ),
          )
        else ...[
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: [for (final s in _visibleSlots) _slotChip(s)],
          ),
          const SizedBox(height: 12),
          Row(
            children: [
              _Legend(
                color: Colors.white,
                border: context.palette.brand,
                label: 'Available',
              ),
              const SizedBox(width: 14),
              _Legend(color: context.palette.brand, label: 'Selected'),
              const SizedBox(width: 14),
              const _Legend(color: AppTheme.surfaceLavender, label: 'Booked'),
            ],
          ),
        ],
      ],
    );
  }

  /// Past and out-of-window times are not offered at all.
  List<Slot> get _visibleSlots => [
        for (final s in _slots?.slots ?? const <Slot>[])
          if (s.state != SlotState.unavailable) s,
      ];

  Widget _slotChip(Slot s) {
    final selected = _selected?.startsAt == s.startsAt;
    final enabled = s.isAvailable;
    return Semantics(
      button: true,
      enabled: enabled,
      selected: selected,
      label: '${s.label}${enabled ? '' : ', unavailable'}',
      child: InkWell(
        borderRadius: BorderRadius.circular(AppTheme.radiusControl),
        onTap: enabled ? () => _select(selected ? null : s) : null,
        child: Container(
          // No `alignment` here: a Container with alignment expands to the full width the Wrap offers, which
          // turned the time chips into one long column. Center(widthFactor/heightFactor: 1) keeps them compact.
          constraints: const BoxConstraints(minWidth: 92, minHeight: 44),
          padding: const EdgeInsets.symmetric(horizontal: 12),
          decoration: BoxDecoration(
            color: selected
                ? context.palette.brand
                : (enabled ? Colors.white : AppTheme.surfaceLavender),
            border: Border.all(
              color: selected
                  ? context.palette.brand
                  : (enabled ? context.palette.brandTint : AppTheme.border),
            ),
            borderRadius: BorderRadius.circular(AppTheme.radiusControl),
            boxShadow: selected
                ? context.palette.buttonShadow
                : (enabled ? AppTheme.shadowClaySmall : null),
          ),
          child: Center(
            widthFactor: 1,
            heightFactor: 1,
            child: Text(
              s.label,
              style: TextStyle(
                fontWeight: FontWeight.w600,
                color: selected
                    ? Colors.white
                    : (enabled ? context.palette.brandDark : AppTheme.inkMuted),
                decoration: s.state == SlotState.booked
                    ? TextDecoration.lineThrough
                    : null,
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class _Legend extends StatelessWidget {
  const _Legend({required this.color, required this.label, this.border});

  final Color color;
  final Color? border;
  final String label;

  @override
  Widget build(BuildContext context) => Row(
        children: [
          Container(
            width: 12,
            height: 12,
            decoration: BoxDecoration(
              color: color,
              borderRadius: BorderRadius.circular(3),
              border: Border.all(color: border ?? AppTheme.border),
            ),
          ),
          const SizedBox(width: 6),
          Text(
            label,
            style: const TextStyle(fontSize: 12, color: AppTheme.inkMuted),
          ),
        ],
      );
}
