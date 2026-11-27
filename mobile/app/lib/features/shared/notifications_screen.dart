import 'dart:async';

import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../core/providers.dart';
import '../../core/role_theme.dart';
import '../../core/theme.dart';
import '../../core/widgets.dart';
import '../../push/push_service.dart';

/// In-app notification centre, shared by patients and doctors.
class NotificationsScreen extends ConsumerStatefulWidget {
  const NotificationsScreen({super.key});

  @override
  ConsumerState<NotificationsScreen> createState() =>
      _NotificationsScreenState();
}

class _NotificationsScreenState extends ConsumerState<NotificationsScreen> {
  final _items = <AppNotification>[];
  int _page = 0;
  bool _hasMore = true;
  bool _loading = false;
  Object? _error;
  int _unread = 0;

  @override
  void initState() {
    super.initState();
    unawaited(_reload());
  }

  Future<void> _reload() async {
    setState(() {
      _items.clear();
      _page = 0;
      _hasMore = true;
      _error = null;
    });
    await _loadMore();
  }

  Future<void> _loadMore() async {
    if (_loading || !_hasMore) return;
    setState(() => _loading = true);
    try {
      final page = await ref
          .read(notificationRepositoryProvider)
          .list(page: _page + 1);
      if (!mounted) return;
      setState(() {
        _page = page.currentPage;
        _hasMore = page.hasMore;
        _unread = page.unread;
        _items.addAll(page.items);
      });
    } catch (e) {
      if (mounted) setState(() => _error = e);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _open(int index) async {
    final n = _items[index];
    final isDoctor = ref.read(sessionProvider).state.role == UserRole.doctor;
    if (!n.read) {
      setState(() {
        _items[index] = n.markRead();
        _unread = (_unread - 1).clamp(0, 1 << 30);
      });
      try {
        await ref.read(notificationRepositoryProvider).markRead(n.id);
        ref.invalidate(unreadNotificationsProvider); // refresh the Alerts tab badge
      } catch (_) {
        // Non-critical: it will simply show as unread again next time.
      }
    }
    if (!mounted) return;
    // The server's deep link (payment, chat, call...) when it is an allowed destination for this role, otherwise the
    // appointment the notification is about.
    final role = ref.read(sessionProvider).state.role;
    final target = safePushRoute(n.route, role) ??
        (n.appointmentId == null
            ? null
            : (isDoctor
                ? '/doctor/appointment/${n.appointmentId}'
                : '/patient/appointment/${n.appointmentId}'));
    if (target != null) unawaited(context.push(target));
  }

  Future<void> _markAll() async {
    try {
      await ref.read(notificationRepositoryProvider).markAllRead();
      ref.invalidate(unreadNotificationsProvider); // refresh the Alerts tab badge
      // Mark in place (not a reload): the list stays put and "Clear all" stays available.
      if (!mounted) return;
      setState(() {
        for (var i = 0; i < _items.length; i++) {
          _items[i] = _items[i].markRead();
        }
        _unread = 0;
      });
    } catch (e) {
      if (mounted) showSnack(context, errorMessage(e), error: true);
    }
  }

  Future<void> _clearAll() async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Clear all notifications?'),
        content: const Text(
            'This removes every notification from your list. Your appointments and payment records are not affected.'),
        actions: [
          TextButton(
              onPressed: () => Navigator.pop(ctx, false),
              child: const Text('Cancel')),
          FilledButton(
              onPressed: () => Navigator.pop(ctx, true),
              child: const Text('Clear all')),
        ],
      ),
    );
    if (ok != true || !mounted) return;
    try {
      await ref.read(notificationRepositoryProvider).clearAll();
      ref.invalidate(unreadNotificationsProvider);
      if (!mounted) return;
      setState(() {
        _items.clear();
        _unread = 0;
        _hasMore = false;
        _error = null;
      });
    } catch (e) {
      if (mounted) showSnack(context, errorMessage(e), error: true);
    }
  }

  Future<void> _delete(int index) async {
    final n = _items[index];
    final wasUnread = !n.read;
    setState(() {
      _items.removeAt(index);
      if (wasUnread) _unread = (_unread - 1).clamp(0, 1 << 30);
    });
    try {
      await ref.read(notificationRepositoryProvider).delete(n.id);
      ref.invalidate(unreadNotificationsProvider);
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _items.insert(index.clamp(0, _items.length), n);
        if (wasUnread) _unread += 1;
      });
      showSnack(context, errorMessage(e), error: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('Notifications'),
        actions: [
          if (_unread > 0)
            TextButton(onPressed: _markAll, child: const Text('Read all')),
          if (_items.isNotEmpty)
            TextButton(onPressed: _clearAll, child: const Text('Clear all')),
        ],
      ),
      body: _body(),
    );
  }

  Widget _body() {
    if (_items.isEmpty && _loading) return const ListSkeleton.notifications();
    if (_items.isEmpty && _error != null) {
      return ErrorState(error: _error!, onRetry: _reload);
    }
    if (_items.isEmpty) {
      return const EmptyState(
        icon: Icons.notifications_none_rounded,
        title: 'You\'re all caught up',
        message: 'Booking updates and reminders will appear here.',
      );
    }
    return RefreshIndicator(
      onRefresh: _reload,
      child: ListView.separated(
        padding: const EdgeInsets.all(16),
        itemCount: _items.length + (_hasMore ? 1 : 0),
        separatorBuilder: (_, __) => const SizedBox(height: 10),
        itemBuilder: (_, i) {
          if (i == _items.length) {
            unawaited(_loadMore());
            return const Padding(
              padding: EdgeInsets.all(12),
              child: Center(child: CircularProgressIndicator()),
            );
          }
          final n = _items[i];
          return Dismissible(
            key: ValueKey(n.id),
            direction: DismissDirection.endToStart,
            background: Container(
              alignment: Alignment.centerRight,
              padding: const EdgeInsets.only(right: 20),
              decoration: BoxDecoration(
                color: AppTheme.danger.withValues(alpha: 0.12),
                borderRadius: BorderRadius.circular(16),
              ),
              child: const Icon(Icons.delete_outline_rounded,
                  color: AppTheme.danger),
            ),
            onDismissed: (_) => _delete(_items.indexWhere((x) => x.id == n.id)),
            child: SectionCard(
            onTap: () => _open(i),
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Padding(
                  padding: const EdgeInsets.only(top: 6, right: 12),
                  child: Icon(
                    Icons.circle,
                    size: 10,
                    color: n.read ? Colors.transparent : context.palette.brand,
                  ),
                ),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        n.title,
                        style: TextStyle(
                          fontWeight: n.read
                              ? FontWeight.w600
                              : FontWeight.w600,
                        ),
                      ),
                      const SizedBox(height: 2),
                      Text(
                        n.body,
                        style: const TextStyle(
                          color: AppTheme.inkSoft,
                          fontSize: 13,
                        ),
                      ),
                      const SizedBox(height: 4),
                      Text(
                        Fmt.dateTime(n.createdAt.toIst()),
                        style: const TextStyle(
                          color: AppTheme.inkMuted,
                          fontSize: 11,
                        ),
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
          );
        },
      ),
    );
  }
}
