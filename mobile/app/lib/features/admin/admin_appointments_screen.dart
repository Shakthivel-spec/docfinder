import 'dart:async';

import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/providers.dart';
import '../../core/theme.dart';
import '../../core/widgets.dart';
import '../shared/paged_appointments.dart';
import 'appointment_sheet.dart';

/// Every appointment on the platform, newest first, with search and a status filter. Needs the
/// `manage_appointments` permission; without it the server answers 403 and this screen explains instead of
/// showing an error.
class AdminAppointmentsScreen extends ConsumerStatefulWidget {
  const AdminAppointmentsScreen({super.key});

  @override
  ConsumerState<AdminAppointmentsScreen> createState() =>
      _AdminAppointmentsScreenState();
}

class _AdminAppointmentsScreenState
    extends ConsumerState<AdminAppointmentsScreen> {
  final _search = TextEditingController();
  Timer? _debounce;
  String _query = '';
  AppointmentStatus? _status;

  static const _filters = <(String, AppointmentStatus?)>[
    ('All', null),
    ('Confirmed', AppointmentStatus.confirmed),
    ('In progress', AppointmentStatus.inProgress),
    ('Completed', AppointmentStatus.completed),
    ('Cancelled', AppointmentStatus.cancelled),
    ('No-show', AppointmentStatus.noShow),
  ];

  @override
  void dispose() {
    _debounce?.cancel();
    _search.dispose();
    super.dispose();
  }

  void _onSearch(String text) {
    _debounce?.cancel();
    _debounce = Timer(const Duration(milliseconds: 400), () {
      if (mounted) setState(() => _query = text.trim());
    });
  }

  @override
  Widget build(BuildContext context) {
    final dashboard = ref.watch(adminDashboardProvider);
    final repo = ref.watch(adminRepositoryProvider);

    // Known up front from the dashboard: don't fire a request that will be refused.
    final blocked = dashboard.valueOrNull != null &&
        !dashboard.valueOrNull!.canSeeAppointments;

    return Scaffold(
      appBar: AppBar(leading: const AppBackButton(), title: const Text('Appointments')),
      body: blocked
          ? const EmptyState(
              icon: Icons.lock_outline_rounded,
              title: 'No access to appointments',
              message:
                  'Your admin role does not include appointment access. Ask a super admin to update your permissions.',
            )
          : Column(
              children: [
                Padding(
                  padding: const EdgeInsets.fromLTRB(16, 0, 16, 8),
                  child: TextField(
                    controller: _search,
                    textInputAction: TextInputAction.search,
                    onChanged: _onSearch,
                    onSubmitted: (v) {
                      _debounce?.cancel();
                      setState(() => _query = v.trim());
                    },
                    decoration: AppTheme.input(
                      'Search appointments',
                      prefix: const Icon(Icons.search_rounded,
                          size: 20, color: AppTheme.inkMuted),
                    ),
                  ),
                ),
                SizedBox(
                  height: 44,
                  child: ListView.separated(
                    key: const Key('status-filters'),
                    scrollDirection: Axis.horizontal,
                    padding: const EdgeInsets.symmetric(horizontal: 16),
                    itemCount: _filters.length,
                    separatorBuilder: (_, __) => const SizedBox(width: 8),
                    itemBuilder: (_, i) {
                      final (label, status) = _filters[i];
                      return ChoiceChip(
                        label: Text(label),
                        selected: _status == status,
                        showCheckmark: false,
                        selectedColor: AppTheme.brandSoft,
                        labelStyle: TextStyle(
                          fontWeight: FontWeight.w600,
                          color: _status == status
                              ? AppTheme.brandDark
                              : AppTheme.ink,
                        ),
                        side: BorderSide(
                            color: _status == status
                                ? AppTheme.brand
                                : AppTheme.border),
                        onSelected: (_) => setState(() => _status = status),
                      );
                    },
                  ),
                ),
                Expanded(
                  child: PagedAppointments(
                    // A new key restarts paging from page 1 whenever the filters change.
                    key: ValueKey('$_query|${_status?.value}'),
                    showPatient: true,
                    subtitleOf: adminSubtitle,
                    loader: (page) => repo.appointments(
                        query: _query, status: _status, page: page),
                    onOpen: (a) => showAdminAppointmentSheet(context, a),
                    emptyTitle: 'No appointments found',
                    emptyMessage: _query.isEmpty && _status == null
                        ? 'Appointments appear here as patients book.'
                        : 'Try a different search or filter.',
                  ),
                ),
              ],
            ),
    );
  }
}
