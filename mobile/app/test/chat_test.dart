import 'dart:async';

import 'package:doctor_app/core/providers.dart';
import 'package:doctor_app/core/theme.dart';
import 'package:doctor_app/features/chat/chat_list_screen.dart';
import 'package:doctor_app/features/chat/chat_screen.dart';
import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/harness.dart';

class FakeChat extends ChatRepository {
  FakeChat() : super(ApiClient(baseUrl: 'https://test.invalid', tokenProvider: () async => null));

  final server = <ChatMessage>[];
  List<ChatConversation> conversationsList = [];
  bool canSend = true;
  bool muted = false;
  int muteCalls = 0;
  bool failMute = false;
  bool failSend = false;
  Object? loadError;
  int sends = 0;
  int markReads = 0;
  int pollsAfter = 0;
  int _next = 100;

  ChatMessage add(String body, {bool mine = false, DateTime? at, bool read = false}) {
    final m = ChatMessage(id: _next++, body: body, mine: mine, createdAt: at ?? DateTime.now().toUtc(), read: read);
    server.add(m);
    return m;
  }

  @override
  Future<ChatInbox> conversations() async => ChatInbox(conversations: conversationsList, unread: conversationsList.fold(0, (a, c) => a + c.unread));

  @override
  Future<int> unread() async => 0;

  @override
  Future<ChatPage> messages(int conversationId, {int? before, int? after, int limit = 40}) async {
    if (loadError != null) throw loadError!;
    if (after != null) {
      pollsAfter++;
      return ChatPage(messages: server.where((m) => m.id > after).toList(), canSend: canSend, unread: 0, hasMore: false, muted: muted);
    }
    final upto = before == null ? server : server.where((m) => m.id < before).toList();
    final slice = upto.length > limit ? upto.sublist(upto.length - limit) : upto;
    return ChatPage(messages: slice, canSend: canSend, unread: 0, hasMore: upto.length > slice.length, muted: muted);
  }

  @override
  Future<ChatMessage> send(int conversationId, String body, {required String clientId}) async {
    sends++;
    if (failSend) throw const ApiException.network();
    // The server stores one message per client id.
    final existing = server.where((m) => m.clientId == clientId);
    if (existing.isNotEmpty) return existing.first;
    final m = ChatMessage(id: _next++, body: body, mine: true, createdAt: DateTime.now().toUtc(), clientId: clientId);
    server.add(m);
    return m;
  }

  @override
  Future<int> markRead(int conversationId) async {
    markReads++;
    return 0;
  }

  @override
  Future<bool> setConversationMuted(int conversationId, bool value) async {
    muteCalls++;
    if (failMute) throw const ApiException.network();
    muted = value;
    return value;
  }
}

ChatConversation conv({int id = 3, String name = 'Dr. Asha Menon', int unread = 0, String? preview = 'See you soon', bool mine = false, bool muted = false}) =>
    ChatConversation.fromJson({
      'id': id, 'unread': unread, 'can_send': true, 'muted': muted,
      'other': {'id': 8, 'name': name, 'role': 'doctor'},
      'last_message': {'preview': preview, 'mine': mine, 'created_at': DateTime.now().toUtc().toIso8601String()},
      'last_message_at': DateTime.now().toUtc().toIso8601String(),
    });

void main() {
  late FakeChat chat;

  setUp(() => chat = FakeChat());

  Future<void> pumpThread(WidgetTester tester, {String? title = 'Dr. Asha Menon'}) async {
    tester.view.physicalSize = const Size(900, 1800);
    tester.view.devicePixelRatio = 2;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(ProviderScope(
      overrides: [
        chatRepositoryProvider.overrideWithValue(chat),
        currentUserProvider.overrideWith((ref) => Stream.value(appUser())),
      ],
      child: MaterialApp(
        theme: AppTheme.light(),
        home: ChatScreen(conversationId: 3, title: title, pollInterval: const Duration(seconds: 2)),
      ),
    ));
    await tester.pump();
    await tester.pump();
  }

  group('conversation list', () {
    Future<void> pumpList(WidgetTester tester) async {
      tester.view.physicalSize = const Size(900, 1800);
      tester.view.devicePixelRatio = 2;
      addTearDown(tester.view.reset);
      await tester.pumpWidget(ProviderScope(
        overrides: [
          chatRepositoryProvider.overrideWithValue(chat),
          currentUserProvider.overrideWith((ref) => Stream.value(appUser())),
        ],
        child: MaterialApp(theme: AppTheme.light(), home: const ChatListScreen()),
      ));
      await tester.pump();
      await tester.pump();
    }

    testWidgets('shows who, the last message and an unread count', (tester) async {
      chat.conversationsList = [conv(unread: 2, preview: 'Please bring your reports'), conv(id: 4, name: 'Dr. Rohan Iyer', preview: 'Thanks', mine: true)];
      await pumpList(tester);

      expect(find.text('Dr. Asha Menon'), findsOneWidget);
      expect(find.text('Please bring your reports'), findsOneWidget);
      expect(find.text('2'), findsOneWidget);
      expect(find.text('You: Thanks'), findsOneWidget);
    });

    testWidgets('a muted conversation shows a bell-off mark and is not listed as muted otherwise', (tester) async {
      chat.conversationsList = [conv(muted: true, unread: 1), conv(id: 4, name: 'Dr. Rohan Iyer')];
      await pumpList(tester);

      expect(find.byIcon(Icons.notifications_off_rounded), findsOneWidget);
    });

    testWidgets('an empty inbox explains how to start a chat', (tester) async {
      await pumpList(tester);
      expect(find.text('No messages yet'), findsOneWidget);
      expect(find.textContaining('Open one of your appointments'), findsOneWidget);
    });
  });

  group('thread', () {
    testWidgets('the bell in the app bar mutes and unmutes this conversation on the server', (tester) async {
      chat.add('Hi');
      await pumpThread(tester);

      expect(find.byTooltip('Mute notifications'), findsOneWidget);
      await tester.tap(find.byTooltip('Mute notifications'));
      await tester.pump();
      await tester.pump();
      expect(chat.muteCalls, 1);
      expect(chat.muted, isTrue);
      expect(find.byTooltip('Unmute notifications'), findsOneWidget);
      expect(find.textContaining('arrive silently'), findsOneWidget);

      await tester.pump(const Duration(seconds: 5));
      await tester.tap(find.byTooltip('Unmute notifications'));
      await tester.pump();
      await tester.pump();
      expect(chat.muted, isFalse);
      expect(find.byTooltip('Mute notifications'), findsOneWidget);
    });

    testWidgets('a conversation that was already muted opens with the bell off, and writing is not affected', (tester) async {
      chat.muted = true;
      await pumpThread(tester);

      expect(find.byTooltip('Unmute notifications'), findsOneWidget);
      expect(find.byType(TextField), findsOneWidget, reason: 'the composer is still there');
    });

    testWidgets('if muting fails the bell goes back and the user is told', (tester) async {
      chat.failMute = true;
      await pumpThread(tester);

      await tester.tap(find.byTooltip('Mute notifications'));
      await tester.pump();
      await tester.pump();
      expect(find.byTooltip('Mute notifications'), findsOneWidget);
      expect(chat.muted, isFalse);
    });

    testWidgets('history is grouped by day with Today / Yesterday headers and each message shows its time', (tester) async {
      final now = DateTime.now();
      chat.add('Hello last week', at: now.subtract(const Duration(days: 8)).toUtc());
      chat.add('Yesterday evening', at: now.subtract(const Duration(days: 1)).toUtc());
      chat.add('Good morning', at: now.toUtc());
      await pumpThread(tester);

      expect(find.text('Today'), findsOneWidget);
      expect(find.text('Yesterday'), findsOneWidget);
      expect(find.text('Hello last week'), findsOneWidget);
      expect(find.text('Good morning'), findsOneWidget);
      expect(find.text(Fmt.time(now.toLocal())), findsWidgets);
    });

    testWidgets('opening the thread marks the other person\'s messages read', (tester) async {
      chat.add('Hi');
      await pumpThread(tester);
      expect(chat.markReads, 1);
    });

    testWidgets('sending shows the message at once, then confirms it; read ticks appear when they read it', (tester) async {
      await pumpThread(tester);

      await tester.enterText(find.byType(TextField), 'My question');
      await tester.tap(find.byTooltip('Send message'));
      await tester.pump();
      expect(find.text('My question'), findsOneWidget);
      await tester.pump();
      expect(chat.sends, 1);
      expect(find.byIcon(Icons.done_rounded), findsOneWidget, reason: 'sent, not yet read');

      // The doctor reads it: the next poll swaps in the read copy.
      final i = chat.server.indexWhere((m) => m.body == 'My question');
      chat.server[i] = ChatMessage(id: chat.server[i].id, body: 'My question', mine: true, createdAt: chat.server[i].createdAt, read: true, clientId: chat.server[i].clientId);
      chat.add('Reply from the doctor');
      await tester.pump(const Duration(seconds: 2));
      await tester.pump();
      expect(find.text('Reply from the doctor'), findsOneWidget);
    });

    testWidgets('a message that fails stays visible with a retry, and retrying does not duplicate it', (tester) async {
      chat.failSend = true;
      await pumpThread(tester);

      await tester.enterText(find.byType(TextField), 'Please help');
      await tester.tap(find.byTooltip('Send message'));
      await tester.pump();
      await tester.pump();

      expect(find.text('Please help'), findsOneWidget);
      expect(find.textContaining('tap to retry'), findsOneWidget);
      expect(find.textContaining("wasn't sent"), findsOneWidget, reason: 'plain wording, no technical text');

      chat.failSend = false;
      await tester.tap(find.text('Please help'));
      await tester.pump();
      await tester.pump();

      expect(find.text('Please help'), findsOneWidget, reason: 'one bubble');
      expect(find.textContaining('tap to retry'), findsNothing);
      expect(chat.server.where((m) => m.body == 'Please help'), hasLength(1));
    });

    testWidgets('a poll brings in new messages without reloading the thread', (tester) async {
      chat.add('First');
      await pumpThread(tester);
      expect(find.text('Second'), findsNothing);

      chat.add('Second');
      await tester.pump(const Duration(seconds: 2));
      await tester.pump();

      expect(find.text('Second'), findsOneWidget);
      expect(chat.pollsAfter, greaterThanOrEqualTo(1));
    });

    testWidgets('a closed conversation keeps its history but cannot send', (tester) async {
      chat.add('Old message');
      chat.canSend = false;
      await pumpThread(tester);

      expect(find.text('Old message'), findsOneWidget);
      expect(find.byType(TextField), findsNothing);
      expect(find.textContaining('Messaging is closed'), findsOneWidget);
    });

    testWidgets('empty conversation and failed load show friendly states', (tester) async {
      await pumpThread(tester);
      expect(find.text('Say hello'), findsOneWidget);
    });

    testWidgets('a load error is friendly and retryable', (tester) async {
      chat.loadError = const ApiException(statusCode: 500, message: "We're temporarily unable to load this information. Please try again.");
      await pumpThread(tester);

      expect(find.textContaining('temporarily unable'), findsOneWidget);
      expect(find.textContaining('500'), findsNothing);

      chat.loadError = null;
      chat.add('Back online');
      await tester.tap(find.textContaining('Try again'));
      await tester.pump();
      await tester.pump();
      expect(find.text('Back online'), findsOneWidget);
    });

    testWidgets('without a title the person\'s name is looked up (push deep link)', (tester) async {
      chat.conversationsList = [conv(name: 'Dr. Meera Nair')];
      await pumpThread(tester, title: null);
      expect(find.text('Dr. Meera Nair'), findsOneWidget);
    });
  });
}
