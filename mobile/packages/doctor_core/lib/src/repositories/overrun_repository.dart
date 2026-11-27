import '../api/api_client.dart';
import '../models/appointment.dart';
import '../models/json.dart';
import '../models/overrun.dart';
import '../models/slot.dart';

/// The doctor's tools when a consultation runs past its booked time. Nothing here moves a patient by itself: the
/// doctor chooses, the server applies and notifies.
class OverrunRepository {
  OverrunRepository(this._api);

  final ApiClient _api;

  Future<OverrunSnapshot> snapshot(int appointmentId) async => OverrunSnapshot.fromJson(
      (await _api.get('doctor/appointments/$appointmentId/overrun')).obj('data') ?? const {});

  /// Keep going for roughly [extraMinutes] (5-60); the waiting patient is told the estimate.
  Future<OverrunSnapshot> continueFor(int appointmentId, int extraMinutes) async =>
      OverrunSnapshot.fromJson((await _api.post('doctor/appointments/$appointmentId/overrun/continue',
              body: {'extra_minutes': extraMinutes}))
          .obj('data') ??
          const {});

  Future<List<AvailableDate>> dates(int appointmentId) async =>
      (await _api.get('doctor/appointments/$appointmentId/overrun/dates'))
          .objects('data')
          .map(AvailableDate.fromJson)
          .toList();

  Future<SlotsResult> slots(int appointmentId, String date) async {
    final json = await _api.get('doctor/appointments/$appointmentId/overrun/slots', query: {'date': date});
    final meta = json.obj('meta') ?? const {};
    return SlotsResult(
      slots: json.objects('data').map(Slot.fromJson).toList(),
      timezone: meta.str('timezone'),
      durationMinutes: meta.integer('duration_minutes', defaultSessionMinutes),
    );
  }

  /// Moves the doctor's next patient to [startsAt] (a slot from [slots]). The patient is notified.
  Future<Appointment> rescheduleNext(int appointmentId, DateTime startsAt) async =>
      Appointment.fromJson((await _api.post('doctor/appointments/$appointmentId/overrun/reschedule-next',
              body: {'starts_at': startsAt.toUtc().toIso8601String()}))
          .obj('data') ??
          const {});
}
