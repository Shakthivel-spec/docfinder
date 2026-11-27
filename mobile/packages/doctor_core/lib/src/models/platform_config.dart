import 'json.dart';

/// Public platform settings from `GET /config`. Rules here are DISPLAY hints (e.g. "cancel up to 24h before");
/// the backend remains the only authority.
class PlatformConfig {
  const PlatformConfig({
    required this.timezone,
    required this.currency,
    required this.enabledModes,
    required this.paymentsEnabled,
    required this.cancellationDeadlineHours,
    required this.rescheduleDeadlineHours,
    required this.maxReschedules,
    required this.joinMinutesBefore,
    required this.joinMinutesAfter,
    required this.advanceBookingDays,
    required this.videoProvider,
    required this.videoConfigured,
    required this.emergencyNotice,
  });

  factory PlatformConfig.fromJson(Json json) {
    final booking = json.obj('booking') ?? const {};
    final video = json.obj('video') ?? const {};
    return PlatformConfig(
      timezone: json.str('timezone', 'UTC'),
      currency: json.str('currency', 'INR'),
      enabledModes: json.strings('enabled_modes'),
      paymentsEnabled: json.boolean('payments_enabled'),
      cancellationDeadlineHours:
          booking.integer('cancellation_deadline_hours', 24),
      rescheduleDeadlineHours: booking.integer('reschedule_deadline_hours', 24),
      maxReschedules: booking.integer('max_reschedules', 2),
      joinMinutesBefore: booking.integer('join_minutes_before', 10),
      joinMinutesAfter: booking.integer('join_minutes_after', 15),
      advanceBookingDays: booking.integer('advance_booking_days', 30),
      videoProvider: video.str('provider'),
      videoConfigured: video.boolean('configured'),
      emergencyNotice: json.str('emergency_notice'),
    );
  }

  final String timezone;
  final String currency;
  final List<String> enabledModes;
  final bool paymentsEnabled;
  final int cancellationDeadlineHours;
  final int rescheduleDeadlineHours;
  final int maxReschedules;
  final int joinMinutesBefore;
  final int joinMinutesAfter;
  final int advanceBookingDays;
  final String videoProvider;
  final bool videoConfigured;
  final String emergencyNotice;
}
