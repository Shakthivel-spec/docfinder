import 'json.dart';

/// A recurring window on a weekday. [weekday] uses 0 = Sunday ... 6 = Saturday (matches the backend).
class TimeWindow {
  const TimeWindow(
      {required this.weekday, required this.startTime, required this.endTime});

  factory TimeWindow.fromJson(Json json) => TimeWindow(
        weekday: json.integer('weekday'),
        startTime: json.str('start_time'),
        endTime: json.str('end_time'),
      );

  final int weekday;

  /// `HH:mm` in the platform timezone.
  final String startTime;
  final String endTime;

  Json toJson() =>
      {'weekday': weekday, 'start_time': startTime, 'end_time': endTime};

  TimeWindow copyWith({String? startTime, String? endTime}) => TimeWindow(
      weekday: weekday,
      startTime: startTime ?? this.startTime,
      endTime: endTime ?? this.endTime);

  /// True when [endTime] is after [startTime] (both `HH:mm`, compared lexicographically).
  bool get isValid => endTime.compareTo(startTime) > 0;
}

class TimeOff {
  const TimeOff(
      {required this.id,
      required this.startsAt,
      required this.endsAt,
      this.reason});

  factory TimeOff.fromJson(Json json) => TimeOff(
        id: json.integer('id'),
        startsAt: DateTime.parse(json.str('starts_at')),
        endsAt: DateTime.parse(json.str('ends_at')),
        reason: json.strOrNull('reason'),
      );

  final int id;
  final DateTime startsAt;
  final DateTime endsAt;
  final String? reason;
}

/// An upcoming booking that a proposed schedule would leave outside the doctor's hours. Wall-clock fields are IST.
class ScheduleConflict {
  const ScheduleConflict({
    required this.id,
    required this.reference,
    required this.startsAtLocal,
    required this.endsAtLocal,
    this.patient,
  });

  factory ScheduleConflict.fromJson(Json json) => ScheduleConflict(
        id: json.integer('id'),
        reference: json.str('reference'),
        patient: json.strOrNull('patient'),
        // "2026-11-14 10:00": already the platform wall clock, so no timezone conversion.
        startsAtLocal: DateTime.parse(json.str('starts_at_local').replaceFirst(' ', 'T')),
        endsAtLocal: DateTime.parse(json.str('ends_at_local').replaceFirst(' ', 'T')),
      );

  /// The `conflicts` list of a `schedule_conflicts` error's `details`.
  static List<ScheduleConflict> listFrom(Map<String, dynamic> details) {
    final raw = details['conflicts'];
    return raw is List ? raw.whereType<Map<String, dynamic>>().map(ScheduleConflict.fromJson).toList() : const [];
  }

  final int id;
  final String reference;
  final String? patient;
  final DateTime startsAtLocal;
  final DateTime endsAtLocal;
}

class WeeklyAvailability {
  const WeeklyAvailability({
    required this.canManage,
    required this.timezone,
    required this.hours,
    required this.breaks,
    required this.timeOff,
    this.durationMinutes,
    this.warnings = const [],
    this.affectedAppointments = 0,
  });

  factory WeeklyAvailability.fromJson(Json json, {Json? meta}) => WeeklyAvailability(
        warnings: (meta?['warnings'] is List) ? (meta!['warnings'] as List).map((w) => w.toString()).toList() : const [],
        affectedAppointments: meta?.integerOrNull('affected_appointments') ?? 0,
        canManage: json.boolean('can_manage'),
        timezone: json.str('timezone'),
        durationMinutes: json.integerOrNull('duration_minutes'),
        hours: json.objects('hours').map(TimeWindow.fromJson).toList(),
        breaks: json.objects('breaks').map(TimeWindow.fromJson).toList(),
        timeOff: json.objects('time_off').map(TimeOff.fromJson).toList(),
      );

  /// False when an administrator manages this doctor's schedule.
  final bool canManage;
  final String timezone;
  final int? durationMinutes;
  final List<TimeWindow> hours;
  final List<TimeWindow> breaks;
  final List<TimeOff> timeOff;

  /// Advice from the last save (e.g. a window shorter than the consultation offers no slots).
  final List<String> warnings;

  /// Bookings the last save left outside the new hours (kept, never cancelled).
  final int affectedAppointments;
}
