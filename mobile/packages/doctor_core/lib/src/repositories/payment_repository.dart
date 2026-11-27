import '../api/api_client.dart';
import '../models/appointment.dart';
import '../models/json.dart';
import '../models/page.dart';
import '../models/payment.dart';

/// Appointment payments. Start a payment, then (whatever the SDK says) ask the server to VERIFY it: the server checks
/// with PhonePe and is the only thing that can confirm the appointment.
class PaymentRepository {
  PaymentRepository(this._api);

  final ApiClient _api;

  /// Starts or resumes the payment for a held appointment. Throws [ApiException] 409 `already_paid`, 503
  /// `payments_unavailable`, 422 `reservation_expired`.
  Future<PaymentSession> start(int appointmentId) async => PaymentSession.fromJson(
      (await _api.post('appointments/$appointmentId/payment')).obj('data') ??
          const {});

  /// Asks the server to confirm with PhonePe, and returns the verified state plus the (possibly now confirmed) appointment.
  Future<PaymentResult> verify(int paymentId) async =>
      PaymentResult.fromJson(await _api.post('payments/$paymentId/verify'));

  Future<PaymentResult> state(int paymentId) async =>
      PaymentResult.fromJson(await _api.get('payments/$paymentId'));

  Future<Paged<PaymentState>> history({int page = 1}) async =>
      Paged.fromJson(await _api.get('payments', query: {'page': page}),
          PaymentState.fromJson);
}

class PaymentResult {
  const PaymentResult({required this.payment, this.appointment});

  factory PaymentResult.fromJson(Json json) {
    final appt = json.obj('appointment');
    return PaymentResult(
      payment: PaymentState.fromJson(json.obj('data') ?? const {}),
      appointment: appt == null ? null : Appointment.fromJson(appt),
    );
  }

  final PaymentState payment;
  final Appointment? appointment;
}
