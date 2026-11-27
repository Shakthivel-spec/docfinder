import 'dart:math' as math;

import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../core/app_config.dart';
import '../../core/center_emblem.dart';
import '../../core/providers.dart';
import '../../core/role_theme.dart';
import '../../core/theme.dart';
import '../../core/widgets.dart';

/// "Choose Your Login": the signed-out entry point, for patients and doctors only. Administrators sign in on the
/// web console; the app deliberately has no admin door. The choice only selects which credentials form opens and
/// is sent with the sign-in as a hint; the server checks the account's real role and the app routes by it.
///
/// It fits the screen without scrolling: the clinic scene and spacing shrink on short screens, and the list scrolls
/// only as a fallback (a banner, a huge system font).
class RolePickerScreen extends ConsumerWidget {
  const RolePickerScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final expired = ref.read(sessionProvider).state.expired;
    return Scaffold(
      body: DecoratedBox(
        decoration: const BoxDecoration(gradient: AppTheme.pageGradient),
        child: LayoutBuilder(
          builder: (context, box) {
            // Room the content really has: the status and navigation bars are not usable.
            final h = box.maxHeight - MediaQuery.paddingOf(context).vertical;
            final tight = h < 660;
            final scene = h < 540 ? 72.0 : (tight ? 96.0 : 150.0);
            final gap = tight ? 12.0 : 20.0;
            const denseGap = 8.0;
            final denseText = TextButton.styleFrom(
              visualDensity: VisualDensity.compact,
              minimumSize: const Size(48, 32),
              tapTargetSize: MaterialTapTargetSize.shrinkWrap,
            );
            return Stack(
              children: [
                // The animated emblem sits in the centre of the screen, behind the content.
                const CenterEmblem(kind: RoleKind.neutral),
                // The clinic scene sits at the bottom of the screen, behind the content.
                Positioned(
                  left: 0,
                  right: 0,
                  bottom: 0,
                  height: scene,
                  child: const IgnorePointer(
                    child: ExcludeSemantics(child: _ClinicScene()),
                  ),
                ),
                SafeArea(
                  child: Center(
                    child: ConstrainedBox(
                      constraints: const BoxConstraints(maxWidth: 480),
                      child: LayoutBuilder(
                        builder: (context, inner) => SingleChildScrollView(
                          physics: const ClampingScrollPhysics(),
                          padding: EdgeInsets.fromLTRB(20, 12, 20, scene),
                          child: ConstrainedBox(
                            constraints: BoxConstraints(
                                minHeight:
                                    math.max(0, inner.maxHeight - 12 - scene)),
                            child: Column(
                              mainAxisAlignment: MainAxisAlignment.center,
                              children: [
                                FadeSlideIn(
                                  child: Row(
                                    mainAxisAlignment: MainAxisAlignment.center,
                                    children: [
                                      AppLogo(size: tight ? 36 : 44),
                                      const SizedBox(width: 8),
                                      const Text(
                                        AppConfig.appName,
                                        style: TextStyle(
                                            fontSize: 19,
                                            fontWeight: FontWeight.w700,
                                            color: AppTheme.ink),
                                      ),
                                    ],
                                  ),
                                ),
                                SizedBox(height: tight ? 16 : 30),
                                FadeSlideIn(
                                  delay: const Duration(milliseconds: 80),
                                  child: Column(
                                    children: [
                                      Text(
                                        'Choose Your Login',
                                        textAlign: TextAlign.center,
                                        style: Theme.of(context)
                                            .textTheme
                                            .headlineSmall
                                            ?.copyWith(
                                                fontWeight: FontWeight.w700),
                                      ),
                                      const SizedBox(height: 4),
                                      const Text(
                                        'Select your role to continue',
                                        textAlign: TextAlign.center,
                                        style: TextStyle(
                                            fontSize: 13,
                                            color: AppTheme.inkSoft),
                                      ),
                                    ],
                                  ),
                                ),
                                SizedBox(height: tight ? 14 : 22),
                                if (expired) ...[
                                  const NoticeBanner(
                                    icon: Icons.lock_clock_rounded,
                                    message:
                                        'Your session has expired. Sign in again.',
                                  ),
                                  const SizedBox(height: 16),
                                ],
                                const FadeSlideIn(
                                  delay: Duration(milliseconds: 160),
                                  child: _RoleCard(
                                    role: UserRole.patient,
                                    title: 'Patient Login',
                                    subtitle: 'Book appointments, consult & more',
                                    icon: Icons.person_outline_rounded,
                                    tint: Color(0xFFDDF5EE),
                                    iconColor: Color(0xFF0B7F76),
                                  ),
                                ),
                                const SizedBox(height: 12),
                                const FadeSlideIn(
                                  delay: Duration(milliseconds: 240),
                                  child: _RoleCard(
                                    role: UserRole.doctor,
                                    title: 'Doctor Login',
                                    subtitle: 'Manage appointments & patients',
                                    icon: Icons.medical_services_outlined,
                                    tint: Color(0xFFECE9FB),
                                    iconColor: Color(0xFF6A4AE4),
                                  ),
                                ),
                                SizedBox(height: tight ? denseGap : gap),
                                Wrap(
                                  alignment: WrapAlignment.center,
                                  children: [
                                    TextButton(
                                        style: tight ? denseText : null,
                                        onPressed: () =>
                                            context.push(Routes.terms),
                                        child: const Text('Terms')),
                                    TextButton(
                                        style: tight ? denseText : null,
                                        onPressed: () =>
                                            context.push(Routes.privacy),
                                        child: const Text('Privacy')),
                                  ],
                                ),
                                Text(
                                  tight
                                      ? 'Not an emergency service. In an emergency, call your local emergency number.'
                                      : 'Not an emergency service.\nIn an emergency, call your local emergency number.',
                                  textAlign: TextAlign.center,
                                  style: const TextStyle(
                                      color: AppTheme.inkMuted, fontSize: 11.5),
                                ),
                              ],
                            ),
                          ),
                        ),
                      ),
                    ),
                  ),
                ),
              ],
            );
          },
        ),
      ),
    );
  }
}

class _RoleCard extends StatelessWidget {
  const _RoleCard({
    required this.role,
    required this.title,
    required this.subtitle,
    required this.icon,
    required this.tint,
    required this.iconColor,
  });

  final UserRole role;
  final String title;
  final String subtitle;
  final IconData icon;
  final Color tint;
  final Color iconColor;

  @override
  Widget build(BuildContext context) {
    // Narrow phones (320 dp): a smaller badge and no trailing arrow, so the subtitle keeps two lines instead of three.
    final narrow = MediaQuery.sizeOf(context).width < 340;
    return Semantics(
        button: true,
        label: '$title. $subtitle',
        excludeSemantics: true,
        child: SectionCard(
          key: Key('role-${role.name}'),
          tint: tint,
          onTap: () => context.push(Routes.signInFor(role)),
          padding: EdgeInsets.symmetric(horizontal: narrow ? 12 : 14, vertical: narrow ? 10 : 14),
          child: Row(
            children: [
              Container(
                width: narrow ? 44 : 52,
                height: narrow ? 44 : 52,
                decoration: const BoxDecoration(
                    color: Colors.white, shape: BoxShape.circle),
                child: Icon(icon, color: iconColor, size: 28),
              ),
              SizedBox(width: narrow ? 10 : 14),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(title,
                        style: const TextStyle(
                            fontSize: 14, fontWeight: FontWeight.w600)),
                    const SizedBox(height: 2),
                    Text(subtitle,
                        style: const TextStyle(
                            fontSize: 12, color: AppTheme.inkSoft)),
                  ],
                ),
              ),
              if (!narrow)
              Container(
                width: 34,
                height: 34,
                decoration: BoxDecoration(
                  color: Colors.white.withValues(alpha: 0.8),
                  shape: BoxShape.circle,
                ),
                child: Icon(Icons.arrow_forward_rounded,
                    color: iconColor, size: 20),
              ),
            ],
          ),
        ),
      );
  }
}

/// A small clinic drawn from shapes (no image assets to load): a hospital building with a cross sign, two trees
/// and a pale ground, as on the approved mockup.
class _ClinicScene extends StatelessWidget {
  const _ClinicScene();

  @override
  Widget build(BuildContext context) =>
      const CustomPaint(painter: _ClinicPainter());
}

class _ClinicPainter extends CustomPainter {
  const _ClinicPainter();

  @override
  void paint(Canvas canvas, Size s) {
    final w = s.width;
    final h = s.height;
    Paint fill(Color c) => Paint()..color = c;

    // Ground.
    canvas.drawRRect(
      RRect.fromLTRBAndCorners(0, h * 0.78, w, h,
          topLeft: const Radius.circular(40), topRight: const Radius.circular(40)),
      fill(const Color(0xFFD7EFEA)),
    );

    // Building: a wide base and a taller centre block.
    final cx = w / 2;
    final baseW = (w * 0.62).clamp(200.0, 340.0);
    final baseTop = h * 0.42;
    final base = RRect.fromLTRBR(
        cx - baseW / 2, baseTop, cx + baseW / 2, h * 0.84, const Radius.circular(8));
    canvas.drawRRect(base, fill(const Color(0xFFFFFFFF)));
    canvas.drawRRect(base,
        Paint()..style = PaintingStyle.stroke..strokeWidth = 1.2..color = const Color(0xFFBFDCD8));
    final towerW = baseW * 0.34;
    final tower = RRect.fromLTRBR(
        cx - towerW / 2, h * 0.14, cx + towerW / 2, h * 0.84, const Radius.circular(8));
    canvas.drawRRect(tower, fill(const Color(0xFFE9F6F4)));
    canvas.drawRRect(tower,
        Paint()..style = PaintingStyle.stroke..strokeWidth = 1.2..color = const Color(0xFFBFDCD8));

    // Teal roof band and the cross sign.
    canvas.drawRRect(
      RRect.fromLTRBR(cx - baseW / 2 - 4, baseTop - 8, cx + baseW / 2 + 4, baseTop,
          const Radius.circular(4)),
      fill(AppTheme.brand),
    );
    final sign = Offset(cx, h * 0.27);
    canvas.drawCircle(sign, 15, fill(AppTheme.brand));
    final cross = Paint()
      ..color = Colors.white
      ..strokeWidth = 5
      ..strokeCap = StrokeCap.round;
    canvas.drawLine(sign.translate(-7, 0), sign.translate(7, 0), cross);
    canvas.drawLine(sign.translate(0, -7), sign.translate(0, 7), cross);

    // Windows.
    final win = fill(const Color(0xFFBFE3F2));
    for (var r = 0; r < 2; r++) {
      for (var c = 0; c < 3; c++) {
        final x = cx - baseW / 2 + 16 + c * 22.0;
        final y = baseTop + 12 + r * 22.0;
        canvas.drawRRect(RRect.fromLTRBR(x, y, x + 14, y + 14, const Radius.circular(3)), win);
        canvas.drawRRect(
            RRect.fromLTRBR(cx + baseW / 2 - 16 - 14 - c * 22.0, y,
                cx + baseW / 2 - 16 - c * 22.0, y + 14, const Radius.circular(3)),
            win);
      }
    }
    for (var r = 0; r < 3; r++) {
      final y = h * 0.4 + r * 20.0;
      canvas.drawRRect(
          RRect.fromLTRBR(cx - 7, y, cx + 7, y + 13, const Radius.circular(3)), win);
    }
    // Door.
    canvas.drawRRect(
      RRect.fromLTRBAndCorners(cx - 13, h * 0.64, cx + 13, h * 0.84,
          topLeft: const Radius.circular(10), topRight: const Radius.circular(10)),
      fill(AppTheme.brandMid),
    );

    // Trees.
    void tree(double x, double scale) {
      canvas.drawRRect(
        RRect.fromLTRBR(x - 3 * scale, h * 0.66, x + 3 * scale, h * 0.86, const Radius.circular(2)),
        fill(const Color(0xFF8A6A4F)),
      );
      canvas.drawCircle(Offset(x, h * 0.58), 22 * scale, fill(const Color(0xFF4CAF7A)));
      canvas.drawCircle(Offset(x - 14 * scale, h * 0.65), 15 * scale, fill(const Color(0xFF63C08B)));
      canvas.drawCircle(Offset(x + 14 * scale, h * 0.65), 15 * scale, fill(const Color(0xFF63C08B)));
    }

    tree(cx - baseW / 2 - 34, 1.0);
    tree(cx + baseW / 2 + 34, 1.0);
    tree(cx - baseW / 2 - 78, 0.7);
    tree(cx + baseW / 2 + 78, 0.7);
  }

  @override
  bool shouldRepaint(_ClinicPainter old) => false;
}
