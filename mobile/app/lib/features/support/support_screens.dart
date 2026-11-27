import 'dart:async';

import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../core/providers.dart';
import '../../core/theme.dart';
import '../../core/widgets.dart';

final supportRepositoryProvider = Provider((ref) => SupportRepository(ref.watch(apiClientProvider)));

final supportInboxProvider = FutureProvider.autoDispose<SupportInbox>((ref) => ref.watch(supportRepositoryProvider).list());

/// Conversations with a reply the person has not opened yet (menu badge).
final supportUnreadProvider = FutureProvider.autoDispose<int>((ref) => ref.watch(supportRepositoryProvider).unread());

final supportCategoriesProvider =
    FutureProvider<List<SupportCategory>>((ref) => ref.watch(supportRepositoryProvider).categories());

final supportRequestProvider = FutureProvider.autoDispose.family<SupportRequest, int>(
  (ref, id) => ref.watch(supportRepositoryProvider).detail(id),
);

String _supportBase(WidgetRef ref) =>
    (ref.read(currentUserProvider).valueOrNull?.isDoctor ?? false) ? '/doctor/support' : '/patient/support';

/// The Support icon on an appointment (next to Reschedule / Cancel) and on its detail page: opens the support request
/// screen for THIS appointment (a new request, or the open one for it).
class SupportButton extends ConsumerWidget {
  const SupportButton({super.key, required this.appointmentId, this.category, this.compact = false});

  final int appointmentId;

  /// Pre-selected issue category (e.g. `reschedule` when tapped beside Reschedule).
  final String? category;

  /// Icon only (for a row of actions); the label is the tooltip.
  final bool compact;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    void open() {
      final q = <String, String>{'appointment': '$appointmentId', if (category != null) 'category': category!};
      context.push(Uri(path: '${_supportBase(ref)}/new', queryParameters: q).toString());
    }

    if (compact) {
      return IconButton.outlined(
        key: const Key('support-button'),
        tooltip: 'Contact support about this appointment',
        icon: const Icon(Icons.support_agent_rounded),
        onPressed: open,
      );
    }
    return BusyButton(
      key: const Key('support-button'),
      label: 'Contact support',
      icon: Icons.support_agent_rounded,
      secondary: true,
      onPressed: open,
    );
  }
}

class SupportListScreen extends ConsumerStatefulWidget {
  const SupportListScreen({super.key});

  @override
  ConsumerState<SupportListScreen> createState() => _SupportListScreenState();
}

class _SupportListScreenState extends ConsumerState<SupportListScreen> {
  Timer? _timer;

  @override
  void initState() {
    super.initState();
    _timer = Timer.periodic(const Duration(seconds: 20), (_) {
      if (mounted) ref.invalidate(supportInboxProvider);
    });
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final base = _supportBase(ref);
    final inbox = ref.watch(supportInboxProvider);
    return Scaffold(
      appBar: AppBar(leading: const AppBackButton(), title: const Text('Support')),
      floatingActionButton: FloatingActionButton.extended(
        onPressed: () async {
          await context.push('$base/new');
          ref.invalidate(supportInboxProvider);
          ref.invalidate(supportUnreadProvider);
        },
        icon: const Icon(Icons.add_rounded),
        label: const Text('New request'),
      ),
      body: AsyncView<SupportInbox>(
        value: inbox,
        onRetry: () => ref.invalidate(supportInboxProvider),
        loading: const ListSkeleton.notifications(),
        builder: (data) {
          if (data.requests.isEmpty) {
            return const EmptyState(
              icon: Icons.support_agent_rounded,
              title: 'No support requests',
              message: 'Need a different time, help rescheduling or cancelling, or have a problem? Tap "New request".',
            );
          }
          return RefreshIndicator(
            onRefresh: () async {
              ref.invalidate(supportInboxProvider);
              await ref.read(supportInboxProvider.future);
            },
            child: ListView.separated(
              padding: const EdgeInsets.fromLTRB(16, 16, 16, 96),
              itemCount: data.requests.length,
              separatorBuilder: (_, __) => const SizedBox(height: 10),
              itemBuilder: (_, i) {
                final r = data.requests[i];
                return SectionCard(
                  key: Key('support-request-${r.id}'),
                  onTap: () async {
                    await context.push('$base/${r.id}');
                    ref.invalidate(supportInboxProvider);
                    ref.invalidate(supportUnreadProvider);
                  },
                  child: Row(
                    children: [
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(r.categoryLabel,
                                style: TextStyle(fontWeight: r.unread ? FontWeight.w700 : FontWeight.w600)),
                            if (r.appointment != null)
                              Text('${r.appointment!.reference} · ${Fmt.dayMonth(r.appointment!.startsAt.toIst())} ${Fmt.time(r.appointment!.startsAt.toIst())}',
                                  style: const TextStyle(color: AppTheme.inkMuted, fontSize: 12)),
                            const SizedBox(height: 2),
                            Text(r.lastMessage ?? '',
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: const TextStyle(color: AppTheme.inkSoft, fontSize: 13)),
                          ],
                        ),
                      ),
                      const SizedBox(width: 8),
                      Column(
                        crossAxisAlignment: CrossAxisAlignment.end,
                        children: [
                          _StatusChip(r.statusValue, r.statusLabel),
                          if (r.unread)
                            const Padding(
                              padding: EdgeInsets.only(top: 6),
                              child: Icon(Icons.circle, size: 10, color: AppTheme.brand),
                            ),
                        ],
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
}

class _StatusChip extends StatelessWidget {
  const _StatusChip(this.value, this.label);

  final String value;
  final String label;

  @override
  Widget build(BuildContext context) {
    final color = switch (value) {
      'open' => Colors.blue,
      'in_progress' => Colors.deepPurple,
      'waiting_for_user' => Colors.orange,
      'resolved' => Colors.green,
      _ => Colors.blueGrey,
    };
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
      decoration: BoxDecoration(color: color.withValues(alpha: 0.12), borderRadius: BorderRadius.circular(99)),
      child: Text(label, style: TextStyle(color: color.shade700, fontSize: 11, fontWeight: FontWeight.w600)),
    );
  }
}

/// New request: the related appointment is pre-selected when opened from one, the person picks an issue category and writes
/// a message. Sending a second request for the same appointment and category continues the open one.
class SupportNewScreen extends ConsumerStatefulWidget {
  const SupportNewScreen({super.key, this.appointmentId, this.category});

  final int? appointmentId;
  final String? category;

  @override
  ConsumerState<SupportNewScreen> createState() => _SupportNewScreenState();
}

class _SupportNewScreenState extends ConsumerState<SupportNewScreen> {
  final _message = TextEditingController();
  String? _category;
  bool _busy = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _category = widget.category;
  }

  @override
  void dispose() {
    _message.dispose();
    super.dispose();
  }

  Future<void> _send() async {
    if (_category == null) {
      setState(() => _error = 'Choose what you need help with.');
      return;
    }
    if (_message.text.trim().isEmpty) {
      setState(() => _error = 'Please write a message.');
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final r = await ref.read(supportRepositoryProvider).create(
          category: _category!, message: _message.text.trim(), appointmentId: widget.appointmentId);
      if (!mounted) return;
      showSnack(context, 'Your request was sent to our support team.');
      context.pushReplacement('${_supportBase(ref)}/${r.id}');
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.fieldError('message') ?? e.fieldError('category') ?? e.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final cats = ref.watch(supportCategoriesProvider);
    return Scaffold(
      appBar: AppBar(leading: const AppBackButton(), title: const Text('Contact support')),
      body: ListView(
        padding: const EdgeInsets.all(20),
        children: [
          if (widget.appointmentId != null)
            Padding(
              padding: const EdgeInsets.only(bottom: 16),
              child: NoticeBanner(icon: Icons.event_note_rounded, message: 'About your appointment #${widget.appointmentId}. We attach it automatically.'),
            ),
          if (_error != null) ...[
            NoticeBanner(message: _error!, error: true, icon: Icons.error_outline_rounded),
            const SizedBox(height: 12),
          ],
          cats.when(
            data: (list) => DropdownButtonFormField<String>(
              key: const Key('support-category'),
              initialValue: list.any((c) => c.value == _category) ? _category : null,
              decoration: AppTheme.input('What do you need help with?'),
              items: [for (final c in list) DropdownMenuItem(value: c.value, child: Text(c.label))],
              onChanged: (v) => setState(() => _category = v),
            ),
            loading: () => const LinearProgressIndicator(),
            error: (_, __) => const NoticeBanner(message: 'Could not load the categories.', error: true, icon: Icons.error_outline_rounded),
          ),
          const SizedBox(height: 16),
          TextField(
            key: const Key('support-message'),
            controller: _message,
            minLines: 5,
            maxLines: 10,
            maxLength: 2000,
            decoration: AppTheme.input('Your message', hint: 'Tell us what is wrong or which time would suit you.'),
          ),
          const SizedBox(height: 8),
          BusyButton(label: 'Send to support', busy: _busy, onPressed: _send),
        ],
      ),
    );
  }
}

/// The conversation: every message in order (yours, support's, and status notes), a reply box, and a status chip.
class SupportThreadScreen extends ConsumerStatefulWidget {
  const SupportThreadScreen({super.key, required this.requestId});

  final int requestId;

  @override
  ConsumerState<SupportThreadScreen> createState() => _SupportThreadScreenState();
}

class _SupportThreadScreenState extends ConsumerState<SupportThreadScreen> {
  final _reply = TextEditingController();
  Timer? _timer;
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    // Replies from support appear while the conversation is open.
    _timer = Timer.periodic(const Duration(seconds: 10), (_) {
      if (mounted) ref.invalidate(supportRequestProvider(widget.requestId));
    });
  }

  @override
  void dispose() {
    _timer?.cancel();
    _reply.dispose();
    super.dispose();
  }

  Future<void> _send() async {
    final text = _reply.text.trim();
    if (text.isEmpty) return;
    setState(() => _busy = true);
    try {
      await ref.read(supportRepositoryProvider).send(widget.requestId, text);
      _reply.clear();
      ref.invalidate(supportRequestProvider(widget.requestId));
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final value = ref.watch(supportRequestProvider(widget.requestId));
    return Scaffold(
      appBar: AppBar(leading: const AppBackButton(), title: Text(value.valueOrNull?.reference ?? 'Support')),
      body: AsyncView<SupportRequest>(
        value: value,
        onRetry: () => ref.invalidate(supportRequestProvider(widget.requestId)),
        loading: const ListSkeleton.notifications(),
        builder: (r) => Column(
          children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 12, 16, 0),
              child: Row(
                children: [
                  Expanded(child: Text(r.categoryLabel, style: const TextStyle(fontWeight: FontWeight.w700))),
                  _StatusChip(r.statusValue, r.statusLabel),
                ],
              ),
            ),
            if (r.appointment != null)
              Padding(
                padding: const EdgeInsets.fromLTRB(16, 4, 16, 0),
                child: Align(
                  alignment: Alignment.centerLeft,
                  child: TextButton.icon(
                    key: const Key('support-open-appointment'),
                    onPressed: () {
                      final doctor = ref.read(currentUserProvider).valueOrNull?.isDoctor ?? false;
                      context.push('${doctor ? '/doctor' : '/patient'}/appointment/${r.appointment!.id}');
                    },
                    icon: const Icon(Icons.event_note_rounded, size: 18),
                    label: Text('${r.appointment!.reference} · ${Fmt.dayMonth(r.appointment!.startsAt.toIst())} ${Fmt.time(r.appointment!.startsAt.toIst())} · ${r.appointment!.statusLabel}'),
                  ),
                ),
              ),
            const Divider(height: 1),
            Expanded(
              child: ListView.builder(
                padding: const EdgeInsets.all(16),
                itemCount: r.messages.length,
                itemBuilder: (_, i) => _Bubble(r.messages[i]),
              ),
            ),
            if (r.isClosed)
              const Padding(
                padding: EdgeInsets.all(16),
                child: NoticeBanner(icon: Icons.lock_outline_rounded, message: 'This request is closed. Start a new one if you still need help.'),
              )
            else
              SafeArea(
                child: Padding(
                  padding: const EdgeInsets.fromLTRB(12, 8, 12, 8),
                  child: Row(
                    children: [
                      Expanded(
                        child: TextField(
                          key: const Key('support-reply'),
                          controller: _reply,
                          minLines: 1,
                          maxLines: 4,
                          maxLength: 2000,
                          decoration: AppTheme.input('Write a reply').copyWith(counterText: ''),
                        ),
                      ),
                      const SizedBox(width: 8),
                      IconButton.filled(
                        key: const Key('support-send'),
                        onPressed: _busy ? null : _send,
                        icon: const Icon(Icons.send_rounded),
                      ),
                    ],
                  ),
                ),
              ),
          ],
        ),
      ),
    );
  }
}

class _Bubble extends StatelessWidget {
  const _Bubble(this.m);

  final SupportMessage m;

  @override
  Widget build(BuildContext context) {
    final when = '${Fmt.dayMonth(m.createdAt.toIst())} ${Fmt.time(m.createdAt.toIst())}';
    if (m.isSystem) {
      return Padding(
        padding: const EdgeInsets.symmetric(vertical: 6),
        child: Center(child: Text('${m.body} · $when', textAlign: TextAlign.center, style: const TextStyle(color: AppTheme.inkMuted, fontSize: 12))),
      );
    }
    final mine = m.isMine;
    return Align(
      alignment: mine ? Alignment.centerRight : Alignment.centerLeft,
      child: Container(
        margin: const EdgeInsets.symmetric(vertical: 4),
        padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
        constraints: BoxConstraints(maxWidth: MediaQuery.of(context).size.width * 0.8),
        decoration: BoxDecoration(
          color: mine ? AppTheme.brand : Colors.white,
          border: mine ? null : Border.all(color: AppTheme.border),
          borderRadius: BorderRadius.circular(16),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(m.sender, style: TextStyle(fontSize: 11, fontWeight: FontWeight.w600, color: mine ? Colors.white70 : AppTheme.inkMuted)),
            const SizedBox(height: 2),
            Text(m.body, style: TextStyle(color: mine ? Colors.white : AppTheme.ink)),
            const SizedBox(height: 4),
            Text(when, style: TextStyle(fontSize: 10, color: mine ? Colors.white70 : AppTheme.inkMuted)),
          ],
        ),
      ),
    );
  }
}
