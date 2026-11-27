import 'json.dart';

/// Whether the Join button may be offered right now. Informational: the token endpoint re-checks everything.
class JoinStatus {
  const JoinStatus({
    required this.canJoin,
    required this.opensAt,
    required this.closesAt,
    required this.videoConfigured,
    this.reason,
    this.otherPartyPresent = false,
    this.sessionStatus,
    this.endedBy,
    this.endsAt,
    this.secondsRemaining,
    this.overdue = false,
    this.appointmentStatus,
    this.canCheckIn = false,
    this.checkedIn = false,
    this.checkInReason,
    this.patientCheckedInAt,
    this.doctorCheckedInAt,
  });

  factory JoinStatus.fromJson(Json json) => JoinStatus(
        canJoin: json.boolean('can_join'),
        reason: json.strOrNull('reason'),
        opensAt: DateTime.parse(json.str('opens_at')),
        closesAt: DateTime.parse(json.str('closes_at')),
        videoConfigured: json.boolean('video_configured'),
        // Added later on the server: absent from an older backend, so it defaults to "not present".
        otherPartyPresent: json.boolean('other_party_present'),
        sessionStatus: json.strOrNull('session_status'),
        endedBy: json.strOrNull('ended_by'),
        endsAt: json.dateTime('ends_at'),
        secondsRemaining: json.integerOrNull('seconds_remaining'),
        overdue: json.boolean('overdue'),
        appointmentStatus: json.strOrNull('appointment_status'),
        canCheckIn: json.boolean('can_check_in'),
        checkedIn: json.boolean('checked_in'),
        checkInReason: json.strOrNull('check_in_reason'),
        patientCheckedInAt: json.dateTime('patient_checked_in_at'),
        doctorCheckedInAt: json.dateTime('doctor_checked_in_at'),
      );

  /// Who ended the call ('doctor' | 'patient' | 'system'), once it has ended. The OTHER participant's call screen
  /// closes when this appears.
  final String? endedBy;

  /// The booked end of the consultation and the time left until it (0 once passed).
  final DateTime? endsAt;
  final int? secondsRemaining;

  /// In progress and past the booked end. Derived by the server; the appointment status itself stays in_progress.
  final bool overdue;
  final String? appointmentStatus;

  bool get callEnded => sessionStatus == 'ended';

  /// Check-in, shared by web and app: whether THIS person may check in now, whether they have, and who else has.
  final bool canCheckIn;
  final bool checkedIn;
  final String? checkInReason;
  final DateTime? patientCheckedInAt;
  final DateTime? doctorCheckedInAt;

  /// Waiting room: true while the other participant is connected to the room.
  final bool otherPartyPresent;

  /// scheduled | active | ended (null from an older server).
  final String? sessionStatus;

  final bool canJoin;
  final String? reason;
  final DateTime opensAt;
  final DateTime closesAt;

  /// False until an administrator has set the video provider credentials on the server.
  final bool videoConfigured;
}

/// Short-lived, room-scoped credentials. The provider secret never reaches the device.
class VideoCredentials {
  const VideoCredentials({
    required this.provider,
    required this.appId,
    required this.channel,
    required this.uid,
    required this.token,
    required this.expiresAt,
  });

  factory VideoCredentials.fromJson(Json json) => VideoCredentials(
        provider: json.str('provider'),
        appId: json.str('app_id'),
        channel: json.str('channel'),
        uid: json.integer('uid'),
        token: json.str('token'),
        expiresAt: DateTime.fromMillisecondsSinceEpoch(
            json.integer('expires_at') * 1000,
            isUtc: true),
      );

  final String provider;
  final String appId;
  final String channel;
  final int uid;
  final String token;
  final DateTime expiresAt;
}

class VideoSessionInfo {
  const VideoSessionInfo(
      {required this.status,
      this.startedAt,
      this.endedAt,
      this.durationSeconds,
      this.endReason,
      this.endedBy});

  factory VideoSessionInfo.fromJson(Json json) => VideoSessionInfo(
        status: json.str('status'),
        startedAt: json.dateTime('started_at'),
        endedAt: json.dateTime('ended_at'),
        durationSeconds: json.integerOrNull('duration_seconds'),
        endReason: json.strOrNull('end_reason'),
        endedBy: json.strOrNull('ended_by'),
      );

  /// doctor | patient | system, once the call has ended.
  final String? endedBy;

  /// doctor_ended | stale (null while the session is running, or from an older server).
  final String? endReason;

  final String status;
  final DateTime? startedAt;
  final DateTime? endedAt;
  final int? durationSeconds;
}
