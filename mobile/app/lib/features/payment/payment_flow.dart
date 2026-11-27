import 'dart:async';

import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:phonepe_payment_sdk/phonepe_payment_sdk.dart';

import '../../core/providers.dart';

/// What the PhonePe SDK reported. Only a hint: the app never treats it as the payment result.
enum SdkStatus { success, failure, interrupted, none }

/// The slice of the PhonePe SDK the app uses, so the flow can be tested without the native plugin.
abstract class PaymentSdk {
  Future<bool> init({required String environment, required String merchantId, required String flowId});

  /// Opens PhonePe's checkout inside the app (a native pay page over our screen: no external browser).
  Future<SdkStatus> pay({required String request, required String appSchema});
}

class PhonePeSdk implements PaymentSdk {
  const PhonePeSdk();

  @override
  Future<bool> init({required String environment, required String merchantId, required String flowId}) =>
      PhonePePaymentSdk.init(environment, merchantId, flowId, kDebugMode);

  @override
  Future<SdkStatus> pay({required String request, required String appSchema}) async {
    final result = await PhonePePaymentSdk.startTransaction(request, appSchema);
    return switch (result?['status']?.toString().toUpperCase()) {
      'SUCCESS' => SdkStatus.success,
      'FAILURE' => SdkStatus.failure,
      'INTERRUPTED' => SdkStatus.interrupted,
      _ => SdkStatus.none, // null = the flow did not complete
    };
  }
}

final paymentSdkProvider = Provider<PaymentSdk>((_) => const PhonePeSdk());

/// The URL scheme PhonePe returns to on iOS (declared in Info.plist). Ignored on Android.
const paymentAppScheme = 'doctorapppay';

enum PayResult {
  /// The SERVER confirmed the payment with PhonePe and confirmed the appointment.
  confirmed,

  /// PhonePe has not finished: keep the appointment held, keep asking.
  pending,

  /// PhonePe says the payment failed. The slot is still held, so the patient can try again.
  failed,

  /// The patient backed out of the pay page. Nothing was charged as far as the server can tell; may still be pending.
  cancelled,

  /// The hold lapsed (or the order did) before payment.
  expired,

  /// Online payments are off or not configured on the server.
  unavailable,

  /// The appointment is already paid.
  alreadyPaid,

  /// Could not reach the server.
  offline,
}

class PayOutcome {
  const PayOutcome(this.result, {this.appointment, this.message});

  final PayResult result;
  final Appointment? appointment;
  final String? message;
}

/// One payment attempt: start (server creates the PhonePe order) -> open the in-app checkout -> VERIFY with the server.
/// A second tap while one is running is ignored (no duplicate orders), and a retry resumes the open order.
class PaymentFlow {
  PaymentFlow(this._ref);

  final Ref _ref;
  bool _running = false;

  bool get running => _running;

  Future<PayOutcome> run(int appointmentId) async {
    if (_running) return const PayOutcome(PayResult.pending);
    _running = true;
    try {
      final repo = _ref.read(paymentRepositoryProvider);

      final PaymentSession session;
      try {
        session = await repo.start(appointmentId);
      } on ApiException catch (e) {
        return _fromStartError(e);
      }

      var sdkStatus = SdkStatus.none;
      try {
        final sdk = _ref.read(paymentSdkProvider);
        final ready = await sdk.init(
          environment: session.environment ?? 'PRODUCTION',
          merchantId: session.merchantId ?? '',
          flowId: 'appt$appointmentId',
        );
        if (!ready) {
          return const PayOutcome(PayResult.unavailable,
              message: "We couldn't open the payment page. Please try again.");
        }
        sdkStatus = await sdk.pay(request: session.sdkRequest, appSchema: paymentAppScheme);
      } catch (e) {
        // The plugin threw (no PhonePe-capable device, user dismissed...). The order may still have been paid: verify.
        debugPrint('PhonePe SDK error: $e');
      }

      // Whatever the SDK said, ask the server: it checks with PhonePe, and only it can confirm the appointment.
      return await verify(session.paymentId, sdkHint: sdkStatus);
    } finally {
      _running = false;
    }
  }

  /// Asks the server for the verified state. [sdkHint] only shapes the wording when the answer is still "pending".
  Future<PayOutcome> verify(int paymentId, {SdkStatus sdkHint = SdkStatus.none}) async {
    try {
      final r = await _ref.read(paymentRepositoryProvider).verify(paymentId);
      final p = r.payment;
      if (p.isSuccess) return PayOutcome(PayResult.confirmed, appointment: r.appointment);
      if (p.isFailed) return PayOutcome(PayResult.failed, appointment: r.appointment);
      if (p.isExpired) return PayOutcome(PayResult.expired, appointment: r.appointment);
      return PayOutcome(
        sdkHint == SdkStatus.interrupted ? PayResult.cancelled : PayResult.pending,
        appointment: r.appointment,
      );
    } on ApiException catch (e) {
      return PayOutcome(e.isNetwork ? PayResult.offline : PayResult.pending, message: e.message);
    }
  }

  PayOutcome _fromStartError(ApiException e) {
    if (e.code == 'already_paid') return PayOutcome(PayResult.alreadyPaid, message: e.message);
    if (e.code == 'reservation_expired' || e.code == 'not_awaiting_payment') {
      return PayOutcome(PayResult.expired, message: e.message);
    }
    if (e.code == 'payments_unavailable' || e.code == 'payment_gateway_unreachable') {
      return PayOutcome(PayResult.unavailable, message: e.message);
    }
    return PayOutcome(e.isNetwork ? PayResult.offline : PayResult.failed, message: e.message);
  }
}

final paymentFlowProvider = Provider.autoDispose<PaymentFlow>((ref) => PaymentFlow(ref));
