import 'package:flutter/material.dart';

/// Who the screen belongs to. Doctor and patient get their own palette, background art and illustrations;
/// [neutral] is the original teal look used before sign-in (role picker, onboarding, splash) and by tests.
enum RoleKind { neutral, doctor, patient }

/// The accent colours of one role, carried by the [ThemeData] (as a [ThemeExtension]) so every widget that asks
/// `context.palette` follows the signed-in role without knowing which role it is.
///
/// Doctor = deep blue + medical teal. Patient = purple + soft pink. Text-bearing fills ([brand]) are one step
/// darker than the brief's swatches (#2563EB is used as is; the patient purple #8B5CF6 is [brandLight], and
/// #7C3AED is the fill) because white on #8B5CF6 is only 4.2:1 and these fills carry 14px labels.
@immutable
class RolePalette extends ThemeExtension<RolePalette> {
  const RolePalette({
    required this.kind,
    required this.brand,
    required this.brandDark,
    required this.brandLight,
    required this.brandSoft,
    required this.brandTint,
    required this.brandMid,
    required this.accent,
    required this.accentDark,
    required this.accentSoft,
    required this.pageTop,
    required this.pageMid,
    required this.pageBottom,
    required this.ink,
  });

  final RoleKind kind;

  /// Primary actions, selected state, links. White on it is >= 4.5:1.
  final Color brand;
  final Color brandDark;

  /// Gradient end / decorative only.
  final Color brandLight;
  final Color brandSoft;
  final Color brandTint;
  final Color brandMid;

  /// Second colour of the role (teal for doctors, pink for patients). [accentDark] is safe for text on white.
  final Color accent;
  final Color accentDark;
  final Color accentSoft;

  /// Page gradient, top to bottom.
  final Color pageTop;
  final Color pageMid;
  final Color pageBottom;

  /// Headline ink for this role (kept in the navy family for contrast).
  final Color ink;

  LinearGradient get gradient => LinearGradient(
        begin: Alignment.topLeft,
        end: Alignment.bottomRight,
        colors: [brandLight, brand],
      );

  /// Brand -> accent: the signature gradient of each role (blue->teal, purple->pink).
  LinearGradient get signature => LinearGradient(
        begin: Alignment.topLeft,
        end: Alignment.bottomRight,
        colors: [brand, accent],
      );

  LinearGradient get pageGradient => LinearGradient(
        begin: Alignment.topCenter,
        end: Alignment.bottomCenter,
        colors: [pageTop, pageMid, pageBottom],
      );

  List<BoxShadow> get buttonShadow => [
        BoxShadow(
            color: brand.withValues(alpha: 0.27),
            blurRadius: 14,
            offset: const Offset(0, 6)),
      ];

  List<BoxShadow> get glowSmall => [
        BoxShadow(
            color: brand.withValues(alpha: 0.27),
            blurRadius: 8,
            offset: const Offset(0, 4)),
      ];

  bool get isNeutral => kind == RoleKind.neutral;

  // --- the three palettes -----------------------------------------------------------------------------

  static const neutral = RolePalette(
    kind: RoleKind.neutral,
    brand: Color(0xFF0B7F76),
    brandDark: Color(0xFF0A6862),
    brandLight: Color(0xFF2FC4B2),
    brandSoft: Color(0xFFEFFAF8),
    brandTint: Color(0xFFD6F2EE),
    brandMid: Color(0xFFAEE6DE),
    accent: Color(0xFF38BDF8),
    accentDark: Color(0xFF1F5A85),
    accentSoft: Color(0xFFE3F1FB),
    pageTop: Color(0xFFE3F5F2),
    pageMid: Color(0xFFF2FAF9),
    pageBottom: Color(0xFFFFFFFF),
    ink: Color(0xFF10263F),
  );

  static const doctor = RolePalette(
    kind: RoleKind.doctor,
    brand: Color(0xFF2563EB),
    brandDark: Color(0xFF1D4ED8),
    brandLight: Color(0xFF60A5FA),
    brandSoft: Color(0xFFEFF6FF),
    brandTint: Color(0xFFDBEAFE),
    brandMid: Color(0xFFBFDBFE),
    accent: Color(0xFF14B8A6),
    accentDark: Color(0xFF0F766E),
    accentSoft: Color(0xFFCCFBF1),
    pageTop: Color(0xFFE6F0FF),
    pageMid: Color(0xFFF1F7FF),
    pageBottom: Color(0xFFF1FBFA),
    ink: Color(0xFF1E293B),
  );

  static const patient = RolePalette(
    kind: RoleKind.patient,
    brand: Color(0xFF7C3AED),
    brandDark: Color(0xFF6D28D9),
    brandLight: Color(0xFF8B5CF6),
    brandSoft: Color(0xFFF5F3FF),
    brandTint: Color(0xFFEDE9FE),
    brandMid: Color(0xFFDDD6FE),
    accent: Color(0xFFF472B6),
    accentDark: Color(0xFFBE185D),
    accentSoft: Color(0xFFFCE7F3),
    pageTop: Color(0xFFF0EAFF),
    pageMid: Color(0xFFF8F4FF),
    pageBottom: Color(0xFFFEF3F9),
    ink: Color(0xFF1E293B),
  );

  static RolePalette of(RoleKind kind) => switch (kind) {
        RoleKind.doctor => doctor,
        RoleKind.patient => patient,
        RoleKind.neutral => neutral,
      };

  @override
  RolePalette copyWith() => this;

  @override
  RolePalette lerp(ThemeExtension<RolePalette>? other, double t) {
    if (other is! RolePalette) return this;
    Color l(Color a, Color b) => Color.lerp(a, b, t)!;
    return RolePalette(
      kind: t < 0.5 ? kind : other.kind,
      brand: l(brand, other.brand),
      brandDark: l(brandDark, other.brandDark),
      brandLight: l(brandLight, other.brandLight),
      brandSoft: l(brandSoft, other.brandSoft),
      brandTint: l(brandTint, other.brandTint),
      brandMid: l(brandMid, other.brandMid),
      accent: l(accent, other.accent),
      accentDark: l(accentDark, other.accentDark),
      accentSoft: l(accentSoft, other.accentSoft),
      pageTop: l(pageTop, other.pageTop),
      pageMid: l(pageMid, other.pageMid),
      pageBottom: l(pageBottom, other.pageBottom),
      ink: l(ink, other.ink),
    );
  }
}

extension PaletteContext on BuildContext {
  /// The accent colours of the role this screen belongs to (the neutral teal outside a role).
  RolePalette get palette =>
      Theme.of(this).extension<RolePalette>() ?? RolePalette.neutral;
}
