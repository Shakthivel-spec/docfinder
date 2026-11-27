import 'dart:async';

import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';

import '../../core/widgets.dart';

/// Infinite-scrolling, pull-to-refresh appointment list with loading, empty and retry states.
class PagedAppointments extends StatefulWidget {
  const PagedAppointments({
    super.key,
    required this.loader,
    required this.onOpen,
    required this.emptyTitle,
    required this.emptyMessage,
    this.emptyAction,
    this.showPatient = false,
    this.subtitleOf,
  });

  final Future<Paged<Appointment>> Function(int page) loader;
  final void Function(Appointment appointment) onOpen;
  final String emptyTitle;
  final String emptyMessage;
  final Widget? emptyAction;
  final bool showPatient;

  /// Optional second line per row (admins show doctor and specialty).
  final String Function(Appointment appointment)? subtitleOf;

  @override
  State<PagedAppointments> createState() => PagedAppointmentsState();
}

class PagedAppointmentsState extends State<PagedAppointments> {
  final _items = <Appointment>[];
  int _page = 0;
  bool _hasMore = true;
  bool _loading = false;
  Object? _error;
  final _scroll = ScrollController();

  @override
  void initState() {
    super.initState();
    _scroll.addListener(() {
      if (_scroll.position.pixels > _scroll.position.maxScrollExtent - 300) {
        unawaited(_loadMore());
      }
    });
    unawaited(reload());
  }

  @override
  void dispose() {
    _scroll.dispose();
    super.dispose();
  }

  Future<void> reload() async {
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
      final page = await widget.loader(_page + 1);
      if (!mounted) return;
      setState(() {
        _page = page.currentPage;
        _hasMore = page.hasMore;
        _items.addAll(page.items);
        _error = null;
      });
    } catch (e) {
      if (mounted) setState(() => _error = e);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_items.isEmpty && _loading) return const ListSkeleton.appointments();
    if (_items.isEmpty && _error != null) {
      return ErrorState(error: _error!, onRetry: reload);
    }
    if (_items.isEmpty) {
      return RefreshIndicator(
        onRefresh: reload,
        child: ListView(
          children: [
            SizedBox(
              height: 420,
              child: EmptyState(
                icon: Icons.event_available_rounded,
                title: widget.emptyTitle,
                message: widget.emptyMessage,
                action: widget.emptyAction,
              ),
            ),
          ],
        ),
      );
    }

    return RefreshIndicator(
      onRefresh: reload,
      child: ListView.separated(
        controller: _scroll,
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.all(16),
        itemCount: _items.length + 1,
        separatorBuilder: (_, __) => const SizedBox(height: 12),
        itemBuilder: (_, i) {
          if (i == _items.length) {
            if (_error != null) {
              return Center(
                child: TextButton.icon(
                  onPressed: _loadMore,
                  icon: const Icon(Icons.refresh_rounded),
                  label: const Text('Couldn\'t load more. Retry'),
                ),
              );
            }
            return _loading
                ? const Padding(
                    padding: EdgeInsets.all(16),
                    child: Center(child: CircularProgressIndicator()),
                  )
                : const SizedBox(height: 8);
          }
          final a = _items[i];
          return AppointmentTile(
            appointment: a,
            showPatient: widget.showPatient,
            subtitle: widget.subtitleOf?.call(a),
            onTap: () => widget.onOpen(a),
          );
        },
      ),
    );
  }
}
