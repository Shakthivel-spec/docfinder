import 'doctor.dart';
import 'json.dart';

enum UserRole {
  patient,
  doctor,
  admin;

  static UserRole parse(String? value) => UserRole.values.firstWhere(
        (r) => r.name == value,
        // Unknown roles get the least privileged one: the server still enforces everything.
        orElse: () => UserRole.patient,
      );
}

/// The signed-in user as returned by `/auth/login` and `/me`. [role] and [permissions] come from the
/// server and drive navigation only; every API call is re-authorised by the backend.
class AppUser {
  const AppUser({
    required this.id,
    required this.name,
    required this.email,
    required this.role,
    required this.status,
    this.phone,
    this.permissions = const [],
    this.mustChangePassword = false,
    this.timezone,
    this.photoUrl,
    this.dateOfBirth,
    this.gender,
    this.doctor,
    this.canManageAvailability = false,
    this.emailVerified = true,
  });

  factory AppUser.fromJson(Json json) => AppUser(
        id: json.integer('id'),
        name: json.str('name'),
        email: json.str('email'),
        phone: json.strOrNull('phone'),
        role: UserRole.parse(json.strOrNull('role')),
        status: json.str('status', 'active'),
        permissions: json.strings('permissions'),
        mustChangePassword: json.boolean('must_change_password'),
        timezone: json.strOrNull('timezone'),
        photoUrl: json.strOrNull('photo_url'),
        dateOfBirth: json.obj('profile')?.strOrNull('date_of_birth'),
        gender: json.obj('profile')?.strOrNull('gender'),
        doctor: json.obj('doctor') == null
            ? null
            : Doctor.fromJson(json.obj('doctor')!),
        canManageAvailability: json.boolean('can_manage_availability'),
        // An older server does not send it: treat as verified rather than blocking people.
        emailVerified: json.boolean('email_verified', true),
      );

  final int id;
  final String name;
  final String email;

  /// Booking needs a verified email address (the server enforces it).
  final bool emailVerified;
  final String? phone;
  final UserRole role;
  final String status;
  final List<String> permissions;
  final bool mustChangePassword;
  final String? timezone;

  /// The user's own profile photo (doctors and patients set it themselves), or null.
  final String? photoUrl;
  final String? dateOfBirth;
  final String? gender;
  final Doctor? doctor;
  final bool canManageAvailability;

  bool get isPatient => role == UserRole.patient;
  bool get isDoctor => role == UserRole.doctor;
  bool get isAdmin => role == UserRole.admin;

  String get firstName {
    final cleaned = name.replaceFirst(
        RegExp(r'^(dr\.?|prof\.?|mr\.?|ms\.?|mrs\.?)\s+', caseSensitive: false),
        '');
    final parts = cleaned.trim().split(RegExp(r'\s+'));
    return parts.isEmpty || parts.first.isEmpty ? name : parts.first;
  }

  String get initials {
    final parts =
        name.trim().split(RegExp(r'\s+')).where((p) => p.isNotEmpty).take(2);
    return parts.map((p) => p[0].toUpperCase()).join();
  }

  bool hasPermission(String key) => permissions.contains(key);
}

/// Result of a successful sign-in / registration.
class AuthResult {
  const AuthResult({required this.token, required this.user, this.expiresAt});

  factory AuthResult.fromJson(Json json) => AuthResult(
        token: json.str('token'),
        user: AppUser.fromJson(json.obj('user') ?? const {}),
        expiresAt: json.dateTime('expires_at'),
      );

  final String token;
  final AppUser user;
  final DateTime? expiresAt;
}
