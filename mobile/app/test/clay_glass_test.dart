import 'package:doctor_app/core/theme.dart';
import 'package:doctor_app/core/widgets.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

Widget _host(Widget child) => MaterialApp(
      theme: AppTheme.light(),
      home: Scaffold(body: Center(child: child)),
    );

void main() {
  tearDown(() {
    TestWidgetsFlutterBinding.ensureInitialized();
  });

  group('FloatingBadge', () {
    testWidgets('floats up and down when motion is allowed', (tester) async {
      await tester.pumpWidget(_host(const FloatingBadge(
          child: SizedBox(key: Key('b'), width: 20, height: 20))));
      final start = tester.getTopLeft(find.byKey(const Key('b'))).dy;
      await tester.pump(
          const Duration(milliseconds: 4000)); // one full 4 s leg: at the top
      final top = tester.getTopLeft(find.byKey(const Key('b'))).dy;
      expect(top, lessThan(start), reason: 'moved up');
      expect(start - top, inInclusiveRange(6, 10),
          reason: 'default travel is 6-10 px');
      expect(tester.hasRunningAnimations, isTrue);
    });

    testWidgets('with reduced motion it stays still and runs no animation',
        (tester) async {
      tester.platformDispatcher.accessibilityFeaturesTestValue =
          const FakeAccessibilityFeatures(disableAnimations: true);
      addTearDown(
          tester.platformDispatcher.clearAccessibilityFeaturesTestValue);

      await tester.pumpWidget(_host(const FloatingBadge(
          child: SizedBox(key: Key('b'), width: 20, height: 20))));
      final start = tester.getTopLeft(find.byKey(const Key('b'))).dy;
      await tester.pump(const Duration(milliseconds: 2000));
      expect(tester.getTopLeft(find.byKey(const Key('b'))).dy, start);
      expect(tester.hasRunningAnimations, isFalse);
      // pumpAndSettle would time out if a looping animation were still running.
      await tester.pumpAndSettle();
    });

    testWidgets(
        'turning reduced motion on later stops an animation that was running',
        (tester) async {
      await tester.pumpWidget(
          _host(const FloatingBadge(child: SizedBox(width: 20, height: 20))));
      await tester.pump(const Duration(milliseconds: 500));
      expect(tester.hasRunningAnimations, isTrue);

      tester.platformDispatcher.accessibilityFeaturesTestValue =
          const FakeAccessibilityFeatures(disableAnimations: true);
      addTearDown(
          tester.platformDispatcher.clearAccessibilityFeaturesTestValue);
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 100));
      expect(tester.hasRunningAnimations, isFalse);
    });
  });

  group('FadeSlideIn', () {
    testWidgets('fades and slides in once, then settles', (tester) async {
      await tester.pumpWidget(
          _host(const FadeSlideIn(child: Text('Hello', key: Key('t')))));
      final y0 = tester.getTopLeft(find.byKey(const Key('t'))).dy;
      await tester.pump(const Duration(milliseconds: 50));
      expect(tester.getTopLeft(find.byKey(const Key('t'))).dy,
          lessThanOrEqualTo(y0),
          reason: 'already moving up');
      await tester.pumpAndSettle();
      expect(y0 - tester.getTopLeft(find.byKey(const Key('t'))).dy,
          closeTo(16, 0.5),
          reason: 'slid 16 px up into place');
    });

    testWidgets('with reduced motion it is simply shown', (tester) async {
      tester.platformDispatcher.accessibilityFeaturesTestValue =
          const FakeAccessibilityFeatures(disableAnimations: true);
      addTearDown(
          tester.platformDispatcher.clearAccessibilityFeaturesTestValue);
      await tester.pumpWidget(_host(const FadeSlideIn(child: Text('Hello'))));
      expect(tester.hasRunningAnimations, isFalse);
      expect(find.text('Hello'), findsOneWidget);
    });
  });

  group('GlassPanel', () {
    testWidgets('renders its child over a blurred, translucent surface',
        (tester) async {
      await tester.pumpWidget(_host(
          const GlassPanel(padding: EdgeInsets.all(8), child: Text('Glass'))));
      expect(find.text('Glass'), findsOneWidget);
      expect(find.byType(BackdropFilter), findsOneWidget);
      final box = tester.widget<DecoratedBox>(find
          .descendant(
              of: find.byType(GlassPanel), matching: find.byType(DecoratedBox))
          .first);
      final color = (box.decoration as BoxDecoration).color!;
      expect(color.a, lessThan(1), reason: 'translucent');
      expect(color.a, greaterThan(0.5),
          reason: 'still mostly opaque so the text stays readable');
    });

    testWidgets(
        'GlassBottomBar wraps a navigation bar and still switches destinations',
        (tester) async {
      var selected = 0;
      await tester.pumpWidget(
        MaterialApp(
          theme: AppTheme.light(),
          home: StatefulBuilder(
            builder: (context, setState) => Scaffold(
              bottomNavigationBar: GlassBottomBar(
                child: NavigationBar(
                  selectedIndex: selected,
                  onDestinationSelected: (i) => setState(() => selected = i),
                  destinations: const [
                    NavigationDestination(
                        icon: Icon(Icons.home_outlined), label: 'Home'),
                    NavigationDestination(
                        icon: Icon(Icons.menu_rounded), label: 'Menu'),
                  ],
                ),
              ),
            ),
          ),
        ),
      );
      expect(find.byType(NavigationBar), findsOneWidget); // a plain white bar surface (no blur)
      await tester.tap(find.text('Menu'));
      await tester.pump();
      expect(selected, 1);
    });
  });

  group('ClayCard', () {
    testWidgets('is tappable and has the clay depth (rim + two-layer shadow)',
        (tester) async {
      var taps = 0;
      await tester.pumpWidget(
          _host(ClayCard(onTap: () => taps++, child: const Text('Card'))));
      await tester.tap(find.text('Card'));
      expect(taps, 1);
      final box = tester.widget<DecoratedBox>(find
          .descendant(
              of: find.byType(ClayCard), matching: find.byType(DecoratedBox))
          .first);
      final decoration = box.decoration as BoxDecoration;
      expect(decoration.boxShadow, AppTheme.shadowClay);
      expect(decoration.boxShadow!.length, 2,
          reason: 'a highlight and a drop shadow');
      expect((decoration.borderRadius as BorderRadius).topLeft.x,
          AppTheme.radiusCard);
    });

    testWidgets('SectionCard is a ClayCard, so every screen gets the same look',
        (tester) async {
      await tester.pumpWidget(_host(const SectionCard(child: Text('x'))));
      expect(find.byType(ClayCard), findsOneWidget);
    });
  });

  testWidgets('GradientText and SoftBackdrop render', (tester) async {
    await tester.pumpWidget(
      _host(const SoftBackdrop(
          child: Center(
              child: GradientText('Anytime', style: TextStyle(fontSize: 24))))),
    );
    expect(find.text('Anytime'), findsOneWidget);
    expect(find.byType(FloatingBadge), findsNWidgets(3),
        reason: 'three drifting blobs');
  });
}
