import 'package:doctor_core/doctor_core.dart';
import 'package:test/test.dart';

import 'support/fake_adapter.dart';

({int status, Object? body}) _ok(Object? body) => (status: 200, body: body);

const _appointment = {
  'id': 6, 'reference': 'DA-6', 'status': {'value': 'confirmed', 'label': 'Confirmed', 'badge': 'sky'},
  'payment_status': {'value': 'paid', 'label': 'Paid'}, 'mode': {'value': 'video', 'label': 'Video'},
  'starts_at': '2026-11-11T05:00:00+00:00', 'ends_at': '2026-11-11T05:30:00+00:00', 'timezone': 'Asia/Kolkata',
  'duration_minutes': 30, 'fee_amount': 500, 'currency': 'INR',
};

void main() {
  group('call termination', () {
    test('JoinStatus tells the other side the call ended and who ended it', () {
      final s = JoinStatus.fromJson({
        'can_join': true,
        'opens_at': '2026-11-05T04:20:00+00:00',
        'closes_at': '2026-11-05T04:45:00+00:00',
        'video_configured': true,
        'session_status': 'ended',
        'ended_by': 'patient',
        'ends_at': '2026-11-05T05:00:00+00:00',
        'seconds_remaining': 0,
        'overdue': true,
        'appointment_status': 'in_progress',
      });
      expect(s.callEnded, isTrue);
      expect(s.endedBy, 'patient');
      expect(s.overdue, isTrue);
      expect(s.secondsRemaining, 0);
      expect(s.appointmentStatus, 'in_progress', reason: 'overdue is derived; the stored status is unchanged');
    });

    test('an older server without the new fields is not "ended" and not overdue', () {
      final s = JoinStatus.fromJson({
        'can_join': true,
        'opens_at': '2026-11-05T04:20:00+00:00',
        'closes_at': '2026-11-05T04:45:00+00:00',
        'video_configured': true,
      });
      expect(s.callEnded, isFalse);
      expect(s.endedBy, isNull);
      expect(s.overdue, isFalse);
    });

    test('the End button sends hangup=true; a plain leave sends no body', () async {
      final adapter = FakeAdapter((_) => (status: 200, body: {'data': {'status': 'ended', 'ended_by': 'doctor'}}));
      final repo = VideoRepository(clientWith((_) => (status: 200, body: {}), adapterOut: adapter, token: 't'));

      final info = await repo.end(9, hangup: true);
      await repo.end(9);

      expect(info.endedBy, 'doctor');
      expect(adapter.requests[0].body, {'hangup': true});
      expect(adapter.requests[1].body, isNull);
    });
  });

  group('payments', () {
    final session = {
      'data': {
        'payment_id': 12,
        'channel': 'app',
        'merchant_order_id': 'DA-DA-ABC-XYZ123',
        'amount': 500,
        'currency': 'INR',
        'environment': 'SANDBOX',
        'merchant_id': 'TESTMERCHANT',
        'order_id': 'OMO123',
        'token': 'sdk-token',
        'expires_at': '2026-11-10T10:15:00+00:00',
      }
    };

    test('the SDK request is the PG v2 order JSON and carries no secret', () {
      final s = PaymentSession.fromJson(session['data']! as Map<String, dynamic>);
      expect(s.sdkRequest, '{"orderId":"OMO123","merchantId":"TESTMERCHANT","token":"sdk-token","paymentMode":{"type":"PAY_PAGE"}}');
      expect(s.environment, 'SANDBOX');
      expect(s.sdkRequest.toLowerCase(), isNot(contains('secret')));
    });

    test('start posts to the appointment; verify asks the server; both are the only way to learn the result', () async {
      final adapter = FakeAdapter((r) => r.path.endsWith('/payment')
          ? _ok(session)
          : _ok({
              'data': {'id': 12, 'outcome': 'success', 'status': {'value': 'paid', 'label': 'Paid'}, 'amount': 500, 'currency': 'INR'},
              'appointment': {
                'id': 5, 'reference': 'DA-1', 'status': {'value': 'confirmed', 'label': 'Confirmed', 'badge': 'sky'},
                'payment_status': {'value': 'paid', 'label': 'Paid'}, 'mode': {'value': 'video', 'label': 'Video'},
                'starts_at': '2026-11-12T04:30:00+00:00', 'ends_at': '2026-11-12T05:00:00+00:00', 'timezone': 'Asia/Kolkata',
                'duration_minutes': 30, 'fee_amount': 500, 'currency': 'INR', 'awaiting_payment': false,
              },
            }));
      final repo = PaymentRepository(clientWith((_) => _ok({}), adapterOut: adapter, token: 't'));

      final started = await repo.start(5);
      final result = await repo.verify(started.paymentId);

      expect(adapter.requests[0].path, endsWith('appointments/5/payment'));
      expect(adapter.requests[1].path, endsWith('payments/12/verify'));
      expect(result.payment.isSuccess, isTrue);
      expect(result.appointment!.status, AppointmentStatus.confirmed);
      expect(result.appointment!.awaitingPayment, isFalse);
    });

    test('pending, failed and expired are distinct outcomes', () {
      for (final o in ['pending', 'failed', 'expired']) {
        final s = PaymentState.fromJson({'id': 1, 'outcome': o, 'amount': 1, 'status': {'label': ''}});
        expect(s.isSuccess, isFalse, reason: o);
        expect(s.isPending, o == 'pending');
        expect(s.isFailed, o == 'failed');
        expect(s.isExpired, o == 'expired');
      }
    });

    test('a 503 from the server surfaces the friendly message, never technical text', () async {
      final client = clientWith(
        (_) => (status: 503, body: {'message': 'Online payments are not available right now. Please try again later.', 'error': {'code': 'payments_unavailable'}}),
        token: 't',
      );
      await expectLater(
        PaymentRepository(client).start(5),
        throwsA(isA<ApiException>().having((e) => e.code, 'code', 'payments_unavailable').having((e) => e.message, 'message', contains('not available right now'))),
      );
    });
  });

  group('safe error messages (item 12)', () {
    for (final status in [500, 502, 503]) {
      test('a $status body is never shown, whatever it says', () async {
        final client = clientWith(
          (_) => (status: status, body: {'message': 'SQLSTATE[42S02]: Table doctorapp.consultation_notes doesn\'t exist', 'exception': 'QueryException'}),
          token: 't',
        );
        try {
          await client.get('doctor/notes');
          fail('expected an ApiException');
        } on ApiException catch (e) {
          expect(e.message, "We're temporarily unable to load this information. Please try again.");
          expect(e.message, isNot(contains('SQLSTATE')));
        }
      });
    }

    test('a 4xx keeps the server\'s own user-facing message', () async {
      final client = clientWith((_) => (status: 409, body: {'message': 'That time slot is no longer available.', 'error': {'code': 'slot_unavailable'}}), token: 't');
      await expectLater(client.post('appointments'), throwsA(isA<ApiException>().having((e) => e.message, 'm', 'That time slot is no longer available.')));
    });
  });

  group('chat', () {
    test('conversations, messages and read state parse', () async {
      final adapter = FakeAdapter((r) {
        if (r.path.endsWith('chat/conversations')) {
          return _ok({
            'data': [
              {
                'id': 3, 'unread': 2, 'can_send': true, 'last_message_at': '2026-11-10T09:00:00+00:00',
                'other': {'id': 8, 'name': 'Dr. Asha', 'role': 'doctor'},
                'last_message': {'preview': 'See you soon', 'mine': false, 'created_at': '2026-11-10T09:00:00+00:00'},
              }
            ],
            'meta': {'unread': 2},
          });
        }
        return _ok({
          'data': [
            {'id': 1, 'body': 'Hello', 'mine': true, 'read': true, 'created_at': '2026-11-10T08:00:00+00:00', 'client_id': 'c1'},
            {'id': 2, 'body': 'Hi', 'mine': false, 'read': false, 'created_at': '2026-11-10T08:01:00+00:00'},
          ],
          'meta': {'can_send': false, 'unread': 1, 'has_more': true},
        });
      });
      final repo = ChatRepository(clientWith((_) => _ok({}), adapterOut: adapter, token: 't'));

      final inbox = await repo.conversations();
      final page = await repo.messages(3, before: 50, limit: 20);

      expect(inbox.unread, 2);
      expect(inbox.conversations.single.other.name, 'Dr. Asha');
      expect(inbox.conversations.single.lastPreview, 'See you soon');
      expect(page.messages.map((m) => m.mine), [true, false]);
      expect(page.messages.first.read, isTrue);
      expect(page.canSend, isFalse);
      expect(page.hasMore, isTrue);
      expect(adapter.requests[1].query, {'before': 50, 'limit': 20});
    });

    test('sending carries a client id so a retry is stored once', () async {
      final adapter = FakeAdapter((_) => _ok({'data': {'id': 9, 'body': 'x', 'mine': true, 'created_at': '2026-11-10T08:00:00+00:00', 'client_id': 'cid-7'}}));
      final repo = ChatRepository(clientWith((_) => _ok({}), adapterOut: adapter, token: 't'));

      final sent = await repo.send(3, 'x', clientId: 'cid-7');

      expect(adapter.requests.single.body, {'body': 'x', 'client_id': 'cid-7'});
      expect(sent.id, 9);
      final local = ChatMessage.local(body: 'y', clientId: 'cid-8');
      expect(local.pending, isTrue);
      expect(local.copyWith(failed: true, pending: false).failed, isTrue);
    });
  });

  group('overrun', () {
    test('the doctor panel shows the next patient and their waiting status', () async {
      final adapter = FakeAdapter((r) => r.path.endsWith('reschedule-next') ? _ok({'data': _appointment}) : _ok({
            'data': {
              'appointment_id': 5, 'status': 'in_progress', 'call_status': 'active', 'overdue': true, 'minutes_over': 6,
              'seconds_remaining': 0, 'ends_at': '2026-11-10T05:00:00+00:00',
              'next': {
                'appointment_id': 6, 'starts_at': '2026-11-10T05:00:00+00:00', 'minutes_until_start': -6, 'patient_name': 'Arjun',
                'waiting': true, 'delay_minutes': 16, 'estimated_start_at': '2026-11-10T05:16:00+00:00', 'delay_notified': true,
              },
            }
          }));
      final repo = OverrunRepository(clientWith((_) => _ok({}), adapterOut: adapter, token: 't'));

      final s = await repo.snapshot(5);
      await repo.continueFor(5, 10);
      await repo.rescheduleNext(5, DateTime.utc(2026, 11, 11, 5, 0));

      expect(s.overdue, isTrue);
      expect(s.minutesOver, 6);
      expect(s.next!.patientName, 'Arjun');
      expect(s.next!.waiting, isTrue);
      expect(s.next!.minutesUntilStart, -6);
      expect(s.next!.delayMinutes, 16);
      expect(adapter.requests[1].body, {'extra_minutes': 10});
      expect(adapter.requests[2].body, {'starts_at': '2026-11-11T05:00:00.000Z'});
    });
  });

  group('appointments and notifications', () {
    test('lifecycle, overdue, awaiting-payment and delay come through', () {
      final a = Appointment.fromJson({
        'id': 1, 'reference': 'DA-1', 'status': {'value': 'in_progress', 'label': 'In progress', 'badge': 'violet'},
        'lifecycle': {'value': 'overdue', 'label': 'Duration expired'}, 'overdue': true,
        'delay': {'delayed': true, 'minutes': 12, 'estimated_start_at': '2026-11-10T05:16:00+00:00'},
        'hospital': {'id': 2, 'name': 'City Care'}, 'awaiting_payment': false,
        'payment_status': {'value': 'paid', 'label': 'Paid'}, 'mode': {'value': 'video', 'label': 'Video'},
        'starts_at': '2026-11-10T04:30:00+00:00', 'ends_at': '2026-11-10T05:00:00+00:00', 'timezone': 'Asia/Kolkata',
        'duration_minutes': 30, 'fee_amount': 500, 'currency': 'INR',
      });
      expect(a.status, AppointmentStatus.inProgress);
      expect(a.lifecycle, 'overdue');
      expect(a.lifecycleLabel, 'Duration expired');
      expect(a.overdue, isTrue);
      expect(a.delayed, isTrue);
      expect(a.delayMinutes, 12);
      expect(a.hospitalName, 'City Care');
    });

    test('a notification carries its deep link and keeps it when marked read', () {
      final n = AppNotification.fromJson({'id': 'x', 'title': 'T', 'body': 'B', 'read': false, 'route': '/patient/appointment/5', 'created_at': '2026-11-10T08:00:00+00:00'});
      expect(n.route, '/patient/appointment/5');
      expect(n.markRead().route, '/patient/appointment/5');
    });

    test('Clear all and single delete hit the right endpoints', () async {
      final adapter = FakeAdapter((_) => _ok({'message': 'ok'}));
      final repo = NotificationRepository(clientWith((_) => _ok({}), adapterOut: adapter, token: 't'));

      await repo.clearAll();
      await repo.delete('abc');

      expect(adapter.requests[0].method, 'DELETE');
      expect(adapter.requests[0].path, endsWith('/notifications'));
      expect(adapter.requests[1].method, 'DELETE');
      expect(adapter.requests[1].path, endsWith('notifications/abc'));
    });

    test('hospitals and the hospital filter on doctors', () async {
      final adapter = FakeAdapter((r) => r.path.endsWith('hospitals')
          ? _ok({'data': [{'id': 1, 'name': 'City Care', 'city': 'Chennai', 'address': 'Anna Salai'}]})
          : _ok({'data': [], 'meta': {'current_page': 1, 'last_page': 1, 'total': 0}}));
      final repo = CatalogRepository(clientWith((_) => _ok({}), adapterOut: adapter, token: 't'));

      final hospitals = await repo.hospitals();
      await repo.doctors(hospitalId: 1);

      expect(hospitals.single.subtitle, 'Chennai · Anna Salai');
      expect(adapter.requests[1].query['hospital_id'], 1);
    });
  });
}
