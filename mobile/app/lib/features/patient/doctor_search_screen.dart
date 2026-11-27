import 'dart:async';

import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../core/providers.dart';
import '../../core/role_theme.dart';
import '../../core/theme.dart';
import '../../core/widgets.dart';
import '../../core/app_drawer.dart';

/// How long a search typed into the box waits for the user to pause before it is sent.
const doctorSearchDebounce = Duration(milliseconds: 300);

/// First pages are remembered briefly so flipping between filters and back does not hit the server again.
const _firstPageTtl = Duration(seconds: 45);
const _pageSize = 10;

class _CachedPage {
  _CachedPage(this.items, this.hasMore, this.total) : at = DateTime.now();

  final List<Doctor> items;
  final bool hasMore;
  final int total;
  final DateTime at;

  bool get fresh => DateTime.now().difference(at) < _firstPageTtl;
}

/// Find a doctor. What is shown is decided by [doctorFilterProvider] (search text, speciality, sort): typing,
/// the filter bar and other screens all write that one state, and this screen reloads whenever it changes.
class DoctorSearchScreen extends ConsumerStatefulWidget {
  const DoctorSearchScreen({
    super.key,
    this.initialQuery,
    this.initialSpecialtyId,
  });

  /// Optional deep-link values (`/patient/doctors?q=...&specialty=...`). They are copied into the shared filter.
  final String? initialQuery;
  final int? initialSpecialtyId;

  @override
  ConsumerState<DoctorSearchScreen> createState() => _DoctorSearchScreenState();
}

class _DoctorSearchScreenState extends ConsumerState<DoctorSearchScreen> {
  static const _sorts = {
    'name': 'Name',
    'fee_asc': 'Fee: low to high',
    'fee_desc': 'Fee: high to low',
    'experience': 'Most experienced',
  };

  late final TextEditingController _query =
      TextEditingController(text: ref.read(doctorFilterProvider).query);
  final _doctors = <Doctor>[];
  final _cache = <String, _CachedPage>{};
  Timer? _debounce;

  DoctorFilter? _applied; // the filter the visible list (or the request in flight) belongs to
  int _page = 0;
  int? _total;
  bool _hasMore = true;
  bool _loading = false; // first page of a new filter: show the skeleton
  bool _loadingMore = false; // a following page: show a spinner under the list
  Object? _error;
  int _request = 0; // every reload bumps it; a response for an older number is dropped

  @override
  void initState() {
    super.initState();
    if (_hasInitial(widget)) {
      WidgetsBinding.instance.addPostFrameCallback((_) => _adoptInitial());
    } else {
      unawaited(_reload());
    }
  }

  static bool _hasInitial(DoctorSearchScreen w) =>
      w.initialQuery != null || w.initialSpecialtyId != null;

  void _adoptInitial() {
    if (!mounted) return;
    final current = ref.read(doctorFilterProvider);
    ref.read(doctorFilterProvider.notifier).state = DoctorFilter(
      query: (widget.initialQuery ?? '').trim(),
      specialtyId: widget.initialSpecialtyId,
      sort: current.sort,
    );
    _syncText(ref.read(doctorFilterProvider).query);
    unawaited(_reload());
  }

  @override
  void didUpdateWidget(DoctorSearchScreen old) {
    super.didUpdateWidget(old);
    // The tab is reused when a deep link arrives with a different query or speciality.
    if ((old.initialQuery != widget.initialQuery ||
            old.initialSpecialtyId != widget.initialSpecialtyId) &&
        _hasInitial(widget)) {
      WidgetsBinding.instance.addPostFrameCallback((_) => _adoptInitial());
    }
  }

  @override
  void dispose() {
    _debounce?.cancel();
    _query.dispose();
    super.dispose();
  }

  void _syncText(String text) {
    if (_query.text.trim() == text) return;
    _query.value = TextEditingValue(
      text: text,
      selection: TextSelection.collapsed(offset: text.length),
    );
  }

  void _update(DoctorFilter Function(DoctorFilter) change) {
    final notifier = ref.read(doctorFilterProvider.notifier);
    notifier.state = change(notifier.state);
  }

  /// Loads the first page for the current filter. Does nothing when that exact filter is already shown or in
  /// flight (a repeated tap, or the debounce firing with unchanged text) unless [force] (retry, pull to refresh).
  Future<void> _reload({bool force = false}) async {
    final filter = ref.read(doctorFilterProvider);
    if (!force && filter == _applied) return;
    _applied = filter;
    final id = ++_request;

    final cached = force ? null : _cache[filter.key];
    if (cached != null && cached.fresh) {
      setState(() {
        _doctors
          ..clear()
          ..addAll(cached.items);
        _page = 1;
        _hasMore = cached.hasMore;
        _total = cached.total;
        _error = null;
        _loading = false;
        _loadingMore = false;
      });
      return;
    }

    setState(() {
      _doctors.clear();
      _page = 0;
      _hasMore = true;
      _total = null;
      _error = null;
      _loading = true;
      _loadingMore = false;
    });
    await _fetch(id, filter);
  }

  Future<void> _loadMore() async {
    final filter = _applied;
    if (filter == null ||
        _loading ||
        _loadingMore ||
        !_hasMore ||
        _error != null) {
      return;
    }
    setState(() => _loadingMore = true);
    await _fetch(_request, filter);
  }

  Future<void> _fetch(int id, DoctorFilter filter) async {
    try {
      final page = await ref.read(catalogRepositoryProvider).doctors(
            query: filter.query,
            specialtyId: filter.specialtyId,
            hospitalId: filter.hospitalId,
            sort: filter.sort,
            page: _page + 1,
            perPage: _pageSize,
          );
      // A newer search was started while this one was in flight: its answer would show the wrong list.
      if (!mounted || id != _request) return;
      setState(() {
        _page = page.currentPage;
        _hasMore = page.hasMore;
        _total = page.total;
        _doctors.addAll(page.items);
        _error = null;
      });
      if (page.currentPage == 1) {
        if (_cache.length >= 12) _cache.remove(_cache.keys.first);
        _cache[filter.key] =
            _CachedPage(List.of(page.items), page.hasMore, page.total);
      }
    } catch (e) {
      if (mounted && id == _request) setState(() => _error = e);
    } finally {
      if (mounted && id == _request) {
        setState(() {
          _loading = false;
          _loadingMore = false;
        });
      }
    }
  }

  void _onQueryChanged(String text) {
    _debounce?.cancel();
    _debounce =
        Timer(doctorSearchDebounce, () => _update((f) => f.withQuery(text)));
  }

  void _commitQuery(String text) {
    _debounce?.cancel();
    _update((f) => f.withQuery(text));
  }

  void _clearAll() {
    _debounce?.cancel();
    _query.clear();
    _update((f) => DoctorFilter.empty.withSort(f.sort));
  }

  @override
  Widget build(BuildContext context) {
    // The single place the list reacts to a changed filter, whoever changed it.
    ref.listen<DoctorFilter>(doctorFilterProvider, (_, next) {
      _syncText(next.query);
      unawaited(_reload());
    });
    final filter = ref.watch(doctorFilterProvider);
    final specialties = ref.watch(specialtiesProvider);

    return Scaffold(
      appBar: AppBar(
        leading: const AppBackButton(),
        title: const Text('Find a doctor'),
        actions: [
          const AppMenuButton(),
          PopupMenuButton<String>(
            tooltip: 'Sort',
            icon: const Icon(Icons.sort_rounded, size: 22),
            initialValue: filter.sort,
            onSelected: (v) => _update((f) => f.withSort(v)),
            itemBuilder: (_) => [
              for (final e in _sorts.entries)
                PopupMenuItem(
                  value: e.key,
                  child: Text(e.value, style: const TextStyle(fontSize: 13.5)),
                ),
            ],
          ),
        ],
      ),
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 2, 16, 10),
            child: TextField(
              key: const Key('doctor-search-field'),
              controller: _query,
              onChanged: _onQueryChanged,
              onSubmitted: _commitQuery,
              textInputAction: TextInputAction.search,
              style: const TextStyle(fontSize: 14),
              decoration: InputDecoration(
                hintText: 'Search by name or specialty',
                hintStyle:
                    const TextStyle(fontSize: 13.5, color: AppTheme.inkMuted),
                isDense: true,
                contentPadding:
                    const EdgeInsets.symmetric(horizontal: 12, vertical: 13),
                prefixIcon: const Icon(Icons.search_rounded, size: 22),
                suffixIcon: ValueListenableBuilder<TextEditingValue>(
                  valueListenable: _query,
                  builder: (_, v, __) => v.text.isEmpty
                      ? const SizedBox.shrink()
                      : IconButton(
                          tooltip: 'Clear search',
                          icon: const Icon(Icons.close_rounded, size: 20),
                          onPressed: () {
                            _debounce?.cancel();
                            _query.clear();
                            _update((f) => f.withQuery(''));
                          },
                        ),
                ),
              ),
            ),
          ),
          _HospitalPicker(
            hospitals: ref.watch(hospitalsProvider).valueOrNull ?? const <Hospital>[],
            selectedId: filter.hospitalId,
            onSelected: (id) => _update((f) => f.withHospital(id)),
          ),
          _FilterBar(
            specialties: specialties.valueOrNull ?? const <Specialty>[],
            loading: specialties.isLoading && !specialties.hasValue,
            failed: specialties.hasError && !specialties.hasValue,
            selectedId: filter.specialtyId,
            onSelected: (id) => _update((f) => f.withSpecialty(id)),
            onRetry: () => ref.invalidate(specialtiesProvider),
          ),
          Padding(
            padding: const EdgeInsets.fromLTRB(20, 8, 20, 4),
            child: SizedBox(
              height: 16,
              width: double.infinity,
              child: Text(
                _total == null || _loading
                    ? ''
                    : '$_total ${_total == 1 ? 'doctor' : 'doctors'} found',
                style: const TextStyle(fontSize: 11.5, color: AppTheme.inkMuted),
              ),
            ),
          ),
          Expanded(
            child: AnimatedSwitcher(
              duration: reducedMotion(context)
                  ? Duration.zero
                  : const Duration(milliseconds: 220),
              switchInCurve: Curves.easeOut,
              child: _results(filter),
            ),
          ),
        ],
      ),
    );
  }

  Widget _results(DoctorFilter filter) {
    if (_doctors.isEmpty && _loading) {
      return const KeyedSubtree(
          key: ValueKey('skeleton'), child: ListSkeleton.doctors());
    }
    if (_doctors.isEmpty && _error != null) {
      return KeyedSubtree(
        key: const ValueKey('error'),
        child: ErrorState(error: _error!, onRetry: () => _reload(force: true)),
      );
    }
    if (_doctors.isEmpty) {
      return KeyedSubtree(
        key: const ValueKey('empty'),
        child: EmptyState(
          icon: Icons.search_off_rounded,
          title: filter.isActive
              ? 'No doctors found'
              : 'No doctors available yet',
          message: filter.isActive
              ? 'Try a different name or specialty, or clear the filters.'
              : 'Please check back soon.',
          action: filter.isActive
              ? OutlinedButton(
                  onPressed: _clearAll,
                  child: const Text('Clear filters'),
                )
              : null,
        ),
      );
    }
    return NotificationListener<ScrollNotification>(
      key: const ValueKey('list'),
      // Pagination without a ScrollController, so a list that is fading out never shares one with the next.
      onNotification: (n) {
        if (n.metrics.extentAfter < 320) unawaited(_loadMore());
        return false;
      },
      child: RefreshIndicator(
        onRefresh: () => _reload(force: true),
        child: ListView.builder(
          physics: const AlwaysScrollableScrollPhysics(),
          keyboardDismissBehavior: ScrollViewKeyboardDismissBehavior.onDrag,
          padding: const EdgeInsets.fromLTRB(16, 4, 16, 16),
          itemCount: _doctors.length + 1,
          itemBuilder: (_, i) {
            if (i == _doctors.length) return _footer();
            final d = _doctors[i];
            return Padding(
              key: ValueKey(d.id),
              padding: const EdgeInsets.only(bottom: 12),
              child: FadeSlideIn(
                // Only the first screenful staggers in; later pages just appear as they scroll into view.
                delay: Duration(milliseconds: i < 6 ? i * 45 : 0),
                offset: i < _pageSize ? 14 : 0,
                child: RepaintBoundary(
                  child: DoctorTile(
                    doctor: d,
                    onTap: () => context.push('/patient/doctor/${d.id}'),
                  ),
                ),
              ),
            );
          },
        ),
      ),
    );
  }

  Widget _footer() {
    if (_error != null) {
      return Center(
        child: TextButton(
          onPressed: () {
            setState(() => _error = null);
            unawaited(_loadMore());
          },
          child: const Text('Couldn\'t load more. Retry'),
        ),
      );
    }
    return _loadingMore
        ? const Padding(
            padding: EdgeInsets.all(12),
            child: Center(
              child: SizedBox(
                width: 22,
                height: 22,
                child: CircularProgressIndicator(strokeWidth: 2.5),
              ),
            ),
          )
        : const SizedBox(height: 8);
  }
}

/// "All" plus one pill per speciality, in one horizontally scrolling row. The selected pill is solid teal with a
/// check and is always scrolled into view, so a filter chosen on another screen is never hidden off-screen.
class _FilterBar extends StatefulWidget {
  const _FilterBar({
    required this.specialties,
    required this.loading,
    required this.failed,
    required this.selectedId,
    required this.onSelected,
    required this.onRetry,
  });

  final List<Specialty> specialties;
  final bool loading;
  final bool failed;
  final int? selectedId;
  final ValueChanged<int?> onSelected;
  final VoidCallback onRetry;

  @override
  State<_FilterBar> createState() => _FilterBarState();
}

class _FilterBarState extends State<_FilterBar> {
  final _keys = <int?, GlobalKey>{};

  GlobalKey _keyFor(int? id) => _keys.putIfAbsent(id, GlobalKey.new);

  @override
  void initState() {
    super.initState();
    _reveal();
  }

  @override
  void didUpdateWidget(_FilterBar old) {
    super.didUpdateWidget(old);
    if (old.selectedId != widget.selectedId ||
        old.specialties.length != widget.specialties.length) {
      _reveal();
    }
  }

  void _reveal() {
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      final ctx = _keys[widget.selectedId]?.currentContext;
      if (ctx == null) return;
      unawaited(Scrollable.ensureVisible(
        ctx,
        alignment: 0.5,
        duration: reducedMotion(context)
            ? Duration.zero
            : const Duration(milliseconds: 260),
        curve: Curves.easeOutCubic,
      ));
    });
  }

  @override
  Widget build(BuildContext context) => SizedBox(
        height: 40,
        child: SingleChildScrollView(
          scrollDirection: Axis.horizontal,
          padding: const EdgeInsets.symmetric(horizontal: 16),
          child: Row(
            children: [
              _FilterPill(
                key: _keyFor(null),
                label: 'All',
                selected: widget.selectedId == null,
                onTap: () => widget.onSelected(null),
              ),
              if (widget.loading)
                for (var i = 0; i < 3; i++)
                  const Padding(
                    padding: EdgeInsets.only(left: 8),
                    child: Skeleton(height: 36, width: 92, radius: 18),
                  ),
              for (final s in widget.specialties)
                Padding(
                  padding: const EdgeInsets.only(left: 8),
                  child: _FilterPill(
                    key: _keyFor(s.id),
                    label: s.name,
                    selected: widget.selectedId == s.id,
                    onTap: () => widget.onSelected(s.id),
                  ),
                ),
              if (widget.failed)
                Padding(
                  padding: const EdgeInsets.only(left: 8),
                  child: _FilterPill(
                    label: 'Reload filters',
                    selected: false,
                    onTap: widget.onRetry,
                  ),
                ),
            ],
          ),
        ),
      );
}

class _FilterPill extends StatelessWidget {
  const _FilterPill({
    super.key,
    required this.label,
    required this.selected,
    required this.onTap,
  });

  final String label;
  final bool selected;
  final VoidCallback onTap;

  static const _check = Padding(
    padding: EdgeInsets.only(right: 5),
    child: Icon(Icons.check_rounded, size: 16, color: Colors.white),
  );

  @override
  Widget build(BuildContext context) {
    final duration = reducedMotion(context)
        ? Duration.zero
        : const Duration(milliseconds: 200);
    return Semantics(
      button: true,
      selected: selected,
      label: label,
      excludeSemantics: true,
      child: AnimatedContainer(
        duration: duration,
        curve: Curves.easeOut,
        height: 36,
        decoration: BoxDecoration(
          color: selected ? context.palette.brand : Colors.white,
          borderRadius: BorderRadius.circular(18),
          border: Border.all(
              color: selected ? context.palette.brand : AppTheme.border),
          boxShadow: selected ? context.palette.glowSmall : const [],
        ),
        child: Material(
          type: MaterialType.transparency,
          child: InkWell(
            borderRadius: BorderRadius.circular(18),
            onTap: onTap,
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: 14),
              child: Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  // The check slides the label over as it appears. (AnimatedSize must not get a zero
                  // duration, which is what reduced motion means, so it is skipped then.)
                  if (duration == Duration.zero)
                    if (selected) _check else const SizedBox.shrink()
                  else
                    AnimatedSize(
                      duration: duration,
                      curve: Curves.easeOut,
                      alignment: Alignment.centerLeft,
                      child: selected ? _check : const SizedBox.shrink(),
                    ),
                  Text(
                    label,
                    maxLines: 1,
                    style: TextStyle(
                      fontSize: 13,
                      height: 1.2,
                      fontWeight:
                          selected ? FontWeight.w600 : FontWeight.w500,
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


/// "Which hospital?" - the first step of booking. Shown only when there is more than one to choose between.
class _HospitalPicker extends StatelessWidget {
  const _HospitalPicker({required this.hospitals, required this.selectedId, required this.onSelected});

  final List<Hospital> hospitals;
  final int? selectedId;
  final ValueChanged<int?> onSelected;

  @override
  Widget build(BuildContext context) {
    if (hospitals.length < 2) return const SizedBox.shrink();
    final selected = hospitals.where((h) => h.id == selectedId);
    return Padding(
      padding: const EdgeInsets.fromLTRB(20, 0, 20, 8),
      child: Material(
        color: Colors.white,
        borderRadius: BorderRadius.circular(AppTheme.radiusControl),
        child: InkWell(
          borderRadius: BorderRadius.circular(AppTheme.radiusControl),
          onTap: () async {
            final picked = await showModalBottomSheet<int?>(
              context: context,
              showDragHandle: true,
              builder: (ctx) => SafeArea(
                child: ListView(
                  shrinkWrap: true,
                  children: [
                    const Padding(
                      padding: EdgeInsets.fromLTRB(20, 0, 20, 8),
                      child: Text('Choose a hospital', style: TextStyle(fontWeight: FontWeight.w600, fontSize: 15)),
                    ),
                    ListTile(
                      leading: const Icon(Icons.apartment_rounded),
                      title: const Text('All hospitals'),
                      selected: selectedId == null,
                      onTap: () => Navigator.pop(ctx, -1),
                    ),
                    for (final h in hospitals)
                      ListTile(
                        leading: const Icon(Icons.local_hospital_outlined),
                        title: Text(h.name),
                        subtitle: h.subtitle.isEmpty ? null : Text(h.subtitle),
                        selected: h.id == selectedId,
                        onTap: () => Navigator.pop(ctx, h.id),
                      ),
                  ],
                ),
              ),
            );
            if (picked != null) onSelected(picked == -1 ? null : picked);
          },
          child: Container(
            padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
            decoration: BoxDecoration(
              border: Border.all(color: AppTheme.border),
              borderRadius: BorderRadius.circular(AppTheme.radiusControl),
            ),
            child: Row(children: [
              const Icon(Icons.local_hospital_outlined, size: 18, color: AppTheme.brand),
              const SizedBox(width: 10),
              Expanded(
                child: Text(
                  selected.isEmpty ? 'All hospitals' : selected.first.name,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(fontSize: 13.5, fontWeight: FontWeight.w600),
                ),
              ),
              const Icon(Icons.expand_more_rounded, color: AppTheme.inkMuted),
            ]),
          ),
        ),
      ),
    );
  }
}