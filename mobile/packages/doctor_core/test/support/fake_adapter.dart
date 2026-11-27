import 'dart:convert';
import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:doctor_core/doctor_core.dart';

class RecordedRequest {
  RecordedRequest(this.method, this.path, this.headers, this.body, this.query);

  final String method;
  final String path;
  final Map<String, dynamic> headers;
  final Object? body;
  final Map<String, dynamic> query;
}

typedef Responder = ({int status, Object? body}) Function(
    RecordedRequest request);

/// Dio adapter that answers from a script instead of the network.
class FakeAdapter implements HttpClientAdapter {
  FakeAdapter(this.responder);

  final Responder responder;
  final requests = <RecordedRequest>[];

  @override
  Future<ResponseBody> fetch(RequestOptions options,
      Stream<Uint8List>? requestStream, Future<void>? cancelFuture) async {
    final recorded = RecordedRequest(
      options.method,
      options.uri.path,
      Map<String, dynamic>.from(options.headers),
      options.data,
      Map<String, dynamic>.from(options.queryParameters),
    );
    requests.add(recorded);

    final reply = responder(recorded);
    // A Uint8List body is sent as a file (the consultation PDF), everything else as JSON.
    if (reply.body is Uint8List) {
      return ResponseBody.fromBytes(reply.body! as Uint8List, reply.status,
          headers: {
            Headers.contentTypeHeader: ['application/pdf'],
            'content-disposition': [
              'attachment; filename="Consultation_Report_Priya_2026-11-05.pdf"'
            ],
          });
    }
    return ResponseBody.fromString(
      jsonEncode(reply.body),
      reply.status,
      headers: {
        Headers.contentTypeHeader: [Headers.jsonContentType],
      },
    );
  }

  @override
  void close({bool force = false}) {}
}

/// Simulates the device being offline.
class ThrowingAdapter implements HttpClientAdapter {
  @override
  Future<ResponseBody> fetch(RequestOptions options,
      Stream<Uint8List>? requestStream, Future<void>? cancelFuture) async {
    throw DioException.connectionError(
        requestOptions: options, reason: 'offline');
  }

  @override
  void close({bool force = false}) {}
}

/// Simulates a server that accepted the connection but never answered in time.
class TimeoutAdapter implements HttpClientAdapter {
  @override
  Future<ResponseBody> fetch(RequestOptions options,
      Stream<Uint8List>? requestStream, Future<void>? cancelFuture) async {
    throw DioException.receiveTimeout(
        timeout: const Duration(seconds: 25), requestOptions: options);
  }

  @override
  void close({bool force = false}) {}
}

Dio dioWith(HttpClientAdapter adapter) => Dio()..httpClientAdapter = adapter;

ApiClient clientWith(Responder responder,
    {String? token, void Function()? onUnauthorized, FakeAdapter? adapterOut}) {
  final adapter = adapterOut ?? FakeAdapter(responder);
  return ApiClient(
    baseUrl: 'https://example.test',
    tokenProvider: () async => token,
    onUnauthorized: onUnauthorized,
    dio: dioWith(adapter),
  );
}

/// Sample payloads shaped exactly like the Laravel API resources.
Map<String, dynamic> userJson(
        {String role = 'patient',
        bool mustChange = false,
        List<String> permissions = const []}) =>
    {
      'id': 7,
      'name': 'Priya Sharma',
      'email': 'priya@example.com',
      'phone': null,
      'role': role,
      'status': 'active',
      'permissions': permissions,
      'must_change_password': mustChange,
      'timezone': 'Asia/Kolkata',
      if (role == 'patient')
        'profile': {'date_of_birth': '1990-05-01', 'gender': 'female'},
    };

Map<String, dynamic> appointmentJson(
        {String status = 'confirmed', bool withJoin = true}) =>
    {
      'id': 42,
      'reference': 'DA-ABCD1234',
      'status': {'value': status, 'label': 'Confirmed', 'badge': 'sky'},
      'payment_status': {'value': 'not_required', 'label': 'Not required'},
      'mode': {'value': 'video', 'label': 'Video consultation'},
      'starts_at': '2026-11-05T04:30:00+00:00',
      'ends_at': '2026-11-05T05:00:00+00:00',
      'timezone': 'Asia/Kolkata',
      'starts_at_local': '2026-11-05 10:00',
      'duration_minutes': 30,
      'fee_amount': 600,
      'currency': 'INR',
      'patient_note': 'Headaches',
      'outcome': null,
      'cancellation_reason': null,
      'reschedule_count': 0,
      'rescheduled_from_id': null,
      'expires_at': null,
      'doctor': {
        'id': 3,
        'name': 'Dr. Asha Menon',
        'specialty': 'General Medicine'
      },
      'actions': {
        'can_cancel': true,
        'cancel_blocked_reason': null,
        'can_reschedule': true,
        'reschedule_blocked_reason': null
      },
      if (withJoin)
        'join': {
          'can_join': false,
          'reason': 'The consultation room opens at 9:50 AM.',
          'opens_at': '2026-11-05T04:20:00+00:00',
          'closes_at': '2026-11-05T04:45:00+00:00',
          'video_configured': true,
        },
      'created_at': '2026-11-02T04:00:00+00:00',
    };
