import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import 'core/providers.dart';
import 'features/admin/admin_appointments_screen.dart';
import 'features/admin/admin_dashboard_screen.dart';
import 'features/admin/admin_menu_screen.dart';
import 'features/admin/admin_shell.dart';
import 'features/auth/change_password_screen.dart';
import 'features/auth/forgot_password_screen.dart';
import 'features/auth/legal_screen.dart';
import 'features/auth/reset_password_screen.dart';
import 'features/auth/role_picker_screen.dart';
import 'features/auth/sign_in_screen.dart';
import 'features/auth/sign_up_screen.dart';
import 'features/auth/splash_screen.dart';
import 'features/auth/onboarding_screen.dart';
import 'features/doctor/availability_screen.dart';
import 'features/doctor/dashboard_screen.dart';
import 'features/doctor/doctor_appointment_screen.dart';
import 'features/doctor/doctor_profile_screen.dart';
import 'features/doctor/doctor_shell.dart';
import 'features/doctor/menu_screen.dart';
import 'features/doctor/schedule_screen.dart';
import 'features/chat/chat_list_screen.dart';
import 'features/chat/chat_screen.dart';
import 'features/patient/appointment_detail_screen.dart';
import 'features/payment/payment_screen.dart';
import 'features/patient/appointments_screen.dart';
import 'features/patient/booking_review_screen.dart';
import 'features/patient/booking_success_screen.dart';
import 'features/patient/doctor_profile_screen.dart';
import 'features/patient/doctor_search_screen.dart';
import 'features/patient/home_screen.dart';
import 'features/patient/menu_screen.dart';
import 'features/patient/patient_shell.dart';
import 'features/patient/profile_screen.dart';
import 'features/patient/reschedule_screen.dart';
import 'features/patient/specialties_screen.dart';
import 'features/shared/notifications_screen.dart';
import 'features/support/support_screens.dart';
import 'features/reports/note_detail_screen.dart';
import 'features/reports/reports_screen.dart';
import 'features/video/video_room_screen.dart';

final _rootKey = GlobalKey<NavigatorState>(debugLabel: 'root');

int _id(GoRouterState state) => int.parse(state.pathParameters['id']!);

/// The roles that can sign in from the mobile app. Administrators use the web console only: there is no admin
/// door in the app, and a stale `/sign-in/admin` link is sent back to the picker like any unknown role.
const _mobileSignInRoles = {UserRole.patient, UserRole.doctor};

/// The `:role` in `/sign-in/:role`, or null when it is not a role that may sign in from the app.
UserRole? _roleParam(GoRouterState state) {
  final name = state.pathParameters['role'];
  for (final r in _mobileSignInRoles) {
    if (r.name == name) return r;
  }
  return null;
}

/// Role-aware navigation. Which screens a user can reach is decided by [guardLocation] from the role the
/// SERVER issued; hiding screens is only a convenience, every API call is authorised again server-side.
final routerProvider = Provider<GoRouter>((ref) {
  final session = ref.watch(sessionProvider);
  final flags = ref.read(appFlagsProvider);

  return GoRouter(
    navigatorKey: _rootKey,
    initialLocation: Routes.splash,
    refreshListenable: Listenable.merge([
      ref.watch(sessionListenableProvider),
      flags,
    ]),
    redirect: (context, state) => guardLocation(
      session.state,
      state.matchedLocation,
      onboardingDone: flags.onboardingDone,
    ),
    routes: [
      GoRoute(path: Routes.splash, builder: (_, __) => const SplashScreen()),
      GoRoute(
        path: Routes.onboarding,
        builder: (_, __) => const OnboardingScreen(),
      ),
      // Replay from Settings: same slides, leaves with a plain pop.
      GoRoute(
        path: Routes.tour,
        parentNavigatorKey: _rootKey,
        builder: (_, __) => const OnboardingScreen(replay: true),
      ),
      GoRoute(
          path: Routes.signIn, builder: (_, __) => const RolePickerScreen()),
      GoRoute(
        path: '${Routes.signIn}/:role',
        // An unknown role in the path (e.g. a stale link) goes back to the picker.
        redirect: (_, s) => _roleParam(s) == null ? Routes.signIn : null,
        builder: (_, s) => SignInScreen(role: _roleParam(s)!),
      ),
      GoRoute(path: Routes.signUp, builder: (_, __) => const SignUpScreen()),
      GoRoute(
        path: Routes.forgotPassword,
        builder: (_, __) => const ForgotPasswordScreen(),
      ),
      GoRoute(
        path: Routes.resetPassword,
        builder: (_, __) => const ResetPasswordScreen(),
      ),
      GoRoute(
        path: Routes.terms,
        builder: (_, __) => const LegalScreen(kind: LegalKind.terms),
      ),
      GoRoute(
        path: Routes.privacy,
        builder: (_, __) => const LegalScreen(kind: LegalKind.privacy),
      ),
      GoRoute(
        path: Routes.changePassword,
        builder: (_, __) => const ChangePasswordScreen(forced: true),
      ),

      // --- Admin (read-only mobile view; the full console is the web) ------------------
      StatefulShellRoute.indexedStack(
        builder: (context, state, shell) => AdminShell(shell: shell),
        branches: [
          StatefulShellBranch(
            routes: [
              GoRoute(
                path: Routes.adminHome,
                builder: (_, __) => const AdminDashboardScreen(),
              ),
            ],
          ),
          StatefulShellBranch(
            routes: [
              GoRoute(
                path: '${Routes.adminHome}/appointments',
                builder: (_, __) => const AdminAppointmentsScreen(),
              ),
            ],
          ),
          StatefulShellBranch(
            routes: [
              GoRoute(
                path: '${Routes.adminHome}/menu',
                builder: (_, __) => const AdminMenuScreen(),
              ),
            ],
          ),
        ],
      ),

      // Shared by both roles. The server decides whether this user may join this appointment.
      GoRoute(
        path: '${Routes.roomPrefix}/:id',
        parentNavigatorKey: _rootKey,
        // `extra` optionally carries the other participant's name for the waiting room.
        builder: (_, s) => VideoRoomScreen(
          appointmentId: _id(s),
          otherName: s.extra is String ? s.extra as String : null,
        ),
      ),

      // --- Patient ---------------------------------------------------------------
      StatefulShellRoute.indexedStack(
        builder: (context, state, shell) => PatientShell(shell: shell),
        branches: [
          StatefulShellBranch(
            routes: [
              GoRoute(
                path: Routes.patientHome,
                builder: (_, __) => const PatientHomeScreen(),
              ),
            ],
          ),
          StatefulShellBranch(
            routes: [
              GoRoute(
                path: '/patient/appointments',
                builder: (_, __) => const AppointmentsScreen(),
              ),
            ],
          ),
          StatefulShellBranch(
            routes: [
              GoRoute(
                path: '/patient/doctors',
                // Deep links may carry ?q= and ?specialty=; the screen copies them into the shared doctor filter.
                builder: (_, s) => DoctorSearchScreen(
                  initialQuery: s.uri.queryParameters['q'],
                  initialSpecialtyId: int.tryParse(
                    s.uri.queryParameters['specialty'] ?? '',
                  ),
                ),
              ),
            ],
          ),
          StatefulShellBranch(
            routes: [
              GoRoute(
                path: '/patient/reports',
                builder: (_, __) => const ReportsScreen(),
              ),
            ],
          ),
          StatefulShellBranch(
            routes: [
              GoRoute(
                path: '/patient/menu',
                builder: (_, __) => const PatientMenuScreen(),
              ),
            ],
          ),
        ],
      ),
      GoRoute(
        path: '/patient/report/:id',
        parentNavigatorKey: _rootKey,
        builder: (_, s) => NoteDetailScreen(noteId: _id(s)),
      ),
      GoRoute(
        path: '/patient/notifications',
        parentNavigatorKey: _rootKey,
        builder: (_, __) => const NotificationsScreen(),
      ),
      GoRoute(
        path: '/patient/profile',
        parentNavigatorKey: _rootKey,
        builder: (_, __) => const PatientProfileScreen(),
      ),
      GoRoute(
        path: '/patient/specialties',
        parentNavigatorKey: _rootKey,
        builder: (_, __) => const SpecialtiesScreen(),
      ),
      GoRoute(
        path: '/patient/doctor/:id',
        parentNavigatorKey: _rootKey,
        builder: (_, s) => DoctorProfileScreen(doctorId: _id(s)),
      ),
      GoRoute(
        path: '/patient/booking/review',
        parentNavigatorKey: _rootKey,
        // The draft is passed in-memory. If the app was restored without it, send the user back to search.
        redirect: (_, s) => s.extra is BookingDraft ? null : '/patient/doctors',
        builder: (_, s) => BookingReviewScreen(draft: s.extra! as BookingDraft),
      ),
      GoRoute(
        path: '/patient/booking/success/:id',
        parentNavigatorKey: _rootKey,
        builder: (_, s) => BookingSuccessScreen(appointmentId: _id(s)),
      ),
      GoRoute(
        path: '/patient/appointment/:id',
        parentNavigatorKey: _rootKey,
        builder: (_, s) => PatientAppointmentScreen(appointmentId: _id(s)),
      ),
      GoRoute(
        path: '/patient/appointment/:id/pay',
        parentNavigatorKey: _rootKey,
        builder: (_, s) => PaymentScreen(appointmentId: _id(s)),
      ),
      GoRoute(
        path: '/patient/appointment/:id/reschedule',
        parentNavigatorKey: _rootKey,
        builder: (_, s) => RescheduleScreen(appointmentId: _id(s)),
      ),

      // --- Doctor ----------------------------------------------------------------
      StatefulShellRoute.indexedStack(
        builder: (context, state, shell) => DoctorShell(shell: shell),
        branches: [
          StatefulShellBranch(
            routes: [
              GoRoute(
                path: Routes.doctorHome,
                builder: (_, __) => const DoctorDashboardScreen(),
              ),
            ],
          ),
          StatefulShellBranch(
            routes: [
              GoRoute(
                path: '/doctor/schedule',
                builder: (_, __) => const DoctorScheduleScreen(),
              ),
            ],
          ),
          StatefulShellBranch(
            routes: [
              GoRoute(
                path: '/doctor/availability',
                builder: (_, __) => const AvailabilityScreen(),
              ),
            ],
          ),
          StatefulShellBranch(
            routes: [
              GoRoute(
                path: '/doctor/reports',
                builder: (_, __) => const ReportsScreen(),
              ),
            ],
          ),
          StatefulShellBranch(
            routes: [
              GoRoute(
                path: '/doctor/menu',
                builder: (_, __) => const DoctorMenuScreen(),
              ),
            ],
          ),
        ],
      ),
      GoRoute(
        path: '/doctor/report/:id',
        parentNavigatorKey: _rootKey,
        builder: (_, s) => NoteDetailScreen(noteId: _id(s)),
      ),
      GoRoute(
        path: '/doctor/notifications',
        parentNavigatorKey: _rootKey,
        builder: (_, __) => const NotificationsScreen(),
      ),
      GoRoute(
        path: '/doctor/profile',
        parentNavigatorKey: _rootKey,
        builder: (_, __) => const DoctorOwnProfileScreen(),
      ),
      GoRoute(
        path: '/doctor/appointment/:id',
        parentNavigatorKey: _rootKey,
        builder: (_, s) => DoctorAppointmentScreen(appointmentId: _id(s)),
      ),
      // Chat and Support (same screens for both roles; the server decides who may see what).
      for (final role in ['patient', 'doctor']) ...[
        GoRoute(
          path: '/$role/support',
          parentNavigatorKey: _rootKey,
          builder: (_, __) => const SupportListScreen(),
        ),
        GoRoute(
          path: '/$role/support/new',
          parentNavigatorKey: _rootKey,
          builder: (_, s) => SupportNewScreen(
            appointmentId: int.tryParse(s.uri.queryParameters['appointment'] ?? ''),
            category: s.uri.queryParameters['category'],
          ),
        ),
        GoRoute(
          path: '/$role/support/:id',
          parentNavigatorKey: _rootKey,
          builder: (_, s) => SupportThreadScreen(requestId: _id(s)),
        ),
        GoRoute(
          path: '/$role/chat',
          parentNavigatorKey: _rootKey,
          builder: (_, __) => const ChatListScreen(),
        ),
        GoRoute(
          path: '/$role/chat/:id',
          parentNavigatorKey: _rootKey,
          builder: (_, s) => ChatScreen(conversationId: _id(s), title: s.extra is String ? s.extra! as String : null),
        ),
      ],
    ],
  );
});
