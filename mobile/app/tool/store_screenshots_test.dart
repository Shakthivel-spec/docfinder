// Renders the REAL app screens (the app's own widgets, bundled fonts and Material icons) with SAMPLE data into 1080x1920 PNGs
// for the Google Play listing. They are renders from the Flutter test renderer, not captures from a physical phone.
//
//   flutter test tool/store_screenshots_test.dart            (writes build/store_screenshots/*.png)
//
// Names and numbers below are made up. Nothing here talks to a network.
import 'dart:io';
import 'dart:ui' as ui;

import 'package:doctor_app/core/providers.dart';
import 'package:doctor_app/router.dart';
import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart' show RepaintBoundary, Scrollable;
import 'package:flutter/rendering.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';

import '../test/support/harness.dart';
import '../test/support/load_fonts.dart';

const outDir = 'build/store_screenshots';

ApiClient _client() => ApiClient(baseUrl: 'https://test.invalid', tokenProvider: () async => null);

// --- sample data -----------------------------------------------------------------------------------------------------

const _specialties = [
  {'id': 1, 'name': 'General Medicine', 'icon': 'stethoscope', 'doctors_count': 2},
  {'id': 2, 'name': 'Cardiology', 'icon': 'heart', 'doctors_count': 1},
  {'id': 3, 'name': 'Dermatology', 'icon': 'sparkles', 'doctors_count': 1},
  {'id': 4, 'name': 'Pediatrics', 'icon': 'baby', 'doctors_count': 1},
  {'id': 5, 'name': 'Neurology', 'icon': 'brain', 'doctors_count': 1},
  {'id': 6, 'name': 'Orthopedics', 'icon': 'activity', 'doctors_count': 1},
];

Map<String, dynamic> _doctor(int id, String name, int specialty, String spec, int years, int fee, String quals) => {
  'id': id,
  'name': name,
  'display_name': name,
  'qualifications': quals,
  'experience_years': years,
  'consultation_fee': fee,
  'currency': 'INR',
  'duration_minutes': 30,
  'bio': 'Sees patients by video. Listens first, explains clearly and follows up after the consultation.',
  'consultation_modes': [
    {'value': 'video', 'label': 'Video consultation'},
  ],
  'specialty': {'id': specialty, 'name': spec},
  'hospital': {'id': 1, 'name': 'Engal Doctor Clinic'},
};

final _doctors = [
  _doctor(1, 'Dr. Asha Menon', 1, 'General Medicine', 9, 600, 'MBBS, MD'),
  _doctor(2, 'Dr. Karthik Raja', 2, 'Cardiology', 14, 900, 'MBBS, DM Cardiology'),
  _doctor(3, 'Dr. Meera Nair', 3, 'Dermatology', 7, 700, 'MBBS, MD Dermatology'),
  _doctor(4, 'Dr. Rohan Iyer', 4, 'Pediatrics', 11, 650, 'MBBS, DCH'),
  _doctor(5, 'Dr. Anitha Krishnan', 5, 'Neurology', 12, 1000, 'MBBS, DM Neurology'),
];

class _RichCatalog extends CatalogRepository {
  _RichCatalog() : super(_client());

  @override
  Future<List<Specialty>> specialties() async => _specialties.map(Specialty.fromJson).toList();

  @override
  Future<Paged<Doctor>> doctors({
    String? query,
    int? specialtyId,
    int? hospitalId,
    String? mode,
    int? feeMax,
    String sort = 'name',
    int page = 1,
    int perPage = 12,
  }) async {
    final list = _doctors
        .where((d) => specialtyId == null || (d['specialty'] as Map)['id'] == specialtyId)
        .map(Doctor.fromJson)
        .toList();
    return Paged(items: list, currentPage: 1, lastPage: 1, total: list.length);
  }

  @override
  Future<Doctor> doctor(int id) async => Doctor.fromJson(_doctors.firstWhere((d) => d['id'] == id));

  @override
  Future<List<AvailableDate>> dates(int doctorId) async {
    const names = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
    final now = DateTime.now();
    return [
      for (var i = 0; i < 7; i++)
        AvailableDate(
          date: _ymd(now.add(Duration(days: i))),
          weekday: names[now.add(Duration(days: i)).weekday - 1],
          availableSlots: 8 - (i % 3),
        ),
    ];
  }

  @override
  Future<SlotsResult> slots(int doctorId, String date) async {
    final p = date.split('-').map(int.parse).toList();
    const times = [(9, 0), (9, 30), (10, 0), (10, 30), (11, 0), (11, 30), (16, 0), (16, 30), (17, 0)];
    final slots = <Slot>[];
    for (final (h, m) in times) {
      // IST (UTC+05:30) wall clock -> UTC instants.
      final start = DateTime.utc(p[0], p[1], p[2], h, m).subtract(const Duration(hours: 5, minutes: 30));
      final h12 = h > 12 ? h - 12 : h;
      slots.add(Slot(
        startsAt: start,
        endsAt: start.add(const Duration(minutes: 30)),
        label: '$h12:${m.toString().padLeft(2, '0')} ${h >= 12 ? 'PM' : 'AM'}',
        startLocal: '${h.toString().padLeft(2, '0')}:${m.toString().padLeft(2, '0')}',
        state: (h == 10 && m == 30) ? SlotState.booked : SlotState.available,
      ));
    }
    return SlotsResult(slots: slots, timezone: 'Asia/Kolkata', durationMinutes: 30);
  }
}

String _ymd(DateTime d) => '${d.year}-${d.month.toString().padLeft(2, '0')}-${d.day.toString().padLeft(2, '0')}';

/// An appointment [dayOffset] days from today at [h]:[m] IST.
Map<String, dynamic> _appt(int id, int dayOffset, int h, int m, {String doctor = 'Dr. Asha Menon', String spec = 'General Medicine', String patient = 'Priya Sharma', int fee = 600}) {
  // The day is counted in IST, the platform timezone the app shows.
  final ist = DateTime.now().toUtc().add(const Duration(hours: 5, minutes: 30)).add(Duration(days: dayOffset));
  final start = DateTime.utc(ist.year, ist.month, ist.day, h, m).subtract(const Duration(hours: 5, minutes: 30));
  return {
    ...appointmentJson(id: id, doctor: doctor, patient: patient),
    'reference': 'DA-${(1000 + id)}',
    'starts_at': start.toIso8601String(),
    'ends_at': start.add(const Duration(minutes: 30)).toIso8601String(),
    'fee_amount': fee,
    'payment_status': {'value': 'paid', 'label': 'Paid'},
    'doctor': {'id': 1, 'name': doctor, 'specialty': spec},
  };
}

class _RichAppointments extends PatientAppointmentRepository {
  _RichAppointments() : super(_client());

  final _items = [
    _appt(11, 1, 10, 0),
    _appt(12, 3, 16, 30, doctor: 'Dr. Karthik Raja', spec: 'Cardiology', fee: 900),
    _appt(13, 6, 11, 0, doctor: 'Dr. Meera Nair', spec: 'Dermatology', fee: 700),
  ];

  @override
  Future<Paged<Appointment>> list({AppointmentScope scope = AppointmentScope.upcoming, int page = 1}) async => Paged(
    items: _items.map(Appointment.fromJson).toList(),
    currentPage: 1,
    lastPage: 1,
    total: _items.length,
  );

  @override
  Future<Appointment> detail(int id) async => Appointment.fromJson(_items.firstWhere((a) => a['id'] == id, orElse: () => _items.first));
}

class _RichPortal extends DoctorPortalRepository {
  _RichPortal() : super(_client());

  final _today = [
    _appt(21, 0, 10, 0, patient: 'Priya Sharma'),
    _appt(22, 0, 11, 30, patient: 'Arjun Das'),
    _appt(23, 0, 15, 0, patient: 'Kavya Nair'),
  ];

  @override
  Future<Appointment> appointment(int id) async => Appointment.fromJson(_today.firstWhere((a) => a['id'] == id, orElse: () => _today.first));

  @override
  Future<DoctorDashboard> dashboard() async => DoctorDashboard(
    todayCount: 3,
    upcomingCount: 9,
    completedCount: 42,
    today: _today.map(Appointment.fromJson).toList(),
    next: Appointment.fromJson(_today.first),
  );

  @override
  Future<Paged<Appointment>> appointments({DoctorScope scope = DoctorScope.upcoming, String? date, int page = 1}) async => Paged(
    items: _today.map(Appointment.fromJson).toList(),
    currentPage: 1,
    lastPage: 1,
    total: _today.length,
  );
}

// --- rendering -------------------------------------------------------------------------------------------------------

Future<void> _loadIcons() async {
  final root = Platform.environment['FLUTTER_ROOT'] ?? 'C:/Users/User/dev/flutter';
  final file = File('$root/bin/cache/artifacts/material_fonts/MaterialIcons-Regular.otf');
  if (!file.existsSync()) return;
  final loader = FontLoader('MaterialIcons')..addFont(Future.value(ByteData.sublistView(file.readAsBytesSync())));
  await loader.load();
}

Future<void> _shot(WidgetTester tester, String name) async {
  // Let the bundled photos decode (they use real async decoding), then settle.
  await tester.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 1200)));
  await tester.pumpAndSettle();
  final boundaries = find
      .byType(RepaintBoundary)
      .evaluate()
      .map((e) => e.renderObject)
      .whereType<RenderRepaintBoundary>()
      .toList()
    ..sort((a, b) => (b.size.width * b.size.height).compareTo(a.size.width * a.size.height));
  await tester.runAsync(() async {
    final image = await boundaries.first.toImage(pixelRatio: 3.0);
    final data = await image.toByteData(format: ui.ImageByteFormat.png);
    final out = File('$outDir/$name.png')..createSync(recursive: true);
    out.writeAsBytesSync(data!.buffer.asUint8List());
  });
}

void _phone(WidgetTester tester) {
  tester.view.physicalSize = const Size(1080, 1920);
  tester.view.devicePixelRatio = 3;
  addTearDown(tester.view.reset);
}

/// Opens the app signed in as [role] (or signed out when [role] is null), goes to [route] and writes [name].png.
void _screen(String name, {String? role = 'patient', String? route, double scrollBy = 0}) {
  testWidgets('store screenshot: $name', (tester) async {
    await loadAppFonts();
    await _loadIcons();
    _phone(tester);
    final app = TestApp(
      token: role == null ? null : 'stored',
      overrides: [
        catalogRepositoryProvider.overrideWithValue(_RichCatalog()),
        patientAppointmentsProvider.overrideWithValue(_RichAppointments()),
        doctorPortalProvider.overrideWithValue(_RichPortal()),
      ],
    );
    if (role == 'doctor') app.auth.onMe = () async => AppUser.fromJson(userJson(role: 'doctor', name: 'Dr. Asha Menon'));
    await app.pump(tester);
    if (route != null) {
      app.container.read(routerProvider).go(route);
      await tester.pumpAndSettle();
    }
    if (scrollBy != 0) {
      await tester.drag(find.byType(Scrollable).first, Offset(0, -scrollBy));
      await tester.pumpAndSettle();
    }
    await _shot(tester, name);
  });
}

void main() {
  _screen('1-choose-login', role: null);
  _screen('2-patient-home');
  _screen('3-find-a-doctor', route: '/patient/doctors');
  _screen('4-doctor-profile', route: '/patient/doctor/1', scrollBy: 380);
  _screen('5-my-appointments', route: '/patient/appointments');
  _screen('6-appointment-details', route: '/patient/appointment/11');
  _screen('7-doctor-schedule', role: 'doctor', route: '/doctor/schedule');
  _screen('8-doctor-today', role: 'doctor');
}
