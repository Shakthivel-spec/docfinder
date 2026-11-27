import 'package:doctor_core/doctor_core.dart';
import 'package:test/test.dart';

import 'support/fake_adapter.dart';

void main() {
  group('ApiClient', () {
    test('normalises the base URL to /api/v1/', () {
      for (final url in [
        'https://h.test',
        'https://h.test/',
        'https://h.test/api/v1',
        'https://h.test/api/v1/'
      ]) {
        final c = ApiClient(baseUrl: url, tokenProvider: () async => null);
        expect(c.baseUrl, 'https://h.test/api/v1/', reason: url);
      }
    });

    test('sends the bearer token and JSON accept header', () async {
      final adapter = FakeAdapter((_) => (status: 200, body: {'ok': true}));
      final client = clientWith((_) => (status: 200, body: {}),
          token: 'abc123', adapterOut: adapter);

      await client.get('me');

      expect(adapter.requests.single.headers['Authorization'], 'Bearer abc123');
      expect(adapter.requests.single.headers['Accept'], 'application/json');
      expect(adapter.requests.single.path, '/api/v1/me');
    });

    test('omits Authorization when signed out', () async {
      final adapter = FakeAdapter((_) => (status: 200, body: {}));
      final client =
          clientWith((_) => (status: 200, body: {}), adapterOut: adapter);

      await client.get('config');

      expect(adapter.requests.single.headers.containsKey('Authorization'),
          isFalse);
    });

    test('POST sends the idempotency key header and JSON body', () async {
      final adapter =
          FakeAdapter((_) => (status: 201, body: {'data': appointmentJson()}));
      final client = clientWith((_) => (status: 200, body: {}),
          token: 't', adapterOut: adapter);

      final repo = PatientAppointmentRepository(client);
      final a = await repo.book(
          doctorId: 3,
          startsAt: DateTime.utc(2026, 11, 5, 4, 30),
          mode: 'video',
          idempotencyKey: 'key-1',
          note: ' hi ');

      final req = adapter.requests.single;
      expect(req.method, 'POST');
      expect(req.headers['Idempotency-Key'], 'key-1');
      expect(req.body, {
        'doctor_id': 3,
        'starts_at': '2026-11-05T04:30:00.000Z',
        'mode': 'video',
        'note': 'hi'
      });
      expect(a.reference, 'DA-ABCD1234');
    });

    test('maps business-rule errors with their machine code', () async {
      final client = clientWith((_) => (
            status: 409,
            body: {
              'message': 'That time slot is no longer available.',
              'error': {'code': 'slot_unavailable'}
            }
          ));

      await expectLater(
        client.post('appointments', body: {}),
        throwsA(isA<ApiException>()
            .having((e) => e.statusCode, 'status', 409)
            .having((e) => e.isSlotConflict, 'slot conflict', isTrue)
            .having(
                (e) => e.message, 'message', contains('no longer available'))),
      );
    });

    test('maps validation errors to per-field messages', () async {
      final client = clientWith((_) => (
            status: 422,
            body: {
              'message': 'The email has already been taken.',
              'errors': {
                'email': ['The email has already been taken.'],
                'password': ['Too short.', 'Needs a number.'],
              }
            }
          ));

      try {
        await client.post('auth/register', body: {});
        fail('should have thrown');
      } on ApiException catch (e) {
        expect(e.isValidation, isTrue);
        expect(e.fieldError('email'), 'The email has already been taken.');
        expect(e.fieldErrors['password'], hasLength(2));
        expect(e.fieldError('name'), isNull);
      }
    });

    test('video provider not configured is recognisable (HTTP 503)', () async {
      final client = clientWith((_) => (
            status: 503,
            body: {
              'message':
                  'Video consultations are pending configuration by the administrator.',
              'error': {'code': 'cannot_join'}
            }
          ));

      await expectLater(
        VideoRepository(client).token(1),
        throwsA(isA<ApiException>()
            .having((e) => e.isVideoNotConfigured, '503', isTrue)),
      );
    });

    test('401 on an authenticated call fires onUnauthorized', () async {
      var fired = 0;
      final client = clientWith(
          (_) => (
                status: 401,
                body: {
                  'message': 'Unauthenticated.',
                  'error': {'code': 'unauthenticated'}
                }
              ),
          token: 'expired',
          onUnauthorized: () => fired++);

      await expectLater(
          client.get('me'),
          throwsA(isA<ApiException>()
              .having((e) => e.isUnauthorized, '401', isTrue)));
      expect(fired, 1);
    });

    test('401 without a token (failed sign-in) does not fire onUnauthorized',
        () async {
      var fired = 0;
      final client = clientWith((_) => (status: 401, body: {'message': 'nope'}),
          onUnauthorized: () => fired++);

      await expectLater(
          client.post('auth/login', body: {}), throwsA(isA<ApiException>()));
      expect(fired, 0);
    });

    test('non-JSON server errors still produce a friendly message', () async {
      final client =
          clientWith((_) => (status: 500, body: '<html>boom</html>'));

      await expectLater(
          client.get('me'),
          throwsA(isA<ApiException>()
              .having((e) => e.message, 'message', contains('temporarily unable'))));
    });

    test('rate limiting gets its own message', () async {
      final client = clientWith((_) => (status: 429, body: {}));

      await expectLater(
          client.post('auth/login', body: {}),
          throwsA(isA<ApiException>()
              .having((e) => e.message, 'message', contains('Too many'))));
    });

    test('a timeout is reported as such, distinct from being offline',
        () async {
      final client = ApiClient(
          baseUrl: 'https://example.test',
          tokenProvider: () async => 't',
          dio: dioWith(TimeoutAdapter()));

      await expectLater(
          client.post('appointments'),
          throwsA(isA<ApiException>()
              .having((e) => e.isTimeout, 'timeout', isTrue)
              .having((e) => e.isNetwork, 'network', isTrue)));
    });

    test('being offline is not a timeout', () async {
      final client = ApiClient(
          baseUrl: 'https://example.test',
          tokenProvider: () async => 't',
          dio: dioWith(ThrowingAdapter()));

      await expectLater(
          client.get('appointments'),
          throwsA(isA<ApiException>()
              .having((e) => e.isTimeout, 'timeout', isFalse)
              .having((e) => e.isNetwork, 'network', isTrue)));
    });

    test('forced password change is recognisable', () async {
      final client = clientWith(
          (_) => (
                status: 403,
                body: {
                  'message': 'You must change your password.',
                  'error': {'code': 'password_change_required'}
                }
              ),
          token: 't');

      await expectLater(
          client.get('appointments'),
          throwsA(isA<ApiException>()
              .having((e) => e.mustChangePassword, 'flag', isTrue)));
    });
  });
}
