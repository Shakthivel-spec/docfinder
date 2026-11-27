import 'json.dart';

/// The next patient in the doctor's queue while a consultation runs over.
class NextPatient {
  const NextPatient({
    required this.appointmentId,
    required this.startsAt,
    required this.minutesUntilStart,
    required this.patientName,
    required this.waiting,
    this.delayMinutes,
    this.estimatedStartAt,
    this.delayNotified = false,
  });

  factory NextPatient.fromJson(Json json) => NextPatient(
        appointmentId: json.integer('appointment_id'),
        startsAt: DateTime.parse(json.str('starts_at')),
        minutesUntilStart: json.integer('minutes_until_start'),
        patientName: json.str('patient_name'),
        waiting: json.boolean('waiting'),
        delayMinutes: json.integerOrNull('delay_minutes'),
        estimatedStartAt: json.dateTime('estimated_start_at'),
        delayNotified: json.boolean('delay_notified'),
      );

  final int appointmentId;
  final DateTime startsAt;

  /// Negative once the next slot has already started.
  final int minutesUntilStart;
  final String patientName;

  /// The patient is in the waiting room right now.
  final bool waiting;
  final int? delayMinutes;
  final DateTime? estimatedStartAt;
  final bool delayNotified;
}

/// The doctor's overdue-consultation panel (from `GET doctor/appointments/{id}/overrun`).
class OverrunSnapshot {
  const OverrunSnapshot({
    required this.appointmentId,
    required this.status,
    required this.overdue,
    required this.minutesOver,
    required this.secondsRemaining,
    required this.endsAt,
    this.callStatus,
    this.next,
  });

  factory OverrunSnapshot.fromJson(Json json) {
    final next = json.obj('next');
    return OverrunSnapshot(
      appointmentId: json.integer('appointment_id'),
      status: json.str('status'),
      callStatus: json.strOrNull('call_status'),
      overdue: json.boolean('overdue'),
      minutesOver: json.integer('minutes_over'),
      secondsRemaining: json.integer('seconds_remaining'),
      endsAt: DateTime.parse(json.str('ends_at')),
      next: next == null ? null : NextPatient.fromJson(next),
    );
  }

  final int appointmentId;
  final String status;
  final String? callStatus;
  final bool overdue;
  final int minutesOver;
  final int secondsRemaining;
  final DateTime endsAt;
  final NextPatient? next;
}
