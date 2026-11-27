import 'dart:async';

import '../api/api_exception.dart';
import '../models/user.dart';
import '../repositories/auth_repository.dart';
import 'token_store.dart';

enum SessionStatus {
  /// App just started; the stored token has not been checked yet.
  unknown,
  unauthenticated,
  authenticated,
}

class SessionState {
  const SessionState(this.status, [this.user, this.expired = false]);

  const SessionState.unknown() : this(SessionStatus.unknown);

  /// [expired] is true when the SERVER ended the session (token expired/revoked, account deactivated),
  /// as opposed to the user choosing to sign out. The login screen uses it to explain what happened.
  const SessionState.signedOut({bool expired = false})
      : this(SessionStatus.unauthenticated, null, expired);

  final SessionStatus status;
  final AppUser? user;
  final bool expired;

  bool get isAuthenticated =>
      status == SessionStatus.authenticated && user != null;
  UserRole? get role => user?.role;
  bool get mustChangePassword => user?.mustChangePassword ?? false;
}

/// Holds who is signed in. The role and permissions it exposes decide which screens are SHOWN; the server
/// independently refuses anything the user is not allowed to do.
class Session {
  Session({required AuthRepository auth, required TokenStore tokens})
      : _auth = auth,
        _tokens = tokens;

  final AuthRepository _auth;
  final TokenStore _tokens;

  final _controller = StreamController<SessionState>.broadcast();
  SessionState _state = const SessionState.unknown();

  SessionState get state => _state;
  Stream<SessionState> get changes => _controller.stream;

  void _emit(SessionState next) {
    _state = next;
    _controller.add(next);
  }

  /// Called at startup. A rejected token (expired, revoked, account deactivated) signs the user out;
  /// a network failure is rethrown so the UI can offer "Retry" instead of logging out an offline user.
  Future<void> restore() async {
    final token = await _tokens.read();
    if (token == null || token.isEmpty) {
      _emit(const SessionState.signedOut());
      return;
    }
    try {
      final user = await _auth.me();
      _emit(SessionState(SessionStatus.authenticated, user));
    } on ApiException catch (e) {
      if (e.isUnauthorized || (e.isForbidden && !e.mustChangePassword)) {
        await _forgetToken();
        _emit(const SessionState.signedOut(expired: true));
        return;
      }
      rethrow;
    }
  }

  Future<AppUser> signIn(
      {required String email,
      required String password,
      UserRole? role,
      String? otp,
      String deviceName = 'mobile'}) async {
    final result = await _auth.login(
        email: email,
        password: password,
        role: role,
        otp: otp,
        deviceName: deviceName);
    await _tokens.write(result.token);
    _emit(SessionState(SessionStatus.authenticated, result.user));
    return result.user;
  }

  /// Completes a Google / Microsoft sign-in (see [AuthRepository.socialExchange]) and stores the token like a password sign-in.
  Future<AppUser> signInWithSocial({required String code, required String verifier, String? otp, String deviceName = 'mobile'}) async {
    final result = await _auth.socialExchange(code: code, verifier: verifier, otp: otp, deviceName: deviceName);
    await _tokens.write(result.token);
    _emit(SessionState(SessionStatus.authenticated, result.user));
    return result.user;
  }

  Future<AppUser> register({
    required String name,
    required String email,
    required String password,
    required String passwordConfirmation,
    required bool acceptTerms,
    String? phone,
    String? timezone,
    String deviceName = 'mobile',
  }) async {
    final result = await _auth.register(
      name: name,
      email: email,
      password: password,
      passwordConfirmation: passwordConfirmation,
      acceptTerms: acceptTerms,
      phone: phone,
      timezone: timezone,
      deviceName: deviceName,
    );
    await _tokens.write(result.token);
    _emit(SessionState(SessionStatus.authenticated, result.user));
    return result.user;
  }

  /// Reloads the profile (e.g. after editing it or changing the password).
  Future<void> reloadUser() async {
    final user = await _auth.me();
    _emit(SessionState(SessionStatus.authenticated, user));
  }

  /// Best-effort server logout (revokes the token), then always forget it locally.
  Future<void> signOut({String? deviceToken}) async {
    try {
      await _auth.logout(deviceToken: deviceToken);
    } on ApiException {
      // Offline or already revoked: still sign out on this device.
    }
    await expire();
  }

  /// Local sign-out only. Pass `expired: true` when the server answered 401 to an authenticated request.
  Future<void> expire({bool expired = false}) async {
    await _forgetToken();
    _emit(SessionState.signedOut(expired: expired));
  }

  /// Forgets the stored token. A keystore that refuses the delete (seen on a cold-booted Android device) must never keep
  /// a rejected session on screen as a generic error: the user is signed out either way.
  Future<void> _forgetToken() async {
    try {
      await _tokens.clear();
    } catch (_) {/* signed out regardless */}
  }

  /// Swaps the stored token for a fresh one (old one is revoked by the server).
  Future<void> rotateToken() async {
    final result = await _auth.refresh();
    await _tokens.write(result.token);
    _emit(SessionState(SessionStatus.authenticated, result.user));
  }

  Future<void> dispose() => _controller.close();
}
