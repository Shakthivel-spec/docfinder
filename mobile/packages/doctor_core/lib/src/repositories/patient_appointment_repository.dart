import '../api/api_client.dart';
import '../models/appointment.dart';
import '../models/json.dart';
import '../models/page.dart';
import '../models/slot.dart';

enum AppointmentScope { upcoming, past, all }

class PatientAppointmentRepository {
  PatientAppointmentRepository(this._api);

  final ApiClient _api;

  Future<Paged<Appointment>> list(
          {AppointmentScope scope = AppointmentScope.upcoming,
          int page = 1}) async =>
      Paged.fromJson(
          await _api
              .get('appointments', query: {'scope': scope.name, 'page': page}),
          Appointment.fromJson);

  Future<Paged<Appointment>> history({int page = 1}) async => Paged.fromJson(
      await _api.get('appointments/history', query: {'page': page}),
      Appointment.fromJson);

  Future<Appointment> detail(int id) async =>
      _one(await _api.get('appointments/$id'));

  /// [idempotencyKey] makes retries of the same booking safe (network drops, double taps): reuse the same
  /// key for the same attempt and a fresh one for a new attempt.
  Future<Appointment> book({
    required int doctorId,
    required DateTime startsAt,
    required String mode,
    required String idempotencyKey,
    String? note,
  }) async =>
      _one(await _api.post(
        'appointments',
        headers: {'Idempotency-Key': idempotencyKey},
        body: {
          'doctor_id': doctorId,
          'starts_at': startsAt.toUtc().toIso8601String(),
          'mode': mode,
          if (note != null && note.trim().isNotEmpty) 'note': note.trim(),
        },
      ));

  Future<Appointment> cancel(int id, {String? reason}) async =>
      _one(await _api.post('appointments/$id/cancel', body: {
        if (reason != null && reason.trim().isNotEmpty) 'reason': reason.trim()
      }));

  Future<List<AvailableDate>> rescheduleDates(int id) async =>
      (await _api.get('appointments/$id/reschedule-dates'))
          .objects('data')
          .map(AvailableDate.fromJson)
          .toList();

  Future<SlotsResult> rescheduleSlots(int id, String date) async {
    final json = await _api
        .get('appointments/$id/reschedule-slots', query: {'date': date});
    final meta = json.obj('meta') ?? const {};
    return SlotsResult(
      slots: json.objects('data').map(Slot.fromJson).toList(),
      timezone: meta.str('timezone'),
      durationMinutes: meta.integer('duration_minutes'),
    );
  }

  /// Returns the NEW appointment; the old one becomes "rescheduled".
  Future<Appointment> reschedule(int id, DateTime newStart) async =>
      _one(await _api.post('appointments/$id/reschedule',
          body: {'starts_at': newStart.toUtc().toIso8601String()}));

  Appointment _one(Json json) =>
      Appointment.fromJson(json.obj('data') ?? const {});
}
