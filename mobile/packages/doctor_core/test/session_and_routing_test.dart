import 'package:doctor_core/doctor_core.dart';
import 'package:test/test.dart';

import 'support/fake_adapter.dart';

void main() {
  group('guardLocation (who may see which screen)', () {
    final unknown = const SessionState.unknown();
    final signedOut = const SessionState.signedOut();
    SessionState signedIn(UserRole role, {bool mustChange = false}) =>
        SessionState(
          SessionStatus.authenticated,
          AppUser(
              id: 1,
              name: 'T',
              email: 't@e.st',
              role: role,
              status: 'active',
              mustChangePassword: mustChange),
        );

    test('while the session is unknown everything goes to the splash screen',
        () {
      expect(guardLocation(unknown, '/patient'), Routes.splash);
      expect(guardLocation(unknown, Routes.splash), isNull);
    });

    test('signed-out users only reach public screens', () {
      for (final ok in [
        Routes.signIn,
        Routes.signUp,
        Routes.forgotPassword,
        Routes.terms,
        Routes.privacy
      ]) {
        expect(guardLocation(signedOut, ok), isNull, reason: ok);
      }
      for (final blocked in [
        '/patient',
        '/patient/appointments',
        '/doctor',
        '/room/5',
        Routes.adminHome
      ]) {
        expect(guardLocation(signedOut, blocked), Routes.signIn,
            reason: blocked);
      }
    });

    test('first-time visitors are sent to the onboarding intro', () {
      for (final where in ['/patient', Routes.signIn, Routes.signUp, '/room/5']) {
        expect(guardLocation(signedOut, where, onboardingDone: false),
            Routes.onboarding,
            reason: where);
      }
      expect(guardLocation(signedOut, Routes.onboarding, onboardingDone: false),
          isNull);
      // Legal pages and the replayable tour stay reachable.
      expect(guardLocation(signedOut, Routes.terms, onboardingDone: false),
          isNull);
      expect(guardLocation(signedOut, Routes.tour, onboardingDone: false),
          isNull);
    });

    test('once onboarding is done, signed-out users land on Login, not the intro',
        () {
      expect(guardLocation(signedOut, Routes.onboarding), Routes.signIn);
      expect(guardLocation(signedOut, Routes.splash), Routes.signIn);
      expect(guardLocation(signedOut, Routes.signIn), isNull);
    });

    test('the intro never blocks a signed-in user and the tour is always open',
        () {
      expect(guardLocation(signedIn(UserRole.patient), Routes.onboarding),
          Routes.patientHome);
      expect(guardLocation(signedIn(UserRole.doctor), Routes.tour), isNull);
      expect(guardLocation(signedIn(UserRole.patient), Routes.tour), isNull);
    });

    test('patients are kept out of doctor screens and vice versa', () {
      expect(guardLocation(signedIn(UserRole.patient), '/doctor'),
          Routes.patientHome);
      expect(guardLocation(signedIn(UserRole.patient), '/doctor/availability'),
          Routes.patientHome);
      expect(
          guardLocation(signedIn(UserRole.patient), '/patient/appointments/3'),
          isNull);
      expect(guardLocation(signedIn(UserRole.doctor), '/patient'),
          Routes.doctorHome);
      expect(
          guardLocation(signedIn(UserRole.doctor), '/doctor/schedule'), isNull);
    });

    test(
        'a path that merely starts with the same letters is not treated as a match',
        () {
      expect(guardLocation(signedIn(UserRole.patient), '/patientx'),
          Routes.patientHome);
      expect(guardLocation(signedIn(UserRole.doctor), '/doctorate'),
          Routes.doctorHome);
    });

    test('the video room is shared by patients and doctors', () {
      expect(guardLocation(signedIn(UserRole.patient), '/room/9'), isNull);
      expect(guardLocation(signedIn(UserRole.doctor), '/room/9'), isNull);
    });

    test('signed-in users are bounced off the entry screens to their own home',
        () {
      expect(guardLocation(signedIn(UserRole.patient), Routes.signIn),
          Routes.patientHome);
      expect(guardLocation(signedIn(UserRole.doctor), Routes.onboarding),
          Routes.doctorHome);
      expect(guardLocation(signedIn(UserRole.patient), Routes.splash),
          Routes.patientHome);
    });

    test('admins are kept inside the admin area', () {
      expect(guardLocation(signedIn(UserRole.admin), '/patient'),
          Routes.adminHome);
      expect(guardLocation(signedIn(UserRole.admin), '/doctor'),
          Routes.adminHome);
      expect(
          guardLocation(signedIn(UserRole.admin), Routes.adminHome), isNull);
      expect(guardLocation(signedIn(UserRole.admin), Routes.signIn),
          Routes.adminHome);
    });

    test('a forced password change traps the user on that screen', () {
      final s = signedIn(UserRole.patient, mustChange: true);
      expect(guardLocation(s, '/patient'), Routes.changePassword);
      expect(guardLocation(s, '/room/1'), Routes.changePassword);
      expect(guardLocation(s, Routes.changePassword), isNull);
      expect(guardLocation(signedIn(UserRole.patient), Routes.changePassword),
          Routes.patientHome);
    });

    test('legal pages stay readable in every state', () {
      for (final s in [
        unknown,
        signedOut,
        signedIn(UserRole.patient),
        signedIn(UserRole.admin),
        signedIn(UserRole.patient, mustChange: true)
      ]) {
        expect(guardLocation(s, Routes.terms), isNull);
        expect(guardLocation(s, Routes.privacy), isNull);
      }
    });
  });

  group('Session', () {
    ({Session session, InMemoryTokenStore store, List<RecordedRequest> log})
        build(Responder responder, {String? token}) {
      final store = InMemoryTokenStore(token);
      final adapter = FakeAdapter(responder);
      final client = ApiClient(
          baseUrl: 'https://example.test',
          tokenProvider: store.read,
          dio: dioWith(adapter));
      return (
        session: Session(auth: AuthRepository(client), tokens: store),
        store: store,
        log: adapter.requests
      );
    }

    test('restore with no stored token signs out without any network call',
        () async {
      final t = build((_) => (status: 500, body: {}));
      await t.session.restore();
      expect(t.session.state.status, SessionStatus.unauthenticated);
      expect(t.log, isEmpty);
    });

    test(
        'restore validates the stored token with /me and exposes the server-issued role',
        () async {
      final t = build(
          (r) => (status: 200, body: {'data': userJson(role: 'doctor')}),
          token: 'stored');
      await t.session.restore();
      expect(t.session.state.isAuthenticated, isTrue);
      expect(t.session.state.role, UserRole.doctor);
      expect(t.log.single.headers['Authorization'], 'Bearer stored');
    });

    test('a revoked token (401) clears local storage', () async {
      final t = build(
          (_) => (status: 401, body: {'message': 'Unauthenticated.'}),
          token: 'revoked');
      await t.session.restore();
      expect(t.session.state.status, SessionStatus.unauthenticated);
      expect(await t.store.read(), isNull);
    });

    test('a rejected token is still a sign-out when the keystore refuses to delete it', () async {
      final store = _StubbornTokenStore('revoked');
      final adapter = FakeAdapter((_) => (status: 401, body: {'message': 'Unauthenticated.'}));
      final client = ApiClient(baseUrl: 'https://example.test', tokenProvider: store.read, dio: dioWith(adapter));
      final session = Session(auth: AuthRepository(client), tokens: store);

      await session.restore(); // must not throw
      expect(session.state.status, SessionStatus.unauthenticated);
      expect(session.state.expired, isTrue);
      await session.expire(); // the escape hatch behaves the same
      expect(session.state.status, SessionStatus.unauthenticated);
    });

    test('a deactivated account (403 account_inactive) is signed out',
        () async {
      final t = build(
          (_) => (
                status: 403,
                body: {
                  'message': 'Your account is not active.',
                  'error': {'code': 'account_inactive'}
                }
              ),
          token: 'tok');
      await t.session.restore();
      expect(t.session.state.status, SessionStatus.unauthenticated);
      expect(await t.store.read(), isNull);
    });

    test('a network failure is rethrown and does NOT log the user out',
        () async {
      final store = InMemoryTokenStore('tok');
      final client = ApiClient(
          baseUrl: 'https://example.test',
          tokenProvider: store.read,
          dio: dioWith(ThrowingAdapter()));
      final session = Session(auth: AuthRepository(client), tokens: store);

      await expectLater(
          session.restore(),
          throwsA(isA<ApiException>()
              .having((e) => e.isNetwork, 'network', isTrue)));
      expect(await store.read(), 'tok');
      expect(session.state.status, SessionStatus.unknown);
    });

    test('sign in stores the token and publishes the user', () async {
      final t = build((r) => (
            status: 200,
            body: {
              'token': 'new-token',
              'token_type': 'Bearer',
              'expires_at': '2026-11-09T00:00:00+00:00',
              'user': userJson()
            }
          ));
      final events = <SessionStatus>[];
      final sub = t.session.changes.listen((s) => events.add(s.status));

      final user = await t.session
          .signIn(email: ' priya@example.com ', password: 'secret');
      await Future<void>.delayed(Duration.zero);
      await sub.cancel();

      expect(user.isPatient, isTrue);
      expect(await t.store.read(), 'new-token');
      expect(events, [SessionStatus.authenticated]);
      expect(t.log.single.body, containsPair('email', 'priya@example.com'));
    });

    test('a failed sign in leaves the session untouched', () async {
      final t = build((_) => (
            status: 422,
            body: {
              'message': 'These credentials do not match our records.',
              'errors': {
                'email': ['These credentials do not match our records.']
              }
            }
          ));
      await expectLater(t.session.signIn(email: 'a@b.co', password: 'x'),
          throwsA(isA<ApiException>()));
      expect(await t.store.read(), isNull);
      expect(t.session.state.status, SessionStatus.unknown);
    });

    test(
        'sign out always forgets the token locally, even when the server call fails',
        () async {
      final t = build((_) => (status: 500, body: {}), token: 'tok');
      await t.session.signOut();
      expect(await t.store.read(), isNull);
      expect(t.session.state.status, SessionStatus.unauthenticated);
      expect(t.log.single.path, '/api/v1/auth/logout');
    });

    test('registration sends no role and stores the returned patient token',
        () async {
      final t = build((_) =>
          (status: 201, body: {'token': 'reg-token', 'user': userJson()}));
      await t.session.register(
          name: 'Priya',
          email: 'p@e.co',
          password: 'Secret123',
          passwordConfirmation: 'Secret123',
          acceptTerms: true,
          timezone: 'Asia/Kolkata');

      final body = t.log.single.body as Map<String, dynamic>;
      expect(body.containsKey('role'), isFalse);
      expect(body['accept_terms'], isTrue);
      expect(await t.store.read(), 'reg-token');
    });

    test('a token the server rejects ends the session flagged as expired',
        () async {
      final t = build(
          (_) => (status: 401, body: {'message': 'Unauthenticated.'}),
          token: 'revoked');
      await t.session.restore();
      expect(t.session.state.expired, isTrue);
    });

    test('a user-initiated sign out is not reported as an expired session',
        () async {
      final t = build((_) => (status: 200, body: {}), token: 'tok');
      await t.session.signOut();
      expect(t.session.state.expired, isFalse);
    });

    test('signing out keeps the onboarding flag, so the intro never restarts',
        () async {
      final prefs = MemoryAppPreferences();
      await prefs.setOnboardingDone(true);
      final t = build((_) => (status: 200, body: {}), token: 'tok');
      await t.session.signOut();

      expect(prefs.onboardingDone, isTrue);
      expect(
          guardLocation(t.session.state, '/patient',
              onboardingDone: prefs.onboardingDone),
          Routes.signIn);
    });

    test('rotating the token replaces the stored one', () async {
      final t = build(
          (_) => (status: 200, body: {'token': 'rotated', 'user': userJson()}),
          token: 'old');
      await t.session.rotateToken();
      expect(await t.store.read(), 'rotated');
    });
  });
}

class _StubbornTokenStore extends InMemoryTokenStore {
  _StubbornTokenStore(super.token);

  @override
  Future<void> clear() async => throw StateError('keystore refused');
}
