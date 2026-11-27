import 'dart:async';

import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../core/providers.dart';
import '../../core/role_theme.dart';
import '../../core/theme.dart';
import '../../core/widgets.dart';
import '../auth/verify_email_sheet.dart';
import '../../core/app_drawer.dart';

final _nextAppointmentsProvider = FutureProvider.autoDispose<List<Appointment>>(
  (ref) async => (await ref.watch(patientAppointmentsProvider).list()).items,
);

final _featuredDoctorsProvider = FutureProvider.autoDispose<List<Doctor>>(
  (ref) async =>
      (await ref
              .watch(catalogRepositoryProvider)
              .doctors(perPage: 4, sort: 'experience'))
          .items,
);

const _pagePadding = EdgeInsets.symmetric(horizontal: 16);

/// Home: greeting, search, quick actions, the rotating "consult online" hero, popular specialties, then what is
/// next and a few doctors. A calm animated healthcare backdrop sits behind everything.
class PatientHomeScreen extends ConsumerWidget {
  const PatientHomeScreen({super.key});

  /// Opens the Doctors tab with [filter] applied. The filter is shared state (not a URL), so choosing the same
  /// speciality twice, or after changing it on the Doctors tab, always takes effect.
  void _openDoctors(BuildContext context, WidgetRef ref,
      [DoctorFilter filter = DoctorFilter.empty]) {
    ref.read(doctorFilterProvider.notifier).state = filter;
    context.go('/patient/doctors');
  }

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final user = ref.watch(currentUserProvider).valueOrNull;
    final upcoming = ref.watch(_nextAppointmentsProvider);
    final featured = ref.watch(_featuredDoctorsProvider);
    final specialties = ref.watch(specialtiesProvider);

    Future<void> refresh() async {
      ref
        ..invalidate(_nextAppointmentsProvider)
        ..invalidate(_featuredDoctorsProvider)
        ..invalidate(specialtiesProvider);
      await ref.read(_nextAppointmentsProvider.future);
    }

    return Scaffold(
      body: HealthBackdrop(
        child: SafeArea(
          bottom: false,
          child: RefreshIndicator(
            onRefresh: refresh,
            child: ListView(
              padding: const EdgeInsets.fromLTRB(0, 10, 0, 24),
              children: [
                const VerifyEmailBanner(),
                Padding(
                  padding: _pagePadding,
                  child: FadeSlideIn(
                    child: Row(
                      children: [
                        PersonAvatar(name: user?.name ?? '', url: user?.photoUrl, radius: 22),
                        const SizedBox(width: 12),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Row(
                                children: [
                                  Flexible(
                                    child: Text(
                                      'Hello, ${user?.firstName ?? ''}',
                                      maxLines: 1,
                                      overflow: TextOverflow.ellipsis,
                                      style: const TextStyle(
                                          fontSize: 17,
                                          height: 1.25,
                                          fontWeight: FontWeight.w600),
                                    ),
                                  ),
                                  const Text(' \u{1F44B}',
                                      style: TextStyle(fontSize: 15)),
                                ],
                              ),
                              const Text(
                                'How can we help you today?',
                                style: TextStyle(
                                    fontSize: 12.5, color: AppTheme.inkSoft),
                              ),
                            ],
                          ),
                        ),
                        BellAction(
                            onPressed: () =>
                                context.push('/patient/notifications')),
                        const AppMenuButton(),
                      ],
                    ),
                  ),
                ),
                const SizedBox(height: 14),
                Padding(
                  padding: _pagePadding,
                  child: RoleWelcomeCard(
                    kind: RoleKind.patient,
                    title: 'Your health, one tap away',
                    subtitle:
                        'Find a doctor and consult by video from home, then read your reports here.',
                    action: FilledButton.icon(
                      style: FilledButton.styleFrom(
                        backgroundColor: Colors.white,
                        foregroundColor: context.palette.brandDark,
                        minimumSize: const Size(0, 38),
                        padding: const EdgeInsets.symmetric(horizontal: 14),
                      ),
                      onPressed: () => context.go('/patient/doctors'),
                      icon: const Icon(Icons.search_rounded, size: 18),
                      label: const Text('Find a doctor'),
                    ),
                  ),
                ),
                const SizedBox(height: 14),
                Padding(
                  padding: _pagePadding,
                  child: FadeSlideIn(
                    delay: const Duration(milliseconds: 60),
                    child: SearchBar(
                      hintText: 'Search doctors, specialties...',
                      hintStyle: const WidgetStatePropertyAll(
                        TextStyle(fontSize: 13.5, color: AppTheme.inkMuted),
                      ),
                      textStyle: const WidgetStatePropertyAll(
                          TextStyle(fontSize: 14, color: AppTheme.ink)),
                      leading: const Padding(
                        padding: EdgeInsets.only(left: 8),
                        child: Icon(Icons.search_rounded,
                            size: 22, color: AppTheme.inkSoft),
                      ),
                      elevation: const WidgetStatePropertyAll(0),
                      backgroundColor:
                          const WidgetStatePropertyAll(Colors.white),
                      side: const WidgetStatePropertyAll(
                        BorderSide(color: AppTheme.border),
                      ),
                      shape: WidgetStatePropertyAll(
                        RoundedRectangleBorder(
                          borderRadius:
                              BorderRadius.circular(AppTheme.radiusControl),
                        ),
                      ),
                      onSubmitted: (q) => _openDoctors(
                          context, ref, DoctorFilter.empty.withQuery(q)),
                    ),
                  ),
                ),
                const SizedBox(height: 14),
                Padding(
                  padding: _pagePadding,
                  child: FadeSlideIn(
                    delay: const Duration(milliseconds: 120),
                    child: _QuickActions(
                      actions: [
                        _QuickAction(
                          icon: Icons.person_search_outlined,
                          label: 'Doctors',
                          tint: context.palette.brandTint,
                          color: context.palette.brandDark,
                          onTap: () => _openDoctors(context, ref),
                        ),
                        _QuickAction(
                          icon: Icons.edit_calendar_outlined,
                          label: 'Booking',
                          tint: AppTheme.claySky,
                          color: const Color(0xFF1F5A85),
                          onTap: () => _openDoctors(context, ref),
                        ),
                        _QuickAction(
                          icon: Icons.videocam_outlined,
                          label: 'Video',
                          tint: AppTheme.clayPeach,
                          color: const Color(0xFF9A4A12),
                          onTap: () => context.go('/patient/appointments'),
                        ),
                        _QuickAction(
                          icon: Icons.event_note_outlined,
                          label: 'Appointments',
                          tint: const Color(0xFFECE9FB),
                          color: const Color(0xFF5B3FD0),
                          onTap: () => context.go('/patient/appointments'),
                        ),
                      ],
                    ),
                  ),
                ),
                const SizedBox(height: 16),
                Padding(
                  padding: _pagePadding,
                  child: FadeSlideIn(
                    delay: const Duration(milliseconds: 180),
                    child: _HeroCarousel(
                      onOpenDoctors: () => _openDoctors(context, ref),
                    ),
                  ),
                ),
                const SizedBox(height: 8),
                Padding(
                  padding: _pagePadding,
                  child: FadeSlideIn(
                    delay: const Duration(milliseconds: 240),
                    child: SectionTitle(
                      'Popular Specialties',
                      trailing: TextButton(
                        style: TextButton.styleFrom(
                          minimumSize: const Size(48, 32),
                          padding: const EdgeInsets.symmetric(horizontal: 8),
                          // A button textStyle replaces the theme font, so the family is repeated.
                          textStyle: const TextStyle(
                              fontFamily: AppTheme.fontFamily,
                              fontSize: 12.5,
                              fontWeight: FontWeight.w600),
                        ),
                        onPressed: () => context.push('/patient/specialties'),
                        child: const Text('View All'),
                      ),
                    ),
                  ),
                ),
                specialties.when(
                  skipLoadingOnRefresh: true,
                  loading: () => const Padding(
                    padding: _pagePadding,
                    child: Skeleton(height: _SpecialtyCard.height, radius: 14),
                  ),
                  error: (e, _) => Padding(
                    padding: _pagePadding,
                    child: InlineError(
                      error: e,
                      what: 'specialties',
                      onRetry: () => ref.invalidate(specialtiesProvider),
                    ),
                  ),
                  data: (list) => list.isEmpty
                      ? const SizedBox.shrink()
                      : SizedBox(
                          // A little extra height so the card shadows are not clipped.
                          height: _SpecialtyCard.height + 14,
                          child: ListView.separated(
                            scrollDirection: Axis.horizontal,
                            padding: const EdgeInsets.fromLTRB(16, 2, 16, 12),
                            itemCount: list.length > 10 ? 10 : list.length,
                            separatorBuilder: (_, __) =>
                                const SizedBox(width: 10),
                            itemBuilder: (_, i) => _SpecialtyCard(
                              key: ValueKey('specialty-${list[i].id}'),
                              specialty: list[i],
                              tone: _tones[i % _tones.length],
                              onTap: () => _openDoctors(
                                context,
                                ref,
                                DoctorFilter.empty.withSpecialty(list[i].id),
                              ),
                            ),
                          ),
                        ),
                ),
                const SizedBox(height: 6),
                const Padding(
                    padding: _pagePadding, child: SectionTitle('Next appointment')),
                Padding(
                  padding: _pagePadding,
                  child: upcoming.when(
                    skipLoadingOnRefresh: true,
                    loading: () => const Skeleton(height: 110, radius: 10),
                    error: (e, _) => InlineError(
                      error: e,
                      what: 'your appointments',
                      onRetry: () => ref.invalidate(_nextAppointmentsProvider),
                    ),
                    data: (items) {
                      if (items.isEmpty) {
                        return SectionCard(
                          child: Row(
                            children: [
                              const Expanded(
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Text(
                                      'No upcoming appointments',
                                      style: TextStyle(
                                          fontSize: 14,
                                          fontWeight: FontWeight.w600),
                                    ),
                                    SizedBox(height: 2),
                                    Text(
                                      'Find a doctor and book a time.',
                                      style: TextStyle(
                                        color: AppTheme.inkSoft,
                                        fontSize: 12,
                                      ),
                                    ),
                                  ],
                                ),
                              ),
                              const SizedBox(width: 8),
                              FilledButton(
                                style: FilledButton.styleFrom(
                                  minimumSize: const Size(64, 40),
                                  padding: const EdgeInsets.symmetric(
                                      horizontal: 14),
                                  textStyle: const TextStyle(
                                      fontFamily: AppTheme.fontFamily,
                                      fontSize: 13,
                                      fontWeight: FontWeight.w600),
                                ),
                                onPressed: () => _openDoctors(context, ref),
                                child: const Text('Find a doctor'),
                              ),
                            ],
                          ),
                        );
                      }
                      return Column(
                        children: [
                          _NextCard(appointment: items.first),
                          for (final a in items.skip(1).take(2)) ...[
                            const SizedBox(height: 10),
                            AppointmentTile(
                              appointment: a,
                              onTap: () =>
                                  context.push('/patient/appointment/${a.id}'),
                            ),
                          ],
                        ],
                      );
                    },
                  ),
                ),
                const SizedBox(height: 10),
                const Padding(
                  padding: _pagePadding,
                  child: SectionTitle('Doctors with the most experience'),
                ),
                Padding(
                  padding: _pagePadding,
                  child: featured.when(
                    skipLoadingOnRefresh: true,
                    loading: () => const Column(
                      children: [
                        TileSkeleton(),
                        SizedBox(height: 10),
                        TileSkeleton(),
                      ],
                    ),
                    error: (e, _) => InlineError(
                      error: e,
                      what: 'doctors',
                      onRetry: () => ref.invalidate(_featuredDoctorsProvider),
                    ),
                    data: (doctors) => Column(
                      children: [
                        for (final d in doctors) ...[
                          DoctorTile(
                            doctor: d,
                            onTap: () =>
                                context.push('/patient/doctor/${d.id}'),
                          ),
                          const SizedBox(height: 10),
                        ],
                      ],
                    ),
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// Soft accent pairs for the specialty cards, cycled: tile fill and the icon colour on it.
const _tones = <({Color bg, Color fg})>[
  (bg: Color(0xFFD6F2EE), fg: Color(0xFF0A6862)),
  (bg: Color(0xFFE3F1FB), fg: Color(0xFF1F5A85)),
  (bg: Color(0xFFFDE8EF), fg: Color(0xFFB02A5B)),
  (bg: Color(0xFFFDEEDE), fg: Color(0xFF9A4A12)),
  (bg: Color(0xFFECE9FB), fg: Color(0xFF5B3FD0)),
  (bg: Color(0xFFE0F0E6), fg: Color(0xFF1F7A4D)),
];

class _QuickAction {
  const _QuickAction({
    required this.icon,
    required this.label,
    required this.tint,
    required this.color,
    required this.onTap,
  });

  final IconData icon;
  final String label;
  final Color tint;
  final Color color;
  final VoidCallback onTap;
}

/// Four equal cards in a row: a soft tinted icon with a slowly breathing glow behind it and a one-line label.
/// The cards share the row evenly (so they are the same width at 360, 390 and 430dp) and have one fixed height.
class _QuickActions extends StatelessWidget {
  const _QuickActions({required this.actions});

  final List<_QuickAction> actions;

  static const gap = 6.0;

  /// "Appointments" is the longest label (about 72px at 10px, 79px at 11px in Poppins Medium). A 360dp phone gives
  /// each card about 77px, so it gets 10px there and 11px wherever the card is wide enough. Every label shares
  /// the one size at a given width, so the row never looks uneven.
  static double labelSize(double rowWidth, int count) {
    final card = (rowWidth - gap * (count - 1)) / count;
    return card >= 82 ? 11 : 10;
  }

  @override
  Widget build(BuildContext context) => LayoutBuilder(
        builder: (context, box) {
          final size = labelSize(box.maxWidth, actions.length);
          return Row(
            children: [
              for (var i = 0; i < actions.length; i++) ...[
                if (i > 0) const SizedBox(width: gap),
                Expanded(
                  child: _QuickActionCard(
                      action: actions[i], index: i, labelSize: size),
                ),
              ],
            ],
          );
        },
      );
}

class _QuickActionCard extends StatelessWidget {
  const _QuickActionCard(
      {required this.action, required this.index, required this.labelSize});

  final _QuickAction action;
  final int index;
  final double labelSize;

  @override
  Widget build(BuildContext context) => Semantics(
        button: true,
        label: action.label,
        excludeSemantics: true,
        child: SizedBox(
          height: 88,
          child: ClayCard(
            small: true,
            radius: 16,
            pressedScale: 0.94,
            padding: const EdgeInsets.fromLTRB(2, 8, 2, 8),
            onTap: action.onTap,
            child: Column(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                PulseGlow(
                  size: 46,
                  color: action.tint,
                  phase: index * 0.22,
                  child: Container(
                    width: 36,
                    height: 36,
                    decoration: BoxDecoration(
                      color: action.tint,
                      borderRadius: BorderRadius.circular(12),
                    ),
                    child: Icon(action.icon, color: action.color, size: 21),
                  ),
                ),
                const SizedBox(height: 5),
                // One line, never an ellipsis: a label that is a touch wider than the card is scaled down.
                FittedBox(
                  fit: BoxFit.scaleDown,
                  child: Text(
                    action.label,
                    maxLines: 1,
                    softWrap: false,
                    style: TextStyle(
                      fontSize: labelSize,
                      height: 1.2,
                      fontWeight: FontWeight.w500,
                      color: AppTheme.ink,
                    ),
                  ),
                ),
              ],
            ),
          ),
        ),
      );
}

class _HeroSlide {
  const _HeroSlide({
    required this.title,
    required this.subtitle,
    required this.cta,
    required this.image,
    this.alignment = const Alignment(0, -0.8),
  });

  final String title;
  final String subtitle;
  final String cta;
  final String image;
  final Alignment alignment;
}

/// Licensed Pexels photographs of Indian doctors and a consultation (credits in web/public/images/hero/CREDITS.md).
const _heroSlides = <_HeroSlide>[
  _HeroSlide(
    title: 'Consult a Doctor Online',
    subtitle: 'Get expert advice from anywhere, anytime.',
    cta: 'Consult now',
    image: 'assets/images/hero_doctor_female.webp',
    alignment: Alignment(0, -0.85),
  ),
  _HeroSlide(
    title: 'Book in under a minute',
    subtitle: 'Pick a time that suits you. No queues.',
    cta: 'Book now',
    image: 'assets/images/hero_doctor_male.webp',
    alignment: Alignment(0, -0.75),
  ),
  _HeroSlide(
    title: 'Care that listens',
    subtitle: 'Experienced specialists for you and your family.',
    cta: 'Find a doctor',
    image: 'assets/images/hero_consultation.webp',
    alignment: Alignment(0, -0.4),
  ),
];

/// The teal hero card as a swipeable carousel that advances by itself every few seconds (not with reduced
/// motion, not while another tab is showing, and the countdown restarts after the user swipes).
class _HeroCarousel extends StatefulWidget {
  const _HeroCarousel({required this.onOpenDoctors});

  final VoidCallback onOpenDoctors;

  @override
  State<_HeroCarousel> createState() => _HeroCarouselState();
}

class _HeroCarouselState extends State<_HeroCarousel> {
  static const _interval = Duration(seconds: 5);

  final _controller = PageController();
  Timer? _timer;
  int _page = 0;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _restartTimer();
  }

  void _restartTimer() {
    _timer?.cancel();
    if (reducedMotion(context)) return;
    _timer = Timer.periodic(_interval, (_) {
      // The Home tab stays alive under the other tabs; do not animate while it is hidden.
      if (!mounted || !TickerMode.valuesOf(context).enabled || !_controller.hasClients) {
        return;
      }
      unawaited(_controller.nextPage(
        duration: const Duration(milliseconds: 650),
        curve: Curves.easeInOutCubic,
      ));
    });
  }

  @override
  void dispose() {
    _timer?.cancel();
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final count = _heroSlides.length;
    return SizedBox(
      height: 156,
      child: Stack(
        children: [
          Positioned.fill(
            child: ClipRRect(
              borderRadius: BorderRadius.circular(AppTheme.radiusCard),
              child: DecoratedBox(
                // The role's own colours (teal for the neutral look, purple for patients): the photo fades into the light end.
                decoration: BoxDecoration(
                  gradient: LinearGradient(
                    begin: Alignment.centerLeft,
                    end: Alignment.centerRight,
                    colors: [
                      context.palette.brand,
                      Color.lerp(context.palette.brand, context.palette.brandLight, 0.5)!,
                      context.palette.brandMid,
                    ],
                  ),
                ),
                child: PageView.builder(
                  controller: _controller,
                  onPageChanged: (i) {
                    setState(() => _page = i % count);
                    _restartTimer();
                  },
                  itemBuilder: (_, i) => _HeroSlideView(
                    slide: _heroSlides[i % count],
                    onTap: widget.onOpenDoctors,
                  ),
                ),
              ),
            ),
          ),
          Positioned(
            left: 18,
            bottom: 12,
            child: IgnorePointer(
              child: Row(
                children: [
                  for (var i = 0; i < count; i++)
                    AnimatedContainer(
                      duration: reducedMotion(context)
                          ? Duration.zero
                          : const Duration(milliseconds: 250),
                      curve: Curves.easeOut,
                      margin: const EdgeInsets.only(right: 4),
                      width: i == _page ? 16 : 6,
                      height: 6,
                      decoration: BoxDecoration(
                        color: Colors.white
                            .withValues(alpha: i == _page ? 1 : 0.55),
                        borderRadius: BorderRadius.circular(3),
                      ),
                    ),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _HeroSlideView extends StatelessWidget {
  const _HeroSlideView({required this.slide, required this.onTap});

  final _HeroSlide slide;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => Semantics(
        button: true,
        label: '${slide.title}. ${slide.subtitle}',
        excludeSemantics: true,
        child: GestureDetector(
          behavior: HitTestBehavior.opaque,
          onTap: onTap,
          child: Stack(
            children: [
              Positioned(
                right: 0,
                top: 0,
                bottom: 0,
                width: 150,
                child: ExcludeSemantics(
                  // The photo fades into the teal on its left edge.
                  child: ShaderMask(
                    blendMode: BlendMode.dstIn,
                    shaderCallback: (r) => const LinearGradient(
                      colors: [Color(0x00000000), Color(0xFF000000)],
                      stops: [0, 0.38],
                    ).createShader(r),
                    child: Image.asset(
                      slide.image,
                      fit: BoxFit.cover,
                      alignment: slide.alignment,
                      // Decode near display size: the source photos are about 900px wide.
                      cacheWidth: 400,
                      errorBuilder: (_, __, ___) => const SizedBox.shrink(),
                    ),
                  ),
                ),
              ),
              Positioned(
                left: 18,
                top: 14,
                width: 178,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      slide.title,
                      maxLines: 2,
                      style: const TextStyle(
                        color: Colors.white,
                        fontSize: 15,
                        height: 1.22,
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                    const SizedBox(height: 4),
                    Text(
                      slide.subtitle,
                      maxLines: 2,
                      style: TextStyle(
                        color: Colors.white.withValues(alpha: 0.94),
                        fontSize: 12,
                        height: 1.35,
                      ),
                    ),
                    const SizedBox(height: 9),
                    _PulseButton(label: slide.cta),
                  ],
                ),
              ),
            ],
          ),
        ),
      );
}

/// The hero's call-to-action pill: white with teal text, and a very slow "breathing" scale to draw the eye
/// (a still pill with reduced motion). The whole slide is the tap target; this is the visual affordance.
class _PulseButton extends StatefulWidget {
  const _PulseButton({required this.label});

  final String label;

  @override
  State<_PulseButton> createState() => _PulseButtonState();
}

class _PulseButtonState extends State<_PulseButton>
    with SingleTickerProviderStateMixin {
  late final AnimationController _c = AnimationController(
      vsync: this, duration: const Duration(milliseconds: 1600));

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (reducedMotion(context)) {
      _c.stop();
    } else if (!_c.isAnimating) {
      _c.repeat(reverse: true);
    }
  }

  @override
  void dispose() {
    _c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final pill = Container(
      height: 30,
      padding: const EdgeInsets.symmetric(horizontal: 12),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(15),
        boxShadow: const [
          BoxShadow(
              color: Color(0x2210263F), blurRadius: 8, offset: Offset(0, 3)),
        ],
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Text(
            widget.label,
            style: TextStyle(
              fontSize: 12,
              height: 1.2,
              fontWeight: FontWeight.w600,
              color: context.palette.brandDark,
            ),
          ),
          const SizedBox(width: 4),
          Icon(Icons.arrow_forward_rounded,
              size: 14, color: context.palette.brandDark),
        ],
      ),
    );
    if (reducedMotion(context)) return pill;
    return AnimatedBuilder(
      animation: _c,
      child: pill,
      builder: (_, child) => Transform.scale(
        alignment: Alignment.centerLeft,
        scale: 1 + 0.045 * Curves.easeInOut.transform(_c.value),
        child: child,
      ),
    );
  }
}

/// Splits a speciality name into at most two lines at word boundaries ("Psychiatry &" / "Therapy"), keeping an
/// "&" with the word before it, so a long single word is never broken in the middle ("Dermatolog" / "y").
List<String> specialtyLabelLines(String name) {
  final words = name.trim().split(RegExp(r'\s+')).where((w) => w.isNotEmpty);
  final tokens = <String>[];
  for (final w in words) {
    if ((w == '&' || w == '+') && tokens.isNotEmpty) {
      tokens[tokens.length - 1] = '${tokens.last} $w';
    } else {
      tokens.add(w);
    }
  }
  if (tokens.length <= 1) return tokens.isEmpty ? [name] : tokens;
  var best = 1;
  var bestWidth = 1 << 30;
  for (var i = 1; i < tokens.length; i++) {
    final left = tokens.sublist(0, i).join(' ').length;
    final right = tokens.sublist(i).join(' ').length;
    final w = left > right ? left : right;
    if (w < bestWidth) {
      bestWidth = w;
      best = i;
    }
  }
  return [tokens.sublist(0, best).join(' '), tokens.sublist(best).join(' ')];
}

/// A compact specialty card: a soft coloured icon tile above a centred name. All cards have the same size; the
/// name is at most two lines, split at word boundaries, and each line shrinks a little rather than clip.
class _SpecialtyCard extends StatelessWidget {
  const _SpecialtyCard(
      {super.key,
      required this.specialty,
      required this.tone,
      required this.onTap});

  static const width = 104.0;
  static const height = 92.0;

  final Specialty specialty;
  final ({Color bg, Color fg}) tone;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => Semantics(
        button: true,
        label: specialty.name,
        excludeSemantics: true,
        child: SizedBox(
          width: width,
          height: height,
          child: ClayCard(
            small: true,
            radius: 16,
            pressedScale: 0.95,
            padding: const EdgeInsets.fromLTRB(6, 9, 6, 7),
            onTap: onTap,
            child: Column(
              children: [
                Container(
                  width: 36,
                  height: 36,
                  decoration: BoxDecoration(
                    color: tone.bg,
                    borderRadius: BorderRadius.circular(12),
                  ),
                  child: Icon(specialtyIcon(specialty.icon),
                      color: tone.fg, size: 21),
                ),
                const SizedBox(height: 6),
                Expanded(
                  child: Center(
                    child: Column(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        for (final line in specialtyLabelLines(specialty.name))
                          FittedBox(
                            fit: BoxFit.scaleDown,
                            child: Text(
                              line,
                              maxLines: 1,
                              softWrap: false,
                              style: const TextStyle(
                                fontSize: 11,
                                height: 1.25,
                                fontWeight: FontWeight.w600,
                                color: AppTheme.ink,
                              ),
                            ),
                          ),
                      ],
                    ),
                  ),
                ),
              ],
            ),
          ),
        ),
      );
}

class _NextCard extends StatelessWidget {
  const _NextCard({required this.appointment});

  final Appointment appointment;

  @override
  Widget build(BuildContext context) {
    final start = appointment.startsAt.toIst();
    final canJoin = appointment.join?.canJoin ?? false;
    return SectionCard(
      onTap: () => context.push('/patient/appointment/${appointment.id}'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(
                child: Text(
                  '${Fmt.date(start)}, ${Fmt.time(start)}',
                  style: const TextStyle(
                    fontSize: 14,
                    fontWeight: FontWeight.w600,
                  ),
                ),
              ),
              StatusBadge(
                label: appointment.statusLabel,
                badge: appointment.statusBadge,
              ),
            ],
          ),
          const SizedBox(height: 6),
          Text(
            appointment.doctor?.name ?? 'Your doctor',
            style: const TextStyle(fontSize: 14, fontWeight: FontWeight.w500),
          ),
          if (appointment.doctor?.specialty != null)
            Text(
              appointment.doctor!.specialty!,
              style: const TextStyle(color: AppTheme.inkSoft, fontSize: 12),
            ),
          const SizedBox(height: 12),
          if (canJoin)
            BusyButton(
              label: 'Join video room',
              icon: Icons.videocam_rounded,
              onPressed: () => context.push(
                '/room/${appointment.id}',
                extra: appointment.doctor?.name,
              ),
            )
          else
            Text(
              'Starts in ${Fmt.until(start)}',
              style: const TextStyle(color: AppTheme.inkSoft, fontSize: 12),
            ),
        ],
      ),
    );
  }
}
