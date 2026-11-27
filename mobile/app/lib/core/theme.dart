import 'package:flutter/material.dart';

import 'role_backdrop.dart';
import 'role_theme.dart';

/// Visual language (decision 2026-11-04, from the approved teal mockup): Poppins, a teal accent on deep-navy ink,
/// white cards with hairline borders and soft shadows over a pale teal page, pill-shaped selected states.
/// Screens take colours, shapes and shadows from here and from the widgets in widgets.dart (ClayCard,
/// GlassPanel, ...) rather than hard-coding hex values or radii, so one change here restyles the whole app.
abstract final class AppTheme {
  // --- accent ----------------------------------------------------------------------------------------
  /// Primary actions, links and selected state. White on it is about 5:1.
  static const brand = Color(0xFF0B7F76);

  /// Pressed state and text on a soft accent tint.
  static const brandDark = Color(0xFF0A6862);

  /// Lighter end of the brand gradient (logo mark, banner). Decorative only, never body text.
  static const brandLight = Color(0xFF2FC4B2);

  /// Soft accent tints: selected rows, icon tiles, date blocks (soft); avatar fill and stronger chips (tint).
  static const brandSoft = Color(0xFFEFFAF8);
  static const brandTint = Color(0xFFD6F2EE);
  static const brandMid = Color(0xFFAEE6DE);

  // --- pastel fills (icon tiles, floating chips). Text on them is always ink. -----------------------------
  static const claySky = Color(0xFFE3F1FB);
  static const clayPink = Color(0xFFFDE8EF);
  static const clayPeach = Color(0xFFFDEEDE);
  static const clayMint = Color(0xFFDDF5EE);

  // --- neutrals --------------------------------------------------------------------------------------
  /// Deep navy text. Secondary and muted text keep >= 4.5:1 on white and on the pale teal page.
  static const ink = Color(0xFF10263F);
  static const inkSoft = Color(0xFF41566B);
  static const inkMuted = Color(0xFF5B6F83);
  static const border = Color(0xFFDCE9E8);
  static const borderLight = Color(0xFFDCE9E8);

  /// Scaffold background and a quiet teal fill for grouped-list headers and unavailable cells.
  static const background = Color(0xFFF5FBFA);
  static const surfaceLavender = Color(0xFFEAF4F3);

  // --- semantic -------------------------------------------------------------------------------------
  static const danger = Color(0xFFB42318);
  static const success = Color(0xFF1F7A4D);
  static const warning = Color(0xFFA15C07);

  // --- video call (dark, neutral) --------------------------------------------------------------------
  static const callBackground = Color(0xFF121413);
  static const callSurface = Color(0xFF1C1F1D);

  // --- shape ---------------------------------------------------------------------------------------
  /// Controls (buttons, fields), small surfaces, and cards / dialogs.
  static const radiusControl = 12.0;
  static const radiusSmall = 10.0;
  static const radiusCard = 16.0;

  // --- depth -----------------------------------------------------------------------------------------
  /// A white card: a hairline contact shadow plus a soft, cool drop shadow.
  static const List<BoxShadow> shadowClay = [
    BoxShadow(color: Color(0x0D10263F), blurRadius: 2, offset: Offset(0, 1)),
    BoxShadow(color: Color(0x1410263F), blurRadius: 20, offset: Offset(0, 8)),
  ];

  /// A smaller version for chips and tiles inside a card.
  static const List<BoxShadow> shadowClaySmall = [
    BoxShadow(color: Color(0x0F10263F), blurRadius: 2, offset: Offset(0, 1)),
    BoxShadow(color: Color(0x1210263F), blurRadius: 10, offset: Offset(0, 4)),
  ];

  /// A tighter glow for the selected date card (its strip clips anything beyond 12 px).
  static const List<BoxShadow> shadowGlowSmall = [
    BoxShadow(color: Color(0x440B7F76), blurRadius: 8, offset: Offset(0, 4)),
  ];

  /// Glow under primary buttons.
  static const List<BoxShadow> shadowButton = [
    BoxShadow(color: Color(0x440B7F76), blurRadius: 14, offset: Offset(0, 6)),
  ];

  static const List<BoxShadow> shadowSoft = shadowClaySmall;
  static const List<BoxShadow> shadowCard = shadowClay;
  static const List<BoxShadow> shadowElevated = [
    BoxShadow(color: Color(0x3310263F), blurRadius: 28, offset: Offset(0, 12)),
  ];

  /// Page gradient for hero-like screens (onboarding, login picker): pale teal to white.
  static const pageGradient = LinearGradient(
    begin: Alignment.topCenter,
    end: Alignment.bottomCenter,
    colors: [Color(0xFFE3F5F2), Color(0xFFF2FAF9), Color(0xFFFFFFFF)],
  );

  /// Teal gradient for the logo mark, the banner and the selected pill.
  static const brandGradient = LinearGradient(
    begin: Alignment.topLeft,
    end: Alignment.bottomRight,
    colors: [brandLight, brand],
  );

  /// Body, labels and buttons: Poppins (SIL OFL, assets/fonts/POPPINS-OFL.txt).
  static const fontFamily = 'Poppins';

  /// Headings and the app bar: Outfit (variable font, SIL OFL, assets/fonts/OUTFIT-OFL.txt).
  static const headingFamily = 'Outfit';

  /// An Outfit heading style at [size] and [weight] (the font's weight axis, 100-900).
  static TextStyle heading(double size, {double weight = 600, Color color = ink, double? height}) => TextStyle(
        fontFamily: headingFamily,
        fontSize: size,
        fontWeight: FontWeight.values[((weight / 100).round() - 1).clamp(0, 8)],
        fontVariations: [FontVariation.weight(weight)],
        color: color,
        height: height,
      );

  /// The app theme. [role] swaps the accent palette and, for doctors and patients, turns the page background into
  /// the role's animated art (see role_backdrop.dart); [RoleKind.neutral] is the plain teal look.
  static ThemeData light({RoleKind role = RoleKind.neutral}) {
    final p = RolePalette.of(role);
    final roleBound = role != RoleKind.neutral;
    final scheme =
        ColorScheme.fromSeed(seedColor: p.brand, brightness: Brightness.light)
            .copyWith(
      primary: p.brand,
      onPrimary: Colors.white,
      surface: Colors.white,
      onSurface: ink,
      error: danger,
      outline: border,
      outlineVariant: border,
      surfaceTint: Colors.transparent,
    );

    final controlShape = RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(radiusControl));
    // The family must be repeated here: a button's textStyle replaces the theme font instead of inheriting it.
    const buttonText = TextStyle(
        fontFamily: fontFamily,
        fontWeight: FontWeight.w600,
        fontSize: 14,
        letterSpacing: 0);

    return ThemeData(
      useMaterial3: true,
      fontFamily: fontFamily,
      colorScheme: scheme,
      extensions: [p],
      // Role screens are transparent so the animated background shows; the page transition supplies the
      // opaque gradient underneath (RolePageTransitions), so a page never shows the one below it.
      scaffoldBackgroundColor: roleBound ? Colors.transparent : background,
      pageTransitionsTheme: roleBound
          ? PageTransitionsTheme(builders: {
              for (final platform in TargetPlatform.values)
                platform: RolePageTransitions(role),
            })
          : null,
      splashFactory: InkRipple.splashFactory,
      // Role-tinted press / hover overlays (the Material default is a neutral grey).
      splashColor: p.brand.withValues(alpha: 0.10),
      highlightColor: p.brand.withValues(alpha: 0.06),
      hoverColor: p.brand.withValues(alpha: 0.05),
      textTheme: _textTheme(),
      appBarTheme: AppBarTheme(
        backgroundColor:
            roleBound ? p.pageMid.withValues(alpha: 0.88) : background,
        foregroundColor: ink,
        elevation: 0,
        scrolledUnderElevation: 0,
        surfaceTintColor: Colors.transparent,
        centerTitle: false,
        titleTextStyle: heading(18, weight: 600),
      ),
      filledButtonTheme: FilledButtonThemeData(
        style: FilledButton.styleFrom(
          minimumSize: const Size(64, 50),
          shape: controlShape,
          textStyle: buttonText,
          elevation: 0,
          backgroundColor: p.brand,
          foregroundColor: Colors.white,
          disabledBackgroundColor: Color.lerp(p.brand, Colors.white, 0.7),
          disabledForegroundColor: Colors.white,
        ),
      ),
      outlinedButtonTheme: OutlinedButtonThemeData(
        style: OutlinedButton.styleFrom(
          minimumSize: const Size(64, 50),
          shape: controlShape,
          textStyle: buttonText,
          foregroundColor: ink,
          backgroundColor: Colors.white,
          side: const BorderSide(color: border),
        ),
      ),
      textButtonTheme: TextButtonThemeData(
        style: TextButton.styleFrom(
          minimumSize: const Size(48, 44),
          shape: controlShape,
          textStyle: buttonText,
          foregroundColor: p.brand,
        ),
      ),
      // The bar itself is transparent: each shell wraps it in a GlassPanel (blurred, translucent white).
      // The selected destination gets a soft teal pill.
      navigationBarTheme: NavigationBarThemeData(
        backgroundColor: Colors.transparent,
        surfaceTintColor: Colors.transparent,
        shadowColor: Colors.transparent,
        elevation: 0,
        indicatorColor: p.brandTint,
        indicatorShape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(radiusControl)),
        height: 64,
        iconTheme: WidgetStateProperty.resolveWith(
          (s) => IconThemeData(
              color: s.contains(WidgetState.selected) ? p.brandDark : inkSoft,
              size: 22),
        ),
        labelTextStyle: WidgetStateProperty.resolveWith(
          (s) => TextStyle(
            fontFamily: fontFamily,
            fontSize: 11,
            fontWeight: s.contains(WidgetState.selected)
                ? FontWeight.w600
                : FontWeight.w500,
            color: s.contains(WidgetState.selected) ? p.brandDark : inkSoft,
          ),
        ),
      ),
      inputDecorationTheme: InputDecorationTheme(
        filled: true,
        fillColor: Colors.white,
        contentPadding:
            const EdgeInsets.symmetric(horizontal: 16, vertical: 15),
        border: _outline(border),
        enabledBorder: _outline(border),
        focusedBorder: _outline(p.brand, width: 1.5),
        errorBorder: _outline(danger),
        focusedErrorBorder: _outline(danger, width: 1.5),
      ),
      chipTheme: ChipThemeData(
        backgroundColor: Colors.white,
        side: const BorderSide(color: border),
        shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(radiusControl)),
        labelStyle: const TextStyle(
            fontFamily: fontFamily,
            fontWeight: FontWeight.w500,
            fontSize: 13,
            color: ink),
      ),
      snackBarTheme: SnackBarThemeData(
        behavior: SnackBarBehavior.floating,
        backgroundColor: ink,
        contentTextStyle:
            const TextStyle(fontFamily: fontFamily, color: Colors.white),
        shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(radiusControl)),
      ),
      dialogTheme: DialogThemeData(
        backgroundColor: Colors.white,
        surfaceTintColor: Colors.transparent,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(radiusCard),
          side: const BorderSide(color: border),
        ),
        titleTextStyle: const TextStyle(
            fontFamily: fontFamily,
            fontWeight: FontWeight.w600,
            fontSize: 15,
            color: ink),
      ),
      bottomSheetTheme: const BottomSheetThemeData(
        backgroundColor: Colors.white,
        surfaceTintColor: Colors.transparent,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.vertical(top: Radius.circular(radiusCard)),
        ),
      ),
      progressIndicatorTheme: ProgressIndicatorThemeData(color: p.brand),
      dividerTheme:
          const DividerThemeData(color: border, space: 1, thickness: 1),
    );
  }

  /// The type scale (logical px, enlarged on 22 Nov at the client's request for readability): page title 20-24,
  /// section title 16-20, card title 15-16.5, body 15-16, secondary 12-13. Headings are Outfit, body and labels Poppins. Material's defaults (body 16, title 16-22,
  /// headline 24+) are a size too large for this app, so every role is pulled into this range and screens only
  /// override for one-off emphasis.
  static TextTheme _textTheme() {
    final base = Typography.blackMountainView
        .apply(fontFamily: fontFamily, bodyColor: ink, displayColor: ink);
    TextStyle? t(TextStyle? s, double size, FontWeight w, [double? height]) =>
        s?.copyWith(fontSize: size, fontWeight: w, height: height);
    // Headings: Outfit through its weight axis.
    TextStyle? h(TextStyle? s, double size, double weight, [double? height]) => s?.copyWith(
        fontFamily: headingFamily,
        fontSize: size,
        fontWeight: FontWeight.values[((weight / 100).round() - 1).clamp(0, 8)],
        fontVariations: [FontVariation.weight(weight)],
        height: height);
    return base.copyWith(
      displayLarge: h(base.displayLarge, 30, 700, 1.2),
      displayMedium: h(base.displayMedium, 28, 700, 1.2),
      displaySmall: h(base.displaySmall, 25, 700, 1.25),
      headlineLarge: h(base.headlineLarge, 24, 700, 1.25),
      headlineMedium: h(base.headlineMedium, 22, 700, 1.25),
      headlineSmall: h(base.headlineSmall, 20, 600, 1.3),
      titleLarge: h(base.titleLarge, 20, 600, 1.3),
      titleMedium: h(base.titleMedium, 16.5, 600, 1.35),
      titleSmall: h(base.titleSmall, 15, 600, 1.35),
      bodyLarge: t(base.bodyLarge, 16, FontWeight.w400, 1.45),
      bodyMedium: t(base.bodyMedium, 15, FontWeight.w400, 1.45),
      bodySmall: t(base.bodySmall, 13, FontWeight.w400, 1.4),
      labelLarge: t(base.labelLarge, 15, FontWeight.w600, 1.3),
      labelMedium: t(base.labelMedium, 13, FontWeight.w500, 1.3),
      labelSmall: t(base.labelSmall, 12, FontWeight.w500, 1.3),
    );
  }

  static OutlineInputBorder _outline(Color color, {double width = 1}) =>
      OutlineInputBorder(
        borderRadius: BorderRadius.circular(radiusControl),
        borderSide: BorderSide(color: color, width: width),
      );

  /// Text-field decoration. The look itself comes from the theme's inputDecorationTheme; this adds the content.
  static InputDecoration input(
    String label, {
    String? hint,
    String? error,
    Widget? suffix,
    Widget? prefix,
  }) =>
      InputDecoration(
        labelText: label,
        hintText: hint,
        errorText: error,
        suffixIcon: suffix,
        prefixIcon: prefix,
      );

  /// Appointment status colours. The `badge` names come from the backend so web and mobile always agree.
  /// Soft pastel pills; every fg/bg pair is >= 4.5:1 (pinned in theme_test.dart).
  static ({Color bg, Color fg}) badge(String name) => switch (name) {
        'amber' => (bg: const Color(0xFFFBF1DC), fg: const Color(0xFF8A5206)),
        'sky' => (bg: const Color(0xFFE0EEFB), fg: const Color(0xFF1F5A85)),
        'teal' => (bg: const Color(0xFFDDF1ED), fg: const Color(0xFF09685F)),
        'violet' => (bg: brandTint, fg: brandDark),
        'emerald' => (bg: const Color(0xFFE0F0E6), fg: const Color(0xFF1F7A4D)),
        'orange' => (bg: const Color(0xFFF8E7DA), fg: const Color(0xFF9A4A12)),
        'rose' => (bg: const Color(0xFFF7E3E0), fg: const Color(0xFFB42318)),
        _ => (bg: const Color(0xFFEAEAF2), fg: const Color(0xFF3F3A66)),
      };
}
