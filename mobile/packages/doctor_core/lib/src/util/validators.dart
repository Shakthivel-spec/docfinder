/// Form validators. They return an error message, or null when the value is acceptable.
/// Client-side checks only improve feedback; the server validates everything again.
abstract final class Validators {
  static final _email = RegExp(r'^[^\s@]+@[^\s@]+\.[^\s@]{2,}$');
  static final _phone = RegExp(r'^\+?[0-9 \-()]{7,20}$');

  static String? required(String? value, [String label = 'This field']) =>
      (value == null || value.trim().isEmpty) ? '$label is required' : null;

  static String? email(String? value) {
    final v = value?.trim() ?? '';
    if (v.isEmpty) return 'Email is required';
    return _email.hasMatch(v) ? null : 'Enter a valid email address';
  }

  static String? phoneOptional(String? value) {
    final v = value?.trim() ?? '';
    if (v.isEmpty) return null;
    return _phone.hasMatch(v) ? null : 'Enter a valid phone number';
  }

  /// Mirrors the server rule: at least 8 characters with letters and numbers.
  static String? newPassword(String? value) {
    final v = value ?? '';
    if (v.isEmpty) return 'Password is required';
    if (v.length < 8) return 'Use at least 8 characters';
    if (!RegExp(r'[A-Za-z]').hasMatch(v) || !RegExp(r'[0-9]').hasMatch(v)) {
      return 'Include both letters and numbers';
    }
    return null;
  }

  static String? passwordRequired(String? value) =>
      (value == null || value.isEmpty) ? 'Password is required' : null;

  static String? confirmation(String? value, String original) {
    if (value == null || value.isEmpty) return 'Please confirm your password';
    return value == original ? null : 'Passwords do not match';
  }

  /// `HH:mm` 24-hour time.
  static bool isHm(String value) =>
      RegExp(r'^([01]\d|2[0-3]):[0-5]\d$').hasMatch(value);
}
