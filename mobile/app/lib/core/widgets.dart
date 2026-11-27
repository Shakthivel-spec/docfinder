import 'dart:ui' show ImageFilter;

import 'package:cached_network_image/cached_network_image.dart';
import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import 'providers.dart';
import 'role_backdrop.dart';
import 'role_theme.dart';
import 'theme.dart';

/// A human message for any error. ApiException messages are already user-safe; anything else (a parsing
/// bug, a platform exception) is replaced by a generic line so raw exception text never reaches the user.
String errorMessage(Object error) {
  if (error is ApiException) return error.message;
  return 'Something went wrong. Please try again.';
}

/// Where "back" goes when there is nothing to pop (a screen opened with `context.go`, a notification link, a
/// restored app): [fallback] when given, otherwise the home of whichever role's area the user is in.
String backFallbackFor(BuildContext context, [String? fallback]) {
  if (fallback != null) return fallback;
  final path = GoRouterState.of(context).uri.path;
  if (path.startsWith('/doctor')) return Routes.doctorHome;
  if (path.startsWith('/admin')) return Routes.adminHome;
  return Routes.patientHome;
}

/// The back arrow every screen has. It pops when it can and otherwise goes to [fallback] (default: the role's
/// home), so a screen reached with `context.go` still never leaves the user stuck.
class AppBackButton extends StatelessWidget {
  const AppBackButton({super.key, this.fallback});

  final String? fallback;

  @override
  Widget build(BuildContext context) => BackButton(
        onPressed: () => context.canPop()
            ? context.pop()
            : context.go(backFallbackFor(context, fallback)),
      );
}

/// True when the user (or the test harness) asked the system to reduce motion. Every looping or entrance
/// animation in the app checks this, so nothing keeps moving for people who turned animations off.
bool reducedMotion(BuildContext context) =>
    MediaQuery.maybeDisableAnimationsOf(context) ?? false;

/// The brand mark, used on the splash, login and onboarding so they stay identical: a rounded teal medical cross
/// with a lighter inner cross (the same mark as the website).
class AppLogo extends StatelessWidget {
  const AppLogo({super.key, this.size = 56, this.light = false});

  final double size;
  final bool light;

  @override
  Widget build(BuildContext context) => Semantics(
        label: 'DocFinder logo',
        image: true,
        child: ExcludeSemantics(
          child: SizedBox(
            width: size,
            height: size,
            child: CustomPaint(painter: _LogoPainter(light: light)),
          ),
        ),
      );
}

class _LogoPainter extends CustomPainter {
  const _LogoPainter({required this.light});

  final bool light;

  @override
  void paint(Canvas canvas, Size s) {
    final w = s.width / 40;
    RRect r(double l, double t, double rr, double b, double rad) =>
        RRect.fromLTRBR(l * w, t * w, rr * w, b * w, Radius.circular(rad * w));
    // Two rounded bars joined into a cross, in a 40x40 box as on the website logo.
    final cross = Path.combine(
      PathOperation.union,
      Path()..addRRect(r(2, 12, 38, 28, 3.5)),
      Path()..addRRect(r(12, 2, 28, 38, 3.5)),
    );
    canvas.drawPath(
      cross,
      Paint()
        ..shader = (light
                ? const LinearGradient(colors: [Colors.white, Colors.white])
                : AppTheme.brandGradient)
            .createShader(Offset.zero & s),
    );
    // The lighter inner cross.
    final inner = Path.combine(
      PathOperation.union,
      Path()..addRect(Rect.fromLTRB(18 * w, 12 * w, 22 * w, 28 * w)),
      Path()..addRect(Rect.fromLTRB(12 * w, 18 * w, 28 * w, 22 * w)),
    );
    canvas.drawPath(
      inner,
      Paint()..color = light ? AppTheme.brand : Colors.white.withValues(alpha: 0.92),
    );
  }

  @override
  bool shouldRepaint(_LogoPainter old) => old.light != light;
}

/// A white card surface: a hairline border and a soft
/// cool drop shadow. Presses in slightly when tapped and lifts a touch on hover (not with reduced
/// motion). Use [tint] for a pastel fill; text on it should stay [AppTheme.ink].
class ClayCard extends StatefulWidget {
  const ClayCard({
    super.key,
    required this.child,
    this.padding = const EdgeInsets.all(16),
    this.onTap,
    this.tint,
    this.radius = AppTheme.radiusCard,
    this.width,
    this.small = false,
    this.pressedScale = 0.98,
  });

  final Widget child;
  final EdgeInsetsGeometry padding;
  final VoidCallback? onTap;
  final Color? tint;
  final double radius;
  final double? width;

  /// Scale while the finger is down (1 = no press effect).
  final double pressedScale;

  /// Smaller shadow, for tiles inside another card.
  final bool small;

  @override
  State<ClayCard> createState() => _ClayCardState();
}

class _ClayCardState extends State<ClayCard> {
  bool _pressed = false;
  bool _hover = false;

  @override
  Widget build(BuildContext context) {
    final radius = BorderRadius.circular(widget.radius);
    final reduce = reducedMotion(context);
    final scale = widget.onTap == null || reduce
        ? 1.0
        : (_pressed ? widget.pressedScale : (_hover ? 1.01 : 1.0));
    final surface = DecoratedBox(
      decoration: BoxDecoration(
        color: widget.tint ?? Colors.white,
        borderRadius: radius,
        border: Border.all(color: AppTheme.border),
        boxShadow:
            widget.small ? AppTheme.shadowClaySmall : AppTheme.shadowClay,
      ),
      child: Material(
        color: Colors.transparent,
        borderRadius: radius,
        child: InkWell(
          borderRadius: radius,
          hoverColor: context.palette.brand.withValues(alpha: 0.05),
          highlightColor: context.palette.brand.withValues(alpha: 0.06),
          splashColor: context.palette.brand.withValues(alpha: 0.10),
          onTap: widget.onTap,
          onHighlightChanged: (v) => setState(() => _pressed = v),
          onHover: (v) => setState(() => _hover = v),
          child: Padding(padding: widget.padding, child: widget.child),
        ),
      ),
    );
    final scaled = reduce
        ? surface
        : AnimatedScale(
            scale: scale,
            duration: const Duration(milliseconds: 140),
            curve: Curves.easeOut,
            child: surface);
    return widget.width == null
        ? scaled
        : SizedBox(width: widget.width, child: scaled);
  }
}

/// A square clay icon tile (pastel fill, ink-coloured icon), used for list icons, stats and menus.
class ClayIconTile extends StatelessWidget {
  const ClayIconTile(
      {super.key,
      required this.icon,
      this.tint,
      this.color,
      this.size = 48});

  final IconData icon;

  /// Defaults to the role's soft tint / dark accent.
  final Color? tint;
  final Color? color;
  final double size;

  @override
  Widget build(BuildContext context) => Container(
        width: size,
        height: size,
        decoration: BoxDecoration(
          color: tint ?? context.palette.brandTint,
          borderRadius: BorderRadius.circular(size * 0.32),
          border: Border.all(color: Colors.white, width: 1.5),
          boxShadow: AppTheme.shadowClaySmall,
        ),
        child: Icon(icon, color: color ?? context.palette.brandDark, size: size * 0.5),
      );
}

/// A frosted-glass surface: blurred backdrop, translucent white fill and a white hairline. Used for the bottom
/// bars and floating chips. Keep the content readable on its own (ink on near-white), because what is behind a
/// glass panel changes.
class GlassPanel extends StatelessWidget {
  const GlassPanel({
    super.key,
    required this.child,
    this.padding = EdgeInsets.zero,
    this.borderRadius =
        const BorderRadius.all(Radius.circular(AppTheme.radiusControl)),
    this.blur = 18,
    this.opacity = 0.78,
  });

  final Widget child;
  final EdgeInsetsGeometry padding;
  final BorderRadius borderRadius;
  final double blur;
  final double opacity;

  @override
  Widget build(BuildContext context) => ClipRRect(
        borderRadius: borderRadius,
        child: BackdropFilter(
          filter: ImageFilter.blur(sigmaX: blur, sigmaY: blur),
          child: DecoratedBox(
            decoration: BoxDecoration(
              color: Colors.white.withValues(alpha: opacity),
              borderRadius: borderRadius,
              border: Border.all(color: Colors.white.withValues(alpha: 0.85)),
            ),
            child: Padding(padding: padding, child: child),
          ),
        ),
      );
}

/// Gently floats its child up and down (a looped ease-in-out). With reduced motion the child just sits still
/// and no animation runs at all.
class FloatingBadge extends StatefulWidget {
  const FloatingBadge({
    super.key,
    required this.child,
    this.amplitude = 8,
    this.duration = const Duration(milliseconds: 4000),
    this.phase = 0,
  });

  final Widget child;

  /// How far it travels, in logical pixels (the user's brief: 6-10).
  final double amplitude;
  final Duration duration;

  /// Where in the cycle to start (0..1) so several badges do not move in lockstep.
  final double phase;

  @override
  State<FloatingBadge> createState() => _FloatingBadgeState();
}

class _FloatingBadgeState extends State<FloatingBadge>
    with SingleTickerProviderStateMixin {
  late final AnimationController _c = AnimationController(
      vsync: this, duration: widget.duration, value: widget.phase);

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
    if (reducedMotion(context)) return widget.child;
    return AnimatedBuilder(
      animation: _c,
      child: widget.child,
      builder: (_, child) => Transform.translate(
        offset:
            Offset(0, -widget.amplitude * Curves.easeInOut.transform(_c.value)),
        child: child,
      ),
    );
  }
}

/// Fades and slides its child up once when it first appears. [delay] staggers a list of them. With reduced
/// motion it is simply shown.
class FadeSlideIn extends StatefulWidget {
  const FadeSlideIn(
      {super.key,
      required this.child,
      this.delay = Duration.zero,
      this.offset = 16});

  final Widget child;
  final Duration delay;
  final double offset;

  @override
  State<FadeSlideIn> createState() => _FadeSlideInState();
}

class _FadeSlideInState extends State<FadeSlideIn>
    with SingleTickerProviderStateMixin {
  late final AnimationController _c = AnimationController(
      vsync: this, duration: const Duration(milliseconds: 450));
  bool _started = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) return;
    _started = true;
    if (reducedMotion(context)) {
      _c.value = 1;
    } else if (widget.delay == Duration.zero) {
      _c.forward();
    } else {
      Future<void>.delayed(widget.delay, () {
        if (mounted) _c.forward();
      });
    }
  }

  @override
  void dispose() {
    _c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final curved = CurvedAnimation(parent: _c, curve: Curves.easeOutCubic);
    return FadeTransition(
      opacity: curved,
      child: AnimatedBuilder(
        animation: curved,
        child: widget.child,
        builder: (_, child) => Transform.translate(
            offset: Offset(0, widget.offset * (1 - curved.value)),
            child: child),
      ),
    );
  }
}

/// A soft glow that slowly "breathes" behind [child] (an icon). Purely decorative: it is one small circle on its
/// own repaint layer, so it never affects layout or scrolling, and with reduced motion it stays still.
class PulseGlow extends StatefulWidget {
  const PulseGlow({
    super.key,
    required this.child,
    required this.color,
    this.size = 44,
    this.phase = 0,
  });

  final Widget child;
  final Color color;
  final double size;

  /// Where in the cycle to start (0..1) so neighbours do not pulse in lockstep.
  final double phase;

  @override
  State<PulseGlow> createState() => _PulseGlowState();
}

class _PulseGlowState extends State<PulseGlow>
    with SingleTickerProviderStateMixin {
  late final AnimationController _c = AnimationController(
      vsync: this,
      duration: const Duration(milliseconds: 2600),
      value: widget.phase);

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
  Widget build(BuildContext context) => RepaintBoundary(
        child: SizedBox(
          width: widget.size,
          height: widget.size,
          child: Stack(
            alignment: Alignment.center,
            children: [
              AnimatedBuilder(
                animation: _c,
                builder: (_, __) {
                  final t = Curves.easeInOut.transform(_c.value);
                  return Transform.scale(
                    scale: 0.82 + 0.18 * t,
                    child: Container(
                      width: widget.size,
                      height: widget.size,
                      decoration: BoxDecoration(
                        shape: BoxShape.circle,
                        color: widget.color.withValues(alpha: 0.22 + 0.22 * (1 - t)),
                      ),
                    ),
                  );
                },
              ),
              widget.child,
            ],
          ),
        ),
      );
}

/// Calm healthcare backdrop for a whole screen: a few soft teal / sky circles that drift slowly and faint medical
/// crosses that float. Everything is ignored by touch and semantics, sits on its own repaint layer and stands
/// still with reduced motion.
class HealthBackdrop extends StatelessWidget {
  const HealthBackdrop({super.key, required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) {
    // Doctor and patient screens already have their own animated role background (role_backdrop.dart); these
    // teal blobs belong to the neutral look only, so the two never stack.
    if (!context.palette.isNeutral) return child;
    return Stack(
      children: [
        const Positioned.fill(
          child: IgnorePointer(
            child: ExcludeSemantics(
              child: RepaintBoundary(child: _BackdropArt()),
            ),
          ),
        ),
        Positioned.fill(child: child),
      ],
    );
  }
}

class _BackdropArt extends StatelessWidget {
  const _BackdropArt();

  @override
  Widget build(BuildContext context) => const Stack(
        clipBehavior: Clip.hardEdge,
        children: [
          Positioned(top: -90, right: -70, child: _Blob(AppTheme.brandTint, 240, 0)),
          Positioned(top: 330, left: -110, child: _Blob(AppTheme.claySky, 220, 0.5)),
          Positioned(top: 700, right: -90, child: _Blob(AppTheme.brandMid, 230, 0.25)),
          Positioned(top: 74, right: 70, child: _FloatingCross(size: 16, phase: 0.1)),
          Positioned(top: 250, left: 26, child: _FloatingCross(size: 12, phase: 0.6)),
          Positioned(top: 520, right: 34, child: _FloatingCross(size: 18, phase: 0.35)),
          Positioned(top: 860, left: 40, child: _FloatingCross(size: 14, phase: 0.8)),
        ],
      );
}

class _FloatingCross extends StatelessWidget {
  const _FloatingCross({required this.size, required this.phase});

  final double size;
  final double phase;

  @override
  Widget build(BuildContext context) => FloatingBadge(
        amplitude: 7,
        duration: const Duration(milliseconds: 5200),
        phase: phase,
        child: Icon(Icons.add_rounded,
            size: size * 1.6, color: AppTheme.brand.withValues(alpha: 0.16)),
      );
}

/// Text filled with the brand gradient. For one key word on hero-like screens only (it is decorative contrast,
/// the surrounding headline stays solid ink).
class GradientText extends StatelessWidget {
  const GradientText(this.text, {super.key, this.style});

  final String text;
  final TextStyle? style;

  @override
  Widget build(BuildContext context) => ShaderMask(
        blendMode: BlendMode.srcIn,
        shaderCallback: (rect) => context.palette.gradient.createShader(rect),
        child: Text(text,
            style: style?.copyWith(color: Colors.white) ??
                const TextStyle(color: Colors.white)),
      );
}

/// Page background for hero-like screens (onboarding, "Choose Your Login"): the lavender gradient with a few
/// faint sky / pink / violet blobs that drift slowly (static with reduced motion).
class SoftBackdrop extends StatelessWidget {
  const SoftBackdrop({super.key, required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) => DecoratedBox(
        decoration: const BoxDecoration(gradient: AppTheme.pageGradient),
        child: Stack(
          children: [
            const Positioned(
                top: -70, right: -60, child: _Blob(AppTheme.claySky, 220, 0)),
            const Positioned(
                top: 160, left: -90, child: _Blob(AppTheme.clayPink, 200, 0.4)),
            const Positioned(
                bottom: -80,
                right: -40,
                child: _Blob(AppTheme.brandMid, 240, 0.7)),
            Positioned.fill(child: child),
          ],
        ),
      );
}

class _Blob extends StatelessWidget {
  const _Blob(this.color, this.size, this.phase);

  final Color color;
  final double size;
  final double phase;

  @override
  Widget build(BuildContext context) => IgnorePointer(
        child: ExcludeSemantics(
          child: FloatingBadge(
            amplitude: 14,
            duration: const Duration(milliseconds: 6000),
            phase: phase,
            child: Container(
              width: size,
              height: size,
              decoration: BoxDecoration(
                shape: BoxShape.circle,
                gradient: RadialGradient(colors: [
                  color.withValues(alpha: 0.75),
                  color.withValues(alpha: 0)
                ]),
              ),
            ),
          ),
        ),
      );
}

/// The bottom bar surface: white, rounded top corners, a hairline border and a soft shadow. Wrap a
/// [NavigationBar] (the bar itself is transparent by theme) or a [PillNavBar] in it.
class GlassBottomBar extends StatelessWidget {
  const GlassBottomBar({super.key, required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) => DecoratedBox(
        decoration: BoxDecoration(
          color: Colors.white,
          borderRadius: const BorderRadius.vertical(top: Radius.circular(20)),
          border: Border.all(color: AppTheme.border),
          boxShadow: const [
            BoxShadow(
                color: Color(0x1410263F), blurRadius: 18, offset: Offset(0, -4)),
          ],
        ),
        child: SafeArea(top: false, child: child),
      );
}

/// One destination of a [PillNavBar].
class PillNavItem {
  const PillNavItem({required this.icon, required this.selectedIcon, required this.label});

  final Widget icon;
  final Widget selectedIcon;
  final String label;
}

/// Bottom navigation where the selected destination is a filled teal pill holding its icon and label (white),
/// and the others are a quiet icon over a label.
class PillNavBar extends StatelessWidget {
  const PillNavBar({
    super.key,
    required this.items,
    required this.selectedIndex,
    required this.onSelected,
  });

  final List<PillNavItem> items;
  final int selectedIndex;
  final ValueChanged<int> onSelected;

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.fromLTRB(8, 6, 8, 6),
        child: Row(
          children: [
            for (var i = 0; i < items.length; i++)
              Expanded(
                child: Semantics(
                  button: true,
                  selected: i == selectedIndex,
                  label: items[i].label,
                  excludeSemantics: true,
                  child: InkWell(
                    borderRadius: BorderRadius.circular(AppTheme.radiusControl),
                    onTap: () => onSelected(i),
                    child: AnimatedContainer(
                      duration: reducedMotion(context)
                          ? Duration.zero
                          : const Duration(milliseconds: 180),
                      margin: const EdgeInsets.symmetric(horizontal: 1),
                      padding: const EdgeInsets.symmetric(vertical: 7),
                      decoration: BoxDecoration(
                        color: i == selectedIndex ? context.palette.brand : Colors.transparent,
                        borderRadius: BorderRadius.circular(AppTheme.radiusControl),
                      ),
                      child: IconTheme(
                        data: IconThemeData(
                          size: 25,
                          color: i == selectedIndex ? Colors.white : AppTheme.inkSoft,
                        ),
                        child: Column(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            AnimatedScale(
                              scale: i == selectedIndex ? 1.08 : 1,
                              duration: reducedMotion(context)
                                  ? Duration.zero
                                  : const Duration(milliseconds: 200),
                              curve: Curves.easeOutBack,
                              child: i == selectedIndex
                                  ? items[i].selectedIcon
                                  : items[i].icon,
                            ),
                            const SizedBox(height: 3),
                            // Never truncated: if a label is ever wider than its slot (large system font,
                            // 360dp phone) it shrinks a little instead of showing an ellipsis.
                            FittedBox(
                              fit: BoxFit.scaleDown,
                              child: Text(
                                items[i].label,
                                maxLines: 1,
                                softWrap: false,
                                style: TextStyle(
                                  fontSize: 11.5,
                                  height: 1.2,
                                  fontWeight: i == selectedIndex ? FontWeight.w600 : FontWeight.w500,
                                  color: i == selectedIndex ? Colors.white : AppTheme.inkSoft,
                                ),
                              ),
                            ),
                          ],
                        ),
                      ),
                    ),
                  ),
                ),
              ),
          ],
        ),
      );
}

/// An inline, non-blocking message (info / warning) shown above a form or list.
class NoticeBanner extends StatelessWidget {
  const NoticeBanner({
    super.key,
    required this.message,
    this.icon = Icons.info_outline_rounded,
    this.error = false,
  });

  final String message;
  final IconData icon;
  final bool error;

  @override
  Widget build(BuildContext context) {
    final fg = error ? AppTheme.danger : AppTheme.ink;
    final bg = error ? const Color(0xFFF7E3E0) : Colors.white;
    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: bg,
        borderRadius: BorderRadius.circular(AppTheme.radiusControl),
        border: Border.all(
            color: error ? const Color(0xFFE9BDB7) : AppTheme.border),
        boxShadow: error ? null : AppTheme.shadowClaySmall,
      ),
      child: Row(
        children: [
          Icon(icon, color: fg, size: 20),
          const SizedBox(width: 10),
          Expanded(
            child: Text(message, style: TextStyle(color: fg)),
          ),
        ],
      ),
    );
  }
}

void showSnack(BuildContext context, String message, {bool error = false}) {
  final messenger = ScaffoldMessenger.of(context);
  messenger
    ..hideCurrentSnackBar()
    ..showSnackBar(
      SnackBar(
        content: Text(message),
        behavior: SnackBarBehavior.floating,
        backgroundColor: error ? AppTheme.danger : AppTheme.ink,
      ),
    );
}

/// Confirmation dialog for destructive actions. Returns the optional reason text when confirmed, else null.
Future<({String reason})?> confirmDialog(
  BuildContext context, {
  required String title,
  required String message,
  String confirmLabel = 'Confirm',
  bool destructive = true,
  String? reasonLabel,
  bool reasonRequired = false,
}) {
  final controller = TextEditingController();
  return showDialog<({String reason})>(
    context: context,
    builder: (ctx) {
      String? error;
      return StatefulBuilder(
        builder: (ctx, setState) {
          return AlertDialog(
            title: Text(title),
            content: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(message),
                if (reasonLabel != null) ...[
                  const SizedBox(height: 16),
                  TextField(
                    controller: controller,
                    maxLength: 255,
                    maxLines: 2,
                    decoration: AppTheme.input(
                      reasonLabel + (reasonRequired ? ' *' : ''),
                      error: error,
                    ),
                  ),
                ],
              ],
            ),
            actions: [
              TextButton(
                onPressed: () => Navigator.of(ctx).pop(),
                child: const Text('Go back'),
              ),
              FilledButton(
                style: destructive
                    ? FilledButton.styleFrom(
                        backgroundColor: AppTheme.danger,
                      )
                    : null,
                onPressed: () {
                  if (reasonRequired && controller.text.trim().isEmpty) {
                    setState(() => error = 'A reason is required');
                    return;
                  }
                  Navigator.of(ctx).pop((reason: controller.text.trim()));
                },
                child: Text(confirmLabel),
              ),
            ],
          );
        },
      );
    },
  );
}

/// Filled button with a built-in busy state, so a double tap can never submit twice.
class BusyButton extends StatelessWidget {
  const BusyButton({
    super.key,
    required this.label,
    required this.onPressed,
    this.busy = false,
    this.icon,
    this.secondary = false,
  });

  final String label;
  final VoidCallback? onPressed;
  final bool busy;
  final IconData? icon;
  final bool secondary;

  @override
  Widget build(BuildContext context) {
    final child = busy
        ? const SizedBox(
            height: 20,
            width: 20,
            child: CircularProgressIndicator(strokeWidth: 2.5),
          )
        : Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              if (icon != null) ...[
                Icon(icon, size: 20),
                const SizedBox(width: 8),
              ],
              // Shrinks with an ellipsis instead of overflowing in a narrow slot (two buttons side by side).
              Flexible(
                child: Text(label, maxLines: 1, overflow: TextOverflow.ellipsis),
              ),
            ],
          );
    final handler = busy ? null : onPressed;
    const shape = RoundedRectangleBorder(
      borderRadius: BorderRadius.all(Radius.circular(AppTheme.radiusControl)),
    );
    const size = Size.fromHeight(50);
    return secondary
        ? OutlinedButton(
            style: OutlinedButton.styleFrom(minimumSize: size, shape: shape),
            onPressed: handler,
            child: child,
          )
        : DecoratedBox(
            decoration: BoxDecoration(
              borderRadius: BorderRadius.circular(AppTheme.radiusControl),
              boxShadow: handler == null ? null : context.palette.buttonShadow,
            ),
            child: FilledButton(
              style: FilledButton.styleFrom(minimumSize: size, shape: shape),
              onPressed: handler,
              child: child,
            ),
          );
  }
}

/// The standard card of the app: a [ClayCard] (soft 3D, large radius). Kept under this name so every screen
/// that uses it picks up the clay look from one place.
class SectionCard extends StatelessWidget {
  const SectionCard({
    super.key,
    required this.child,
    this.padding = const EdgeInsets.all(16),
    this.onTap,
    this.tint,
  });

  final Widget child;
  final EdgeInsets padding;
  final VoidCallback? onTap;
  final Color? tint;

  /// Cards rise and fade in once when they first appear (staggered naturally as a list is scrolled into view).
  @override
  Widget build(BuildContext context) => FadeSlideIn(
        offset: 12,
        child: ClayCard(
          width: double.infinity,
          padding: padding,
          onTap: onTap,
          tint: tint,
          child: child,
        ),
      );
}

class StatusBadge extends StatelessWidget {
  const StatusBadge({super.key, required this.label, required this.badge});

  final String label;

  /// Colour family name from the backend (amber, sky, teal, emerald, orange, rose, slate).
  final String badge;

  @override
  Widget build(BuildContext context) {
    final c = AppTheme.badge(badge);
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 3),
      decoration: BoxDecoration(
        color: c.bg,
        borderRadius: BorderRadius.circular(99),
      ),
      child: Text(
        label,
        style:
            TextStyle(color: c.fg, fontSize: 12, fontWeight: FontWeight.w600),
      ),
    );
  }
}

class PersonAvatar extends StatelessWidget {
  const PersonAvatar({
    super.key,
    required this.name,
    this.url,
    this.radius = 24,
  });

  final String name;
  final String? url;
  final double radius;

  @override
  Widget build(BuildContext context) {
    final cleaned = name.replaceFirst(
      RegExp(r'^(dr\.?|prof\.?)\s+', caseSensitive: false),
      '',
    );
    final initials = cleaned
        .trim()
        .split(RegExp(r'\s+'))
        .where((p) => p.isNotEmpty)
        .take(2)
        .map((p) => p[0].toUpperCase())
        .join();
    return CircleAvatar(
      radius: radius,
      backgroundColor: context.palette.brandTint,
      // Disk-cached; the initials underneath double as the placeholder and as the fallback on error.
      foregroundImage: (url != null && url!.isNotEmpty)
          ? CachedNetworkImageProvider(url!)
          : null,
      onForegroundImageError:
          (url != null && url!.isNotEmpty) ? (_, __) {} : null,
      child: Text(
        initials,
        style: TextStyle(
          color: context.palette.brandDark,
          fontWeight: FontWeight.w700,
          fontSize: radius * 0.7,
        ),
      ),
    );
  }
}

class EmptyState extends StatelessWidget {
  const EmptyState({
    super.key,
    required this.icon,
    required this.title,
    this.message,
    this.action,
  });

  final IconData icon;
  final String title;
  final String? message;
  final Widget? action;

  @override
  Widget build(BuildContext context) => Center(
        child: Padding(
          padding: const EdgeInsets.all(32),
          child: FadeSlideIn(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                // A breathing glow and a gentle float: empty and error screens feel alive, not dead.
                FloatingBadge(
                  amplitude: 6,
                  child: PulseGlow(
                    color: context.palette.brandMid,
                    size: 88,
                    child: ClayIconTile(icon: icon, size: 64),
                  ),
                ),
                const SizedBox(height: 16),
                Text(
                  title,
                  textAlign: TextAlign.center,
                  style: Theme.of(context)
                      .textTheme
                      .titleMedium
                      ?.copyWith(fontWeight: FontWeight.w600),
                ),
                if (message != null) ...[
                  const SizedBox(height: 6),
                  Text(
                    message!,
                    textAlign: TextAlign.center,
                    style:
                        const TextStyle(color: AppTheme.inkSoft, fontSize: 13),
                  ),
                ],
                if (action != null) ...[const SizedBox(height: 20), action!],
              ],
            ),
          ),
        ),
      );
}

class ErrorState extends StatelessWidget {
  const ErrorState({super.key, required this.error, required this.onRetry});

  final Object error;
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) {
    final e = error is ApiException ? error as ApiException : null;
    final offline = e != null && e.isNetwork && !e.isTimeout;
    final timeout = e?.isTimeout ?? false;
    final expired = e?.isUnauthorized ?? false;
    final (icon, title) = switch ((offline, timeout, expired)) {
      (true, _, _) => (Icons.wifi_off_rounded, 'You appear to be offline'),
      (_, true, _) => (
          Icons.hourglass_bottom_rounded,
          'This is taking too long'
        ),
      (_, _, true) => (Icons.lock_clock_rounded, 'Your session expired'),
      _ => (Icons.error_outline_rounded, 'We couldn\'t load this'),
    };
    return EmptyState(
      icon: icon,
      title: title,
      message: errorMessage(error),
      // An expired session is handled by the router (it returns to Login), so a retry makes no sense.
      action: expired
          ? null
          : FilledButton.icon(
              onPressed: onRetry,
              icon: const Icon(Icons.refresh_rounded),
              label: const Text('Try again'),
            ),
    );
  }
}

/// Compact error for one section of a dashboard, so a partial failure doesn't blank the whole screen.
class InlineError extends StatelessWidget {
  const InlineError({
    super.key,
    required this.error,
    required this.onRetry,
    this.what = 'this section',
  });

  final Object error;
  final VoidCallback onRetry;
  final String what;

  @override
  Widget build(BuildContext context) {
    final offline = error is ApiException && (error as ApiException).isNetwork;
    return SectionCard(
      child: Row(
        children: [
          Icon(
            offline ? Icons.wifi_off_rounded : Icons.error_outline_rounded,
            color: AppTheme.inkMuted,
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Text(
              offline
                  ? 'You\'re offline, so $what couldn\'t load.'
                  : 'Couldn\'t load $what.',
              style: const TextStyle(color: AppTheme.inkSoft),
            ),
          ),
          TextButton(onPressed: onRetry, child: const Text('Retry')),
        ],
      ),
    );
  }
}

class Skeleton extends StatefulWidget {
  const Skeleton({super.key, this.height = 16, this.width, this.radius = 12});

  final double height;
  final double? width;
  final double radius;

  @override
  State<Skeleton> createState() => _SkeletonState();
}

class _SkeletonState extends State<Skeleton>
    with SingleTickerProviderStateMixin {
  late final AnimationController _c = AnimationController(
    vsync: this,
    duration: const Duration(milliseconds: 1100),
  );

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
  Widget build(BuildContext context) => AnimatedBuilder(
        animation: _c,
        builder: (_, __) => Container(
          height: widget.height,
          width: widget.width,
          decoration: BoxDecoration(
            color: Color.lerp(
              const Color(0xFFDCEBEA),
              const Color(0xFFEEF7F6),
              _c.value,
            ),
            borderRadius: BorderRadius.circular(widget.radius),
          ),
        ),
      );
}

/// Card-shaped skeleton row that mirrors the real tile it stands in for: [leading] circle/box + text lines.
class TileSkeleton extends StatelessWidget {
  const TileSkeleton({
    super.key,
    this.avatarRadius = 28,
    this.square = false,
    this.lines = 3,
  });

  /// A round avatar (doctor rows) or a rounded date block (appointment rows).
  final double avatarRadius;
  final bool square;
  final int lines;

  @override
  Widget build(BuildContext context) => SectionCard(
        child: Row(
          children: [
            square
                ? Skeleton(
                    height: avatarRadius * 2,
                    width: avatarRadius * 2 - 8,
                    radius: 8,
                  )
                : Skeleton(
                    height: avatarRadius * 2,
                    width: avatarRadius * 2,
                    radius: avatarRadius,
                  ),
            const SizedBox(width: 14),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  for (var i = 0; i < lines; i++) ...[
                    // Last line is shorter, like real wrapped text.
                    FractionallySizedBox(
                      widthFactor:
                          i == lines - 1 ? 0.45 : (i == 0 ? 0.75 : 0.6),
                      child: Skeleton(height: i == 0 ? 15 : 12, radius: 6),
                    ),
                    if (i < lines - 1) const SizedBox(height: 8),
                  ],
                ],
              ),
            ),
          ],
        ),
      );
}

/// A skeleton list. Pick the constructor that matches the content so the layout doesn't jump on load.
class ListSkeleton extends StatelessWidget {
  const ListSkeleton({
    super.key,
    this.count = 4,
    this.itemHeight = 92,
    this.itemBuilder,
  });

  /// Matches [DoctorTile].
  const ListSkeleton.doctors({Key? key, int count = 5})
      : this(key: key, count: count, itemBuilder: _doctorRow);

  /// Matches [AppointmentTile].
  const ListSkeleton.appointments({Key? key, int count = 4})
      : this(key: key, count: count, itemBuilder: _appointmentRow);

  /// Matches the notification rows.
  const ListSkeleton.notifications({Key? key, int count = 6})
      : this(key: key, count: count, itemBuilder: _notificationRow);

  final int count;
  final double itemHeight;
  final Widget Function(BuildContext, int)? itemBuilder;

  static Widget _doctorRow(BuildContext _, int __) => const TileSkeleton();
  static Widget _appointmentRow(BuildContext _, int __) =>
      const TileSkeleton(avatarRadius: 32, square: true, lines: 4);
  static Widget _notificationRow(BuildContext _, int __) =>
      const TileSkeleton(avatarRadius: 6, lines: 3);

  @override
  Widget build(BuildContext context) => Semantics(
        label: 'Loading',
        child: ExcludeSemantics(
          child: ListView.separated(
            physics: const NeverScrollableScrollPhysics(),
            padding: const EdgeInsets.all(16),
            itemCount: count,
            separatorBuilder: (_, __) => const SizedBox(height: 12),
            itemBuilder: itemBuilder ??
                (_, __) => Skeleton(height: itemHeight, radius: 10),
          ),
        ),
      );
}

/// Skeleton for a detail page: header block, then a few info cards.
class DetailSkeleton extends StatelessWidget {
  const DetailSkeleton({super.key});

  @override
  Widget build(BuildContext context) => Semantics(
        label: 'Loading',
        child: ExcludeSemantics(
          child: ListView(
            physics: const NeverScrollableScrollPhysics(),
            padding: const EdgeInsets.all(16),
            children: const [
              TileSkeleton(avatarRadius: 36, lines: 3),
              SizedBox(height: 12),
              Skeleton(height: 150, radius: 10),
              SizedBox(height: 12),
              Skeleton(height: 110, radius: 10),
            ],
          ),
        ),
      );
}

/// Skeleton for dashboard-style screens (stat tiles, then a list).
class DashboardSkeleton extends StatelessWidget {
  const DashboardSkeleton({super.key});

  @override
  Widget build(BuildContext context) => Semantics(
        label: 'Loading',
        child: ExcludeSemantics(
          child: ListView(
            physics: const NeverScrollableScrollPhysics(),
            padding: const EdgeInsets.all(16),
            children: const [
              Row(
                children: [
                  Expanded(child: Skeleton(height: 84, radius: 10)),
                  SizedBox(width: 12),
                  Expanded(child: Skeleton(height: 84, radius: 10)),
                ],
              ),
              SizedBox(height: 16),
              Skeleton(height: 18, width: 140),
              SizedBox(height: 12),
              TileSkeleton(avatarRadius: 32, square: true, lines: 4),
              SizedBox(height: 12),
              TileSkeleton(avatarRadius: 32, square: true, lines: 4),
            ],
          ),
        ),
      );
}

/// Loading / error-with-retry / data states for any Riverpod [AsyncValue].
///
/// * first load → [loading] skeleton (shaped like the content),
/// * refresh with data on screen → the old data stays and a thin bar shows the background refresh,
/// * failure → [ErrorState] with retry (or the old data if we have some and the refresh failed).
class AsyncView<T> extends StatelessWidget {
  const AsyncView({
    super.key,
    required this.value,
    required this.builder,
    required this.onRetry,
    this.loading,
  });

  final AsyncValue<T> value;
  final Widget Function(T data) builder;
  final VoidCallback onRetry;
  final Widget? loading;

  @override
  Widget build(BuildContext context) {
    final refreshing = value.isRefreshing && value.hasValue;
    final view = value.when(
      skipLoadingOnRefresh: true,
      data: builder,
      loading: () => loading ?? const ListSkeleton(),
      error: (e, _) => ErrorState(error: e, onRetry: onRetry),
    );
    if (!refreshing) return view;
    return Stack(
      children: [
        view,
        const Positioned(
          top: 0,
          left: 0,
          right: 0,
          child: LinearProgressIndicator(minHeight: 2),
        ),
      ],
    );
  }
}

/// Section heading used on dashboard-style screens.
class SectionTitle extends StatelessWidget {
  const SectionTitle(this.text, {super.key, this.trailing});

  final String text;
  final Widget? trailing;

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.fromLTRB(4, 8, 4, 10),
        child: Row(
          children: [
            Expanded(
              child: Text(
                text,
                style: Theme.of(context)
                    .textTheme
                    .titleMedium
                    ?.copyWith(fontWeight: FontWeight.w600, fontSize: 15),
              ),
            ),
            if (trailing != null) trailing!,
          ],
        ),
      );
}

/// The Alerts tab icon with an unread badge. The count is also spoken ("3 unread notifications"):
/// the badge alone would be colour and shape only.
class AlertsIcon extends StatelessWidget {
  const AlertsIcon({super.key, required this.unread, required this.selected});

  final int unread;
  final bool selected;

  @override
  Widget build(BuildContext context) => Semantics(
        label: unread > 0
            ? '$unread unread ${unread == 1 ? 'notification' : 'notifications'}'
            : null,
        child: Badge(
          isLabelVisible: unread > 0,
          label: Text(unread > 9 ? '9+' : '$unread'),
          backgroundColor: AppTheme.danger,
          child: Icon(selected
              ? Icons.notifications_rounded
              : Icons.notifications_none_rounded),
        ),
      );
}

/// Name and subtitle at the top of a menu; opens the profile.
class MenuHeader extends StatelessWidget {
  const MenuHeader({
    super.key,
    required this.name,
    required this.email,
    this.photoUrl,
    this.onTap,
  });

  final String name;
  final String email;
  final String? photoUrl;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) => SectionCard(
        onTap: onTap,
        child: Row(
          children: [
            PersonAvatar(name: name, url: photoUrl, radius: 24),
            const SizedBox(width: 14),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    name,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: const TextStyle(
                        fontSize: 14, fontWeight: FontWeight.w600),
                  ),
                  if (email.isNotEmpty)
                    Text(
                      email,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(
                          fontSize: 12, color: AppTheme.inkSoft),
                    ),
                ],
              ),
            ),
            const Icon(Icons.chevron_right_rounded, color: AppTheme.inkMuted),
          ],
        ),
      );
}

/// A one-line "label: value" row for detail screens.
class InfoRow extends StatelessWidget {
  const InfoRow(this.label, this.value, {super.key});

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.symmetric(vertical: 8),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            SizedBox(
              width: 110,
              child:
                  Text(label, style: const TextStyle(color: AppTheme.inkSoft)),
            ),
            Expanded(
              child: Text(
                value,
                style: const TextStyle(fontWeight: FontWeight.w600),
              ),
            ),
          ],
        ),
      );
}

/// Maps an icon key chosen by an admin to a Material icon, with a safe fallback.
IconData specialtyIcon(String? key) => switch (key) {
      'brain' => Icons.psychology_rounded,
      'sparkles' => Icons.auto_awesome_rounded,
      'baby' => Icons.child_care_rounded,
      'activity' => Icons.directions_run_rounded,
      'heart' => Icons.favorite_rounded,
      _ => Icons.medical_services_rounded,
    };

/// Appointment row used by patient and doctor lists.
class AppointmentTile extends StatelessWidget {
  const AppointmentTile({
    super.key,
    required this.appointment,
    required this.onTap,
    this.showPatient = false,
    this.subtitle,
  });

  final Appointment appointment;
  final VoidCallback onTap;
  final bool showPatient;

  /// Replaces the default second line (e.g. admins see "Dr X · Cardiology" under the patient's name).
  final String? subtitle;

  @override
  Widget build(BuildContext context) {
    final start = appointment.startsAt.toIst();
    final end = appointment.endsAt.toIst();
    final who = showPatient
        ? (appointment.patient?.name ?? 'Patient')
        : (appointment.doctor?.name ?? 'Doctor');
    final sub = subtitle ??
        (showPatient
            ? appointment.mode.label
            : (appointment.doctor?.specialty ?? appointment.mode.label));

    return SectionCard(
      onTap: onTap,
      child: Row(
        children: [
          Container(
            width: 54,
            padding: const EdgeInsets.symmetric(vertical: 8),
            decoration: BoxDecoration(
              color: context.palette.brandSoft,
              borderRadius: BorderRadius.circular(AppTheme.radiusControl),
              border: Border.all(color: context.palette.brandTint),
            ),
            child: Column(
              children: [
                Text(
                  Fmt.monthShort(start),
                  style: const TextStyle(
                      fontSize: 12,
                      fontWeight: FontWeight.w500,
                      color: AppTheme.inkSoft),
                ),
                Text(
                  '${start.day}',
                  style: const TextStyle(
                      fontSize: 17,
                      fontWeight: FontWeight.w600,
                      color: AppTheme.ink,
                      height: 1.1),
                ),
                Text(
                  Fmt.weekdayShort(start),
                  style:
                      const TextStyle(fontSize: 11, color: AppTheme.inkMuted),
                ),
              ],
            ),
          ),
          const SizedBox(width: 14),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  who,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(
                    fontWeight: FontWeight.w600,
                    fontSize: 14,
                  ),
                ),
                Text(
                  sub,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(color: AppTheme.inkSoft, fontSize: 13),
                ),
                const SizedBox(height: 4),
                Text(
                  Fmt.timeRange(start, end),
                  style: const TextStyle(fontSize: 13),
                ),
                const SizedBox(height: 6),
                StatusBadge(
                  label: appointment.statusLabel,
                  badge: appointment.statusBadge,
                ),
              ],
            ),
          ),
          const Icon(Icons.chevron_right_rounded, color: AppTheme.inkMuted),
        ],
      ),
    );
  }
}

/// Doctor row used in search results and on the home screen.
class DoctorTile extends StatelessWidget {
  const DoctorTile({super.key, required this.doctor, required this.onTap});

  final Doctor doctor;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => SectionCard(
        onTap: onTap,
        child: Row(
          children: [
            PersonAvatar(
              name: doctor.displayName,
              url: doctor.photoUrl,
              radius: 26,
            ),
            const SizedBox(width: 12),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    children: [
                      Flexible(
                        child: Text(
                          doctor.displayName,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(
                            fontWeight: FontWeight.w600,
                            fontSize: 14.5,
                          ),
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 2),
                  Text(
                    doctor.specialtyName ?? '',
                    style: TextStyle(
                      color: context.palette.brand,
                      fontSize: 12.5,
                      fontWeight: FontWeight.w600,
                    ),
                  ),
                  Text(
                    doctor.qualifications,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style:
                        const TextStyle(color: AppTheme.inkMuted, fontSize: 11.5),
                  ),
                  const SizedBox(height: 6),
                  Text(
                    '${doctor.experienceYears} yrs  ·  ${doctor.durationMinutes} min  ·  ${Fmt.money(doctor.consultationFee, doctor.currency)}',
                    style: const TextStyle(
                      fontSize: 11.5,
                      fontWeight: FontWeight.w600,
                    ),
                  ),
                ],
              ),
            ),
          ],
        ),
      );
}

/// Bell for the app bar of the home screens, with the unread count (also spoken).
class BellAction extends ConsumerWidget {
  const BellAction({super.key, required this.onPressed});

  final VoidCallback onPressed;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final unread = ref.watch(unreadNotificationsProvider).valueOrNull ?? 0;
    return IconButton(
      tooltip: 'Notifications',
      icon: AlertsIcon(unread: unread, selected: false),
      onPressed: onPressed,
    );
  }
}

/// One row of a menu: icon, label, optional count / detail, chevron.
class MenuItem {
  const MenuItem({
    required this.icon,
    required this.label,
    this.onTap,
    this.badge = 0,
    this.detail,
    this.destructive = false,
  });

  final IconData icon;
  final String label;
  final VoidCallback? onTap;

  /// Unread-style count shown at the end of the row; 0 hides it.
  final int badge;
  final String? detail;
  final bool destructive;
}

/// A titled group of [MenuItem]s in one bordered block with hairline separators (the CMS-style menu).
class MenuGroup extends StatelessWidget {
  const MenuGroup({super.key, this.title, required this.items});

  final String? title;
  final List<MenuItem> items;

  @override
  Widget build(BuildContext context) => FadeSlideIn(
        offset: 12,
        child: _group(context),
      );

  Widget _group(BuildContext context) => Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          if (title != null)
            Padding(
              padding: const EdgeInsets.fromLTRB(4, 18, 4, 8),
              child: Text(
                title!,
                style: const TextStyle(
                    fontSize: 13,
                    fontWeight: FontWeight.w600,
                    color: AppTheme.inkSoft),
              ),
            ),
          Container(
            decoration: BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.circular(AppTheme.radiusCard),
              border: Border.all(color: AppTheme.border),
              boxShadow: AppTheme.shadowClay,
            ),
            clipBehavior: Clip.antiAlias,
            child: Column(
              children: [
                for (var i = 0; i < items.length; i++) ...[
                  if (i > 0) const Divider(height: 1, indent: 52),
                  _MenuRow(item: items[i]),
                ],
              ],
            ),
          ),
        ],
      );
}

class _MenuRow extends StatelessWidget {
  const _MenuRow({required this.item});

  final MenuItem item;

  @override
  Widget build(BuildContext context) {
    final color = item.destructive ? AppTheme.danger : AppTheme.ink;
    return InkWell(
      onTap: item.onTap,
      child: ConstrainedBox(
        constraints: const BoxConstraints(minHeight: 52),
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
          child: Row(
            children: [
              Icon(item.icon,
                  size: 22,
                  color: item.destructive ? AppTheme.danger : AppTheme.inkSoft),
              const SizedBox(width: 14),
              Expanded(
                child: Text(
                  item.label,
                  style: TextStyle(
                      fontSize: 14, fontWeight: FontWeight.w500, color: color),
                ),
              ),
              if (item.detail != null)
                Padding(
                  padding: const EdgeInsets.only(left: 8),
                  child: Text(item.detail!,
                      style: const TextStyle(
                          fontSize: 13, color: AppTheme.inkMuted)),
                ),
              if (item.badge > 0)
                Semantics(
                  label: '${item.badge} unread',
                  child: Container(
                    margin: const EdgeInsets.only(left: 8),
                    padding:
                        const EdgeInsets.symmetric(horizontal: 7, vertical: 2),
                    decoration: BoxDecoration(
                        color: AppTheme.danger,
                        borderRadius: BorderRadius.circular(10)),
                    child: Text(
                      item.badge > 99 ? '99+' : '${item.badge}',
                      style: const TextStyle(
                          color: Colors.white,
                          fontSize: 12,
                          fontWeight: FontWeight.w600),
                    ),
                  ),
                ),
              if (!item.destructive)
                const Padding(
                  padding: EdgeInsets.only(left: 4),
                  child: Icon(Icons.chevron_right_rounded,
                      color: AppTheme.inkMuted),
                ),
            ],
          ),
        ),
      ),
    );
  }
}

/// The role's welcome banner for dashboards: the signature gradient (blue -> teal for doctors, purple -> pink for
/// patients), a headline, a short line, optional chips and the animated role badge. Purely presentational.
class RoleWelcomeCard extends StatelessWidget {
  const RoleWelcomeCard({
    super.key,
    required this.kind,
    required this.title,
    required this.subtitle,
    this.chips = const [],
    this.action,
  });

  final RoleKind kind;
  final String title;
  final String subtitle;
  final List<({IconData icon, String label})> chips;

  /// An optional call-to-action under the text (a white pill button).
  final Widget? action;

  @override
  Widget build(BuildContext context) {
    final p = RolePalette.of(kind);
    return FadeSlideIn(
      child: Container(
        padding: const EdgeInsets.fromLTRB(18, 16, 12, 16),
        decoration: BoxDecoration(
          gradient: p.signature,
          borderRadius: BorderRadius.circular(AppTheme.radiusCard + 6),
          boxShadow: p.buttonShadow,
        ),
        child: Row(
          children: [
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    title,
                    style: const TextStyle(
                      color: Colors.white,
                      fontSize: 16,
                      height: 1.25,
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                  const SizedBox(height: 4),
                  Text(
                    subtitle,
                    style: const TextStyle(
                        color: Colors.white, fontSize: 12.5, height: 1.35),
                  ),
                  if (chips.isNotEmpty) ...[
                    const SizedBox(height: 10),
                    Wrap(
                      spacing: 8,
                      runSpacing: 6,
                      children: [
                        for (final c in chips)
                          Container(
                            padding: const EdgeInsets.symmetric(
                                horizontal: 10, vertical: 4),
                            decoration: BoxDecoration(
                              color: Colors.white.withValues(alpha: 0.2),
                              borderRadius: BorderRadius.circular(99),
                              border: Border.all(
                                  color: Colors.white.withValues(alpha: 0.35)),
                            ),
                            child: Row(
                              mainAxisSize: MainAxisSize.min,
                              children: [
                                Icon(c.icon, size: 14, color: Colors.white),
                                const SizedBox(width: 5),
                                Text(c.label,
                                    style: const TextStyle(
                                        color: Colors.white,
                                        fontSize: 12,
                                        fontWeight: FontWeight.w600)),
                              ],
                            ),
                          ),
                      ],
                    ),
                  ],
                  if (action != null) ...[const SizedBox(height: 12), action!],
                ],
              ),
            ),
            const SizedBox(width: 8),
            RoleIllustration(kind: kind, size: 92),
          ],
        ),
      ),
    );
  }
}
