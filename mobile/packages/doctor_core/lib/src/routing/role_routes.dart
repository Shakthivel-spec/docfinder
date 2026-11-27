import '../models/user.dart';
import '../session/session.dart';

/// Route locations. Kept here (not in the Flutter layer) so the access rules can be unit-tested.
abstract final class Routes {
  static const splash = '/splash';
  static const onboarding = '/onboarding';

  /// The same slides, replayed on demand from Settings. Open to every state; finishing just pops.
  static const tour = '/tour';
  /// The "Choose Your Login" role picker. The credentials form lives under it: `/sign-in/{role}`.
  static const signIn = '/sign-in';
  static String signInFor(UserRole role) => '$signIn/${role.name}';
  static const signUp = '/sign-up';
  static const forgotPassword = '/forgot-password';
  static const resetPassword = '/reset-password';
  static const terms = '/terms';
  static const privacy = '/privacy';
  static const changePassword = '/change-password';
  static const adminHome = '/admin';
  static const patientHome = '/patient';
  static const doctorHome = '/doctor';

  /// Shared, role-independent routes (still require a valid session unless listed as public).
  static const roomPrefix = '/room';

  static String homeFor(UserRole role) => switch (role) {
        UserRole.patient => patientHome,
        UserRole.doctor => doctorHome,
        UserRole.admin => adminHome,
      };
}

const _publicLocations = {
  Routes.onboarding,
  Routes.signIn,
  Routes.signUp,
  Routes.forgotPassword,
  Routes.resetPassword
};
const _alwaysAllowed = {Routes.terms, Routes.privacy, Routes.tour};

/// Public (signed-out) screens. `/sign-in/{role}` is the credentials form behind the role picker.
bool _isPublic(String location) =>
    _publicLocations.contains(location) || _isPrefix(location, Routes.signIn);

bool _isPrefix(String location, String prefix) =>
    location == prefix || location.startsWith('$prefix/');

/// Decides where a navigation attempt should land. Returns `null` when [location] is fine as it is.
///
/// This only keeps people from seeing screens that aren't theirs. It is NOT the security boundary:
/// every API endpoint enforces role and ownership on the server.
///
/// [onboardingDone] is the persisted "first-run intro finished" flag. It only matters while signed out:
/// first-time visitors see the intro once, everyone else lands on Login (so signing out never restarts it).
String? guardLocation(
  SessionState session,
  String location, {
  bool onboardingDone = true,
}) {
  // Legal pages are readable by everyone, signed in or not.
  if (_alwaysAllowed.contains(location)) return null;

  switch (session.status) {
    case SessionStatus.unknown:
      return location == Routes.splash ? null : Routes.splash;

    case SessionStatus.unauthenticated:
      if (!onboardingDone) {
        return location == Routes.onboarding ? null : Routes.onboarding;
      }
      // The intro is a one-off: once finished it is no longer a destination (Routes.tour replays it).
      if (location == Routes.onboarding) return Routes.signIn;
      return _isPublic(location) ? null : Routes.signIn;

    case SessionStatus.authenticated:
      final user = session.user!;

      if (user.mustChangePassword) {
        return location == Routes.changePassword ? null : Routes.changePassword;
      }
      if (location == Routes.changePassword) return Routes.homeFor(user.role);

      // Signed-in users have no business on the public/entry screens.
      if (location == Routes.splash || _isPublic(location)) {
        return Routes.homeFor(user.role);
      }

      switch (user.role) {
        case UserRole.patient:
          if (_isPrefix(location, Routes.patientHome) ||
              _isPrefix(location, Routes.roomPrefix)) {
            return null;
          }
          return Routes.patientHome;
        case UserRole.doctor:
          if (_isPrefix(location, Routes.doctorHome) ||
              _isPrefix(location, Routes.roomPrefix)) {
            return null;
          }
          return Routes.doctorHome;
        case UserRole.admin:
          // Admins get the read-only mobile admin area; the full console is the web panel.
          return _isPrefix(location, Routes.adminHome) ? null : Routes.adminHome;
      }
  }
}
