import 'dart:async';

import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import 'app_config.dart';
import 'secure_note_draft_store.dart';
import 'secure_token_store.dart';

final tokenStoreProvider = Provider<TokenStore>((_) => SecureTokenStore());

/// Supplied in main() (shared_preferences) and in tests (in-memory).
final preferencesProvider = Provider<AppPreferences>(
  (_) => throw UnimplementedError('preferencesProvider must be overridden'),
);

/// Local app flags the router depends on. Notifies when the onboarding flag changes so the router
/// re-evaluates its redirect.
class AppFlags extends ChangeNotifier {
  AppFlags(this._prefs);

  final AppPreferences _prefs;

  bool get onboardingDone => _prefs.onboardingDone;

  /// Finishing or skipping the intro. Persisted, so it is never shown again, not even after sign-out.
  Future<void> completeOnboarding() async {
    if (_prefs.onboardingDone) return;
    await _prefs.setOnboardingDone(true);
    notifyListeners();
  }
}

final appFlagsProvider = ChangeNotifierProvider<AppFlags>(
  (ref) => AppFlags(ref.watch(preferencesProvider)),
);

final Provider<ApiClient> apiClientProvider = Provider<ApiClient>((ref) {
  final store = ref.watch(tokenStoreProvider);
  final api = ApiClient(
    baseUrl: AppConfig.apiBaseUrl,
    tokenProvider: store.read,
  );
  // The server rejected our token (expired, revoked, account deactivated): drop to the signed-out state.
  // Read through the container, not this provider's own ref: the session depends on this client, so a ref.read here is a
  // (debug-only) CircularDependencyError that turned an ordinary 401 at start-up into a generic error screen.
  api.onUnauthorized =
      () => unawaited(ref.container.read(sessionProvider).expire(expired: true));
  return api;
});

final Provider<AuthRepository> authRepositoryProvider =
    Provider<AuthRepository>(
  (ref) => AuthRepository(ref.watch(apiClientProvider)),
);
final catalogRepositoryProvider = Provider(
  (ref) => CatalogRepository(ref.watch(apiClientProvider)),
);
final patientAppointmentsProvider = Provider(
  (ref) => PatientAppointmentRepository(ref.watch(apiClientProvider)),
);
final adminRepositoryProvider = Provider(
  (ref) => AdminRepository(ref.watch(apiClientProvider)),
);
final doctorPortalProvider = Provider(
  (ref) => DoctorPortalRepository(ref.watch(apiClientProvider)),
);
final videoRepositoryProvider = Provider(
  (ref) => VideoRepository(
    ref.watch(apiClientProvider),
    // Recorded per join/leave in the consultation audit trail on the server.
    clientPlatform:
        defaultTargetPlatform == TargetPlatform.iOS ? 'ios' : 'android',
  ),
);
final notificationRepositoryProvider = Provider(
  (ref) => NotificationRepository(ref.watch(apiClientProvider)),
);
final paymentRepositoryProvider = Provider(
  (ref) => PaymentRepository(ref.watch(apiClientProvider)),
);
final chatRepositoryProvider = Provider(
  (ref) => ChatRepository(ref.watch(apiClientProvider)),
);
/// The doctor's "mute message notifications" switch (and whether a call is silencing pushes right now).
final chatSettingsProvider = FutureProvider.autoDispose<ChatSettings>(
  (ref) => ref.watch(chatRepositoryProvider).settings(),
);
final overrunRepositoryProvider = Provider(
  (ref) => OverrunRepository(ref.watch(apiClientProvider)),
);

final Provider<Session> sessionProvider = Provider<Session>((ref) {
  final session = Session(
    auth: ref.watch(authRepositoryProvider),
    tokens: ref.watch(tokenStoreProvider),
  );
  ref.onDispose(() => unawaited(session.dispose()));
  return session;
});

/// Adapts [Session.changes] to a [Listenable] for go_router's `refreshListenable`.
class SessionListenable extends ChangeNotifier {
  SessionListenable(Session session) {
    _sub = session.changes.listen((_) => notifyListeners());
  }

  late final StreamSubscription<SessionState> _sub;

  @override
  void dispose() {
    unawaited(_sub.cancel());
    super.dispose();
  }
}

final sessionListenableProvider = Provider<SessionListenable>((ref) {
  final listenable = SessionListenable(ref.watch(sessionProvider));
  ref.onDispose(listenable.dispose);
  return listenable;
});

/// The signed-in user, or null. Rebuilds whenever the session changes.
final currentUserProvider = StreamProvider<AppUser?>((ref) async* {
  final session = ref.watch(sessionProvider);
  yield session.state.user;
  await for (final s in session.changes) {
    yield s.user;
  }
});

final platformConfigProvider = FutureProvider<PlatformConfig>(
  (ref) => ref.watch(catalogRepositoryProvider).config(),
);

/// Specialties change rarely, so one fetch is shared by Home, the Specialties list and the Doctors filter bar. It
/// stays cached while the app runs; when a screen starts listening again after the data is older than
/// [specialtiesTtl] it is fetched again (no timer: nothing runs while nobody is looking). A failed fetch is not
/// kept, so the next listener retries. Pull-to-refresh also invalidates it.
Duration specialtiesTtl = const Duration(minutes: 10);

final specialtiesProvider =
    FutureProvider.autoDispose<List<Specialty>>((ref) async {
  final link = ref.keepAlive();
  var fetchedAt = DateTime.now();
  ref.onResume(() {
    // A listener came back to data older than the TTL: drop it and fetch again.
    if (DateTime.now().difference(fetchedAt) > specialtiesTtl) {
      link.close();
      ref.invalidateSelf();
    }
  });
  try {
    final list = await ref.watch(catalogRepositoryProvider).specialties();
    fetchedAt = DateTime.now();
    return list;
  } catch (_) {
    link.close();
    rethrow;
  }
});

/// What the Doctors tab is showing: the committed search text, the selected speciality (null = All) and the sort.
/// This is the single source of truth. Home, the Specialties list and the filter bar all write it and the Doctors
/// screen reads it, so a filter chosen from another screen always applies, even when the URL would not change.
@immutable
class DoctorFilter {
  const DoctorFilter({this.query = '', this.specialtyId, this.sort = 'name', this.hospitalId});

  final String query;
  final int? specialtyId;
  final String sort;

  /// Step one of booking: the hospital the patient chose (null = all hospitals).
  final int? hospitalId;

  static const empty = DoctorFilter();

  bool get isActive => query.isNotEmpty || specialtyId != null || hospitalId != null;

  DoctorFilter withSpecialty(int? id) =>
      DoctorFilter(query: query, specialtyId: id, sort: sort, hospitalId: hospitalId);

  DoctorFilter withQuery(String q) =>
      DoctorFilter(query: q.trim(), specialtyId: specialtyId, sort: sort, hospitalId: hospitalId);

  DoctorFilter withSort(String s) =>
      DoctorFilter(query: query, specialtyId: specialtyId, sort: s, hospitalId: hospitalId);

  DoctorFilter withHospital(int? id) =>
      DoctorFilter(query: query, specialtyId: specialtyId, sort: sort, hospitalId: id);

  /// Identifies one result set (used to skip duplicate requests and to cache first pages).
  String get key => '${query.toLowerCase()}|${specialtyId ?? ''}|$sort|${hospitalId ?? ''}';

  @override
  bool operator ==(Object other) =>
      other is DoctorFilter &&
      other.query == query &&
      other.specialtyId == specialtyId &&
      other.sort == sort &&
      other.hospitalId == hospitalId;

  @override
  int get hashCode => Object.hash(query, specialtyId, sort, hospitalId);
}

/// Hospitals a patient can book at (hidden from the UI when there is nothing to choose between).
final hospitalsProvider = FutureProvider.autoDispose<List<Hospital>>(
  (ref) => ref.watch(catalogRepositoryProvider).hospitals(),
);

final doctorFilterProvider =
    StateProvider<DoctorFilter>((_) => DoctorFilter.empty);

final doctorProvider = FutureProvider.autoDispose.family<Doctor, int>(
  (ref, id) => ref.watch(catalogRepositoryProvider).doctor(id),
);

final patientAppointmentProvider =
    FutureProvider.autoDispose.family<Appointment, int>(
  (ref, id) => ref.watch(patientAppointmentsProvider).detail(id),
);

final doctorAppointmentProvider =
    FutureProvider.autoDispose.family<Appointment, int>(
  (ref, id) => ref.watch(doctorPortalProvider).appointment(id),
);

final adminDashboardProvider = FutureProvider.autoDispose<AdminDashboard>(
  (ref) => ref.watch(adminRepositoryProvider).dashboard(),
);

final doctorDashboardProvider = FutureProvider.autoDispose<DoctorDashboard>(
  (ref) => ref.watch(doctorPortalProvider).dashboard(),
);

final doctorAvailabilityProvider =
    FutureProvider.autoDispose<WeeklyAvailability>(
  (ref) => ref.watch(doctorPortalProvider).availability(),
);

final unreadNotificationsProvider = FutureProvider.autoDispose<int>(
  (ref) async =>
      (await ref.watch(notificationRepositoryProvider).list()).unread,
);

// --- consultation notes -----------------------------------------------------------------------------------

/// Encrypted, device-local copy of notes that have not been saved to the server yet.
final noteDraftStoreProvider = Provider<NoteDraftStore>(
  (_) => SecureNoteDraftStore(),
);

/// Notes API for the signed-in role: a doctor writes and lists their own notes, a patient reads their own.
final consultationNotesProvider = Provider<ConsultationNoteRepository>((ref) {
  final isDoctor = ref.watch(
    currentUserProvider.select((u) => u.valueOrNull?.isDoctor ?? false),
  );
  return ConsultationNoteRepository(ref.watch(apiClientProvider), isDoctor: isDoctor);
});

final consultationNoteProvider =
    FutureProvider.autoDispose.family<ConsultationNote, int>(
  (ref, id) => ref.watch(consultationNotesProvider).detail(id),
);

/// The Reports filters (period, search, sort), shared by the list and its controls.
final noteFilterProvider =
    StateProvider.autoDispose<NoteFilter>((_) => const NoteFilter());

/// The notes of one consultation (doctor side), with whether notes may be written right now.
final appointmentNoteProvider =
    FutureProvider.autoDispose.family<NoteLookup, int>(
  (ref, appointmentId) =>
      ref.watch(consultationNotesProvider).forAppointment(appointmentId),
);
