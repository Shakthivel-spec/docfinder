import '../api/api_client.dart';
import '../models/app_notification.dart';

class NotificationRepository {
  NotificationRepository(this._api);

  final ApiClient _api;

  Future<NotificationPage> list({int page = 1}) async =>
      NotificationPage.fromJson(
          await _api.get('notifications', query: {'page': page}));

  Future<void> markRead(String id) async {
    await _api.patch('notifications/$id/read');
  }

  Future<void> markAllRead() async {
    await _api.post('notifications/read-all');
  }

  /// Removes one notification from the signed-in user's own inbox (appointment/payment records are untouched).
  Future<void> delete(String id) async {
    await _api.delete('notifications/$id');
  }

  /// "Clear all": empties the signed-in user's own inbox.
  Future<void> clearAll() async {
    await _api.delete('notifications');
  }
}
