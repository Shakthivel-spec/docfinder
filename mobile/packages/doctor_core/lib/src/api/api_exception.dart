/// A failed API call, normalised from the backend's error format:
///   { "message": "...", "error": { "code": "slot_unavailable" } }   (business rule / auth errors)
///   { "message": "...", "errors": { "email": ["..."] } }            (validation, HTTP 422)
class ApiException implements Exception {
  const ApiException({
    required this.statusCode,
    required this.message,
    this.code,
    this.fieldErrors = const {},
    this.existingId,
    this.details = const {},
  });

  /// Transport failure (no connection, timeout, DNS...). [statusCode] is 0.
  const ApiException.network(
      [this.message =
          "We can't connect right now. Please check your internet connection and try again."])
      : statusCode = 0,
        code = 'network',
        fieldErrors = const {},
        existingId = null,
        details = const {};

  /// The server did not answer in time. The request MAY have been processed, so callers that create things
  /// must retry with the same idempotency key rather than start over.
  const ApiException.timeout(
      [this.message =
          'This is taking longer than usual. Please try again.'])
      : statusCode = 0,
        code = 'timeout',
        fieldErrors = const {},
        existingId = null,
        details = const {};

  final int statusCode;
  final String message;

  /// Machine-readable code such as `slot_unavailable`, `cancellation_deadline_passed`, `account_inactive`.
  final String? code;
  final Map<String, List<String>> fieldErrors;

  /// The id of the record that already exists (`error.id`), e.g. consultation notes behind a `note_exists` 409.
  final int? existingId;

  /// Extra machine-readable context (`error.details`), e.g. the bookings a schedule change would strand.
  final Map<String, dynamic> details;

  /// The doctor's schedule change would leave booked appointments outside the new hours; nothing was saved.
  bool get isScheduleConflict => code == 'schedule_conflicts';

  /// Any transport failure, including a timeout.
  bool get isNetwork => statusCode == 0;
  bool get isTimeout => code == 'timeout';
  bool get isUnauthorized => statusCode == 401;
  bool get isForbidden => statusCode == 403;
  bool get isNotFound => statusCode == 404;
  bool get isValidation => statusCode == 422 && fieldErrors.isNotEmpty;

  /// The slot was taken (or no longer exists): the UI should refresh the slot list.
  bool get isSlotConflict => code == 'slot_unavailable';

  /// Video provider credentials have not been configured by the administrator yet.
  bool get isVideoNotConfigured => statusCode == 503;

  bool get mustChangePassword => code == 'password_change_required';

  /// First validation message for [field], if any.
  String? fieldError(String field) {
    final list = fieldErrors[field];
    return (list == null || list.isEmpty) ? null : list.first;
  }

  @override
  String toString() =>
      'ApiException($statusCode${code != null ? ', $code' : ''}): $message';
}
