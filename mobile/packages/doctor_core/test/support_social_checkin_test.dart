import 'package:doctor_core/doctor_core.dart';
import 'package:test/test.dart';

import 'support/fake_adapter.dart';

Map<String, dynamic> _request({List<Map<String, dynamic>>? messages}) => {
      'id': 7,
      'reference': 'SR-ABC1234',
      'category': {'value': 'time_change', 'label': 'Appointment time change'},
      'subject': 'Appointment time change · DA-XYZ',
      'status': {'value': 'waiting_for_user', 'label': 'Waiting for user'},
      'is_closed': false,
      'appointment': {
        'id': 12,
        'reference': 'DA-XYZ',
        'starts_at': '2026-11-12T16:30:00+00:00',
        'ends_at': '2026-11-12T17:00:00+00:00',
        'status': {'value': 'confirmed', 'label': 'Confirmed'},
        'doctor_name': 'Dr. Asha Rao',
      },
      'unread': true,
      'last_message_at': '2026-11-12T10:00:00+00:00',
      'last_message': 'Done, moved to 11:00',
      if (messages != null) 'messages': messages,
    };

void main() {
  group('support models', () {
    test('a request reads its category, status, appointment and messages', () {
      final r = SupportRequest.fromJson(_request(messages: [
        {'id': 1, 'from': 'requester', 'sender': 'You', 'body': 'Please move it', 'created_at': '2026-11-12T09:00:00+00:00'},
        {'id': 2, 'from': 'staff', 'sender': 'Doctor Around Support', 'body': 'Done', 'created_at': '2026-11-12T10:00:00+00:00'},
        {'id': 3, 'from': 'system', 'sender': 'System', 'body': 'Status changed', 'created_at': '2026-11-12T10:01:00+00:00'},
      ]));
      expect(r.reference, 'SR-ABC1234');
      expect(r.statusValue, 'waiting_for_user');
      expect(r.unread, isTrue);
      expect(r.isClosed, isFalse);
      expect(r.appointment!.reference, 'DA-XYZ');
      expect(r.appointment!.startsAt.toIst().hour, 22, reason: '16:30 UTC is 10:00 PM IST');
      expect(r.messages.map((m) => m.isMine), [true, false, false]);
      expect(r.messages.last.isSystem, isTrue);
    });

    test('missing optional fields never crash', () {
      final r = SupportRequest.fromJson({'id': 1});
      expect(r.appointment, isNull);
      expect(r.messages, isEmpty);
      expect(r.isClosed, isFalse);
    });
  });

  group('SupportRepository', () {
    test('creates a request for an appointment, lists, opens and replies', () async {
      final adapter = FakeAdapter((r) {
        if (r.path.endsWith('support/requests') && r.method == 'POST') return (status: 201, body: {'data': _request()});
        if (r.path.endsWith('support/categories')) {
          return (status: 200, body: {'data': [{'value': 'time_change', 'label': 'Appointment time change'}]});
        }
        if (r.path.endsWith('support/requests')) {
          return (status: 200, body: {'data': [_request()], 'meta': {'unread': 1}});
        }
        return (status: 200, body: {'data': _request(messages: [])});
      });
      final repo = SupportRepository(clientWith((_) => (status: 200, body: null), adapterOut: adapter, token: 't'));

      expect((await repo.categories()).single.value, 'time_change');
      final created = await repo.create(category: 'time_change', message: 'Please move it', appointmentId: 12);
      expect(created.id, 7);
      final post = adapter.requests.firstWhere((r) => r.method == 'POST');
      expect(post.body, {'category': 'time_change', 'message': 'Please move it', 'appointment_id': 12});

      final inbox = await repo.list();
      expect(inbox.unread, 1);
      expect(inbox.requests.single.reference, 'SR-ABC1234');
      await repo.detail(7);
      await repo.send(7, 'thanks');
      expect(adapter.requests.last.path, endsWith('support/requests/7/messages'));
    });
  });

  group('social sign-in', () {
    test('the one-time code is swapped for a token with the PKCE verifier; the secret is never sent', () async {
      final adapter = FakeAdapter((r) => (
            status: 200,
            body: {
              'token': 'tok',
              'user': {'id': 1, 'name': 'Priya', 'email': 'p@example.com', 'role': 'patient', 'status': 'active'},
            }
          ));
      final tokens = InMemoryTokenStore();
      final session = Session(
        auth: AuthRepository(clientWith((_) => (status: 200, body: null), adapterOut: adapter, token: null)),
        tokens: tokens,
      );

      final user = await session.signInWithSocial(code: 'one-time', verifier: 'v' * 43);
      expect(user.role, UserRole.patient);
      expect(session.state.isAuthenticated, isTrue);
      expect(await tokens.read(), 'tok');
      final req = adapter.requests.single;
      expect(req.path, endsWith('auth/social/exchange'));
      expect(req.body, containsPair('code', 'one-time'));
      expect(req.body, containsPair('verifier', 'v' * 43));
      expect(req.body.toString().toLowerCase(), isNot(contains('secret')));
    });

    test('an ID token can be sent for server-side verification', () async {
      final adapter = FakeAdapter((r) => (status: 200, body: {'token': 't', 'user': {'id': 2, 'name': 'D', 'email': 'd@x.com', 'role': 'doctor', 'status': 'active'}}));
      final repo = AuthRepository(clientWith((_) => (status: 200, body: null), adapterOut: adapter, token: null));
      final result = await repo.socialToken(provider: 'google', idToken: 'jwt', role: UserRole.doctor);
      expect(result.user.role, UserRole.doctor);
      expect(adapter.requests.single.body, containsPair('role', 'doctor'));
    });

    test('a refused sign-in surfaces the server message and leaves the session signed out', () async {
      final adapter = FakeAdapter((r) => (status: 403, body: {'message': 'That email belongs to a patient account, not a doctor account.', 'error': {'code': 'wrong_portal'}}));
      final session = Session(
        auth: AuthRepository(clientWith((_) => (status: 200, body: null), adapterOut: adapter, token: null)),
        tokens: InMemoryTokenStore(),
      );
      await expectLater(
        session.signInWithSocial(code: 'c', verifier: 'v' * 43),
        throwsA(isA<ApiException>().having((e) => e.code, 'code', 'wrong_portal')),
      );
      expect(session.state.isAuthenticated, isFalse);
    });
  });

  group('check-in', () {
    test('join status carries who has checked in and whether this person can', () {
      final s = JoinStatus.fromJson({
        'can_join': true,
        'opens_at': '2026-11-05T04:20:00+00:00',
        'closes_at': '2026-11-05T04:45:00+00:00',
        'video_configured': true,
        'can_check_in': true,
        'checked_in': false,
        'doctor_checked_in_at': '2026-11-05T04:25:00+00:00',
      });
      expect(s.canCheckIn, isTrue);
      expect(s.checkedIn, isFalse);
      expect(s.doctorCheckedInAt, isNotNull);
      expect(s.patientCheckedInAt, isNull);
    });

    test('an older server without check-in fields means "cannot check in"', () {
      final s = JoinStatus.fromJson({'can_join': false, 'opens_at': '2026-11-05T04:20:00+00:00', 'closes_at': '2026-11-05T04:45:00+00:00', 'video_configured': true});
      expect(s.canCheckIn, isFalse);
      expect(s.checkedIn, isFalse);
    });

    test('check-in posts to the appointment and returns the fresh status', () async {
      final adapter = FakeAdapter((r) => (
            status: 200,
            body: {
              'data': {'can_join': true, 'opens_at': '2026-11-05T04:20:00+00:00', 'closes_at': '2026-11-05T04:45:00+00:00', 'video_configured': true, 'checked_in': true}
            }
          ));
      final repo = VideoRepository(clientWith((_) => (status: 200, body: null), adapterOut: adapter, token: 't'), clientPlatform: 'android');
      final s = await repo.checkIn(5);
      expect(s.checkedIn, isTrue);
      expect(adapter.requests.single.path, endsWith('appointments/5/check-in'));
      expect(adapter.requests.single.headers['X-Client-Platform'], 'android');
    });
  });
}

