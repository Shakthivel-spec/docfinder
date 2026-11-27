import 'package:doctor_app/core/theme.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

double _contrast(Color a, Color b) {
  final la = a.computeLuminance();
  final lb = b.computeLuminance();
  final hi = la > lb ? la : lb;
  final lo = la > lb ? lb : la;
  return (hi + 0.05) / (lo + 0.05);
}

/// What [fg] looks like painted at [alpha] over [bg] (for translucent glass panels).
Color _over(Color fg, double alpha, Color bg) =>
    Color.alphaBlend(fg.withValues(alpha: alpha), bg);

void main() {
  test('palette matches the approved teal mockup values', () {
    expect(AppTheme.brand, const Color(0xFF0B7F76));
    expect(AppTheme.brandDark, const Color(0xFF0A6862));
    expect(AppTheme.brandLight, const Color(0xFF2FC4B2));
    expect(AppTheme.brandSoft, const Color(0xFFEFFAF8));
    expect(AppTheme.brandTint, const Color(0xFFD6F2EE));
    expect(AppTheme.brandMid, const Color(0xFFAEE6DE));
    expect(AppTheme.ink, const Color(0xFF10263F));
    expect(AppTheme.inkMuted, const Color(0xFF5B6F83));
    expect(AppTheme.border, const Color(0xFFDCE9E8));
    expect(AppTheme.background, const Color(0xFFF5FBFA));
    expect(AppTheme.claySky, const Color(0xFFE3F1FB));
    expect(AppTheme.clayPink, const Color(0xFFFDE8EF));
    expect(AppTheme.radiusCard, 16);
    expect(AppTheme.radiusControl, 12);
    expect(AppTheme.fontFamily, 'Poppins');
    expect(AppTheme.headingFamily, 'Outfit');
  });

  test('primary button and link colours keep AA contrast (4.5:1)', () {
    const white = Colors.white;
    expect(_contrast(white, AppTheme.brand),
        greaterThanOrEqualTo(4.5)); // button label
    expect(_contrast(white, AppTheme.brandDark),
        greaterThanOrEqualTo(4.5)); // pressed state
    for (final bg in [white, AppTheme.background, AppTheme.brandSoft]) {
      expect(_contrast(AppTheme.brand, bg), greaterThanOrEqualTo(4.5),
          reason: 'link on $bg');
    }
  });

  test('body text keeps AA contrast on every surface it sits on', () {
    const white = Colors.white;
    final surfaces = [
      white,
      AppTheme.background,
      AppTheme.brandSoft,
      AppTheme.brandTint,
      AppTheme.brandMid,
      AppTheme.surfaceLavender,
      // Pastel clay tiles carry ink text.
      AppTheme.claySky,
      AppTheme.clayPink,
      AppTheme.clayPeach,
      AppTheme.clayMint,
      // A glass panel is translucent white over the (lavender) page.
      _over(white, 0.78, AppTheme.background),
    ];
    for (final bg in surfaces) {
      expect(_contrast(AppTheme.ink, bg), greaterThanOrEqualTo(4.5),
          reason: 'ink on $bg');
    }
    // Secondary / muted text is only used on the near-white surfaces.
    for (final bg in [
      white,
      AppTheme.background,
      AppTheme.brandSoft,
      AppTheme.surfaceLavender,
      _over(white, 0.78, AppTheme.background)
    ]) {
      expect(_contrast(AppTheme.inkSoft, bg), greaterThanOrEqualTo(4.5),
          reason: 'inkSoft on $bg');
      expect(_contrast(AppTheme.inkMuted, bg), greaterThanOrEqualTo(4.5),
          reason: 'inkMuted on $bg');
    }
    // brandDark is the text colour on tinted accent fills (avatars, selected pills, the "violet" badge).
    for (final bg in [
      AppTheme.brandSoft,
      AppTheme.brandTint,
      AppTheme.brandMid
    ]) {
      expect(_contrast(AppTheme.brandDark, bg), greaterThanOrEqualTo(4.5),
          reason: 'brandDark on $bg');
    }
  });

  test('every status badge colour pair keeps AA contrast', () {
    for (final name in [
      'amber',
      'sky',
      'teal',
      'violet',
      'emerald',
      'orange',
      'rose',
      'slate'
    ]) {
      final c = AppTheme.badge(name);
      expect(_contrast(c.fg, c.bg), greaterThanOrEqualTo(4.5), reason: name);
    }
  });

  test('icons on the pastel clay tiles keep 3:1 (graphics)', () {
    expect(_contrast(const Color(0xFF1D4F9F), AppTheme.claySky),
        greaterThanOrEqualTo(3));
    expect(_contrast(AppTheme.success, AppTheme.clayMint),
        greaterThanOrEqualTo(3));
    expect(_contrast(const Color(0xFFB4235A), AppTheme.clayPink),
        greaterThanOrEqualTo(3));
    expect(_contrast(AppTheme.brandDark, AppTheme.brandMid),
        greaterThanOrEqualTo(3));
    expect(
        _contrast(AppTheme.brand, AppTheme.brandSoft), greaterThanOrEqualTo(3));
  });

  testWidgets('the light theme uses Poppins for body and Outfit for headings, with a compact scale',
      (tester) async {
    final theme = AppTheme.light();
    expect(theme.colorScheme.primary, AppTheme.brand);
    expect(theme.scaffoldBackgroundColor, AppTheme.background);
    expect(theme.dividerTheme.color, AppTheme.border);
    expect(theme.textTheme.bodyMedium?.fontFamily, 'Poppins');
    // Headings and the app bar are Outfit; body, labels and buttons Poppins.
    for (final h in [theme.textTheme.displayLarge, theme.textTheme.headlineSmall, theme.textTheme.titleLarge, theme.textTheme.titleMedium, theme.appBarTheme.titleTextStyle]) {
      expect(h?.fontFamily, 'Outfit');
      expect(h?.fontVariations, isNotEmpty, reason: 'weight comes from the variable font axis');
    }
    for (final b in [theme.textTheme.bodyLarge, theme.textTheme.bodyMedium, theme.textTheme.labelLarge]) {
      expect(b?.fontFamily, 'Poppins');
    }
    // Readable scale (enlarged 22 Nov at the client's request): nothing in the theme is larger than 30 px, body 15-16.
    final scale = theme.textTheme;
    for (final t in [scale.displayLarge, scale.displayMedium, scale.displaySmall, scale.headlineLarge, scale.headlineMedium, scale.headlineSmall, scale.titleLarge]) {
      expect(t!.fontSize!, lessThanOrEqualTo(30));
    }
    expect(scale.bodyMedium!.fontSize, lessThanOrEqualTo(15));
    expect(scale.bodyMedium!.fontSize, greaterThanOrEqualTo(14), reason: 'body text must stay readable');
    expect(theme.appBarTheme.titleTextStyle!.fontSize, 18);
    // A button's textStyle replaces the theme font, so each button theme must name Poppins itself
    // (they once rendered in the platform default font).
    for (final style in [
      theme.filledButtonTheme.style,
      theme.outlinedButtonTheme.style,
      theme.textButtonTheme.style,
    ]) {
      expect(style?.textStyle?.resolve({})?.fontFamily, 'Poppins');
    }
    // The bottom bar is transparent: the shells wrap it in a glass panel.
    expect(theme.navigationBarTheme.backgroundColor, Colors.transparent);
  });
}
