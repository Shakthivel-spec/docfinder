import '../api/api_client.dart';
import '../models/json.dart';
import '../models/support.dart';

/// Customer support for patients and doctors: contact the platform's support team about an appointment (time change,
/// reschedule or cancellation help, payment or video problems) and keep the conversation going. The server only ever
/// returns the caller's own requests.
class SupportRepository {
  SupportRepository(this._api);

  final ApiClient _api;

  Future<List<SupportCategory>> categories() async =>
      (await _api.get('support/categories')).objects('data').map(SupportCategory.fromJson).toList();

  Future<SupportInbox> list({int? appointmentId}) async {
    final json = await _api.get('support/requests', query: {if (appointmentId != null) 'appointment_id': appointmentId});
    return SupportInbox(
      requests: json.objects('data').map(SupportRequest.fromJson).toList(),
      unread: (json.obj('meta') ?? const {}).integer('unread'),
    );
  }

  /// Sends a new request (or adds to the open one for the same appointment and category).
  Future<SupportRequest> create({required String category, required String message, int? appointmentId}) async =>
      SupportRequest.fromJson((await _api.post('support/requests', body: {
        'category': category,
        'message': message,
        if (appointmentId != null) 'appointment_id': appointmentId,
      }))
          .obj('data') ??
          const {});

  /// The whole conversation; opening it marks the replies as read.
  Future<SupportRequest> detail(int id) async =>
      SupportRequest.fromJson((await _api.get('support/requests/$id')).obj('data') ?? const {});

  Future<SupportRequest> send(int id, String message) async => SupportRequest.fromJson(
      (await _api.post('support/requests/$id/messages', body: {'message': message})).obj('data') ?? const {});

  Future<int> unread() async => (await _api.get('support/unread')).obj('data')?.integer('unread') ?? 0;
}
