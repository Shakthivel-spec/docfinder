import 'json.dart';

class AppNotification {
  const AppNotification({
    required this.id,
    required this.title,
    required this.body,
    required this.read,
    required this.createdAt,
    this.kind,
    this.appointmentId,
    this.route,
  });

  factory AppNotification.fromJson(Json json) => AppNotification(
        id: json.str('id'),
        kind: json.strOrNull('kind'),
        title: json.str('title', 'Notification'),
        body: json.str('body'),
        appointmentId: json.integerOrNull('appointment_id'),
        route: json.strOrNull('route'),
        read: json.boolean('read'),
        createdAt: DateTime.parse(json.str('created_at')),
      );

  final String id;
  final String? kind;
  final String title;
  final String body;
  final int? appointmentId;

  /// In-app deep link the notification opens (e.g. /patient/appointment/5, /doctor/chat/3), when it has one.
  final String? route;
  final bool read;
  final DateTime createdAt;

  AppNotification markRead() => AppNotification(
      id: id,
      kind: kind,
      title: title,
      body: body,
      appointmentId: appointmentId,
      route: route,
      read: true,
      createdAt: createdAt);
}

class NotificationPage {
  const NotificationPage(
      {required this.items,
      required this.unread,
      required this.currentPage,
      required this.lastPage});

  factory NotificationPage.fromJson(Json json) {
    final meta = json.obj('meta') ?? const {};
    return NotificationPage(
      items: json.objects('data').map(AppNotification.fromJson).toList(),
      unread: meta.integer('unread'),
      currentPage: meta.integer('current_page', 1),
      lastPage: meta.integer('last_page', 1),
    );
  }

  final List<AppNotification> items;
  final int unread;
  final int currentPage;
  final int lastPage;

  bool get hasMore => currentPage < lastPage;
}
