import '../api/api_client.dart';
import '../models/json.dart';
import '../models/user.dart';

class AuthRepository {
  AuthRepository(this._api);

  final ApiClient _api;

  /// [role] is the door the user picked (Admin / Patient / Doctor Login). It is sent so the server can refuse a
  /// mismatch with the usual "credentials do not match" message; it never decides what the user can do, the
  /// role in the response does.
  Future<AuthResult> login(
          {required String email,
          required String password,
          UserRole? role,
          String? otp,
          String deviceName = 'mobile'}) async =>
      AuthResult.fromJson(await _api.post('auth/login', body: {
        'email': email.trim(),
        'password': password,
        if (role != null) 'role': role.name,
        // Only for accounts with two-step verification: the server asks for it (`mfa_required`) after the password.
        if (otp != null && otp.trim().isNotEmpty) 'otp': otp.trim(),
        'device_name': deviceName,
      }));

  /// Google / Microsoft sign-in. The app opened the system browser at `/auth/{provider}/redirect?client=app&...`, got a one-time
  /// [code] back on its deep link and swaps it here, proving it is the same app with the PKCE [verifier]. The provider's
  /// client secret never reaches the device; the server verified the identity and decided which account it is.
  /// Throws `mfa_required` (422) for an account with two-step verification: call again with [otp].
  Future<AuthResult> socialExchange({
    required String code,
    required String verifier,
    String? otp,
    String deviceName = 'mobile',
  }) async =>
      AuthResult.fromJson(await _api.post('auth/social/exchange', body: {
        'code': code,
        'verifier': verifier,
        if (otp != null && otp.trim().isNotEmpty) 'otp': otp.trim(),
        'device_name': deviceName,
      }));

  /// Signs in with an ID token the app already holds (a native Google / Microsoft SDK). The server verifies the token itself.
  Future<AuthResult> socialToken({
    required String provider,
    required String idToken,
    required UserRole role,
    String? otp,
    String deviceName = 'mobile',
  }) async =>
      AuthResult.fromJson(await _api.post('auth/social/token', body: {
        'provider': provider,
        'id_token': idToken,
        'role': role.name,
        if (otp != null && otp.trim().isNotEmpty) 'otp': otp.trim(),
        'device_name': deviceName,
      }));

  /// Patients only: the server ignores any attempt to pick a role.
  Future<AuthResult> register({
    required String name,
    required String email,
    required String password,
    required String passwordConfirmation,
    required bool acceptTerms,
    String? phone,
    String? timezone,
    String deviceName = 'mobile',
  }) async =>
      AuthResult.fromJson(await _api.post('auth/register', body: {
        'name': name.trim(),
        'email': email.trim(),
        if (phone != null && phone.trim().isNotEmpty) 'phone': phone.trim(),
        'password': password,
        'password_confirmation': passwordConfirmation,
        'accept_terms': acceptTerms,
        if (timezone != null) 'timezone': timezone,
        'device_name': deviceName,
      }));

  /// Confirms the 6-digit code emailed at sign-up. A wrong or expired code is a 422 with a message on `code`.
  Future<AppUser> verifyEmail(String code) async => AppUser.fromJson(
      (await _api.post('auth/verify-email', body: {'code': code})).obj('user') ?? const {});

  Future<String> resendVerification() async =>
      (await _api.post('auth/resend-verification')).str('message');

  Future<AppUser> me() async =>
      AppUser.fromJson((await _api.get('me')).obj('data') ?? const {});

  /// Rotates the token: the old one is revoked server-side.
  Future<AuthResult> refresh() async =>
      AuthResult.fromJson(await _api.post('auth/refresh'));

  /// [deviceToken] is this phone's push token; the server forgets it so a signed-out device stops
  /// receiving notifications.
  Future<void> logout({String? deviceToken}) async {
    await _api.post('auth/logout',
        body: deviceToken == null ? null : {'device_token': deviceToken});
  }

  Future<String> forgotPassword(String email) async =>
      (await _api.post('auth/forgot-password', body: {'email': email.trim()}))
          .str('message');

  /// Completes a password reset with the values from the emailed link. The server revokes every session.
  Future<String> resetPassword({
    required String token,
    required String email,
    required String password,
    required String confirmation,
  }) async =>
      (await _api.post('auth/reset-password', body: {
        'token': token,
        'email': email.trim(),
        'password': password,
        'password_confirmation': confirmation,
      }))
          .str('message');

  Future<void> changePassword({
    required String currentPassword,
    required String newPassword,
    required String confirmation,
  }) async {
    await _api.post('auth/change-password', body: {
      'current_password': currentPassword,
      'password': newPassword,
      'password_confirmation': confirmation,
    });
  }

  Future<AppUser> updateProfile({
    required String name,
    String? phone,
    String? dateOfBirth,
    String? gender,
    String? timezone,
  }) async =>
      AppUser.fromJson((await _api.patch('me', body: {
            'name': name.trim(),
            'phone': phone,
            'date_of_birth': dateOfBirth,
            'gender': gender,
            'timezone': timezone,
          }))
              .obj('data') ??
          const {});

  /// Sets the signed-in user's own profile photo (JPG, PNG or WebP, up to 3 MB; the server re-checks everything).
  Future<AppUser> uploadPhoto(List<int> bytes, String filename) async =>
      AppUser.fromJson((await _api.postFile('me/photo', field: 'photo', bytes: bytes, filename: filename)).obj('data') ?? const {});

  Future<AppUser> removePhoto() async =>
      AppUser.fromJson((await _api.delete('me/photo')).obj('data') ?? const {});

  Future<void> registerDevice({required String token, String? platform}) async {
    await _api.post('devices',
        body: {'token': token, if (platform != null) 'platform': platform});
  }

  Future<void> removeDevice(String token) async {
    await _api.delete('devices', body: {'token': token});
  }
}
