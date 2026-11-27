import 'json.dart';

class ChatPerson {
  const ChatPerson({required this.id, required this.name, required this.role, this.photoUrl});

  factory ChatPerson.fromJson(Json json) => ChatPerson(
        id: json.integer('id'),
        name: json.str('name'),
        role: json.str('role'),
        photoUrl: json.strOrNull('photo_url'),
      );

  final int id;
  final String name;
  final String role;
  final String? photoUrl;
}

class ChatConversation {
  const ChatConversation({
    required this.id,
    required this.other,
    required this.unread,
    required this.canSend,
    this.muted = false,
    this.lastPreview,
    this.lastMine = false,
    this.lastMessageAt,
  });

  factory ChatConversation.fromJson(Json json) {
    final last = json.obj('last_message');
    return ChatConversation(
      id: json.integer('id'),
      other: ChatPerson.fromJson(json.obj('other') ?? const {}),
      unread: json.integer('unread'),
      canSend: json.boolean('can_send'),
      muted: json.boolean('muted'),
      lastPreview: last?.strOrNull('preview'),
      lastMine: last?.boolean('mine') ?? false,
      lastMessageAt: json.dateTime('last_message_at'),
    );
  }

  final int id;
  final ChatPerson other;
  final int unread;

  /// False once no appointment allows messaging any more (history stays readable).
  final bool canSend;

  /// I muted this conversation: its messages arrive silently (no push), and the unread count still grows.
  final bool muted;
  final String? lastPreview;
  final bool lastMine;
  final DateTime? lastMessageAt;
}

class ChatMessage {
  const ChatMessage({
    required this.id,
    required this.body,
    required this.mine,
    required this.createdAt,
    this.read = false,
    this.readAt,
    this.clientId,
    this.pending = false,
    this.failed = false,
  });

  factory ChatMessage.fromJson(Json json) => ChatMessage(
        id: json.integer('id'),
        body: json.str('body'),
        mine: json.boolean('mine'),
        createdAt: DateTime.parse(json.str('created_at')),
        read: json.boolean('read'),
        readAt: json.dateTime('read_at'),
        clientId: json.strOrNull('client_id'),
      );

  /// A message typed on this device that the server has not confirmed yet (shown greyed, with a retry if it fails).
  factory ChatMessage.local({required String body, required String clientId}) =>
      ChatMessage(id: 0, body: body, mine: true, createdAt: DateTime.now().toUtc(), clientId: clientId, pending: true);

  final int id;
  final String body;
  final bool mine;
  final DateTime createdAt;
  final bool read;
  final DateTime? readAt;
  final String? clientId;
  final bool pending;
  final bool failed;

  ChatMessage copyWith({bool? pending, bool? failed, bool? read}) => ChatMessage(
        id: id,
        body: body,
        mine: mine,
        createdAt: createdAt,
        read: read ?? this.read,
        readAt: readAt,
        clientId: clientId,
        pending: pending ?? this.pending,
        failed: failed ?? this.failed,
      );
}

class ChatPage {
  const ChatPage({required this.messages, required this.canSend, required this.unread, required this.hasMore, this.muted = false});

  factory ChatPage.fromJson(Json json) {
    final meta = json.obj('meta') ?? const {};
    return ChatPage(
      messages: json.objects('data').map(ChatMessage.fromJson).toList(),
      canSend: meta.boolean('can_send', true),
      unread: meta.integer('unread'),
      hasMore: meta.boolean('has_more'),
      muted: meta.boolean('muted'),
    );
  }

  final List<ChatMessage> messages;
  final bool canSend;
  final int unread;
  final bool hasMore;

  /// I muted this conversation's notifications.
  final bool muted;
}

/// A doctor's "do not disturb for messages" switch. [inConsultation] is true while a video call is silencing pushes by itself.
class ChatSettings {
  const ChatSettings({required this.messagesMuted, this.inConsultation = false});

  factory ChatSettings.fromJson(Json json) => ChatSettings(
        messagesMuted: json.boolean('messages_muted'),
        inConsultation: json.boolean('in_consultation'),
      );

  final bool messagesMuted;
  final bool inConsultation;
}
