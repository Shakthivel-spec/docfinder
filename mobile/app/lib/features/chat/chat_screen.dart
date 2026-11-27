import 'dart:async';
import 'dart:math';

import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/providers.dart';
import '../../core/theme.dart';
import '../../core/widgets.dart';
import 'chat_list_screen.dart';

/// One conversation. Messages are stored on the server; this screen shows the history grouped by day, polls for new
/// messages every few seconds, sends optimistically (a failed message stays with a Retry, and retrying cannot create
/// a duplicate because the server de-duplicates on the message's client id) and marks the other person's messages read.
class ChatScreen extends ConsumerStatefulWidget {
  const ChatScreen({super.key, required this.conversationId, this.title, this.pollInterval = const Duration(seconds: 4)});

  final int conversationId;
  final String? title;
  final Duration pollInterval;

  @override
  ConsumerState<ChatScreen> createState() => _ChatScreenState();
}

class _ChatScreenState extends ConsumerState<ChatScreen> {
  final _messages = <ChatMessage>[];
  final _input = TextEditingController();
  final _scroll = ScrollController();
  Timer? _poll;

  bool _loading = true;
  bool _loadingOlder = false;
  bool _hasMore = false;
  bool _canSend = true;
  bool _muted = false;
  Object? _error;
  bool _sending = false;
  String? _title;

  ChatRepository get _repo => ref.read(chatRepositoryProvider);

  /// A tap on a push notification opens the thread without a name: look it up in the conversation list.
  Future<void> _resolveTitle() async {
    if (widget.title != null) return;
    try {
      final inbox = await _repo.conversations();
      final match = inbox.conversations.where((c) => c.id == widget.conversationId);
      if (mounted && match.isNotEmpty) setState(() => _title = match.first.other.name);
    } catch (_) {}
  }

  @override
  void initState() {
    super.initState();
    unawaited(_load());
    unawaited(_resolveTitle());
    _poll = Timer.periodic(widget.pollInterval, (_) => unawaited(_fetchNew()));
    _scroll.addListener(() {
      // Reverse list: "top" of history is maxScrollExtent.
      if (_scroll.hasClients && _scroll.position.pixels > _scroll.position.maxScrollExtent - 200) {
        unawaited(_loadOlder());
      }
    });
  }

  @override
  void dispose() {
    _poll?.cancel();
    _input.dispose();
    _scroll.dispose();
    super.dispose();
  }

  int get _lastServerId => _messages.where((m) => m.id > 0).fold(0, (a, m) => max(a, m.id));

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final page = await _repo.messages(widget.conversationId);
      if (!mounted) return;
      setState(() {
        _messages
          ..clear()
          ..addAll(page.messages);
        _hasMore = page.hasMore;
        _canSend = page.canSend;
        _muted = page.muted;
        _loading = false;
      });
      unawaited(_markRead());
    } catch (e) {
      if (mounted) {
        setState(() {
          _error = e;
          _loading = false;
        });
      }
    }
  }

  Future<void> _fetchNew() async {
    if (!mounted || _loading || _error != null) return;
    try {
      final page = await _repo.messages(widget.conversationId, after: _lastServerId);
      if (!mounted) return;
      var changed = false;
      for (final m in page.messages) {
        // Replace my optimistic copy (same client id) instead of showing the message twice.
        final i = _messages.indexWhere((x) => x.id == m.id || (m.clientId != null && x.clientId == m.clientId));
        if (i >= 0) {
          _messages[i] = m;
        } else {
          _messages.add(m);
        }
        changed = true;
      }
      if (changed || page.canSend != _canSend) {
        setState(() => _canSend = page.canSend);
      }
      if (page.messages.any((m) => !m.mine)) unawaited(_markRead());
    } catch (_) {
      // Polling is best-effort: the next tick tries again, the user sees nothing.
    }
  }

  Future<void> _loadOlder() async {
    if (_loadingOlder || !_hasMore || _messages.isEmpty) return;
    final firstId = _messages.firstWhere((m) => m.id > 0, orElse: () => _messages.first).id;
    if (firstId <= 0) return;
    _loadingOlder = true;
    try {
      final page = await _repo.messages(widget.conversationId, before: firstId);
      if (!mounted) return;
      setState(() {
        _messages.insertAll(0, page.messages);
        _hasMore = page.hasMore;
      });
    } catch (_) {} finally {
      _loadingOlder = false;
    }
  }

  Future<void> _markRead() async {
    try {
      await _repo.markRead(widget.conversationId);
      ref.invalidate(chatUnreadProvider);
    } catch (_) {}
  }

  static String _newId() {
    final r = Random.secure();
    return List.generate(12, (_) => r.nextInt(256).toRadixString(16).padLeft(2, '0')).join();
  }

  Future<void> _send({ChatMessage? retry}) async {
    final text = retry?.body ?? _input.text.trim();
    if (text.isEmpty || _sending && retry == null) return;
    final clientId = retry?.clientId ?? _newId();
    setState(() {
      _sending = true;
      if (retry != null) {
        final i = _messages.indexWhere((m) => m.clientId == clientId);
        if (i >= 0) _messages[i] = _messages[i].copyWith(pending: true, failed: false);
      } else {
        _messages.add(ChatMessage.local(body: text, clientId: clientId));
        _input.clear();
      }
    });
    try {
      final sent = await _repo.send(widget.conversationId, text, clientId: clientId);
      if (!mounted) return;
      setState(() {
        final i = _messages.indexWhere((m) => m.clientId == clientId);
        if (i >= 0) {
          _messages[i] = sent;
        } else {
          _messages.add(sent);
        }
      });
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() {
        final i = _messages.indexWhere((m) => m.clientId == clientId);
        if (i >= 0) _messages[i] = _messages[i].copyWith(pending: false, failed: true);
        if (e.code == 'chat_closed') _canSend = false;
      });
      showSnack(context, e.code == 'chat_closed' ? e.message : "Your message wasn't sent. Tap it to try again.", error: true);
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  /// Mute / unmute this conversation's notifications. Messages still arrive and stay unread; only the push stops.
  Future<void> _toggleMute() async {
    final target = !_muted;
    setState(() => _muted = target);
    try {
      final now = await _repo.setConversationMuted(widget.conversationId, target);
      if (!mounted) return;
      setState(() => _muted = now);
      showSnack(context, now ? 'Muted. New messages arrive silently, with no notification.' : 'Notifications are back on for this chat.');
    } catch (e) {
      if (!mounted) return;
      setState(() => _muted = !target);
      showSnack(context, errorMessage(e), error: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        leading: const AppBackButton(),
        title: Text(widget.title ?? _title ?? 'Chat'),
        actions: [
          IconButton(
            tooltip: _muted ? 'Unmute notifications' : 'Mute notifications',
            onPressed: _loading ? null : _toggleMute,
            icon: Icon(_muted ? Icons.notifications_off_rounded : Icons.notifications_none_rounded),
          ),
        ],
      ),
      body: Column(
        children: [
          Expanded(child: _body()),
          _composer(),
        ],
      ),
    );
  }

  Widget _body() {
    if (_loading) return const ListSkeleton.notifications();
    if (_error != null && _messages.isEmpty) return ErrorState(error: _error!, onRetry: _load);
    if (_messages.isEmpty) {
      return const EmptyState(
        icon: Icons.chat_bubble_outline_rounded,
        title: 'Say hello',
        message: 'Your messages with this person appear here.',
      );
    }

    // Newest at the bottom: a reversed list anchored to the bottom, with a date header before each new day.
    final items = <Object>[];
    DateTime? day;
    for (final m in _messages) {
      final d = m.createdAt.toIst();
      final key = DateTime(d.year, d.month, d.day);
      if (day != key) {
        items.add(key);
        day = key;
      }
      items.add(m);
    }
    final reversed = items.reversed.toList();

    return ListView.builder(
      controller: _scroll,
      reverse: true,
      padding: const EdgeInsets.fromLTRB(12, 12, 12, 8),
      itemCount: reversed.length + (_hasMore ? 1 : 0),
      itemBuilder: (_, i) {
        if (i == reversed.length) {
          return const Padding(padding: EdgeInsets.all(12), child: Center(child: CircularProgressIndicator(strokeWidth: 2)));
        }
        final item = reversed[i];
        return item is DateTime ? _DayHeader(day: item) : _Bubble(message: item as ChatMessage, onRetry: () => _send(retry: item));
      },
    );
  }

  Widget _composer() {
    if (!_canSend) {
      return Container(
        width: double.infinity,
        padding: const EdgeInsets.all(16),
        color: AppTheme.surfaceLavender,
        child: const SafeArea(
          top: false,
          child: Text(
            'Messaging is closed because there is no active appointment with this person.',
            textAlign: TextAlign.center,
            style: TextStyle(color: AppTheme.inkSoft, fontSize: 13),
          ),
        ),
      );
    }
    return Container(
      padding: const EdgeInsets.fromLTRB(12, 8, 12, 8),
      decoration: const BoxDecoration(color: Colors.white, border: Border(top: BorderSide(color: AppTheme.border))),
      child: SafeArea(
        top: false,
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.end,
          children: [
            Expanded(
              child: TextField(
                controller: _input,
                minLines: 1,
                maxLines: 5,
                maxLength: 2000,
                textCapitalization: TextCapitalization.sentences,
                decoration: const InputDecoration(hintText: 'Type a message', counterText: '', isDense: true),
                onSubmitted: (_) => _send(),
              ),
            ),
            const SizedBox(width: 8),
            IconButton.filled(
              tooltip: 'Send message',
              onPressed: _sending ? null : () => _send(),
              icon: const Icon(Icons.send_rounded),
            ),
          ],
        ),
      ),
    );
  }
}

class _DayHeader extends StatelessWidget {
  const _DayHeader({required this.day});

  final DateTime day;

  @override
  Widget build(BuildContext context) {
    final now = Ist.now();
    final today = DateTime(now.year, now.month, now.day);
    final label = day == today
        ? 'Today'
        : day == today.subtract(const Duration(days: 1))
            ? 'Yesterday'
            : Fmt.date(day);
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 10),
      child: Center(
        child: Container(
          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 4),
          decoration: BoxDecoration(color: AppTheme.surfaceLavender, borderRadius: BorderRadius.circular(99)),
          child: Text(label, style: const TextStyle(color: AppTheme.inkSoft, fontSize: 11.5, fontWeight: FontWeight.w600)),
        ),
      ),
    );
  }
}

class _Bubble extends StatelessWidget {
  const _Bubble({required this.message, required this.onRetry});

  final ChatMessage message;
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) {
    final m = message;
    final mine = m.mine;
    final bg = mine ? AppTheme.brand : Colors.white;
    final fg = mine ? Colors.white : AppTheme.ink;
    return Align(
      alignment: mine ? Alignment.centerRight : Alignment.centerLeft,
      child: GestureDetector(
        onTap: m.failed ? onRetry : null,
        child: Opacity(
          opacity: m.pending ? 0.6 : 1,
          child: Container(
            margin: const EdgeInsets.symmetric(vertical: 3),
            constraints: BoxConstraints(maxWidth: MediaQuery.sizeOf(context).width * 0.78),
            padding: const EdgeInsets.fromLTRB(12, 8, 12, 6),
            decoration: BoxDecoration(
              color: bg,
              borderRadius: BorderRadius.only(
                topLeft: const Radius.circular(14),
                topRight: const Radius.circular(14),
                bottomLeft: Radius.circular(mine ? 14 : 4),
                bottomRight: Radius.circular(mine ? 4 : 14),
              ),
              border: mine ? null : Border.all(color: AppTheme.border),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.end,
              mainAxisSize: MainAxisSize.min,
              children: [
                Align(
                  alignment: Alignment.centerLeft,
                  child: Text(m.body, style: TextStyle(color: fg, fontSize: 14, height: 1.3)),
                ),
                const SizedBox(height: 3),
                Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Text(
                      m.failed ? "Not sent · tap to retry" : m.pending ? 'Sending…' : Fmt.time(m.createdAt.toIst()),
                      style: TextStyle(
                        color: m.failed ? (mine ? Colors.yellow.shade200 : AppTheme.danger) : fg.withValues(alpha: 0.7),
                        fontSize: 10.5,
                      ),
                    ),
                    if (mine && !m.pending && !m.failed) ...[
                      const SizedBox(width: 4),
                      Icon(m.read ? Icons.done_all_rounded : Icons.done_rounded,
                          size: 14, semanticLabel: m.read ? 'Read' : 'Sent', color: m.read ? Colors.lightBlueAccent.shade100 : fg.withValues(alpha: 0.7)),
                    ],
                  ],
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
