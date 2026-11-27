import 'package:doctor_core/doctor_core.dart';
import 'package:test/test.dart';

import 'support/fake_adapter.dart';

Map<String, dynamic> _status({Map<String, dynamic> extra = const {}}) => {
      'can_join': true,
      'reason': null,
      'opens_at': '2026-11-05T04:20:00+00:00',
      'closes_at': '2026-11-05T04:45:00+00:00',
      'video_configured': true,
      ...extra,
    };

void main() {
  group('JoinStatus (waiting room)', () {
    test('reads presence and session status from the server', () {
      final s = JoinStatus.fromJson(
        _status(extra: {'other_party_present': true, 'session_status': 'active'}),
      );
      expect(s.otherPartyPresent, isTrue);
      expect(s.sessionStatus, 'active');
    });

    test('an older server without the new fields means "nobody there yet", not a crash', () {
      final s = JoinStatus.fromJson(_status());
      expect(s.otherPartyPresent, isFalse);
      expect(s.sessionStatus, isNull);
      expect(s.canJoin, isTrue);
    });
  });

  group('VideoSessionInfo', () {
    test('reads why a session ended', () {
      final info = VideoSessionInfo.fromJson({
        'status': 'ended',
        'started_at': '2026-11-05T04:30:00+00:00',
        'ended_at': '2026-11-05T04:50:00+00:00',
        'duration_seconds': 1200,
        'end_reason': 'doctor_ended',
      });
      expect(info.endReason, 'doctor_ended');
      expect(info.durationSeconds, 1200);
    });

    test('end_reason is optional (running session, or an older server)', () {
      expect(VideoSessionInfo.fromJson({'status': 'active'}).endReason, isNull);
    });
  });

  group('VideoRepository client platform', () {
    ({int status, Object? body}) reply(RecordedRequest r) => switch (r.path) {
          final p when p.endsWith('join-token') => (
              status: 200,
              body: {
                'data': {
                  'provider': 'agora',
                  'app_id': 'app',
                  'channel': 'room_x',
                  'uid': 7,
                  'token': 't',
                  'expires_at': 1893456000,
                }
              }
            ),
          _ => (status: 200, body: {'data': {'status': 'active'}}),
        };

    test('token, start and end carry X-Client-Platform so the server audit trail knows the client', () async {
      final adapter = FakeAdapter(reply);
      final repo = VideoRepository(
        clientWith(reply, adapterOut: adapter, token: 'abc'),
        clientPlatform: 'ios',
      );

      await repo.token(42);
      await repo.start(42);
      await repo.end(42);

      expect(adapter.requests.map((r) => r.path), [
        endsWith('appointments/42/join-token'),
        endsWith('appointments/42/session-start'),
        endsWith('appointments/42/session-end'),
      ]);
      for (final r in adapter.requests) {
        expect(r.headers['X-Client-Platform'], 'ios');
      }
    });

    test('without a platform no header is sent (status is a plain GET either way)', () async {
      final adapter = FakeAdapter(reply);
      final repo = VideoRepository(clientWith(reply, adapterOut: adapter, token: 'abc'));

      await repo.token(42);

      expect(adapter.requests.single.headers.containsKey('X-Client-Platform'), isFalse);
    });
  });
}
