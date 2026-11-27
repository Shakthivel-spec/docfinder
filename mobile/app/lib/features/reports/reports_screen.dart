import 'dart:async';

import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../core/providers.dart';
import '../../core/role_backdrop.dart';
import '../../core/role_theme.dart';
import '../../core/theme.dart';
import '../../core/widgets.dart';
import 'report_actions.dart';
import '../../core/app_drawer.dart';

/// The Reports tab, shared by doctors and patients (the repository is already scoped to the signed-in role by
/// the server): consultation notes grouped by date as a timeline, with period filters, a custom date range,
/// search, newest/oldest sorting, view, (doctor) edit and PDF download.
class ReportsScreen extends ConsumerStatefulWidget {
  const ReportsScreen({super.key});

  @override
  ConsumerState<ReportsScreen> createState() => _ReportsScreenState();
}

class _ReportsScreenState extends ConsumerState<ReportsScreen> {
  final _items = <ConsultationNote>[];
  final _scroll = ScrollController();
  final _search = TextEditingController();
  Timer? _debounce;

  int _page = 0;
  bool _hasMore = true;
  bool _loading = false;
  int _total = 0;
  Object? _error;
  // Bumped on every reload so an answer to an outdated filter is dropped instead of shown.
  int _generation = 0;

  bool get _isDoctor =>
      ref.read(currentUserProvider).valueOrNull?.isDoctor ?? false;

  @override
  void initState() {
    super.initState();
    _scroll.addListener(() {
      if (_scroll.position.pixels > _scroll.position.maxScrollExtent - 320) {
        unawaited(_loadMore());
      }
    });
    unawaited(_reload());
  }

  @override
  void dispose() {
    _debounce?.cancel();
    _scroll.dispose();
    _search.dispose();
    super.dispose();
  }

  NoteFilter get _filter => ref.read(noteFilterProvider);

  Future<void> _reload() async {
    final generation = ++_generation;
    setState(() {
      _items.clear();
      _page = 0;
      _hasMore = true;
      _error = null;
      _loading = false;
    });
    await _loadMore(generation);
  }

  Future<void> _loadMore([int? generation]) async {
    final gen = generation ?? _generation;
    if (_loading || !_hasMore) return;
    setState(() => _loading = true);
    try {
      final page = await ref
          .read(consultationNotesProvider)
          .history(_filter, page: _page + 1);
      if (!mounted || gen != _generation) return;
      setState(() {
        _page = page.currentPage;
        _hasMore = page.hasMore;
        _total = page.total;
        _items.addAll(page.items);
        _error = null;
      });
    } catch (e) {
      if (mounted && gen == _generation) setState(() => _error = e);
    } finally {
      if (mounted && gen == _generation) setState(() => _loading = false);
    }
  }

  void _setFilter(NoteFilter f) {
    ref.read(noteFilterProvider.notifier).state = f;
    unawaited(_reload());
  }

  Future<void> _pickRange() async {
    final now = DateTime.now();
    final current = _filter;
    final range = await showDateRangePicker(
      context: context,
      firstDate: DateTime(now.year - 5),
      lastDate: DateTime(now.year + 2, 12, 31),
      initialDateRange: current.from != null && current.to != null
          ? DateTimeRange(start: current.from!, end: current.to!)
          : null,
      helpText: 'Consultation dates',
      saveText: 'Apply',
    );
    if (range == null || !mounted) return;
    _setFilter(current.copyWith(
        period: NotePeriod.custom, from: range.start, to: range.end));
  }

  void _onSearchChanged(String text) {
    _debounce?.cancel();
    _debounce = Timer(const Duration(milliseconds: 400), () {
      if (!mounted || text.trim() == _filter.query) return;
      _setFilter(_filter.copyWith(query: text.trim()));
    });
  }

  @override
  Widget build(BuildContext context) {
    final filter = ref.watch(noteFilterProvider);
    final palette = context.palette;
    final doctor = _isDoctor;

    return Scaffold(
      body: SafeArea(
        bottom: false,
        child: RefreshIndicator(
          onRefresh: _reload,
          child: CustomScrollView(
            controller: _scroll,
            physics: const AlwaysScrollableScrollPhysics(),
            slivers: [
              SliverToBoxAdapter(child: _header(palette, doctor)),
              SliverToBoxAdapter(child: _controls(palette, filter, doctor)),
              ..._listSlivers(palette, filter, doctor),
              const SliverToBoxAdapter(child: SizedBox(height: 24)),
            ],
          ),
        ),
      ),
    );
  }

  Widget _header(RolePalette palette, bool doctor) => Padding(
        padding: const EdgeInsets.fromLTRB(20, 12, 20, 4),
        child: Row(
          children: [
            const AppBackButton(),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text('Reports',
                      style: Theme.of(context)
                          .textTheme
                          .headlineSmall
                          ?.copyWith(fontWeight: FontWeight.w700)),
                  const SizedBox(height: 2),
                  Text(
                    doctor
                        ? 'Consultation notes you have written'
                        : 'Your consultation reports from your doctors',
                    style: const TextStyle(color: AppTheme.inkSoft, fontSize: 13),
                  ),
                ],
              ),
            ),
            RoleIllustration(
                kind: doctor ? RoleKind.doctor : RoleKind.patient, size: 64),
            const AppMenuButton(),
          ],
        ),
      );

  Widget _controls(RolePalette palette, NoteFilter filter, bool doctor) {
    String rangeLabel() {
      if (filter.from == null || filter.to == null) return 'Custom range';
      return '${Fmt.dayMonth(filter.from!)} – ${Fmt.dayMonth(filter.to!)}';
    }

    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 10, 16, 4),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          TextField(
            controller: _search,
            textInputAction: TextInputAction.search,
            onChanged: _onSearchChanged,
            onSubmitted: (v) {
              _debounce?.cancel();
              _setFilter(filter.copyWith(query: v.trim()));
            },
            decoration: AppTheme.input(
              doctor ? 'Search patient, diagnosis or ID' : 'Search doctor, diagnosis or ID',
              prefix: const Icon(Icons.search_rounded, size: 20),
              suffix: filter.query.isEmpty && _search.text.isEmpty
                  ? null
                  : IconButton(
                      tooltip: 'Clear search',
                      icon: const Icon(Icons.close_rounded, size: 20),
                      onPressed: () {
                        _search.clear();
                        _debounce?.cancel();
                        _setFilter(filter.copyWith(query: ''));
                      },
                    ),
            ),
          ),
          const SizedBox(height: 10),
          SizedBox(
            height: 40,
            child: ListView(
              scrollDirection: Axis.horizontal,
              children: [
                for (final p in [
                  NotePeriod.all,
                  NotePeriod.today,
                  NotePeriod.week,
                  NotePeriod.month,
                ])
                  _PeriodChip(
                    label: p == NotePeriod.all ? 'All time' : p.label,
                    selected: filter.period == p,
                    onTap: () => _setFilter(filter.copyWith(period: p, clearRange: true)),
                  ),
                _PeriodChip(
                  label: rangeLabel(),
                  icon: Icons.date_range_rounded,
                  selected: filter.period == NotePeriod.custom,
                  onTap: _pickRange,
                ),
              ],
            ),
          ),
          const SizedBox(height: 8),
          Row(
            children: [
              Expanded(
                child: Text(
                  _loading && _items.isEmpty
                      ? 'Loading…'
                      : '$_total ${_total == 1 ? 'report' : 'reports'}',
                  style: const TextStyle(color: AppTheme.inkMuted, fontSize: 12.5),
                ),
              ),
              PopupMenuButton<bool>(
                tooltip: 'Sort reports',
                initialValue: filter.oldestFirst,
                onSelected: (oldest) =>
                    _setFilter(filter.copyWith(oldestFirst: oldest)),
                itemBuilder: (_) => const [
                  PopupMenuItem(value: false, child: Text('Newest first')),
                  PopupMenuItem(value: true, child: Text('Oldest first')),
                ],
                child: Padding(
                  padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 6),
                  child: Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Icon(Icons.swap_vert_rounded, size: 18, color: palette.brand),
                      const SizedBox(width: 4),
                      Text(
                        filter.oldestFirst ? 'Oldest first' : 'Newest first',
                        style: TextStyle(
                            color: palette.brand,
                            fontWeight: FontWeight.w600,
                            fontSize: 13),
                      ),
                    ],
                  ),
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }

  List<Widget> _listSlivers(RolePalette palette, NoteFilter filter, bool doctor) {
    if (_items.isEmpty && _loading) {
      return const [SliverFillRemaining(hasScrollBody: false, child: _ReportsSkeleton())];
    }
    if (_items.isEmpty && _error != null) {
      return [
        SliverFillRemaining(
          hasScrollBody: false,
          child: ErrorState(error: _error!, onRetry: _reload),
        ),
      ];
    }
    if (_items.isEmpty) {
      final filtered = filter.isActive;
      return [
        SliverFillRemaining(
          hasScrollBody: false,
          child: EmptyState(
            icon: filtered ? Icons.search_off_rounded : Icons.description_outlined,
            title: filtered ? 'No reports match' : 'No reports yet',
            message: filtered
                ? 'Try another period, or clear the search.'
                : (doctor
                    ? 'Notes you save during or after a video consultation appear here.'
                    : 'After a consultation, the notes your doctor saves appear here.'),
            action: filtered
                ? OutlinedButton(
                    onPressed: () {
                      _search.clear();
                      _setFilter(const NoteFilter());
                    },
                    child: const Text('Clear filters'),
                  )
                : null,
          ),
        ),
      ];
    }

    // Group consecutive notes of the same day under one date marker (the list is already sorted by date).
    final children = <Widget>[];
    DateTime? day;
    for (var i = 0; i < _items.length; i++) {
      final n = _items[i];
      final d = DateTime(n.consultationDate.year, n.consultationDate.month,
          n.consultationDate.day);
      if (day != d) {
        day = d;
        children.add(_DayMarker(date: d, first: i == 0, palette: palette));
      }
      children.add(_TimelineRow(
        last: i == _items.length - 1 ||
            _sameDay(_items[i + 1].consultationDate, n.consultationDate) == false,
        palette: palette,
        child: FadeSlideIn(
          delay: Duration(milliseconds: 30 * (i % 6)),
          child: _NoteCard(
            note: n,
            doctorView: doctor,
            onOpen: () => context.push(
                '${doctor ? '/doctor' : '/patient'}/report/${n.id}'),
            onEdit: doctor && n.canEdit
                ? () async {
                    if (await editNote(context, n)) unawaited(_reload());
                  }
                : null,
          ),
        ),
      ));
    }
    children.add(
      _error != null
          ? Center(
              child: TextButton.icon(
                onPressed: _loadMore,
                icon: const Icon(Icons.refresh_rounded),
                label: const Text('Couldn\'t load more. Retry'),
              ),
            )
          : (_loading
              ? const Padding(
                  padding: EdgeInsets.all(16),
                  child: Center(child: CircularProgressIndicator()),
                )
              : const SizedBox(height: 8)),
    );
    return [
      SliverPadding(
        padding: const EdgeInsets.fromLTRB(16, 4, 16, 0),
        sliver: SliverList(delegate: SliverChildListDelegate(children)),
      ),
    ];
  }

  static bool _sameDay(DateTime a, DateTime b) =>
      a.year == b.year && a.month == b.month && a.day == b.day;
}

class _PeriodChip extends StatelessWidget {
  const _PeriodChip({
    required this.label,
    required this.selected,
    required this.onTap,
    this.icon,
  });

  final String label;
  final bool selected;
  final VoidCallback onTap;
  final IconData? icon;

  @override
  Widget build(BuildContext context) {
    final p = context.palette;
    return Padding(
      padding: const EdgeInsets.only(right: 8),
      child: Semantics(
        button: true,
        selected: selected,
        child: AnimatedContainer(
          duration: reducedMotion(context)
              ? Duration.zero
              : const Duration(milliseconds: 180),
          decoration: BoxDecoration(
            color: selected ? p.brand : Colors.white,
            borderRadius: BorderRadius.circular(99),
            border: Border.all(color: selected ? p.brand : AppTheme.border),
            boxShadow: selected ? p.glowSmall : const [],
          ),
          child: InkWell(
            borderRadius: BorderRadius.circular(99),
            onTap: onTap,
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: 14),
              child: Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  if (icon != null) ...[
                    Icon(icon, size: 16, color: selected ? Colors.white : p.brandDark),
                    const SizedBox(width: 6),
                  ],
                  Text(
                    label,
                    style: TextStyle(
                      fontSize: 13,
                      fontWeight: FontWeight.w600,
                      color: selected ? Colors.white : AppTheme.ink,
                    ),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// The date heading of a day's group, sitting on the timeline's vertical line.
class _DayMarker extends StatelessWidget {
  const _DayMarker({required this.date, required this.first, required this.palette});

  final DateTime date;
  final bool first;
  final RolePalette palette;

  @override
  Widget build(BuildContext context) => Padding(
        padding: EdgeInsets.only(top: first ? 8 : 16, bottom: 8),
        child: Row(
          children: [
            Container(
              width: 14,
              height: 14,
              decoration: BoxDecoration(
                gradient: palette.signature,
                shape: BoxShape.circle,
                border: Border.all(color: Colors.white, width: 2),
                boxShadow: palette.glowSmall,
              ),
            ),
            const SizedBox(width: 12),
            Text(
              Fmt.date(date),
              style: Theme.of(context)
                  .textTheme
                  .titleSmall
                  ?.copyWith(fontWeight: FontWeight.w700),
            ),
          ],
        ),
      );
}

/// Card with the timeline's vertical rule on its left.
class _TimelineRow extends StatelessWidget {
  const _TimelineRow({required this.child, required this.last, required this.palette});

  final Widget child;
  final bool last;
  final RolePalette palette;

  @override
  Widget build(BuildContext context) => IntrinsicHeight(
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            SizedBox(
              width: 14,
              child: Center(
                child: Container(
                  width: 2,
                  margin: EdgeInsets.only(bottom: last ? 12 : 0),
                  decoration: BoxDecoration(
                    color: palette.brandMid,
                    borderRadius: BorderRadius.circular(2),
                  ),
                ),
              ),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: Padding(
                padding: const EdgeInsets.only(bottom: 10),
                child: child,
              ),
            ),
          ],
        ),
      );
}

class _NoteCard extends ConsumerStatefulWidget {
  const _NoteCard({
    required this.note,
    required this.doctorView,
    required this.onOpen,
    this.onEdit,
  });

  final ConsultationNote note;
  final bool doctorView;
  final VoidCallback onOpen;
  final VoidCallback? onEdit;

  @override
  ConsumerState<_NoteCard> createState() => _NoteCardState();
}

class _NoteCardState extends ConsumerState<_NoteCard> {
  bool _exporting = false;

  Future<void> _export() async {
    if (_exporting) return;
    setState(() => _exporting = true);
    await exportNotePdf(context, ref, widget.note);
    if (mounted) setState(() => _exporting = false);
  }

  @override
  Widget build(BuildContext context) {
    final n = widget.note;
    final p = context.palette;
    final who = widget.doctorView ? n.patient : n.doctor;
    final treatment = n.treatmentSummary;

    return ClayCard(
      onTap: widget.onOpen,
      padding: const EdgeInsets.all(14),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              PersonAvatar(name: who.name, url: who.photoUrl, radius: 22),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      who.name,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: Theme.of(context)
                          .textTheme
                          .titleSmall
                          ?.copyWith(fontWeight: FontWeight.w600),
                    ),
                    Text(
                      widget.doctorView
                          ? 'ID ${n.consultationId}'
                          : '${who.specialty ?? 'Doctor'} · ID ${n.consultationId}',
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(color: AppTheme.inkMuted, fontSize: 12),
                    ),
                  ],
                ),
              ),
              Column(
                crossAxisAlignment: CrossAxisAlignment.end,
                children: [
                  Text(Fmt.time(n.consultationDate),
                      style: TextStyle(
                          color: p.brandDark,
                          fontWeight: FontWeight.w600,
                          fontSize: 12.5)),
                  if (n.isDraft) ...[
                    const SizedBox(height: 4),
                    const StatusBadge(label: 'Draft', badge: 'amber'),
                  ],
                ],
              ),
            ],
          ),
          const SizedBox(height: 12),
          _line(Icons.fact_check_rounded, 'Diagnosis', n.diagnosisSummary, p),
          if (!widget.doctorView && treatment != null)
            _line(Icons.healing_rounded, 'Treatment', treatment, p),
          if (n.followUpDate != null)
            _line(Icons.event_repeat_rounded, 'Follow-up', Fmt.date(n.followUpDate!), p),
          const SizedBox(height: 6),
          Row(
            children: [
              // A Wrap, so the actions drop to a second line on a narrow phone or a large system font.
              Expanded(
                child: Wrap(
                  children: [
                    _action(Icons.visibility_rounded, 'View', widget.onOpen, p),
                    if (widget.onEdit != null)
                      _action(Icons.edit_rounded, 'Edit', widget.onEdit!, p),
                  ],
                ),
              ),
              _exporting
                  ? const Padding(
                      padding: EdgeInsets.all(10),
                      child: SizedBox(
                          width: 20,
                          height: 20,
                          child: CircularProgressIndicator(strokeWidth: 2.5)),
                    )
                  : TextButton.icon(
                      style: _compact,
                      onPressed: n.isDraft && !widget.doctorView ? null : _export,
                      icon: const Icon(Icons.picture_as_pdf_rounded, size: 18),
                      label: const Text('PDF'),
                    ),
            ],
          ),
        ],
      ),
    );
  }

  Widget _line(IconData icon, String label, String value, RolePalette p) => Padding(
        padding: const EdgeInsets.only(bottom: 4),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Icon(icon, size: 16, color: p.brand),
            const SizedBox(width: 8),
            SizedBox(
              width: 84,
              child: Text(label,
                  style: const TextStyle(color: AppTheme.inkMuted, fontSize: 12.5)),
            ),
            Expanded(
              child: Text(value,
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w500)),
            ),
          ],
        ),
      );

  Widget _action(IconData icon, String label, VoidCallback onTap, RolePalette p) =>
      TextButton.icon(
        style: _compact,
        onPressed: onTap,
        icon: Icon(icon, size: 18),
        label: Text(label),
      );

  static final _compact = TextButton.styleFrom(
    padding: const EdgeInsets.symmetric(horizontal: 8),
    minimumSize: const Size(0, 40),
    visualDensity: VisualDensity.compact,
  );
}

class _ReportsSkeleton extends StatelessWidget {
  const _ReportsSkeleton();

  @override
  Widget build(BuildContext context) => Semantics(
        label: 'Loading',
        child: ExcludeSemantics(
          child: Column(
            children: List.generate(
              3,
              (_) => const Padding(
                padding: EdgeInsets.fromLTRB(16, 8, 16, 4),
                child: Skeleton(height: 150, radius: 16),
              ),
            ),
          ),
        ),
      );
}
