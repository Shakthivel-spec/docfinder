import 'dart:async';

import 'package:doctor_app/core/providers.dart';
import 'package:doctor_app/core/theme.dart';
import 'package:doctor_app/features/payment/payment_flow.dart';
import 'package:doctor_app/features/payment/payment_screen.dart';
import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';

import 'support/harness.dart';

/// The PhonePe SDK and the server are both scripted. These tests prove the app's RULES: it never believes the SDK's own
/// "success", it always asks the server, a double tap makes one order, and each outcome has its own calm state.
class FakeSdk implements PaymentSdk {
  SdkStatus result = SdkStatus.success;
  bool ready = true;
  bool throws = false;
  final inits = <({String environment, String merchantId, String flowId})>[];
  final requests = <String>[];
  Completer<void>? gate;

  @override
  Future<bool> init({required String environment, required String merchantId, required String flowId}) async {
    inits.add((environment: environment, merchantId: merchantId, flowId: flowId));
    return ready;
  }

  @override
  Future<SdkStatus> pay({required String request, required String appSchema}) async {
    requests.add(request);
    await gate?.future;
    if (throws) throw Exception('plugin blew up');
    return result;
  }
}

class FakePayments extends PaymentRepository {
  FakePayments() : super(ApiClient(baseUrl: 'https://test.invalid', tokenProvider: () async => null));

  ApiException? startError;
  String outcome = 'pending'; // what the SERVER says after asking PhonePe
  Object? verifyError;
  int starts = 0;
  int verifies = 0;

  Map<String, dynamic> _appointment(String status, {bool awaiting = true}) => {
        ...appointmentJson(id: 5, status: status),
        'awaiting_payment': awaiting,
        'expires_at': DateTime.now().toUtc().add(const Duration(minutes: 12)).toIso8601String(),
        'payment_status': {'value': awaiting ? 'pending' : 'paid', 'label': awaiting ? 'Pending' : 'Paid'},
      };

  @override
  Future<PaymentSession> start(int appointmentId) async {
    starts++;
    if (startError != null) throw startError!;
    return PaymentSession.fromJson({
      'payment_id': 12, 'channel': 'app', 'merchant_order_id': 'DA-X', 'amount': 500, 'currency': 'INR',
      'environment': 'SANDBOX', 'merchant_id': 'TESTMERCHANT', 'order_id': 'OMO1', 'token': 'tok',
    });
  }

  @override
  Future<PaymentResult> verify(int paymentId) async {
    verifies++;
    if (verifyError != null) throw verifyError!;
    final ok = outcome == 'success';
    return PaymentResult.fromJson({
      'data': {'id': paymentId, 'outcome': outcome, 'amount': 500, 'currency': 'INR', 'status': {'label': outcome}},
      'appointment': _appointment(ok ? 'confirmed' : 'pending_payment', awaiting: !ok),
    });
  }

  @override
  Future<Paged<PaymentState>> history({int page = 1}) async => Paged(
        items: [PaymentState.fromJson({'id': 12, 'outcome': 'pending', 'amount': 500, 'status': {'label': ''}, 'appointment_reference': 'APT-5'})],
        currentPage: 1, lastPage: 1, total: 1,
      );
}

class FakeAppointments extends PatientAppointmentRepository {
  FakeAppointments(this.json) : super(ApiClient(baseUrl: 'https://test.invalid', tokenProvider: () async => null));

  Map<String, dynamic> json;

  @override
  Future<Appointment> detail(int id) async => Appointment.fromJson(json);
}

void main() {
  late FakeSdk sdk;
  late FakePayments payments;

  ProviderContainer container() {
    final c = ProviderContainer(overrides: [
      paymentSdkProvider.overrideWithValue(sdk),
      paymentRepositoryProvider.overrideWithValue(payments),
    ]);
    addTearDown(c.dispose);
    return c;
  }

  setUp(() {
    sdk = FakeSdk();
    payments = FakePayments();
  });

  group('PaymentFlow rules', () {
    test('the SDK saying SUCCESS is not enough: a pending server answer stays pending', () async {
      sdk.result = SdkStatus.success;
      payments.outcome = 'pending';
      final c = container();

      final out = await c.read(paymentFlowProvider).run(5);

      expect(out.result, PayResult.pending);
      expect(payments.verifies, 1, reason: 'it asked the server');
    });

    test('a server-verified success confirms, and carries the confirmed appointment', () async {
      payments.outcome = 'success';
      final out = await container().read(paymentFlowProvider).run(5);

      expect(out.result, PayResult.confirmed);
      expect(out.appointment!.status, AppointmentStatus.confirmed);
      expect(out.appointment!.awaitingPayment, isFalse);
    });

    test('the SDK saying FAILURE still defers to the server (the money may have moved)', () async {
      sdk.result = SdkStatus.failure;
      payments.outcome = 'success';
      expect((await container().read(paymentFlowProvider).run(5)).result, PayResult.confirmed);
    });

    test('server says failed -> failed (the slot stays held so the patient can retry)', () async {
      sdk.result = SdkStatus.failure;
      payments.outcome = 'failed';
      expect((await container().read(paymentFlowProvider).run(5)).result, PayResult.failed);
    });

    test('backing out of the pay page is "cancelled", not "failed"', () async {
      sdk.result = SdkStatus.interrupted;
      payments.outcome = 'pending';
      expect((await container().read(paymentFlowProvider).run(5)).result, PayResult.cancelled);
    });

    test('an expired order is reported as expired', () async {
      payments.outcome = 'expired';
      expect((await container().read(paymentFlowProvider).run(5)).result, PayResult.expired);
    });

    test('if the plugin throws, the order is still verified (it may have been paid)', () async {
      sdk.throws = true;
      payments.outcome = 'success';
      final out = await container().read(paymentFlowProvider).run(5);

      expect(out.result, PayResult.confirmed);
      expect(payments.verifies, 1);
    });

    test('the SDK gets the merchant id and environment from the SERVER and a request with no secret', () async {
      await container().read(paymentFlowProvider).run(5);

      expect(sdk.inits.single.merchantId, 'TESTMERCHANT');
      expect(sdk.inits.single.environment, 'SANDBOX');
      expect(sdk.inits.single.flowId, 'appt5');
      expect(sdk.requests.single, contains('"orderId":"OMO1"'));
      expect(sdk.requests.single, contains('"token":"tok"'));
      expect(sdk.requests.single.toLowerCase(), isNot(contains('secret')));
    });

    test('tapping twice runs one payment: no duplicate order', () async {
      sdk.gate = Completer<void>();
      final flow = container().read(paymentFlowProvider);

      final first = flow.run(5);
      await Future<void>.delayed(Duration.zero);
      final second = await flow.run(5);
      sdk.gate!.complete();
      await first;

      expect(second.result, PayResult.pending);
      expect(payments.starts, 1);
      expect(sdk.requests, hasLength(1));
    });

    test('SDK that cannot initialise stops before taking money', () async {
      sdk.ready = false;
      final out = await container().read(paymentFlowProvider).run(5);

      expect(out.result, PayResult.unavailable);
      expect(sdk.requests, isEmpty);
      expect(payments.verifies, 0);
    });

    final starts = <String, (ApiException, PayResult)>{
      'payments not configured': (const ApiException(statusCode: 503, message: 'Online payments are not available right now. Please try again later.', code: 'payments_unavailable'), PayResult.unavailable),
      'gateway unreachable': (const ApiException(statusCode: 503, message: "We couldn't reach the payment service.", code: 'payment_gateway_unreachable'), PayResult.unavailable),
      'already paid': (const ApiException(statusCode: 409, message: 'This appointment is already paid.', code: 'already_paid'), PayResult.alreadyPaid),
      'hold expired': (const ApiException(statusCode: 422, message: 'The reservation has expired.', code: 'reservation_expired'), PayResult.expired),
      'no network': (const ApiException.network(), PayResult.offline),
    };
    starts.forEach((name, e) {
      test('start error: $name', () async {
        payments.startError = e.$1;
        final out = await container().read(paymentFlowProvider).run(5);

        expect(out.result, e.$2);
        expect(sdk.requests, isEmpty, reason: 'the payment page never opens');
      });
    });

    test('losing the connection while verifying is "offline", never "failed"', () async {
      payments.verifyError = const ApiException.network();
      expect((await container().read(paymentFlowProvider).run(5)).result, PayResult.offline);
    });
  });

  group('PaymentScreen', () {
    Future<List<String>> pump(WidgetTester tester, {Map<String, dynamic>? appointment}) async {
      tester.view.physicalSize = const Size(900, 2000);
      tester.view.devicePixelRatio = 2;
      addTearDown(tester.view.reset);
      tester.platformDispatcher.accessibilityFeaturesTestValue = const FakeAccessibilityFeatures(disableAnimations: true);
      addTearDown(tester.platformDispatcher.clearAccessibilityFeaturesTestValue);

      final visited = <String>[];
      final router = GoRouter(initialLocation: '/pay', routes: [
        GoRoute(path: '/pay', builder: (_, __) => const PaymentScreen(appointmentId: 5)),
        GoRoute(path: '/patient/booking/success/:id', builder: (_, s) {
          visited.add('success/${s.pathParameters['id']}');
          return const Scaffold(body: Text('Booked!'));
        }),
        GoRoute(path: '/patient/appointment/:id', builder: (_, s) {
          visited.add('appointment/${s.pathParameters['id']}');
          return const Scaffold(body: Text('Appointment page'));
        }),
      ]);
      final json = appointment ?? payments._appointment('pending_payment');
      await tester.pumpWidget(ProviderScope(
        overrides: [
          paymentSdkProvider.overrideWithValue(sdk),
          paymentRepositoryProvider.overrideWithValue(payments),
          patientAppointmentsProvider.overrideWithValue(FakeAppointments(json)),
        ],
        child: MaterialApp.router(theme: AppTheme.light(), routerConfig: router),
      ));
      await tester.pump();
      await tester.pump();
      return visited;
    }

    testWidgets('shows the fee, the hold countdown and a Pay button', (tester) async {
      await pump(tester);

      expect(find.text('Complete payment'), findsOneWidget);
      expect(find.textContaining('INR 500'), findsWidgets);
      expect(find.textContaining('Your slot is held for'), findsOneWidget);
      expect(find.textContaining('Pay INR'), findsOneWidget);
      expect(find.textContaining('processed securely by PhonePe'), findsOneWidget);
    });

    testWidgets('a verified payment goes to the booking confirmation', (tester) async {
      payments.outcome = 'success';
      final visited = await pump(tester);

      await tester.tap(find.textContaining('Pay INR'));
      await tester.pumpAndSettle();

      expect(visited, ['success/5']);
      expect(find.text('Booked!'), findsOneWidget);
    });

    testWidgets('pending: says it is confirming, keeps the slot, offers a status check - and does not confirm', (tester) async {
      payments.outcome = 'pending';
      final visited = await pump(tester);

      await tester.tap(find.textContaining('Pay INR'));
      await tester.pump();
      await tester.pump();

      expect(find.textContaining("We're confirming your payment"), findsOneWidget);
      expect(find.text('Check payment status'), findsOneWidget);
      expect(visited, isEmpty);

      // The status check asks the server again; once PhonePe has finished it confirms.
      payments.outcome = 'success';
      await tester.tap(find.text('Check payment status'));
      await tester.pumpAndSettle();
      expect(visited, ['success/5']);
    });

    testWidgets('failed: calm wording with no technical text, and a retry', (tester) async {
      sdk.result = SdkStatus.failure;
      payments.outcome = 'failed';
      await pump(tester);

      await tester.tap(find.textContaining('Pay INR'));
      await tester.pump();
      await tester.pump();

      expect(find.textContaining("couldn't confirm your payment"), findsOneWidget);
      expect(find.textContaining('Try again'), findsOneWidget);
      expect(find.textContaining('Exception'), findsNothing);
      expect(find.textContaining('HTTP'), findsNothing);

      payments.outcome = 'success';
      await tester.tap(find.textContaining('Try again'));
      await tester.pumpAndSettle();
      expect(find.text('Booked!'), findsOneWidget);
      expect(payments.starts, 2, reason: 'a retry asks the server to resume or open an order');
    });

    testWidgets('cancelled: explains nothing was confirmed and lets them retry', (tester) async {
      sdk.result = SdkStatus.interrupted;
      payments.outcome = 'pending';
      await pump(tester);

      await tester.tap(find.textContaining('Pay INR'));
      await tester.pump();
      await tester.pump();

      expect(find.textContaining('You closed the payment page'), findsOneWidget);
      expect(find.textContaining('Try again'), findsOneWidget);
    });

    testWidgets('payments unavailable shows the friendly server message', (tester) async {
      payments.startError = const ApiException(
          statusCode: 503, message: 'Online payments are not available right now. Please try again later.', code: 'payments_unavailable');
      await pump(tester);

      await tester.tap(find.textContaining('Pay INR'));
      await tester.pump();
      await tester.pump();

      expect(find.text('Online payments are not available right now. Please try again later.'), findsOneWidget);
    });

    testWidgets('an appointment that is already confirmed does not ask for payment', (tester) async {
      await pump(tester, appointment: payments._appointment('confirmed', awaiting: false));

      expect(find.textContaining('Pay INR'), findsNothing);
      expect(find.text('This appointment does not need a payment.'), findsOneWidget);
    });

    testWidgets('a lapsed hold cannot be paid', (tester) async {
      final lapsed = payments._appointment('pending_payment')
        ..['expires_at'] = DateTime.now().toUtc().subtract(const Duration(minutes: 1)).toIso8601String();
      await pump(tester, appointment: lapsed);

      expect(find.textContaining('no longer held'), findsOneWidget);
      final pay = tester.widget<FilledButton>(find.byType(FilledButton).first);
      expect(pay.onPressed, isNull);
    });
  });
}
