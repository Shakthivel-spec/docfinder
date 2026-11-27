import 'package:doctor_core/doctor_core.dart';
import 'package:test/test.dart';

import 'support/fake_adapter.dart';

Map<String, dynamic> _appointment({int id = 1}) => {
      'id': id,
      'reference': 'APT-$id',
      'status': {'value': 'confirmed', 'label': 'Confirmed', 'badge': 'sky'},
      'payment_status': {'value': 'not_required', 'label': 'Not required'},
      'mode': {'value': 'video', 'label': 'Video consultation'},
      'starts_at': '2026-11-05T04:30:00+00:00',
      'ends_at': '2026-11-05T05:00:00+00:00',
      'timezone': 'Asia/Kolkata',
      'duration_minutes': 30,
      'fee_amount': 500,
      'currency': 'INR',
      'reschedule_count': 0,
      'doctor': {'id': 3, 'name': 'Dr Asha Rao', 'specialty': 'Cardiology'},
      'patient': {'id': 9, 'name': 'Priya Sharma'},
    };

ApiClient _client(FakeAdapter adapter) => ApiClient(
    baseUrl: 'https://example.test',
    tokenProvider: () async => 't',
    dio: dioWith(adapter));

void main() {
  group('login role', () {
    final ok = {
      'token': 'tok',
      'user': {
        'id': 1,
        'name': 'A',
        'email': 'a@b.co',
        'role': 'admin',
        'status': 'active',
      },
    };

    test('sends the chosen role in the request body', () async {
      final adapter = FakeAdapter((_) => (status: 200, body: ok));
      await AuthRepository(_client(adapter))
          .login(email: ' a@b.co ', password: 'pw', role: UserRole.admin);

      final body = adapter.requests.single.body as Map;
      expect(adapter.requests.single.path, '/api/v1/auth/login');
      expect(body['role'], 'admin');
      expect(body['email'], 'a@b.co');
    });

    test('omits role when none was picked', () async {
      final adapter = FakeAdapter((_) => (status: 200, body: ok));
      await AuthRepository(_client(adapter))
          .login(email: 'a@b.co', password: 'pw');

      expect(
          (adapter.requests.single.body as Map).containsKey('role'), isFalse);
    });

    test('sends the two-step verification code only when there is one', () async {
      final adapter = FakeAdapter((_) => (status: 200, body: ok));
      final repo = AuthRepository(_client(adapter));
      await repo.login(email: 'a@b.co', password: 'pw');
      await repo.login(email: 'a@b.co', password: 'pw', otp: '  ');
      await repo.login(email: 'a@b.co', password: 'pw', otp: ' 123456 ');

      expect((adapter.requests[0].body as Map).containsKey('otp'), isFalse);
      expect((adapter.requests[1].body as Map).containsKey('otp'), isFalse);
      expect((adapter.requests[2].body as Map)['otp'], '123456');
    });

    test('"mfa_required" reaches the caller as an ApiException code', () async {
      final adapter = FakeAdapter((_) => (
            status: 422,
            body: {
              'message': 'Enter the 6-digit code from your authenticator app.',
              'error': {'code': 'mfa_required'},
            }
          ));

      await expectLater(
        AuthRepository(_client(adapter)).login(email: 'a@b.co', password: 'pw'),
        throwsA(isA<ApiException>().having((e) => e.code, 'code', 'mfa_required')),
      );
    });

    test('a role mismatch surfaces as the server field error', () async {
      final adapter = FakeAdapter((_) => (
            status: 422,
            body: {
              'message': 'These credentials do not match our records.',
              'errors': {
                'email': ['These credentials do not match our records.'],
              },
            }
          ));

      await expectLater(
        AuthRepository(_client(adapter))
            .login(email: 'p@b.co', password: 'pw', role: UserRole.admin),
        throwsA(isA<ApiException>().having((e) => e.fieldError('email'),
            'email error', 'These credentials do not match our records.')),
      );
    });

    test('route helpers build the credentials location per role', () {
      expect(Routes.signInFor(UserRole.doctor), '/sign-in/doctor');
      expect(Routes.homeFor(UserRole.admin), Routes.adminHome);
    });
  });

  group('admin models', () {
    test('AdminDashboard parses stats, permissions and upcoming', () {
      final d = AdminDashboard.fromJson({
        'stats': {
          'total': 12,
          'patients': 5,
          'active_doctors': 3,
          'invited_doctors': 1,
          'upcoming': 4,
          'today': 2,
          'completed': 6,
          'cancelled': 1,
          'no_show': 1,
        },
        'timezone': 'Asia/Kolkata',
        'permissions': ['manage_appointments', 'view_reports'],
        'upcoming': [_appointment()],
      });

      expect(d.stats.activeDoctors, 3);
      expect(d.stats.noShow, 1);
      expect(d.canSeeAppointments, isTrue);
      expect(d.can('manage_settings'), isFalse);
      expect(d.upcoming.single.patient?.name, 'Priya Sharma');
      expect(d.upcoming.single.doctor?.specialty, 'Cardiology');
    });

    test('AdminDashboard tolerates a minimal payload', () {
      final d = AdminDashboard.fromJson({});
      expect(d.stats.total, 0);
      expect(d.upcoming, isEmpty);
      expect(d.canSeeAppointments, isFalse);
    });
  });

  group('AdminRepository', () {
    test('dashboard calls admin/dashboard', () async {
      final adapter = FakeAdapter((_) => (
            status: 200,
            body: {
              'stats': {'total': 1},
              'timezone': 'UTC',
              'permissions': [],
              'upcoming': []
            }
          ));
      final d = await AdminRepository(_client(adapter)).dashboard();
      expect(adapter.requests.single.path, '/api/v1/admin/dashboard');
      expect(d.stats.total, 1);
    });

    test('appointments sends filters and parses the page', () async {
      final adapter = FakeAdapter((_) => (
            status: 200,
            body: {
              'data': [_appointment(), _appointment(id: 2)],
              'meta': {'current_page': 1, 'last_page': 3, 'total': 41},
            }
          ));
      final page = await AdminRepository(_client(adapter)).appointments(
          query: ' priya ', status: AppointmentStatus.confirmed, page: 1);

      final req = adapter.requests.single;
      expect(req.path, '/api/v1/admin/appointments');
      expect(req.query['q'], 'priya');
      expect(req.query['status'], 'confirmed');
      expect(page.items, hasLength(2));
      expect(page.hasMore, isTrue);
      expect(page.total, 41);
    });

    test('a missing permission is a 403 ApiException', () async {
      final adapter = FakeAdapter((_) => (
            status: 403,
            body: {
              'message':
                  'Your admin account does not have permission for this action.'
            }
          ));
      await expectLater(
          AdminRepository(_client(adapter)).appointments(),
          throwsA(isA<ApiException>()
              .having((e) => e.isForbidden, 'forbidden', isTrue)));
    });
  });

  group('route guard for the role picker and admin area', () {
    const out = SessionState.signedOut();
    final admin = SessionState(
        SessionStatus.authenticated,
        AppUser.fromJson({
          'id': 1,
          'name': 'A',
          'email': 'a@b.co',
          'role': 'admin',
          'status': 'active'
        }));

    test('signed-out users may open the picker and every credentials form',
        () {
      for (final r in UserRole.values) {
        expect(guardLocation(out, Routes.signInFor(r)), isNull);
      }
      expect(guardLocation(out, Routes.adminHome), Routes.signIn);
    });

    test('a signed-in admin is bounced off sign-in and kept in /admin', () {
      expect(guardLocation(admin, Routes.signIn), Routes.adminHome);
      expect(guardLocation(admin, Routes.signInFor(UserRole.admin)),
          Routes.adminHome);
      expect(guardLocation(admin, '/admin/appointments'), isNull);
      expect(guardLocation(admin, '/patient'), Routes.adminHome);
      expect(guardLocation(admin, '/room/3'), Routes.adminHome);
    });
  });
}
