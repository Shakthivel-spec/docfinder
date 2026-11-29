import 'dart:async';
import 'dart:io' show Platform;

import 'package:doctor_core/doctor_core.dart';
import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_local_notifications/flutter_local_notifications.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../core/app_config.dart';
import '../core/providers.dart';
import '../features/support/support_screens.dart';

/// The in-app screen a push (or an in-app notification) asks to open. Set by [PushService]; consumed by the app shell,
/// which navigates once the user is signed in. Always passed through [safePushRoute] first.
final pendingPushRouteProvider = StateProvider<String?>((_) => null);

/// Only these in-app destinations can be opened from a notification, and only for the role that owns them, so a
/// crafted message can never navigate somewhere it should not (or into another role's screens).
String? safePushRoute(String? route, UserRole? role) {
  if (route == null || role == null || role == UserRole.admin) return null;
  final prefix = role == UserRole.doctor ? 'doctor' : 'patient';
  final allowed = RegExp('^/$prefix/(appointment/\\d+(/pay)?|chat/\\d+|chat|notifications|reports|support/\\d+|support)\$');
  // The video room: the start-time "Join Consultation" push and "the other person has joined" open it directly. The
  // server still decides whether this user may join that appointment.
  final room = RegExp(r'^/room/\d+$');
  return allowed.hasMatch(route) || room.hasMatch(route) ? route : null;
}

/// The Android notification channel the server targets (FcmClient::ANDROID_CHANNEL on the backend).
const pushAndroidChannelId = 'doctorapp_default';

/// Optional FCM registration. Disabled unless the app is built with --dart-define=PUSH_ENABLED=true AND a Firebase
/// project is configured (google-services.json / GoogleService-Info.plist, see README). Any failure is swallowed: push
/// must never break sign-in or booking. Messages carry no health details.
///
/// Delivery: in the BACKGROUND and when the app is TERMINATED the system shows the notification itself and a tap
/// opens the app on the message's `route`. In the FOREGROUND FCM shows nothing, so this shows a local notification.
class PushService {
  PushService(this._ref);

  final Ref _ref;
  bool _registered = false;

  /// This device's FCM token once registered (sent with sign-out so the server stops pushing to it).
  String? token;
  final _subs = <StreamSubscription<Object?>>[];
  final _local = FlutterLocalNotificationsPlugin();

  void registerIfEnabled() {
    if (!AppConfig.pushEnabled || _registered) return;
    _registered = true;
    unawaited(_register());
  }

  Future<void> _register() async {
    try {
      await Firebase.initializeApp();
      await _initLocalNotifications();

      final messaging = FirebaseMessaging.instance;
      final settings = await messaging.requestPermission();
      if (settings.authorizationStatus == AuthorizationStatus.denied) return;

      final fcmToken = await messaging.getToken();
      if (fcmToken != null) await _send(fcmToken);
      // Tokens rotate: every refresh is re-registered, so the server never keeps a dead one for this device.
      _subs.add(messaging.onTokenRefresh.listen((t) => unawaited(_send(t))));

      // Foreground: show it ourselves.
      _subs.add(FirebaseMessaging.onMessage.listen(_showForeground));
      // Background -> tap.
      _subs.add(FirebaseMessaging.onMessageOpenedApp.listen((m) {
        _ref.invalidate(unreadNotificationsProvider);
        refreshFor(m.data['kind'] as String?, m.data['appointment_id'] as String?);
        open(m.data['route'] as String?);
      }));
      // Terminated -> tap launched the app.
      final initial = await messaging.getInitialMessage();
      if (initial != null) open(initial.data['route'] as String?);
    } catch (e) {
      debugPrint('Push notifications unavailable: $e');
      _registered = false;
    }
  }

  Future<void> _initLocalNotifications() async {
    await _local.initialize(
      const InitializationSettings(
        android: AndroidInitializationSettings('@mipmap/ic_launcher'),
        iOS: DarwinInitializationSettings(),
      ),
      onDidReceiveNotificationResponse: (r) => open(r.payload),
    );
    final android = _local.resolvePlatformSpecificImplementation<AndroidFlutterLocalNotificationsPlugin>();
    await android?.createNotificationChannel(const AndroidNotificationChannel(
      pushAndroidChannelId,
      'Doctor Around notifications',
      description: 'Appointments, payments, messages and consultation updates',
      importance: Importance.high,
    ));
    await android?.requestNotificationsPermission();
  }

  Future<void> _showForeground(RemoteMessage m) async {
    // A new notification exists on the server: refresh the unread badge now, not at the next app start.
    _ref.invalidate(unreadNotificationsProvider);
    refreshFor(m.data['kind'] as String?, m.data['appointment_id'] as String?);
    final n = m.notification;
    if (n == null) return;
    // The same tag replaces the earlier notification instead of stacking a duplicate.
    final id = (n.android?.tag ?? m.messageId ?? n.title ?? '').hashCode & 0x7fffffff;
    await _local.show(
      id,
      n.title,
      n.body,
      NotificationDetails(
        android: AndroidNotificationDetails(
          pushAndroidChannelId,
          'Doctor Around notifications',
          importance: Importance.high,
          priority: Priority.high,
          tag: n.android?.tag,
        ),
        iOS: const DarwinNotificationDetails(presentAlert: true, presentSound: true),
      ),
      payload: m.data['route'] as String?,
    );
  }

  /// Reloads what a notification just made stale, so the screen under the user shows the change at once: a moved
  /// appointment time (support changed it), a check-in, a support reply.
  void refreshFor(String? kind, String? appointmentId) {
    final id = int.tryParse(appointmentId ?? '');
    if (id != null) {
      _ref.invalidate(patientAppointmentProvider(id));
      _ref.invalidate(doctorAppointmentProvider(id));
    }
    if (kind != null && kind.startsWith('support_')) {
      _ref.invalidate(supportInboxProvider);
      _ref.invalidate(supportUnreadProvider);
    }
  }

  /// Ask the app shell to open [route] (after the role check in [safePushRoute]).
  void open(String? route) {
    // Kept until the user is signed in (a cold start from a tap): the app shell opens it then.
    _ref.read(pendingPushRouteProvider.notifier).state = route;
  }

  Future<void> _send(String fcmToken) async {
    token = fcmToken;
    try {
      await _ref.read(authRepositoryProvider).registerDevice(
            token: fcmToken,
            platform: Platform.isIOS ? 'ios' : 'android',
          );
    } catch (e) {
      debugPrint('Could not register device token: $e');
    }
  }

  void dispose() {
    for (final s in _subs) {
      unawaited(s.cancel());
    }
  }
}

final pushServiceProvider = Provider<PushService>((ref) {
  final service = PushService(ref);
  ref.onDispose(service.dispose);
  return service;
});
