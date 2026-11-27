import 'json.dart';

enum SlotState {
  available,
  booked,
  unavailable;

  static SlotState parse(String? v) => SlotState.values
      .firstWhere((s) => s.name == v, orElse: () => SlotState.unavailable);
}

/// Fallback consultation length (minutes) when an OLDER server does not send one. The server is the single source of truth
/// (`meta.duration_minutes` / `duration_minutes`); nothing else in the app hard-codes a session length.
const defaultSessionMinutes = 30;

/// One grid slot returned by the backend. The app never computes availability itself.
class Slot {
  const Slot({
    required this.startsAt,
    required this.endsAt,
    required this.label,
    required this.state,
    this.startLocal = '',
    this.endLocal = '',
  });

  factory Slot.fromJson(Json json) => Slot(
        startsAt: DateTime.parse(json.str('starts_at')),
        endsAt: DateTime.parse(json.str('ends_at')),
        label: json.str('label'),
        startLocal: json.str('start_local'),
        endLocal: json.str('end_local'),
        state: SlotState.parse(json.strOrNull('state')),
      );

  /// UTC instants. Send [startsAtIso] back to the API when booking.
  final DateTime startsAt;
  final DateTime endsAt;

/// Wall-clock label in the PLATFORM timezone (e.g. "10:30 AM").
  final String label;
  final String startLocal;
  final String endLocal;
  final SlotState state;

  bool get isAvailable => state == SlotState.available;

  String get startsAtIso => startsAt.toUtc().toIso8601String();
}

class AvailableDate {
  const AvailableDate(
      {required this.date,
      required this.weekday,
      required this.availableSlots});

  factory AvailableDate.fromJson(Json json) => AvailableDate(
        date: json.str('date'),
        weekday: json.str('weekday'),
        availableSlots: json.integer('available_slots'),
      );

  /// `yyyy-MM-dd` in the platform timezone.
  final String date;
  final String weekday;
  final int availableSlots;

  /// A calendar date with no time/zone semantics, safe for display.
  DateTime get asDate {
    final p = date.split('-').map(int.parse).toList();
    return DateTime(p[0], p[1], p[2]);
  }
}

class SlotsResult {
  const SlotsResult(
      {required this.slots,
      required this.timezone,
      required this.durationMinutes});

  final List<Slot> slots;
  final String timezone;
  final int durationMinutes;
}
