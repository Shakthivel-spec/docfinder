import 'dart:async';

import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../core/providers.dart';
import '../../core/theme.dart';
import '../../core/widgets.dart';

/// Total unread chat messages (menu badge). Refreshed whenever the list or a thread changes.
final chatUnreadProvider = FutureProvider.autoDispose<int>(
  (ref) => ref.watch(chatRepositoryProvider).unread(),
);

final chatInboxProvider = FutureProvider.autoDispose<ChatInbox>(
  (ref) => ref.watch(chatRepositoryProvider).conversations(),
);

/// Conversation list for patients and doctors. Chat opens from an appointment; here is the history, newest first.
class ChatListScreen extends ConsumerStatefulWidget {
  const ChatListScreen({super.key});

  @override
  ConsumerState<ChatListScreen> createState() => _ChatListScreenState();
}

class _ChatListScreenState extends ConsumerState<ChatListScreen> {
  Timer? _timer;

  @override
  void initState() {
    super.initState();
    // New messages and unread counts arrive while the list is open.
    _timer = Timer.periodic(const Duration(seconds: 15), (_) {
      if (mounted) ref.invalidate(chatInboxProvider);
    });
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  String get _base {
    final doctor = ref.read(currentUserProvider).valueOrNull?.isDoctor ?? false;
    return doctor ? '/doctor/chat' : '/patient/chat';
  }

  @override
  Widget build(BuildContext context) {
    final inbox = ref.watch(chatInboxProvider);
    return Scaffold(
      appBar: AppBar(leading: const AppBackButton(), title: const Text('Messages')),
      body: AsyncView<ChatInbox>(
        value: inbox,
        onRetry: () => ref.invalidate(chatInboxProvider),
        loading: const ListSkeleton.notifications(),
        builder: (data) {
          if (data.conversations.isEmpty) {
            return const EmptyState(
              icon: Icons.chat_bubble_outline_rounded,
              title: 'No messages yet',
              message:
                  'Open one of your appointments and tap "Message" to start a conversation with your doctor.',
            );
          }
          return RefreshIndicator(
            onRefresh: () async {
              ref.invalidate(chatInboxProvider);
              await ref.read(chatInboxProvider.future);
            },
            child: ListView.separated(
              padding: const EdgeInsets.all(16),
              itemCount: data.conversations.length,
              separatorBuilder: (_, __) => const SizedBox(height: 10),
              itemBuilder: (_, i) {
                final c = data.conversations[i];
                return SectionCard(
                  onTap: () async {
                    await context.push('$_base/${c.id}');
                    ref.invalidate(chatInboxProvider);
                    ref.invalidate(chatUnreadProvider);
                  },
                  child: Row(
                    children: [
                      PersonAvatar(name: c.other.name, url: c.other.photoUrl, radius: 22),
                      const SizedBox(width: 12),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Row(children: [
                              Expanded(
                                child: Text(c.other.name,
                                    maxLines: 1,
                                    overflow: TextOverflow.ellipsis,
                                    style: const TextStyle(fontWeight: FontWeight.w600)),
                              ),
                              if (c.muted)
                                const Padding(
                                  padding: EdgeInsets.only(right: 6),
                                  child: Icon(Icons.notifications_off_rounded, size: 14, color: AppTheme.inkMuted),
                                ),
                              if (c.lastMessageAt != null)
                                Text(_stamp(c.lastMessageAt!.toIst()),
                                    style: const TextStyle(color: AppTheme.inkMuted, fontSize: 11)),
                            ]),
                            const SizedBox(height: 2),
                            Row(children: [
                              Expanded(
                                child: Text(
                                  '${c.lastMine ? 'You: ' : ''}${c.lastPreview ?? ''}',
                                  maxLines: 1,
                                  overflow: TextOverflow.ellipsis,
                                  style: TextStyle(
                                    color: c.unread > 0 ? AppTheme.ink : AppTheme.inkSoft,
                                    fontWeight: c.unread > 0 ? FontWeight.w600 : FontWeight.w400,
                                    fontSize: 13,
                                  ),
                                ),
                              ),
                              if (c.unread > 0)
                                Container(
                                  margin: const EdgeInsets.only(left: 8),
                                  padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 2),
                                  decoration: BoxDecoration(
                                      color: AppTheme.brand, borderRadius: BorderRadius.circular(99)),
                                  child: Text('${c.unread}',
                                      style: const TextStyle(
                                          color: Colors.white, fontSize: 11, fontWeight: FontWeight.w700)),
                                ),
                            ]),
                          ],
                        ),
                      ),
                    ],
                  ),
                );
              },
            ),
          );
        },
      ),
    );
  }

  /// Today -> time; earlier -> date.
  static String _stamp(DateTime d) {
    final now = Ist.now();
    final sameDay = d.year == now.year && d.month == now.month && d.day == now.day;
    return sameDay ? Fmt.time(d) : Fmt.dayMonth(d);
  }
}
