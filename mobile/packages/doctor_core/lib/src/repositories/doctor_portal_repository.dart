import '../api/api_client.dart';
import '../models/appointment.dart';
import '../models/availability.dart';
import '../models/json.dart';
import '../models/page.dart';

enum DoctorScope { today, upcoming, past, all }

enum SessionOutcomeChoice {
  completed('completed', 'Completed'),
  followUpRequired('follow_up_required', 'Follow-up required'),
  noShow('no_show', 'No-show');

  const SessionOutcomeChoice(this.value, this.label);
  final String value;
  final String label;
}

class DoctorDashboard {
  const DoctorDashboard({
    required this.todayCount,
    required this.upcomingCount,
    required this.completedCount,
    required this.today,
    this.next,
  });

  factory DoctorDashboard.fromJson(Json data) {
    // A nested resource collection may or may not carry its own `data` wrapper; accept both.
    final today = data['today'];
    final todayList = today is List
        ? today.whereType<Json>().toList()
        : (today is Map<String, dynamic> ? today.objects('data') : <Json>[]);
    final next = data['next'];
    final nextJson = next is Map<String, dynamic>
        ? (next.obj('data') ?? (next.containsKey('id') ? next : null))
        : null;

    return DoctorDashboard(
      todayCount: data.integer('today_count'),
      upcomingCount: data.integer('upcoming_count'),
      completedCount: data.integer('completed_count'),
      today: todayList.map(Appointment.fromJson).toList(),
      next: nextJson == null ? null : Appointment.fromJson(nextJson),
    );
  }

  final int todayCount;
  final int upcomingCount;
  final int completedCount;
  final List<Appointment> today;
  final Appointment? next;
}

/// Everything a doctor can do. Every call is scoped server-side to the signed-in doctor.
class DoctorPortalRepository {
  DoctorPortalRepository(this._api);

  final ApiClient _api;

  Future<DoctorDashboard> dashboard() async => DoctorDashboard.fromJson(
      (await _api.get('doctor/dashboard')).obj('data') ?? const {});

  Future<Paged<Appointment>> appointments(
          {DoctorScope scope = DoctorScope.upcoming,
          String? date,
          int page = 1}) async =>
      Paged.fromJson(
        await _api.get('doctor/appointments', query: {
          if (date == null) 'scope': scope.name,
          if (date != null) 'date': date,
          'page': page,
        }),
        Appointment.fromJson,
      );

  Future<Appointment> appointment(int id) async =>
      _one(await _api.get('doctor/appointments/$id'));

  Future<Appointment> recordOutcome(
    int id, {
    required SessionOutcomeChoice outcome,
    String? note,
    String? noShowReason,
  }) async =>
      _one(await _api.patch('doctor/appointments/$id/status', body: {
        'outcome': outcome.value,
        if (note != null && note.trim().isNotEmpty) 'note': note.trim(),
        if (noShowReason != null && noShowReason.trim().isNotEmpty)
          'no_show_reason': noShowReason.trim(),
      }));

  Future<Appointment> cancel(int id, {required String reason}) async =>
      _one(await _api.post('doctor/appointments/$id/cancel',
          body: {'reason': reason.trim()}));

  Future<WeeklyAvailability> availability() async =>
      WeeklyAvailability.fromJson(
          (await _api.get('doctor/availability')).obj('data') ?? const {});

  /// Replaces the whole weekly schedule atomically (rejected as a whole if any row is invalid).
  ///
  /// A schedule that would leave booked appointments outside the new hours is refused with an [ApiException] whose
  /// `isScheduleConflict` is true (and `details['conflicts']` lists them). Show them, and only if the doctor confirms that
  /// those bookings stay, call again with [acknowledgeConflicts] = true. Bookings are never cancelled by a schedule change.
  Future<WeeklyAvailability> saveAvailability(
      {required List<TimeWindow> hours,
      required List<TimeWindow> breaks,
      bool acknowledgeConflicts = false}) async {
    final res = await _api.put('doctor/availability', body: {
      'hours': hours.map((h) => h.toJson()).toList(),
      'breaks': breaks.map((b) => b.toJson()).toList(),
      if (acknowledgeConflicts) 'acknowledge_conflicts': true,
    });
    return WeeklyAvailability.fromJson(res.obj('data') ?? const {}, meta: res.obj('meta'));
  }

  /// [fromDate]/[toDate] are `yyyy-MM-dd` in the platform timezone.
  Future<void> addTimeOff(
      {required String fromDate,
      required String toDate,
      String? reason}) async {
    await _api.post('doctor/unavailable-dates', body: {
      'from_date': fromDate,
      'to_date': toDate,
      if (reason != null && reason.trim().isNotEmpty) 'reason': reason.trim(),
    });
  }

  Future<void> removeTimeOff(int id) async {
    await _api.delete('doctor/unavailable-dates/$id');
  }

  Appointment _one(Json json) =>
      Appointment.fromJson(json.obj('data') ?? const {});
}
