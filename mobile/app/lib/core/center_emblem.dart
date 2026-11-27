import 'dart:math' as math;

import 'package:flutter/material.dart';

import 'role_theme.dart';

/// A calm animated emblem painted in the CENTRE of its parent, behind the content: a soft glow, a few rings that
/// radiate outwards like a pulse, and a faint heart (patient), medical cross (doctor) or cross (neutral) with a heartbeat
/// line running through it. Tinted from the role palette.
///
/// Meant for the first screens (role picker, sign-in) where the form sits on top of it, so it stays pale: the strongest
/// element is about 25% opaque and nothing that carries text depends on it for contrast. One controller, one
/// painter on its own repaint layer; it ignores touches and accessibility, and with "reduce motion" it is one still frame.
class CenterEmblem extends StatefulWidget {
  const CenterEmblem({super.key, required this.kind});

  final RoleKind kind;

  @override
  State<CenterEmblem> createState() => _CenterEmblemState();
}

class _CenterEmblemState extends State<CenterEmblem>
    with SingleTickerProviderStateMixin {
  /// One cycle = three heartbeats (1.6 s each); the rings expand once per cycle.
  static const _cycle = Duration(milliseconds: 4800);
  static const _still = 0.12;

  late final AnimationController _controller =
      AnimationController(vsync: this, duration: _cycle, value: _still);

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final still = MediaQuery.maybeDisableAnimationsOf(context) ?? false;
    if (still) {
      _controller
        ..stop()
        ..value = _still;
    } else if (!_controller.isAnimating) {
      _controller.repeat();
    }
  }

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => Positioned.fill(
        child: IgnorePointer(
          child: ExcludeSemantics(
            child: RepaintBoundary(
              child: CustomPaint(
                painter: _EmblemPainter(
                    widget.kind, RolePalette.of(widget.kind), _controller),
              ),
            ),
          ),
        ),
      );
}

class _EmblemPainter extends CustomPainter {
  _EmblemPainter(this.kind, this.palette, this.animation)
      : super(repaint: animation);

  final RoleKind kind;
  final RolePalette palette;
  final Animation<double> animation;

  @override
  void paint(Canvas canvas, Size size) {
    if (size.isEmpty) return;
    final v = animation.value; // 0..1 over one cycle
    final center = size.center(Offset.zero);
    // The emblem scales with the screen but never grows past a tablet-friendly size.
    final base = math.min(math.min(size.width, size.height) * 0.50, 220.0);

    final beat = (v * 3) % 1.0; // three beats per cycle
    final swell = math.exp(-math.pow((beat - 0.10) * 13, 2)) * 0.6 +
        math.exp(-math.pow((beat - 0.30) * 13, 2)) * 0.4;

    // Glow.
    canvas.drawCircle(
      center,
      base * (0.95 + 0.04 * swell),
      Paint()
        ..shader = RadialGradient(colors: [
          palette.brandLight.withValues(alpha: 0.42),
          palette.brandLight.withValues(alpha: 0),
        ]).createShader(Rect.fromCircle(center: center, radius: base)),
    );

    // Rings radiating outwards, fading as they go.
    final ring = Paint()
      ..style = PaintingStyle.stroke
      ..strokeWidth = 1.6;
    for (var i = 0; i < 3; i++) {
      final p = (v + i / 3) % 1.0;
      final fade = math.pow(1 - p, 1.6).toDouble();
      ring.color = (i.isEven ? palette.brand : palette.accent)
          .withValues(alpha: 0.40 * fade);
      canvas.drawCircle(center, base * (0.50 + 0.72 * p), ring);
    }

    // The glyph.
    canvas.save();
    canvas.translate(center.dx, center.dy);
    canvas.scale(1 + 0.05 * swell);
    final glyphColor = palette.brand.withValues(alpha: 0.26);
    if (kind == RoleKind.patient) {
      _heart(canvas, base * 0.42, glyphColor);
    } else {
      _cross(canvas, base * 0.80, glyphColor);
    }
    canvas.restore();

    _vitals(canvas, center, base, v);
  }

  void _heart(Canvas canvas, double s, Color color) {
    final path = Path()
      ..moveTo(0, s * 0.82)
      ..cubicTo(-s * 1.25, -s * 0.05, -s * 0.55, -s * 0.95, 0, -s * 0.30)
      ..cubicTo(s * 0.55, -s * 0.95, s * 1.25, -s * 0.05, 0, s * 0.82)
      ..close();
    canvas.drawPath(path, Paint()..color = color);
  }

  void _cross(Canvas canvas, double s, Color color) {
    final arm = s * 0.36;
    final paint = Paint()..color = color;
    canvas.drawRRect(
        RRect.fromRectXY(Rect.fromCenter(center: Offset.zero, width: s, height: arm), arm / 2, arm / 2),
        paint);
    canvas.drawRRect(
        RRect.fromRectXY(Rect.fromCenter(center: Offset.zero, width: arm, height: s), arm / 2, arm / 2),
        paint);
  }

  // One heartbeat (P wave, QRS spike, T wave): horizontal 0..1, vertical in units of amplitude.
  static const _beat = <Offset>[
    Offset(0.00, 0), Offset(0.18, 0), Offset(0.24, -0.16), Offset(0.30, 0),
    Offset(0.38, 0), Offset(0.42, 0.14), Offset(0.50, -1.0), Offset(0.58, 0.50),
    Offset(0.64, 0), Offset(0.76, 0), Offset(0.84, -0.24), Offset(0.92, 0),
    Offset(1.00, 0),
  ];

  /// A heartbeat line through the middle of the emblem with a brighter segment sweeping left to right.
  void _vitals(Canvas canvas, Offset center, double base, double v) {
    final width = base * 2.1;
    final amp = base * 0.42;
    final left = center.dx - width / 2;
    final path = Path();
    for (var i = 0; i < _beat.length; i++) {
      final p = Offset(left + _beat[i].dx * width, center.dy + _beat[i].dy * amp);
      i == 0 ? path.moveTo(p.dx, p.dy) : path.lineTo(p.dx, p.dy);
    }
    final color = kind == RoleKind.patient ? palette.accent : palette.brand;
    canvas.drawPath(
      path,
      Paint()
        ..style = PaintingStyle.stroke
        ..strokeWidth = 1.8
        ..strokeJoin = StrokeJoin.round
        ..strokeCap = StrokeCap.round
        ..color = color.withValues(alpha: 0.32),
    );
    final metric = path.computeMetrics().first;
    final head = (v * 1.3 - 0.1) * metric.length;
    final from = (head - metric.length * 0.28).clamp(0.0, metric.length);
    final to = head.clamp(0.0, metric.length);
    if (to > from) {
      canvas.drawPath(
        metric.extractPath(from, to),
        Paint()
          ..style = PaintingStyle.stroke
          ..strokeWidth = 2.6
          ..strokeJoin = StrokeJoin.round
          ..strokeCap = StrokeCap.round
          ..color = color.withValues(alpha: 0.55),
      );
    }
  }

  @override
  bool shouldRepaint(_EmblemPainter old) =>
      old.kind != kind || old.palette != palette;
}
