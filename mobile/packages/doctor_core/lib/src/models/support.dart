import 'json.dart';

/// One of the fixed issue categories a patient or doctor can pick when contacting support.
class SupportCategory {
  const SupportCategory(this.value, this.label);

  factory SupportCategory.fromJson(Json json) =>
      SupportCategory(json.str('value'), json.str('label'));

  final String value;
  final String label;
}

class SupportMessage {
  const SupportMessage({
    required this.id,
    required this.from,
    required this.sender,
    required this.body,
    required this.createdAt,
  });

  factory SupportMessage.fromJson(Json json) => SupportMessage(
        id: json.integer('id'),
        from: json.str('from'),
        sender: json.str('sender'),
        body: json.str('body'),
        createdAt: json.dateTime('created_at') ?? DateTime.now().toUtc(),
      );

  final int id;

  /// requester (me) | staff | system
  final String from;
  final String sender;
  final String body;
  final DateTime createdAt;

  bool get isMine => from == 'requester';
  bool get isSystem => from == 'system';
}

/// The appointment a support request is about (a small summary, enough to show and to open it).
class SupportAppointment {
  const SupportAppointment({
    required this.id,
    required this.reference,
    required this.startsAt,
    required this.statusLabel,
    this.doctorName,
    this.patientName,
  });

  factory SupportAppointment.fromJson(Json json) => SupportAppointment(
        id: json.integer('id'),
        reference: json.str('reference'),
        startsAt: json.dateTime('starts_at') ?? DateTime.now().toUtc(),
        statusLabel: (json.obj('status') ?? const {}).str('label'),
        doctorName: json.strOrNull('doctor_name'),
        patientName: json.strOrNull('patient_name'),
      );

  final int id;
  final String reference;
  final DateTime startsAt;
  final String statusLabel;
  final String? doctorName;
  final String? patientName;
}

class SupportRequest {
  const SupportRequest({
    required this.id,
    required this.reference,
    required this.categoryValue,
    required this.categoryLabel,
    required this.subject,
    required this.statusValue,
    required this.statusLabel,
    required this.unread,
    this.appointment,
    this.lastMessageAt,
    this.lastMessage,
    this.messages = const [],
  });

  factory SupportRequest.fromJson(Json json) => SupportRequest(
        id: json.integer('id'),
        reference: json.str('reference'),
        categoryValue: (json.obj('category') ?? const {}).str('value'),
        categoryLabel: (json.obj('category') ?? const {}).str('label'),
        subject: json.str('subject'),
        statusValue: (json.obj('status') ?? const {}).str('value'),
        statusLabel: (json.obj('status') ?? const {}).str('label'),
        unread: json.boolean('unread'),
        appointment: json.obj('appointment') == null
            ? null
            : SupportAppointment.fromJson(json.obj('appointment')!),
        lastMessageAt: json.dateTime('last_message_at'),
        lastMessage: json.strOrNull('last_message'),
        messages: json.objects('messages').map(SupportMessage.fromJson).toList(),
      );

  final int id;
  final String reference;
  final String categoryValue;
  final String categoryLabel;
  final String subject;

  /// open | in_progress | waiting_for_user | resolved | closed
  final String statusValue;
  final String statusLabel;
  final bool unread;
  final SupportAppointment? appointment;
  final DateTime? lastMessageAt;
  final String? lastMessage;
  final List<SupportMessage> messages;

  bool get isClosed => statusValue == 'closed';
}

class SupportInbox {
  const SupportInbox({required this.requests, required this.unread});

  final List<SupportRequest> requests;
  final int unread;
}
