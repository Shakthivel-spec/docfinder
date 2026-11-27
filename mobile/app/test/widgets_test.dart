import 'package:doctor_app/core/widgets.dart';
import 'package:doctor_app/features/shared/slot_picker.dart';
import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

Widget host(Widget child) => MaterialApp(
      home: Scaffold(body: SingleChildScrollView(child: child)),
    );

/// The empty / error states float and glow in a loop, which never settles: run as a user who turned animations off.
void _noMotion(WidgetTester tester) {
  tester.platformDispatcher.accessibilityFeaturesTestValue =
      const FakeAccessibilityFeatures(disableAnimations: true);
  addTearDown(tester.platformDispatcher.clearAccessibilityFeaturesTestValue);
}

Slot slot(int hour, SlotState state) => Slot(
      startsAt: DateTime.utc(2026, 11, 5, hour),
      endsAt: DateTime.utc(2026, 11, 5, hour, 30),
      label: '$hour:00 AM',
      state: state,
    );

Appointment appointment() => Appointment.fromJson({
      'id': 1,
      'reference': 'DA-TEST0001',
      'status': {'value': 'confirmed', 'label': 'Confirmed', 'badge': 'sky'},
      'payment_status': {'value': 'not_required', 'label': 'Not required'},
      'mode': {'value': 'video', 'label': 'Video consultation'},
      'starts_at': '2026-11-05T04:30:00+00:00',
      'ends_at': '2026-11-05T05:00:00+00:00',
      'timezone': 'Asia/Kolkata',
      'duration_minutes': 30,
      'fee_amount': 600,
      'currency': 'INR',
      'reschedule_count': 0,
      'doctor': {
        'id': 3,
        'name': 'Dr. Asha Menon',
        'specialty': 'General Medicine',
      },
    });

void main() {
  testWidgets('StatusBadge shows the label', (tester) async {
    await tester.pumpWidget(
      host(const StatusBadge(label: 'Confirmed', badge: 'sky')),
    );
    expect(find.text('Confirmed'), findsOneWidget);
  });

  testWidgets('ErrorState offers a retry and shows the server message', (
    tester,
  ) async {
    var retried = 0;
    await tester.pumpWidget(
      host(
        SizedBox(
          height: 500,
          child: ErrorState(
            error: const ApiException(
              statusCode: 500,
              message: 'The server had a problem.',
            ),
            onRetry: () => retried++,
          ),
        ),
      ),
    );

    expect(find.text('The server had a problem.'), findsOneWidget);
    await tester.tap(find.text('Try again'));
    expect(retried, 1);
  });

  testWidgets('ErrorState distinguishes being offline', (tester) async {
    await tester.pumpWidget(
      host(
        SizedBox(
          height: 500,
          child: ErrorState(
            error: const ApiException.network(),
            onRetry: () {},
          ),
        ),
      ),
    );
    expect(find.text('You appear to be offline'), findsOneWidget);
  });

  testWidgets('AppointmentTile shows the doctor, status and opens on tap', (
    tester,
  ) async {
    var opened = false;
    await tester.pumpWidget(
      host(
        AppointmentTile(appointment: appointment(), onTap: () => opened = true),
      ),
    );

    expect(find.text('Dr. Asha Menon'), findsOneWidget);
    expect(find.text('Confirmed'), findsOneWidget);
    await tester.tap(find.byType(AppointmentTile));
    expect(opened, isTrue);
  });

  testWidgets(
    'SlotPicker: only available slots can be selected; booked ones are inert',
    (tester) async {
      Slot? chosen;
      await tester.pumpWidget(
        host(
          SlotPicker(
            loadDates: () async => const [
              AvailableDate(
                date: '2026-11-05',
                weekday: 'Thu',
                availableSlots: 1,
              ),
            ],
            loadSlots: (_) async => SlotsResult(
              slots: [slot(9, SlotState.available), slot(10, SlotState.booked)],
              timezone: 'Asia/Kolkata',
              durationMinutes: 30,
            ),
            onChanged: (s) => chosen = s,
          ),
        ),
      );
      await tester.pumpAndSettle();

      expect(find.text('Times in Asia/Kolkata'), findsOneWidget);

      await tester.tap(find.text('10:00 AM')); // booked
      await tester.pump();
      expect(chosen, isNull);

      await tester.tap(find.text('9:00 AM')); // available
      await tester.pump();
      expect(chosen?.label, '9:00 AM');

      await tester.tap(
        find.text('9:00 AM'),
      ); // tapping again clears the selection
      await tester.pump();
      expect(chosen, isNull);
    },
  );

  testWidgets('SlotPicker hides past / unavailable times and keeps booked ones', (tester) async {
    await tester.pumpWidget(
      host(
        SlotPicker(
          loadDates: () async => const [
            AvailableDate(date: '2026-11-05', weekday: 'Thu', availableSlots: 1),
          ],
          loadSlots: (_) async => SlotsResult(
            slots: [
              slot(0, SlotState.unavailable), // already past
              slot(1, SlotState.unavailable),
              slot(9, SlotState.booked),
              slot(10, SlotState.available),
            ],
            timezone: 'Asia/Kolkata',
            durationMinutes: 30,
          ),
          onChanged: (_) {},
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('0:00 AM'), findsNothing);
    expect(find.text('1:00 AM'), findsNothing);
    expect(find.text('9:00 AM'), findsOneWidget); // booked: shown, disabled
    expect(find.text('10:00 AM'), findsOneWidget);
  });

  testWidgets('SlotPicker: a day whose times are all past says nothing is left', (tester) async {
    await tester.pumpWidget(
      host(
        SlotPicker(
          loadDates: () async => const [
            AvailableDate(date: '2026-11-05', weekday: 'Thu', availableSlots: 0),
          ],
          loadSlots: (_) async => SlotsResult(
            slots: [slot(0, SlotState.unavailable), slot(1, SlotState.unavailable)],
            timezone: 'Asia/Kolkata',
            durationMinutes: 30,
          ),
          onChanged: (_) {},
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('No times left on this date.'), findsOneWidget);
    expect(find.text('0:00 AM'), findsNothing);
  });

  testWidgets('SlotPicker: time chips sit side by side instead of one per row',
      (
    tester,
  ) async {
    await tester.pumpWidget(
      host(
        SlotPicker(
          loadDates: () async => const [
            AvailableDate(
                date: '2026-11-05', weekday: 'Thu', availableSlots: 3),
          ],
          loadSlots: (_) async => SlotsResult(
            slots: [
              slot(9, SlotState.available),
              slot(10, SlotState.available),
              slot(11, SlotState.available),
            ],
            timezone: 'Asia/Kolkata',
            durationMinutes: 30,
          ),
          onChanged: (_) {},
        ),
      ),
    );
    await tester.pumpAndSettle();

    final first = tester.getRect(find.text('9:00 AM'));
    final second = tester.getRect(find.text('10:00 AM'));
    // A Container with `alignment` once made every chip full width, stacking them in a long column.
    expect(second.top, first.top, reason: 'two chips share the first row');
    expect(second.left, greaterThan(first.right));
    final screen =
        tester.view.physicalSize.width / tester.view.devicePixelRatio;
    expect(first.width, lessThan(screen / 2));
  });

  testWidgets('SlotPicker shows an empty state when there is no availability', (
    tester,
  ) async {
    _noMotion(tester);
    await tester.pumpWidget(
      host(
        SizedBox(
          height: 600,
          child: SlotPicker(
            loadDates: () async => const [],
            loadSlots: (_) async => throw StateError('unused'),
            onChanged: (_) {},
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('No availability right now'), findsOneWidget);
  });

  testWidgets('SlotPicker surfaces a load failure with retry', (tester) async {
    _noMotion(tester);
    var calls = 0;
    await tester.pumpWidget(
      host(
        SizedBox(
          height: 600,
          child: SlotPicker(
            loadDates: () async {
              calls++;
              throw const ApiException.network();
            },
            loadSlots: (_) async => throw StateError('unused'),
            onChanged: (_) {},
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Try again'), findsOneWidget);
    await tester.tap(find.text('Try again'));
    await tester.pumpAndSettle();
    expect(calls, 2);
  });
}
