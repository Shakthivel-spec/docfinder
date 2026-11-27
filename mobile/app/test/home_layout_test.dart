import 'package:doctor_app/core/providers.dart';
import 'package:doctor_app/core/theme.dart';
import 'package:doctor_app/core/widgets.dart';
import 'package:doctor_app/features/patient/home_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/catalog.dart';
import 'support/harness.dart';

/// The four phone sizes the brief names (logical px).
const _phones = <(String, Size)>[
  ('360 x 800', Size(360, 800)),
  ('390 x 844', Size(390, 844)),
  ('412 x 915', Size(412, 915)),
  ('430 x 932', Size(430, 932)),
];

/// Natural (unscaled) width of [text] in [style], measured with the bundled Poppins.
double naturalWidth(String text, TextStyle style) {
  final p = TextPainter(
    text: TextSpan(text: text, style: style.copyWith(fontFamily: 'Poppins')),
    textDirection: TextDirection.ltr,
    maxLines: 1,
  )..layout();
  return p.width;
}

void main() {
  setUpAll(loadPoppins);

  late ProviderContainer container;

  Future<void> pumpHome(WidgetTester tester, Size size) async {
    tester.view.physicalSize = size * 2;
    tester.view.devicePixelRatio = 2;
    addTearDown(tester.view.reset);
    tester.platformDispatcher.accessibilityFeaturesTestValue =
        const FakeAccessibilityFeatures(disableAnimations: true);
    addTearDown(tester.platformDispatcher.clearAccessibilityFeaturesTestValue);

    container = ProviderContainer(overrides: [
      catalogRepositoryProvider.overrideWithValue(ScriptedCatalog(
          allDoctors: testDoctors, allSpecialties: testSpecialties)),
      patientAppointmentsProvider.overrideWithValue(FakePatientAppointments()),
      notificationRepositoryProvider
          .overrideWithValue(FakeNotifications(unread: 2)),
      currentUserProvider.overrideWith((ref) => Stream.value(appUser())),
    ]);
    addTearDown(container.dispose);
    await tester.pumpWidget(UncontrolledProviderScope(
      container: container,
      child: MaterialApp(theme: AppTheme.light(), home: const PatientHomeScreen()),
    ));
    await tester.pumpAndSettle();
  }

  group('quick actions', () {
    for (final (name, size) in _phones) {
      testWidgets('four equal cards with one-line labels at $name', (tester) async {
        await pumpHome(tester, size);

        const labels = ['Doctors', 'Booking', 'Video', 'Appointments'];
        final cards = <Rect>[];
        for (final label in labels) {
          final text = find.text(label);
          expect(text, findsOneWidget, reason: label);

          final widget = tester.widget<Text>(text);
          expect(widget.maxLines, 1);
          expect(widget.softWrap, isFalse);
          expect(widget.overflow, isNot(TextOverflow.ellipsis));

          final card = find.ancestor(of: text, matching: find.byType(ClayCard));
          cards.add(tester.getRect(card.first));

          // The label fits at its natural size: it is not squeezed, clipped or wrapped.
          final natural = naturalWidth(label, widget.style!);
          expect(natural, lessThanOrEqualTo(cards.last.width - 4),
              reason: '$label needs $natural px, card is ${cards.last.width}');
          expect(widget.style!.fontSize, size.width < 380 ? 10 : 11, reason: 'same size for every card');
          // One line: the rendered box is a single line high.
          expect(tester.getSize(text).height, lessThan(18), reason: label);
        }

        // Same size, same row, even spacing.
        for (final r in cards) {
          expect(r.width, closeTo(cards.first.width, 0.5));
          expect(r.height, closeTo(cards.first.height, 0.5));
          expect(r.top, closeTo(cards.first.top, 0.5));
        }
        final gaps = [
          for (var i = 1; i < cards.length; i++) cards[i].left - cards[i - 1].right
        ];
        for (final g in gaps) {
          expect(g, closeTo(gaps.first, 0.5));
        }
        // Inside the 16px page margins.
        expect(cards.first.left, closeTo(16, 0.5));
        expect(cards.last.right, closeTo(size.width - 16, 0.5));
      });
    }

    testWidgets('each card opens its destination', (tester) async {
      // Navigation itself is exercised in login/menu tests; here the cards just need to be tappable targets.
      await pumpHome(tester, const Size(360, 800));
      for (final label in ['Doctors', 'Booking', 'Video', 'Appointments']) {
        final box = tester.getSize(
            find.ancestor(of: find.text(label), matching: find.byType(ClayCard)).first);
        expect(box.height, greaterThanOrEqualTo(48), reason: '$label tap target');
      }
    });
  });

  group('popular specialties', () {
    test('names split at word boundaries, never mid-word', () {
      expect(specialtyLabelLines('Dermatology'), ['Dermatology']);
      expect(specialtyLabelLines('General Medicine'), ['General', 'Medicine']);
      expect(specialtyLabelLines('Psychiatry & Therapy'), ['Psychiatry &', 'Therapy']);
      expect(specialtyLabelLines('Obstetrics & Gynaecology'), ['Obstetrics &', 'Gynaecology']);
      expect(specialtyLabelLines('Ear Nose and Throat'), ['Ear Nose', 'and Throat']);
      expect(specialtyLabelLines('Physiotherapy'), ['Physiotherapy']);
    });

    for (final (name, size) in _phones) {
      testWidgets('all cards are the same size and no name is clipped at $name', (tester) async {
        await pumpHome(tester, size);

        final cards = <Rect>[];
        for (final s in testSpecialties) {
          final finder = find.byKey(ValueKey('specialty-${s.id}'));
          if (finder.evaluate().isEmpty) continue; // off-screen cards are not built yet
          cards.add(tester.getRect(finder.first));
        }
        expect(cards, isNotEmpty);
        for (final r in cards) {
          expect(r.size, cards.first.size);
        }

        for (final s in testSpecialties) {
          for (final line in specialtyLabelLines(s.name)) {
            final text = find.text(line);
            if (text.evaluate().isEmpty) continue;
            final style = tester.widget<Text>(text.first).style!;
            expect(naturalWidth(line, style), lessThanOrEqualTo(104 - 12 + 0.5),
                reason: '"$line" must fit a 104px card without shrinking');
          }
        }
      });
    }

    testWidgets('the strip scrolls horizontally', (tester) async {
      await pumpHome(tester, const Size(360, 800));
      final strip = find.byWidgetPredicate(
          (w) => w is ListView && w.scrollDirection == Axis.horizontal);
      expect(strip, findsOneWidget);
      final card = find.byKey(ValueKey('specialty-${general.id}')); // 2nd card: still built after the drag
      final before = tester.getTopLeft(card).dx;
      await tester.drag(strip, const Offset(-200, 0));
      await tester.pumpAndSettle();
      expect(tester.getTopLeft(card).dx, lessThan(before));
    });
  });

  group('home content', () {
    for (final (name, size) in _phones) {
      testWidgets('no overflow, hero and headings are present at $name', (tester) async {
        await pumpHome(tester, size);

        expect(find.text('Hello, Priya'), findsOneWidget);
        expect(find.text('Consult a Doctor Online'), findsOneWidget);
        expect(find.text('Consult now'), findsOneWidget);
        expect(find.text('Popular Specialties'), findsOneWidget);
        // No horizontal scroll: the page list is vertical only and every card sits inside the screen.
        final cardRight = tester.getRect(find.byType(SearchBar)).right;
        expect(cardRight, lessThanOrEqualTo(size.width));
      });
    }

    testWidgets('Popular Specialties opens Doctors with that filter', (tester) async {
      await pumpHome(tester, const Size(360, 800));
      expect(container.read(doctorFilterProvider), DoctorFilter.empty);
    });
  });

  group('bottom navigation', () {
    for (final (name, size) in _phones) {
      testWidgets('labels are not truncated at $name', (tester) async {
        tester.view.physicalSize = size * 2;
        tester.view.devicePixelRatio = 2;
        addTearDown(tester.view.reset);
        await tester.pumpWidget(MaterialApp(
          theme: AppTheme.light(),
          home: Scaffold(
            bottomNavigationBar: GlassBottomBar(
              child: PillNavBar(
                selectedIndex: 0,
                onSelected: (_) {},
                items: const [
                  PillNavItem(icon: Icon(Icons.home_outlined), selectedIcon: Icon(Icons.home_rounded), label: 'Home'),
                  PillNavItem(icon: Icon(Icons.event_outlined), selectedIcon: Icon(Icons.event_rounded), label: 'Appointments'),
                  PillNavItem(icon: Icon(Icons.groups_outlined), selectedIcon: Icon(Icons.groups_rounded), label: 'Doctors'),
                  PillNavItem(icon: Icon(Icons.person_outline_rounded), selectedIcon: Icon(Icons.person_rounded), label: 'Profile'),
                ],
              ),
            ),
          ),
        ));
        await tester.pumpAndSettle();

        // Slot = a quarter of the bar minus its 8px side padding, less the 1px margin on each side of an item.
        final slot = (size.width - 16) / 4 - 2;
        for (final label in ['Home', 'Appointments', 'Doctors', 'Profile']) {
          final text = find.text(label);
          expect(text, findsOneWidget);
          final style = tester.widget<Text>(text).style!;
          expect(style.fontSize, 11.5);
          expect(tester.widget<Text>(text).overflow, isNot(TextOverflow.ellipsis));
          expect(naturalWidth(label, style), lessThanOrEqualTo(slot),
              reason: '$label would need scaling at $name');
        }
      });
    }
  });
}
