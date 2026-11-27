/// The two values a password reset needs, taken from the link in the "reset your password" email
/// (`https://host/reset-password/<token>?email=<address>`).
class ResetLink {
  const ResetLink({required this.token, required this.email});

  final String token;
  final String email;

  /// Returns null unless [input] is a reset link carrying both a token and an email address.
  static ResetLink? parse(String input) {
    final uri = Uri.tryParse(input.trim());
    if (uri == null) return null;

    final segments = uri.pathSegments;
    final at = segments.indexOf('reset-password');
    if (at < 0 || at + 1 >= segments.length) return null;

    final token = segments[at + 1];
    final email = uri.queryParameters['email'];
    if (token.isEmpty || email == null || !email.contains('@')) return null;

    return ResetLink(token: token, email: email);
  }
}
