import 'json.dart';

/// What the PhonePe SDK needs to open its checkout, returned by `POST appointments/{id}/payment`.
/// Only the public merchant id and a single-order token: no client secret or credential ever reaches the device.
class PaymentSession {
  const PaymentSession({
    required this.paymentId,
    required this.channel,
    required this.merchantOrderId,
    required this.amount,
    required this.currency,
    this.environment,
    this.merchantId,
    this.orderId,
    this.token,
    this.redirectUrl,
    this.expiresAt,
  });

  factory PaymentSession.fromJson(Json json) => PaymentSession(
        paymentId: json.integer('payment_id'),
        channel: json.str('channel', 'app'),
        merchantOrderId: json.str('merchant_order_id'),
        amount: json.integer('amount'),
        currency: json.str('currency', 'INR'),
        environment: json.strOrNull('environment'),
        merchantId: json.strOrNull('merchant_id'),
        orderId: json.strOrNull('order_id'),
        token: json.strOrNull('token'),
        redirectUrl: json.strOrNull('redirect_url'),
        expiresAt: json.dateTime('expires_at'),
      );

  final int paymentId;
  final String channel;
  final String merchantOrderId;
  final int amount;
  final String currency;

  /// SANDBOX | PRODUCTION
  final String? environment;
  final String? merchantId;
  final String? orderId;
  final String? token;
  final String? redirectUrl;
  final DateTime? expiresAt;

  /// The JSON string `startTransaction` expects (the PG v2 SDK-order request).
  String get sdkRequest =>
      '{"orderId":"${orderId ?? ''}","merchantId":"${merchantId ?? ''}","token":"${token ?? ''}","paymentMode":{"type":"PAY_PAGE"}}';
}

/// The verified state of a payment. `outcome` is decided by the SERVER asking PhonePe: success | failed | pending |
/// expired | refunded. The app never decides "paid" from what the SDK reports.
class PaymentState {
  const PaymentState({
    required this.id,
    required this.outcome,
    required this.statusLabel,
    required this.amount,
    required this.currency,
    this.refundStatus,
    this.paidAt,
    this.appointmentReference,
    this.doctor,
    this.createdAt,
  });

  factory PaymentState.fromJson(Json json) => PaymentState(
        id: json.integer('id'),
        outcome: json.str('outcome', 'pending'),
        statusLabel: (json.obj('status') ?? const {}).str('label'),
        amount: json.integer('amount'),
        currency: json.str('currency', 'INR'),
        refundStatus: json.strOrNull('refund_status'),
        paidAt: json.dateTime('paid_at'),
        appointmentReference: json.strOrNull('appointment_reference'),
        doctor: json.strOrNull('doctor'),
        createdAt: json.dateTime('created_at'),
      );

  final int id;
  final String outcome;
  final String statusLabel;
  final int amount;
  final String currency;
  final String? refundStatus;
  final DateTime? paidAt;
  final String? appointmentReference;
  final String? doctor;
  final DateTime? createdAt;

  bool get isSuccess => outcome == 'success';
  bool get isFailed => outcome == 'failed';
  bool get isPending => outcome == 'pending';
  bool get isExpired => outcome == 'expired';
}
