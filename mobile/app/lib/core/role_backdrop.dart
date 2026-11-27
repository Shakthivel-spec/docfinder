import 'dart:math' as math;
import 'dart:ui' show PathMetric;

import 'package:flutter/material.dart';
import 'package:flutter/scheduler.dart';

import 'role_theme.dart';

bool _reduceMotion(BuildContext context) =>
    MediaQuery.maybeDisableAnimationsOf(context) ?? false;

/// Marks that a backdrop is already painted above this point, so nested pages (the tabs inside a shell route)
/// do not paint a second one.
class _BackdropMarker extends InheritedWidget {
  const _BackdropMarker({required super.child});

  @override
  bool updateShouldNotify(_BackdropMarker old) => false;
}

/// Live, role-specific background for a whole screen.
///
///  * doctor: blue -> teal gradient, drifting glow, floating stethoscope / medical cross / pill / vitals icons,
///    rising particles and a faint ECG trace with a pulse that sweeps along it;
///  * patient: lavender -> pink gradient that slowly shifts, floating heart / leaf / drop / shield icons,
///    a softly beating heart, bokeh particles and a gentle heartbeat line;
///  * neutral: the plain page gradient, no motion.
///
/// Cost control: everything is ONE custom painter on its own repaint layer, repainted at ~30 fps from a single
/// ticker. The ticker belongs to the route, so a covered route or an inactive tab stops animating on its own
/// (TickerMode), and with "reduce motion" nothing moves at all: one still frame is painted. Touch and
/// accessibility pass straight through it.
class RoleBackdrop extends StatefulWidget {
  const RoleBackdrop({super.key, required this.kind, required this.child});

  final RoleKind kind;
  final Widget child;

  @override
  State<RoleBackdrop> createState() => _RoleBackdropState();
}

class _RoleBackdropState extends State<RoleBackdrop>
    with SingleTickerProviderStateMixin {
  /// ~30 fps is plenty for slow ambient motion and halves the paint work of a 60 Hz display.
  static const _frame = Duration(milliseconds: 33);

  late final Ticker _ticker = createTicker(_onTick);
  final _time = ValueNotifier<double>(_stillFrame);
  Duration _last = Duration.zero;

  /// The frame painted when motion is reduced: icons spread out, ECG pulse mid-way.
  static const _stillFrame = 4.2;

  void _onTick(Duration elapsed) {
    if (elapsed - _last < _frame) return;
    _last = elapsed;
    _time.value = _stillFrame + elapsed.inMilliseconds / 1000.0;
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final animate = widget.kind != RoleKind.neutral && !_reduceMotion(context);
    if (animate && !_ticker.isActive) {
      _ticker.start();
    } else if (!animate && _ticker.isActive) {
      _ticker.stop();
      _time.value = _stillFrame;
    }
  }

  @override
  void dispose() {
    _ticker.dispose();
    _time.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    if (context.getInheritedWidgetOfExactType<_BackdropMarker>() != null) {
      return widget.child;
    }
    final palette = RolePalette.of(widget.kind);
    return _BackdropMarker(
      child: Stack(
        fit: StackFit.expand,
        children: [
          Positioned.fill(
            child: IgnorePointer(
              child: ExcludeSemantics(
                child: RepaintBoundary(
                  child: widget.kind == RoleKind.neutral
                      ? DecoratedBox(
                          decoration:
                              BoxDecoration(gradient: palette.pageGradient))
                      : CustomPaint(
                          painter: _ArtPainter(widget.kind, palette, _time),
                          isComplex: true,
                          willChange: true,
                        ),
                ),
              ),
            ),
          ),
          widget.child,
        ],
      ),
    );
  }
}

/// Page transition for role themes: the incoming page fades in while rising a few pixels, on top of its own
/// opaque role background (so the page underneath never shows through a transparent Scaffold).
class RolePageTransitions extends PageTransitionsBuilder {
  const RolePageTransitions(this.kind);

  final RoleKind kind;

  @override
  Widget buildTransitions<T>(
    PageRoute<T> route,
    BuildContext context,
    Animation<double> animation,
    Animation<double> secondaryAnimation,
    Widget child,
  ) {
    final page = RoleBackdrop(kind: kind, child: child);
    if (_reduceMotion(context)) return page;
    final curved = CurvedAnimation(parent: animation, curve: Curves.easeOutCubic);
    return FadeTransition(
      opacity: curved,
      child: SlideTransition(
        position: Tween<Offset>(begin: const Offset(0, 0.035), end: Offset.zero)
            .animate(curved),
        child: page,
      ),
    );
  }
}

// ---------------------------------------------------------------------------------------------------------
// painting
// ---------------------------------------------------------------------------------------------------------

enum _Glyph { cross, stethoscope, icon }

class _Item {
  const _Item(this.glyph, this.fx, this.fy, this.size, this.speed, this.phase,
      {this.icon, this.useAccent = false, this.alpha = 0.14, this.beats = false});

  final _Glyph glyph;
  final double fx; // 0..1 of width
  final double fy; // 0..1 of height
  final double size;
  final double speed; // rad / s
  final double phase;
  final IconData? icon;
  final bool useAccent;
  final double alpha;
  final bool beats; // pulses like a heartbeat instead of just drifting
}

const _doctorItems = <_Item>[
  _Item(_Glyph.stethoscope, 0.84, 0.17, 54, 0.42, 0.0, alpha: 0.16),
  _Item(_Glyph.cross, 0.12, 0.13, 30, 0.50, 1.1, useAccent: true, alpha: 0.17),
  _Item(_Glyph.icon, 0.09, 0.44, 36, 0.38, 2.0, icon: Icons.monitor_heart_rounded),
  _Item(_Glyph.icon, 0.90, 0.50, 32, 0.46, 3.1, icon: Icons.medication_rounded, useAccent: true),
  _Item(_Glyph.cross, 0.74, 0.80, 24, 0.55, 0.6, alpha: 0.15),
  _Item(_Glyph.icon, 0.17, 0.74, 34, 0.40, 4.0, icon: Icons.vaccines_rounded, useAccent: true),
  _Item(_Glyph.icon, 0.52, 0.09, 28, 0.44, 5.2, icon: Icons.health_and_safety_rounded),
  _Item(_Glyph.cross, 0.38, 0.36, 17, 0.62, 2.6, useAccent: true, alpha: 0.13),
  _Item(_Glyph.icon, 0.62, 0.60, 30, 0.36, 1.7, icon: Icons.medical_services_rounded, alpha: 0.11),
  _Item(_Glyph.icon, 0.30, 0.92, 26, 0.48, 3.8, icon: Icons.biotech_rounded, useAccent: true, alpha: 0.12),
];

const _patientItems = <_Item>[
  _Item(_Glyph.icon, 0.84, 0.15, 60, 0.0, 0.0, icon: Icons.favorite_rounded, useAccent: true, alpha: 0.17, beats: true),
  _Item(_Glyph.icon, 0.11, 0.17, 34, 0.42, 1.3, icon: Icons.spa_rounded),
  _Item(_Glyph.icon, 0.08, 0.47, 30, 0.50, 2.4, icon: Icons.water_drop_rounded, useAccent: true),
  _Item(_Glyph.icon, 0.90, 0.46, 34, 0.38, 3.3, icon: Icons.health_and_safety_rounded),
  _Item(_Glyph.icon, 0.72, 0.78, 32, 0.46, 0.8, icon: Icons.volunteer_activism_rounded, useAccent: true),
  _Item(_Glyph.icon, 0.18, 0.76, 30, 0.44, 4.4, icon: Icons.local_florist_rounded, useAccent: true, alpha: 0.13),
  _Item(_Glyph.icon, 0.50, 0.08, 24, 0.52, 5.0, icon: Icons.auto_awesome_rounded, alpha: 0.15),
  _Item(_Glyph.icon, 0.36, 0.38, 22, 0.40, 2.2, icon: Icons.favorite_rounded, useAccent: true, alpha: 0.10, beats: true),
  _Item(_Glyph.icon, 0.60, 0.62, 28, 0.35, 1.5, icon: Icons.self_improvement_rounded, alpha: 0.10),
  _Item(_Glyph.icon, 0.32, 0.93, 26, 0.47, 3.6, icon: Icons.sentiment_satisfied_alt_rounded, useAccent: true, alpha: 0.11),
];

class _ArtPainter extends CustomPainter {
  _ArtPainter(this.kind, this.palette, this.time) : super(repaint: time) {
    _items = kind == RoleKind.doctor ? _doctorItems : _patientItems;
    for (final item in _items) {
      if (item.icon == null) continue;
      final color = (item.useAccent ? palette.accent : palette.brand)
          .withValues(alpha: item.alpha);
      _glyphs[item] = TextPainter(
        text: TextSpan(
          text: String.fromCharCode(item.icon!.codePoint),
          style: TextStyle(
            fontSize: item.size,
            fontFamily: item.icon!.fontFamily,
            package: item.icon!.fontPackage,
            color: color,
          ),
        ),
        textDirection: TextDirection.ltr,
      )..layout();
    }
  }

  final RoleKind kind;
  final RolePalette palette;
  final ValueNotifier<double> time;

  late final List<_Item> _items;
  final _glyphs = <_Item, TextPainter>{};

  Path? _ecg; // one full-width trace, rebuilt when the size changes
  Size _ecgSize = Size.zero;
  PathMetric? _ecgMetric;

  bool get _doctor => kind == RoleKind.doctor;

  @override
  void paint(Canvas canvas, Size size) {
    final t = time.value;
    _paintBase(canvas, size, t);
    _paintBlobs(canvas, size, t);
    _paintEcg(canvas, size, t);
    _paintParticles(canvas, size, t);
    for (final item in _items) {
      _paintItem(canvas, size, t, item);
    }
  }

  void _paintBase(Canvas canvas, Size size, double t) {
    final rect = Offset.zero & size;
    // The patient gradient leans slowly from side to side ("smooth gradient transitions"); the doctor's holds still.
    final lean = _doctor ? 0.0 : math.sin(t * 0.12) * 0.55;
    final paint = Paint()
      ..shader = LinearGradient(
        begin: Alignment(-0.4 + lean, -1),
        end: Alignment(0.4 - lean, 1),
        colors: [palette.pageTop, palette.pageMid, palette.pageBottom],
      ).createShader(rect);
    canvas.drawRect(rect, paint);
  }

  void _paintBlobs(Canvas canvas, Size size, double t) {
    void blob(Color color, double fx, double fy, double radius, double sx,
        double sy, double phase) {
      final c = Offset(
        size.width * fx + math.sin(t * sx + phase) * size.width * 0.07,
        size.height * fy + math.cos(t * sy + phase) * size.height * 0.04,
      );
      final r = radius * size.shortestSide;
      canvas.drawCircle(
        c,
        r,
        Paint()
          ..shader = RadialGradient(colors: [
            color.withValues(alpha: 0.30),
            color.withValues(alpha: 0),
          ]).createShader(Rect.fromCircle(center: c, radius: r)),
      );
    }

    blob(palette.brandLight, 0.88, 0.06, 0.70, 0.17, 0.13, 0.0);
    blob(palette.accent, 0.04, 0.46, 0.62, 0.14, 0.18, 2.0);
    blob(palette.brand, 0.80, 0.94, 0.66, 0.12, 0.15, 4.0);
  }

  // --- vitals line --------------------------------------------------------------------------------------

  /// One heartbeat (P wave, QRS spike, T wave) as points over 0..1 horizontally, vertical in units of amplitude.
  static const _beat = <Offset>[
    Offset(0.00, 0), Offset(0.10, 0), Offset(0.15, -0.14), Offset(0.20, 0),
    Offset(0.28, 0), Offset(0.32, 0.12), Offset(0.38, -1.0), Offset(0.44, 0.45),
    Offset(0.50, 0), Offset(0.62, 0), Offset(0.70, -0.22), Offset(0.78, 0),
    Offset(1.00, 0),
  ];

  void _buildEcg(Size size) {
    if (_ecg != null && _ecgSize == size) return;
    final beatWidth = math.max(150.0, size.width / 2.4);
    final amp = _doctor ? 34.0 : 22.0;
    final path = Path()..moveTo(-beatWidth, 0);
    for (var x = -beatWidth; x < size.width + beatWidth; x += beatWidth) {
      for (final p in _beat) {
        path.lineTo(x + p.dx * beatWidth, p.dy * amp);
      }
    }
    _ecg = path;
    _ecgSize = size;
    _ecgMetric = path.computeMetrics().first;
  }

  void _paintEcg(Canvas canvas, Size size, double t) {
    _buildEcg(size);
    final metric = _ecgMetric;
    final path = _ecg;
    if (metric == null || path == null) return;
    final y = size.height * (_doctor ? 0.215 : 0.86);
    final color = _doctor ? palette.brand : palette.accent;

    canvas.save();
    canvas.translate(0, y);
    // The whole trace, very faint.
    canvas.drawPath(
      path,
      Paint()
        ..style = PaintingStyle.stroke
        ..strokeWidth = 1.6
        ..strokeJoin = StrokeJoin.round
        ..color = color.withValues(alpha: _doctor ? 0.12 : 0.10),
    );
    // A short bright segment travelling left to right (a monitor's sweep), every ~5 s.
    final period = _doctor ? 5.0 : 7.0;
    final p = (t % period) / period;
    final total = metric.length;
    final head = (p * 1.25 - 0.12) * total;
    final tail = head - total * 0.16;
    final from = tail.clamp(0.0, total);
    final to = head.clamp(0.0, total);
    if (to > from) {
      canvas.drawPath(
        metric.extractPath(from, to),
        Paint()
          ..style = PaintingStyle.stroke
          ..strokeWidth = 2.4
          ..strokeCap = StrokeCap.round
          ..strokeJoin = StrokeJoin.round
          ..color = color.withValues(alpha: _doctor ? 0.38 : 0.30),
      );
    }
    canvas.restore();
  }

  void _paintParticles(Canvas canvas, Size size, double t) {
    final paint = Paint();
    const count = 18;
    for (var i = 0; i < count; i++) {
      final seed = i * 0.6180339887;
      final x0 = seed - seed.floorToDouble();
      final y0 = ((i * 0.37) + 0.11) % 1.0;
      final speed = 0.010 + (i % 5) * 0.004; // fraction of the height per second
      final y = (y0 - t * speed) % 1.0;
      final x = x0 + math.sin(t * 0.3 + i) * 0.015;
      final r = _doctor ? 1.6 + (i % 4) * 0.9 : 2.2 + (i % 5) * 1.5;
      final twinkle = 0.5 + 0.5 * math.sin(t * 0.8 + i * 1.7);
      paint.color = (i.isEven ? palette.brandLight : palette.accent)
          .withValues(alpha: (_doctor ? 0.16 : 0.13) + 0.10 * twinkle);
      canvas.drawCircle(Offset(x * size.width, y * size.height), r, paint);
    }
  }

  // --- floating icons -----------------------------------------------------------------------------------

  void _paintItem(Canvas canvas, Size size, double t, _Item item) {
    final amp = 10 + item.size * 0.25;
    var dx = math.cos(t * item.speed * 0.7 + item.phase) * amp * 0.7;
    var dy = math.sin(t * item.speed + item.phase) * amp;
    var scale = 1.0;
    var angle = math.sin(t * item.speed * 0.5 + item.phase) * 0.14;
    if (item.beats) {
      // "lub-dub": two quick swells, then rest (1.6 s per beat).
      final p = (t % 1.6) / 1.6;
      scale = 1 +
          0.16 * math.exp(-math.pow((p - 0.10) * 13, 2)) +
          0.10 * math.exp(-math.pow((p - 0.30) * 13, 2));
      dx *= 0.2;
      dy *= 0.2;
      angle = 0;
    }
    canvas.save();
    canvas.translate(size.width * item.fx + dx, size.height * item.fy + dy);
    canvas.rotate(angle);
    canvas.scale(scale);
    switch (item.glyph) {
      case _Glyph.cross:
        _drawCross(canvas, item);
      case _Glyph.stethoscope:
        _drawStethoscope(canvas, item);
      case _Glyph.icon:
        final tp = _glyphs[item]!;
        tp.paint(canvas, Offset(-tp.width / 2, -tp.height / 2));
    }
    canvas.restore();
  }

  void _drawCross(Canvas canvas, _Item item) {
    final s = item.size;
    final arm = s * 0.34;
    final paint = Paint()
      ..color = (item.useAccent ? palette.accent : palette.brand)
          .withValues(alpha: item.alpha);
    canvas.drawRRect(
        RRect.fromRectXY(Rect.fromCenter(center: Offset.zero, width: s, height: arm), arm / 2, arm / 2),
        paint);
    canvas.drawRRect(
        RRect.fromRectXY(Rect.fromCenter(center: Offset.zero, width: arm, height: s), arm / 2, arm / 2),
        paint);
  }

  /// A stethoscope drawn from strokes: two ear tips, a Y of tubing, a loop and the chest piece.
  void _drawStethoscope(Canvas canvas, _Item item) {
    final s = item.size;
    canvas.save();
    canvas.translate(-s / 2, -s / 2);
    final color = palette.brand.withValues(alpha: item.alpha);
    final stroke = Paint()
      ..style = PaintingStyle.stroke
      ..strokeWidth = s * 0.075
      ..strokeCap = StrokeCap.round
      ..color = color;
    Offset p(double x, double y) => Offset(x * s, y * s);
    final path = Path()
      ..moveTo(p(0.20, 0.08).dx, p(0.20, 0.08).dy)
      ..cubicTo(p(0.20, 0.50).dx, p(0.20, 0.50).dy, p(0.50, 0.46).dx, p(0.50, 0.46).dy, p(0.50, 0.66).dx, p(0.50, 0.66).dy)
      ..moveTo(p(0.80, 0.08).dx, p(0.80, 0.08).dy)
      ..cubicTo(p(0.80, 0.50).dx, p(0.80, 0.50).dy, p(0.50, 0.46).dx, p(0.50, 0.46).dy, p(0.50, 0.66).dx, p(0.50, 0.66).dy)
      ..moveTo(p(0.50, 0.66).dx, p(0.50, 0.66).dy)
      ..cubicTo(p(0.50, 0.98).dx, p(0.50, 0.98).dy, p(0.94, 0.98).dx, p(0.94, 0.98).dy, p(0.94, 0.72).dx, p(0.94, 0.72).dy);
    canvas.drawPath(path, stroke);
    final fill = Paint()..color = color;
    canvas.drawCircle(p(0.20, 0.07), s * 0.06, fill);
    canvas.drawCircle(p(0.80, 0.07), s * 0.06, fill);
    canvas.drawCircle(p(0.94, 0.64), s * 0.10, fill);
    canvas.restore();
  }

  @override
  bool shouldRepaint(_ArtPainter old) =>
      old.kind != kind || old.palette != palette;
}

// ---------------------------------------------------------------------------------------------------------
// role illustration (welcome sections)
// ---------------------------------------------------------------------------------------------------------

/// A round, gradient role badge for welcome headers and the sign-in screen: a stethoscope with a heartbeat
/// line for doctors, a beating heart with sparkles for patients. Animated by one light ticker; still with
/// reduced motion.
class RoleIllustration extends StatefulWidget {
  const RoleIllustration({super.key, required this.kind, this.size = 96});

  final RoleKind kind;
  final double size;

  @override
  State<RoleIllustration> createState() => _RoleIllustrationState();
}

class _RoleIllustrationState extends State<RoleIllustration>
    with SingleTickerProviderStateMixin {
  late final Ticker _ticker = createTicker((d) {
    if (d - _last < const Duration(milliseconds: 33)) return;
    _last = d;
    _time.value = d.inMilliseconds / 1000.0;
  });
  final _time = ValueNotifier<double>(0.12);
  Duration _last = Duration.zero;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_reduceMotion(context)) {
      _ticker.stop();
      _time.value = 0.12;
    } else if (!_ticker.isActive) {
      _ticker.start();
    }
  }

  @override
  void dispose() {
    _ticker.dispose();
    _time.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
        child: RepaintBoundary(
          child: SizedBox.square(
            dimension: widget.size,
            child: CustomPaint(
              painter: _BadgePainter(
                  widget.kind, RolePalette.of(widget.kind), _time),
            ),
          ),
        ),
      );
}

class _BadgePainter extends CustomPainter {
  _BadgePainter(this.kind, this.palette, this.time) : super(repaint: time);

  final RoleKind kind;
  final RolePalette palette;
  final ValueNotifier<double> time;

  @override
  void paint(Canvas canvas, Size size) {
    final t = time.value;
    final r = size.width / 2;
    final center = Offset(r, r);

    // Soft halo that breathes.
    final breathe = 0.5 + 0.5 * math.sin(t * 1.6);
    canvas.drawCircle(
      center,
      r * (0.94 + 0.06 * breathe),
      Paint()..color = palette.brand.withValues(alpha: 0.10 + 0.08 * breathe),
    );
    // Gradient disc.
    final disc = Rect.fromCircle(center: center, radius: r * 0.78);
    canvas.drawCircle(
      center,
      r * 0.78,
      Paint()..shader = palette.signature.createShader(disc),
    );
    canvas.drawCircle(
      center,
      r * 0.78,
      Paint()
        ..style = PaintingStyle.stroke
        ..strokeWidth = 2
        ..color = Colors.white.withValues(alpha: 0.7),
    );

    if (kind == RoleKind.doctor) {
      _stethoscope(canvas, center, r * 0.62);
      _pulseLine(canvas, size, t, y: r * 1.46);
    } else {
      _heart(canvas, center, r * 0.50, t);
      _sparkle(canvas, Offset(r * 1.62, r * 0.42), r * 0.12, t, 0);
      _sparkle(canvas, Offset(r * 0.38, r * 0.5), r * 0.09, t, 1.7);
    }
  }

  void _stethoscope(Canvas canvas, Offset c, double s) {
    final white = Paint()
      ..style = PaintingStyle.stroke
      ..strokeWidth = s * 0.11
      ..strokeCap = StrokeCap.round
      ..color = Colors.white;
    Offset p(double x, double y) => Offset(c.dx - s / 2 + x * s, c.dy - s / 2 + y * s - s * 0.08);
    final path = Path()
      ..moveTo(p(0.20, 0.06).dx, p(0.20, 0.06).dy)
      ..cubicTo(p(0.20, 0.50).dx, p(0.20, 0.50).dy, p(0.50, 0.46).dx, p(0.50, 0.46).dy, p(0.50, 0.66).dx, p(0.50, 0.66).dy)
      ..moveTo(p(0.80, 0.06).dx, p(0.80, 0.06).dy)
      ..cubicTo(p(0.80, 0.50).dx, p(0.80, 0.50).dy, p(0.50, 0.46).dx, p(0.50, 0.46).dy, p(0.50, 0.66).dx, p(0.50, 0.66).dy)
      ..moveTo(p(0.50, 0.66).dx, p(0.50, 0.66).dy)
      ..cubicTo(p(0.50, 0.98).dx, p(0.50, 0.98).dy, p(0.92, 0.98).dx, p(0.92, 0.98).dy, p(0.92, 0.74).dx, p(0.92, 0.74).dy);
    canvas.drawPath(path, white);
    final fill = Paint()..color = Colors.white;
    canvas.drawCircle(p(0.20, 0.05), s * 0.07, fill);
    canvas.drawCircle(p(0.80, 0.05), s * 0.07, fill);
    canvas.drawCircle(p(0.92, 0.66), s * 0.11, fill);
  }

  void _pulseLine(Canvas canvas, Size size, double t, {required double y}) {
    final w = size.width * 0.5;
    final x0 = size.width * 0.25;
    final path = Path()..moveTo(x0, y);
    const pts = [
      Offset(0.0, 0), Offset(0.30, 0), Offset(0.38, -0.20), Offset(0.46, 0),
      Offset(0.52, 0.12), Offset(0.60, -0.9), Offset(0.68, 0.4), Offset(0.74, 0),
      Offset(1.0, 0),
    ];
    for (final p in pts) {
      path.lineTo(x0 + p.dx * w, y + p.dy * size.width * 0.075);
    }
    final metric = path.computeMetrics().first;
    canvas.drawPath(
      path,
      Paint()
        ..style = PaintingStyle.stroke
        ..strokeWidth = 1.6
        ..strokeJoin = StrokeJoin.round
        ..color = Colors.white.withValues(alpha: 0.35),
    );
    final p = (t % 2.4) / 2.4;
    final head = (p * 1.3 - 0.1) * metric.length;
    final from = (head - metric.length * 0.3).clamp(0.0, metric.length);
    final to = head.clamp(0.0, metric.length);
    if (to > from) {
      canvas.drawPath(
        metric.extractPath(from, to),
        Paint()
          ..style = PaintingStyle.stroke
          ..strokeWidth = 2.4
          ..strokeCap = StrokeCap.round
          ..strokeJoin = StrokeJoin.round
          ..color = Colors.white,
      );
    }
  }

  void _heart(Canvas canvas, Offset c, double s, double t) {
    final p = (t % 1.6) / 1.6;
    final scale = 1 +
        0.14 * math.exp(-math.pow((p - 0.10) * 13, 2)) +
        0.09 * math.exp(-math.pow((p - 0.30) * 13, 2));
    canvas.save();
    canvas.translate(c.dx, c.dy + s * 0.04);
    canvas.scale(scale);
    final path = Path()
      ..moveTo(0, s * 0.82)
      ..cubicTo(-s * 1.25, -s * 0.05, -s * 0.55, -s * 0.95, 0, -s * 0.30)
      ..cubicTo(s * 0.55, -s * 0.95, s * 1.25, -s * 0.05, 0, s * 0.82)
      ..close();
    canvas.drawPath(path, Paint()..color = Colors.white);
    canvas.restore();
  }

  void _sparkle(Canvas canvas, Offset c, double s, double t, double phase) {
    final k = 0.5 + 0.5 * math.sin(t * 2.2 + phase);
    final r = s * (0.55 + 0.45 * k);
    final path = Path()
      ..moveTo(c.dx, c.dy - r)
      ..quadraticBezierTo(c.dx, c.dy, c.dx + r, c.dy)
      ..quadraticBezierTo(c.dx, c.dy, c.dx, c.dy + r)
      ..quadraticBezierTo(c.dx, c.dy, c.dx - r, c.dy)
      ..quadraticBezierTo(c.dx, c.dy, c.dx, c.dy - r)
      ..close();
    canvas.drawPath(
        path, Paint()..color = Colors.white.withValues(alpha: 0.55 + 0.4 * k));
  }

  @override
  bool shouldRepaint(_BadgePainter old) => old.kind != kind;
}
