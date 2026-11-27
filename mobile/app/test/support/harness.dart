import 'dart:async';

import 'package:doctor_app/app.dart';
import 'package:doctor_app/core/providers.dart';
import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/widgets.dart' show Key;
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

ApiClient _dummyClient() =>
    ApiClient(baseUrl: 'https://test.invalid', tokenProvider: () async => null);

Map<String, dynamic> userJson({
  String role = 'patient',
  String name = 'Priya Sharma',
  List<String> permissions = const [],
  bool mustChange = false,
}) => {
  'id': 7,
  'name': name,
  'email': 'priya@example.com',
  'role': role,
  'status': 'active',
  'permissions': permissions,
  'must_change_password': mustChange,
};

AppUser appUser({String role = 'patient', List<String> permissions = const []}) =>
    AppUser.fromJson(userJson(role: role, permissions: permissions));

/// Scriptable stand-in for the auth endpoints. Nothing here talks to a network.
class FakeAuthRepository extends AuthRepository {
  FakeAuthRepository() : super(_dummyClient());

  Future<AppUser> Function() onMe = () async => appUser();
  Future<AuthResult> Function(String email, String password)? onLogin;

  /// The door the user picked on the role picker, as sent with the last sign-in.
  UserRole? lastRole;

  /// The two-step verification code sent with the last sign-in (null when none was).
  String? lastOtp;

  int meCalls = 0;
  int loginCalls = 0;
  int logoutCalls = 0;

  @override
  Future<AppUser> me() {
    meCalls++;
    return onMe();
  }

  @override
  Future<AuthResult> login({
    required String email,
    required String password,
    UserRole? role,
    String? otp,
    String deviceName = 'mobile',
  }) {
    loginCalls++;
    lastRole = role;
    lastOtp = otp;
    final handler = onLogin;
    if (handler == null) throw StateError('login not scripted');
    return handler(email, password);
  }

  // --- profile photo ---
  final photoUploads = <String>[];
  int photoRemovals = 0;
  Object? photoError;

  @override
  Future<AppUser> uploadPhoto(List<int> bytes, String filename) async {
    if (photoError != null) throw photoError!;
    photoUploads.add(filename);
    return AppUser.fromJson(userJson());
  }

  @override
  Future<AppUser> removePhoto() async {
    photoRemovals++;
    return AppUser.fromJson(userJson());
  }

  @override
  Future<void> logout({String? deviceToken}) async => logoutCalls++;
}

AuthResult authResult({String role = 'patient', List<String> permissions = const []}) => AuthResult.fromJson({
  'token': 'fresh-token',
  'token_type': 'Bearer',
  'user': userJson(role: role, permissions: permissions),
});

class FakeCatalog extends CatalogRepository {
  FakeCatalog() : super(_dummyClient());

  @override
  Future<List<Specialty>> specialties() async => const [];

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
  }) async => const Paged(items: [], currentPage: 1, lastPage: 1, total: 0);
}

class FakePatientAppointments extends PatientAppointmentRepository {
  FakePatientAppointments() : super(_dummyClient());

  @override
  Future<Paged<Appointment>> list({
    AppointmentScope scope = AppointmentScope.upcoming,
    int page = 1,
  }) async => const Paged(items: [], currentPage: 1, lastPage: 1, total: 0);
}

class FakeDoctorPortal extends DoctorPortalRepository {
  FakeDoctorPortal() : super(_dummyClient());

  @override
  Future<Appointment> appointment(int id) async =>
      Appointment.fromJson(appointmentJson(id: id));

  @override
  Future<DoctorDashboard> dashboard() async => const DoctorDashboard(
    todayCount: 0,
    upcomingCount: 0,
    completedCount: 0,
    today: [],
  );
}

Map<String, dynamic> appointmentJson({
  int id = 1,
  String patient = 'Priya Sharma',
  String doctor = 'Dr Asha Rao',
  String status = 'confirmed',
}) => {
  'id': id,
  'reference': 'APT-$id',
  'status': {'value': status, 'label': 'Confirmed', 'badge': 'sky'},
  'payment_status': {'value': 'not_required', 'label': 'Not required'},
  'mode': {'value': 'video', 'label': 'Video consultation'},
  'starts_at': '2026-11-05T04:30:00+00:00',
  'ends_at': '2026-11-05T05:00:00+00:00',
  'timezone': 'Asia/Kolkata',
  'duration_minutes': 30,
  'fee_amount': 500,
  'currency': 'INR',
  'reschedule_count': 0,
  'doctor': {'id': 3, 'name': doctor, 'specialty': 'Cardiology'},
  'patient': {'id': 9, 'name': patient},
};

AdminDashboard adminDashboard({
  List<String> permissions = const ['manage_appointments'],
  List<Map<String, dynamic>> upcoming = const [],
}) => AdminDashboard.fromJson({
  'stats': {
    'total': 12,
    'patients': 5,
    'active_doctors': 3,
    'invited_doctors': 1,
    'upcoming': 4,
    'today': 2,
    'completed': 6,
    'cancelled': 1,
    'no_show': 1,
  },
  'timezone': 'Asia/Kolkata',
  'permissions': permissions,
  'upcoming': upcoming,
});

class FakeAdminRepository extends AdminRepository {
  FakeAdminRepository() : super(_dummyClient());

  Future<AdminDashboard> Function() onDashboard = () async => adminDashboard();
  Future<Paged<Appointment>> Function(String? query, AppointmentStatus? status, int page)
  onAppointments = (_, __, ___) async =>
      const Paged(items: [], currentPage: 1, lastPage: 1, total: 0);

  final appointmentCalls = <({String? query, AppointmentStatus? status, int page})>[];

  @override
  Future<AdminDashboard> dashboard() => onDashboard();

  @override
  Future<Paged<Appointment>> appointments({
    String? query,
    AppointmentStatus? status,
    int page = 1,
    int perPage = 20,
  }) {
    appointmentCalls.add((query: query, status: status, page: page));
    return onAppointments(query, status, page);
  }
}

class FakeNotifications extends NotificationRepository {
  FakeNotifications({this.unread = 0}) : super(_dummyClient());

  final int unread;

  @override
  Future<NotificationPage> list({int page = 1}) async => NotificationPage(
    items: const [],
    currentPage: 1,
    lastPage: 1,
    unread: unread,
  );
}

/// Everything a test needs to boot the real app on fakes.
class TestApp {
  TestApp({
    bool onboardingDone = true,
    String? token,
    FakeAuthRepository? auth,
    this.unreadNotifications = 0,
    FakeAdminRepository? admin,
    this.overrides = const [],
  }) : prefs = MemoryAppPreferences(onboardingDone: onboardingDone),
       tokens = InMemoryTokenStore(token),
       auth = auth ?? FakeAuthRepository(),
       admin = admin ?? FakeAdminRepository();

  final MemoryAppPreferences prefs;
  final InMemoryTokenStore tokens;
  final FakeAuthRepository auth;
  final int unreadNotifications;
  final FakeAdminRepository admin;

  /// Extra provider overrides for one test (fake notes API, exporter, ...).
  final List<Override> overrides;

  late final ProviderContainer container;

  Future<void> pump(WidgetTester tester, {bool settle = true}) async {
    container = ProviderContainer(
      overrides: [
        preferencesProvider.overrideWithValue(prefs),
        tokenStoreProvider.overrideWithValue(tokens),
        authRepositoryProvider.overrideWithValue(auth),
        catalogRepositoryProvider.overrideWithValue(FakeCatalog()),
        patientAppointmentsProvider.overrideWithValue(
          FakePatientAppointments(),
        ),
        doctorPortalProvider.overrideWithValue(FakeDoctorPortal()),
        adminRepositoryProvider.overrideWithValue(admin),
        notificationRepositoryProvider.overrideWithValue(
          FakeNotifications(unread: unreadNotifications),
        ),
        ...overrides,
      ],
    );
    addTearDown(container.dispose);
    // Looped decoration (floating chips, drifting blobs) never settles, so tests run as a user with
    // "reduce motion" on would. The motion itself is covered in widgets_test.dart.
    tester.platformDispatcher.accessibilityFeaturesTestValue =
        const FakeAccessibilityFeatures(disableAnimations: true);
    addTearDown(tester.platformDispatcher.clearAccessibilityFeaturesTestValue);
    await tester.pumpWidget(
      UncontrolledProviderScope(
        container: container,
        child: const DoctorApp(),
      ),
    );
    if (settle) {
      await tester.pumpAndSettle();
    } else {
      await tester.pump(const Duration(milliseconds: 600));
    }
  }
}

/// From the "Choose Your Login" picker, opens the credentials form for [role] by tapping its card.
Future<void> openRoleLogin(WidgetTester tester, UserRole role) async {
  await tester.tap(find.byKey(Key('role-${role.name}')));
  await tester.pumpAndSettle();
}

/// A future the test completes by hand, to observe in-flight states.
Completer<T> pending<T>() => Completer<T>();
