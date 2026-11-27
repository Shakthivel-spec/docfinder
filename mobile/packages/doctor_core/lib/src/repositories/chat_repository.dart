import '../api/api_client.dart';
import '../models/chat.dart';
import '../models/json.dart';

/// Patient <-> doctor messaging. Messages are stored on the server; the app polls for new ones (and is nudged by a
/// push). The server decides who may chat: only a doctor and patient with an active appointment together.
class ChatRepository {
  ChatRepository(this._api);

  final ApiClient _api;

  Future<ChatInbox> conversations() async {
    final json = await _api.get('chat/conversations');
    return ChatInbox(
      conversations: json.objects('data').map(ChatConversation.fromJson).toList(),
      unread: (json.obj('meta') ?? const {}).integer('unread'),
    );
  }

  Future<int> unread() async =>
      (await _api.get('chat/unread')).obj('data')?.integer('unread') ?? 0;

  /// Opens (creating on first use) the conversation behind one of my appointments. 403 `chat_not_allowed` when the
  /// appointment does not allow messaging (unpaid, cancelled...).
  Future<ChatConversation> open(int appointmentId) async => ChatConversation.fromJson(
      (await _api.post('chat/conversations', body: {'appointment_id': appointmentId})).obj('data') ?? const {});

  /// Latest [limit] messages; [before] pages back in history, [after] fetches what arrived since the last poll.
  Future<ChatPage> messages(int conversationId, {int? before, int? after, int limit = 40}) async =>
      ChatPage.fromJson(await _api.get('chat/conversations/$conversationId/messages', query: {
        if (before != null) 'before': before,
        if (after != null) 'after': after,
        'limit': limit,
      }));

  /// [clientId] makes a retried send idempotent: the same id is stored once.
  Future<ChatMessage> send(int conversationId, String body, {required String clientId}) async =>
      ChatMessage.fromJson((await _api.post('chat/conversations/$conversationId/messages',
              body: {'body': body, 'client_id': clientId}))
          .obj('data') ??
          const {});

  /// Mute or unmute message notifications for one conversation. Messages still arrive; only the push stops.
  Future<bool> setConversationMuted(int conversationId, bool muted) async =>
      (await _api.put('chat/conversations/$conversationId/mute', body: {'muted': muted})).obj('data')?.boolean('muted') ?? muted;

  /// The doctor's switch for muting every conversation's notifications.
  Future<ChatSettings> settings() async =>
      ChatSettings.fromJson((await _api.get('chat/settings')).obj('data') ?? const {});

  Future<ChatSettings> setMessagesMuted(bool muted) async => ChatSettings.fromJson(
      (await _api.put('chat/settings', body: {'messages_muted': muted})).obj('data') ?? const {});

  Future<int> markRead(int conversationId) async =>
      ((await _api.post('chat/conversations/$conversationId/read')).obj('meta') ?? const {}).integer('unread');
}

class ChatInbox {
  const ChatInbox({required this.conversations, required this.unread});

  final List<ChatConversation> conversations;
  final int unread;
}
