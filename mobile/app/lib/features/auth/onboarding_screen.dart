import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../core/providers.dart';
import '../../core/theme.dart';
import '../../core/widgets.dart';

class _Slide {
  const _Slide({
    required this.audience,
    required this.image,
    required this.alt,
    required this.title,
    required this.body,
    required this.chips,
  });

  /// Who the slide speaks to: Patient, Doctor or Healthcare services.
  final String audience;

  /// A licensed Pexels photograph (credits: web/public/images/hero/CREDITS.md), not AI-generated art.
  final String image;
  final String alt;
  final String title;
  final String body;

  /// Small floating labels around the photo that hint at what the slide is about.
  final List<({IconData icon, String label})> chips;
}

const _slides = [
  _Slide(
    audience: 'For patients',
    image: 'assets/images/hero_consultation.webp',
    alt: 'A doctor and a patient talking during a consultation',
    title: 'Care that comes to you',
    body: 'Find verified doctors, pick a free slot and pay securely, all in the app.',
    chips: [
      (icon: Icons.verified_rounded, label: 'Verified doctors'),
      (icon: Icons.lock_rounded, label: 'Secure payment'),
    ],
  ),
  _Slide(
    audience: 'For doctors',
    image: 'assets/images/hero_doctor_male.webp',
    alt: 'A doctor in a white coat',
    title: 'Run your day with ease',
    body: 'See your schedule at a glance, consult by video and keep your notes in one place.',
    chips: [
      (icon: Icons.videocam_rounded, label: 'Video consults'),
      (icon: Icons.edit_note_rounded, label: 'Notes & reports'),
    ],
  ),
  _Slide(
    audience: 'Healthcare services',
    image: 'assets/images/hero_doctor_female.webp',
    alt: 'A woman doctor in a white coat',
    title: 'Everything for your health',
    body: 'Appointments, messages with your doctor, reminders and reports in one trusted app.',
    chips: [
      (icon: Icons.chat_bubble_rounded, label: 'Chat with your doctor'),
      (icon: Icons.notifications_active_rounded, label: 'Reminders'),
    ],
  ),
];

/// First-run intro. Finishing or skipping it is remembered on the device (not per account), so signing out
/// later goes to Login and never back here. [replay] is the Settings entry: same slides, but it just closes.
class OnboardingScreen extends ConsumerStatefulWidget {
  const OnboardingScreen({super.key, this.replay = false});

  final bool replay;

  @override
  ConsumerState<OnboardingScreen> createState() => _OnboardingScreenState();
}

class _OnboardingScreenState extends ConsumerState<OnboardingScreen> {
  final _controller = PageController();
  int _page = 0;
  bool _finishing = false;

  bool get _last => _page == _slides.length - 1;

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  Future<void> _finish() async {
    if (_finishing) return; // double taps must not run this twice
    setState(() => _finishing = true);
    if (widget.replay) {
      if (mounted) context.pop();
      return;
    }
    // Persisting notifies the router, which then redirects a signed-out user to Login.
    await ref.read(appFlagsProvider).completeOnboarding();
  }

  void _next() {
    if (_last) {
      unawaited(_finish());
    } else {
      unawaited(
        _controller.nextPage(
          duration: const Duration(milliseconds: 280),
          curve: Curves.easeOutCubic,
        ),
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: SoftBackdrop(
        child: SafeArea(
          child: Column(
            children: [
              SizedBox(
                height: 52,
                child: Align(
                  alignment: Alignment.centerRight,
                  child: Padding(
                    padding: const EdgeInsets.only(right: 8),
                    child: AnimatedOpacity(
                      duration: const Duration(milliseconds: 150),
                      opacity: _last ? 0 : 1,
                      child: TextButton(
                        onPressed: _last || _finishing ? null : _finish,
                        child: const Text('Skip'),
                      ),
                    ),
                  ),
                ),
              ),
              Expanded(
                child: PageView.builder(
                  controller: _controller,
                  itemCount: _slides.length,
                  onPageChanged: (i) => setState(() => _page = i),
                  itemBuilder: (_, i) => _SlideView(slide: _slides[i], controller: _controller, index: i),
                ),
              ),
              _Dots(count: _slides.length, index: _page),
              Padding(
                padding: const EdgeInsets.fromLTRB(24, 24, 24, 24),
                child: BusyButton(
                  label:
                      _last ? (widget.replay ? 'Done' : 'Get started') : 'Next',
                  busy: _finishing && !widget.replay,
                  onPressed: _next,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _SlideView extends StatelessWidget {
  const _SlideView({required this.slide, required this.controller, required this.index});

  final _Slide slide;
  final PageController controller;
  final int index;

  @override
  Widget build(BuildContext context) {
    // LayoutBuilder keeps the artwork proportional on small phones and tablets, and the scroll view
    // protects against overflow with large accessibility font sizes. On a wide screen the content sits on the
    // left and the visual on the right; on a phone the visual is on top and the text is left-aligned below it.
    return LayoutBuilder(
      builder: (context, box) {
        final wide = box.maxWidth >= 720;
        final art = wide
            ? (box.maxHeight * 0.7).clamp(240.0, 420.0)
            : (box.maxHeight * 0.46).clamp(180.0, 320.0);
        final content = _SlideText(slide: slide);
        return SingleChildScrollView(
          padding: const EdgeInsets.symmetric(horizontal: 28),
          child: ConstrainedBox(
            constraints: BoxConstraints(minHeight: box.maxHeight),
            child: wide
                ? Row(
                    children: [
                      Expanded(child: content),
                      const SizedBox(width: 32),
                      _Artwork(slide: slide, size: art, controller: controller, index: index),
                    ],
                  )
                : Column(
                    mainAxisAlignment: MainAxisAlignment.center,
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Center(child: _Artwork(slide: slide, size: art, controller: controller, index: index)),
                      const SizedBox(height: 28),
                      content,
                    ],
                  ),
          ),
        );
      },
    );
  }
}

class _SlideText extends StatelessWidget {
  const _SlideText({required this.slide});

  final _Slide slide;

  @override
  Widget build(BuildContext context) => FadeSlideIn(
        key: ValueKey(slide.title),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              slide.audience.toUpperCase(),
              style: const TextStyle(color: AppTheme.brand, fontSize: 11, fontWeight: FontWeight.w700, letterSpacing: 1.2),
            ),
            const SizedBox(height: 6),
            Semantics(
              header: true,
              child: Text(
                slide.title,
                style: Theme.of(context)
                    .textTheme
                    .headlineMedium
                    ?.copyWith(height: 1.2),
              ),
            ),
            const SizedBox(height: 10),
            Text(
              slide.body,
              style: const TextStyle(
                  color: AppTheme.inkSoft, fontSize: 13.5, height: 1.5),
            ),
          ],
        ),
      );
}

/// A real photograph in an arch-shaped frame over a soft tinted backdrop, with glass chips floating around it. As the
/// page swipes, the photo drifts and scales slightly (parallax) so the transition feels continuous.
class _Artwork extends StatelessWidget {
  const _Artwork({required this.slide, required this.size, required this.controller, required this.index});

  final _Slide slide;
  final double size;
  final PageController controller;
  final int index;

  @override
  Widget build(BuildContext context) {
    final frameW = size * 0.74;
    final frameH = size * 0.92;
    final archRadius = BorderRadius.vertical(top: Radius.circular(frameW / 2), bottom: Radius.circular(size * 0.12));
    return SizedBox(
      width: size,
      height: size,
      child: Stack(
        alignment: Alignment.center,
        children: [
          ExcludeSemantics(
            child: Container(
              width: size * 0.9,
              height: size * 0.9,
              decoration: BoxDecoration(
                gradient: const LinearGradient(
                  begin: Alignment.topLeft,
                  end: Alignment.bottomRight,
                  colors: [AppTheme.brandTint, AppTheme.claySky],
                ),
                borderRadius: BorderRadius.circular(size * 0.18),
                border: Border.all(color: Colors.white, width: 2),
                boxShadow: AppTheme.shadowClay,
              ),
            ),
          ),
          AnimatedBuilder(
            animation: controller,
            builder: (context, child) {
              final page = controller.hasClients && controller.position.haveDimensions
                  ? (controller.page ?? index.toDouble())
                  : index.toDouble();
              final delta = (page - index).clamp(-1.0, 1.0);
              return Transform.translate(
                offset: Offset(-delta * size * 0.12, 0),
                child: Transform.scale(scale: 1 - delta.abs() * 0.06, child: child),
              );
            },
            child: Semantics(
              image: true,
              label: slide.alt,
              child: Container(
                width: frameW,
                height: frameH,
                decoration: BoxDecoration(borderRadius: archRadius, boxShadow: AppTheme.shadowButton),
                child: ClipRRect(
                  borderRadius: archRadius,
                  child: Image.asset(
                    slide.image,
                    fit: BoxFit.cover,
                    alignment: Alignment.topCenter,
                    // A broken or missing image must never break the slide.
                    errorBuilder: (_, __, ___) => const ColoredBox(color: AppTheme.brandTint),
                  ),
                ),
              ),
            ),
          ),
          Positioned(
            top: size * 0.08,
            right: 0,
            child: ExcludeSemantics(child: FloatingBadge(phase: 0.3, child: _Chip(slide.chips[0]))),
          ),
          Positioned(
            bottom: size * 0.1,
            left: 0,
            child: ExcludeSemantics(
              child: FloatingBadge(
                phase: 0.7,
                duration: const Duration(milliseconds: 4800),
                child: _Chip(slide.chips[1]),
              ),
            ),
          ),
        ],
      ),
    );
  }
}
class _Chip extends StatelessWidget {
  const _Chip(this.data);

  final ({IconData icon, String label}) data;

  @override
  Widget build(BuildContext context) => GlassPanel(
        borderRadius: BorderRadius.circular(AppTheme.radiusSmall),
        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(data.icon, size: 16, color: AppTheme.brand),
            const SizedBox(width: 6),
            Text(
              data.label,
              style: const TextStyle(
                  fontSize: 12,
                  fontWeight: FontWeight.w600,
                  color: AppTheme.ink),
            ),
          ],
        ),
      );
}

class _Dots extends StatelessWidget {
  const _Dots({required this.count, required this.index});

  final int count;
  final int index;

  @override
  Widget build(BuildContext context) => Semantics(
        label: 'Page ${index + 1} of $count',
        child: Row(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            for (var i = 0; i < count; i++)
              AnimatedContainer(
                duration: const Duration(milliseconds: 200),
                margin: const EdgeInsets.symmetric(horizontal: 4),
                height: 6,
                width: i == index ? 22 : 6,
                decoration: BoxDecoration(
                  color: i == index ? AppTheme.brand : AppTheme.border,
                  borderRadius: BorderRadius.circular(3),
                ),
              ),
          ],
        ),
      );
}
