import 'json.dart';
import 'video.dart';

enum AppointmentStatus {
  pendingPayment('pending_payment'),
  confirmed('confirmed'),
  rescheduled('rescheduled'),
  inProgress('in_progress'),
  completed('completed'),
  noShow('no_show'),
  cancelled('cancelled'),
  expired('expired');

  const AppointmentStatus(this.value);
  final String value;

  static AppointmentStatus parse(String? v) =>
      AppointmentStatus.values.firstWhere((s) => s.value == v,
          orElse: () => AppointmentStatus.confirmed);

  /// Upcoming = still to happen or happening now.
  bool get isActive =>
      this == pendingPayment || this == confirmed || this == inProgress;
}

class LabelledValue {
  const LabelledValue({required this.value, required this.label});

  factory LabelledValue.fromJson(Json json) =>
      LabelledValue(value: json.str('value'), label: json.str('label'));

  final String value;
  final String label;
}

class Person {
  const Person({required this.id, required this.name, this.specialty, this.photoUrl});

  factory Person.fromJson(Json json) => Person(
      id: json.integer('id'),
      name: json.str('name'),
      specialty: json.strOrNull('specialty'),
      photoUrl: json.strOrNull('photo_url'));

  final int id;
  final String name;
  final String? specialty;
  final String? photoUrl;
}

class AppointmentActions {
  const AppointmentActions({
    this.canCancel = false,
    this.canReschedule = false,
    this.cancelBlockedReason,
    this.rescheduleBlockedReason,
  });

  factory AppointmentActions.fromJson(Json? json) => json == null
      ? const AppointmentActions()
      : AppointmentActions(
          canCancel: json.boolean('can_cancel'),
          canReschedule: json.boolean('can_reschedule'),
          cancelBlockedReason: json.strOrNull('cancel_blocked_reason'),
          rescheduleBlockedReason: json.strOrNull('reschedule_blocked_reason'),
        );

  final bool canCancel;
  final bool canReschedule;
  final String? cancelBlockedReason;
  final String? rescheduleBlockedReason;
}

class TimelineEvent {
  const TimelineEvent(
      {required this.event, required this.at, this.from, this.to, this.note});

  factory TimelineEvent.fromJson(Json json) => TimelineEvent(
        event: json.str('event'),
        from: json.strOrNull('from'),
        to: json.strOrNull('to'),
        note: json.strOrNull('note'),
        at: DateTime.parse(json.str('at')),
      );

  final String event;
  final String? from;
  final String? to;
  final String? note;
  final DateTime at;
}

class Appointment {
  const Appointment({
    required this.id,
    required this.reference,
    required this.status,
    required this.statusLabel,
    required this.statusBadge,
    required this.paymentStatus,
    required this.mode,
    required this.startsAt,
    required this.endsAt,
    required this.timezone,
    required this.durationMinutes,
    required this.feeAmount,
    required this.currency,
    required this.actions,
    required this.rescheduleCount,
    this.patientNote,
    this.outcome,
    this.sessionNote,
    this.noShowReason,
    this.cancellationReason,
    this.rescheduledFromId,
    this.expiresAt,
    this.doctor,
    this.patient,
    this.join,
    this.timeline = const [],
    this.lifecycle = '',
    this.lifecycleLabel = '',
    this.overdue = false,
    this.awaitingPayment = false,
    this.delayed = false,
    this.delayMinutes,
    this.estimatedStartAt,
    this.hospitalName,
  });

  factory Appointment.fromJson(Json json) {
    final status = json.obj('status') ?? const {};
    final doctor = json.obj('doctor');
    final patient = json.obj('patient');
    final joinJson = json.obj('join');
    return Appointment(
      id: json.integer('id'),
      reference: json.str('reference'),
      status: AppointmentStatus.parse(status.strOrNull('value')),
      statusLabel: status.str('label'),
      statusBadge: status.str('badge', 'slate'),
      paymentStatus:
          LabelledValue.fromJson(json.obj('payment_status') ?? const {}),
      mode: LabelledValue.fromJson(json.obj('mode') ?? const {}),
      startsAt: DateTime.parse(json.str('starts_at')),
      endsAt: DateTime.parse(json.str('ends_at')),
      timezone: json.str('timezone'),
      durationMinutes: json.integer('duration_minutes'),
      feeAmount: json.integer('fee_amount'),
      currency: json.str('currency', 'INR'),
      patientNote: json.strOrNull('patient_note'),
      outcome: json.obj('outcome') == null
          ? null
          : LabelledValue.fromJson(json.obj('outcome')!),
      sessionNote: json.strOrNull('session_note'),
      noShowReason: json.strOrNull('no_show_reason'),
      cancellationReason: json.strOrNull('cancellation_reason'),
      rescheduleCount: json.integer('reschedule_count'),
      rescheduledFromId: json.integerOrNull('rescheduled_from_id'),
      expiresAt: json.dateTime('expires_at'),
      doctor: doctor == null ? null : Person.fromJson(doctor),
      patient: patient == null ? null : Person.fromJson(patient),
      actions: AppointmentActions.fromJson(json.obj('actions')),
      join: joinJson == null ? null : JoinStatus.fromJson(joinJson),
      timeline: json.objects('timeline').map(TimelineEvent.fromJson).toList(),
      lifecycle: (json.obj('lifecycle') ?? const {}).str('value', status.str('value')),
      lifecycleLabel: (json.obj('lifecycle') ?? const {}).str('label', status.str('label')),
      overdue: json.boolean('overdue'),
      awaitingPayment: json.boolean('awaiting_payment'),
      delayed: json.obj('delay') != null,
      delayMinutes: json.obj('delay')?.integerOrNull('minutes'),
      estimatedStartAt: json.obj('delay')?.dateTime('estimated_start_at'),
      hospitalName: json.obj('hospital')?.strOrNull('name'),
    );
  }

  final int id;
  final String reference;
  final AppointmentStatus status;
  final String statusLabel;

  /// Colour family name shared with the web portals (amber, sky, teal, emerald, orange, rose, slate).
  final String statusBadge;
  final LabelledValue paymentStatus;
  final LabelledValue mode;

  /// UTC instants; call `.toIst()` for display (Asia/Kolkata, whatever the device timezone is).
  final DateTime startsAt;
  final DateTime endsAt;

  /// Platform timezone name.
  final String timezone;
  final int durationMinutes;
  final int feeAmount;
  final String currency;
  final String? patientNote;
  final LabelledValue? outcome;

  /// Only present for the doctor/admin; patients never receive clinical session notes.
  final String? sessionNote;
  final String? noShowReason;
  final String? cancellationReason;
  final int rescheduleCount;
  final int? rescheduledFromId;
  final DateTime? expiresAt;
  final Person? doctor;
  final Person? patient;
  final AppointmentActions actions;
  final JoinStatus? join;
  final List<TimelineEvent> timeline;

  /// The label to show everywhere: `overdue` ("Duration expired") is derived from in_progress past its booked end.
  final String lifecycle;
  final String lifecycleLabel;
  final bool overdue;

  /// Held for payment: the slot is reserved but not confirmed until the server verifies the payment.
  final bool awaitingPayment;

  /// The doctor is running late for this (next) appointment; [estimatedStartAt] is their current estimate, if given.
  final bool delayed;
  final int? delayMinutes;
  final DateTime? estimatedStartAt;
  final String? hospitalName;

  bool get isVideo => mode.value == 'video';
  bool get isActive => status.isActive;
}
