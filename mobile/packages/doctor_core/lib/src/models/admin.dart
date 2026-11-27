import 'appointment.dart';
import 'json.dart';

/// Headline counts on the admin home screen (`GET admin/dashboard` -> `stats`).
class AdminStats {
  const AdminStats({
    this.total = 0,
    this.patients = 0,
    this.activeDoctors = 0,
    this.invitedDoctors = 0,
    this.upcoming = 0,
    this.today = 0,
    this.completed = 0,
    this.cancelled = 0,
    this.noShow = 0,
  });

  factory AdminStats.fromJson(Json json) => AdminStats(
        total: json.integer('total'),
        patients: json.integer('patients'),
        activeDoctors: json.integer('active_doctors'),
        invitedDoctors: json.integer('invited_doctors'),
        upcoming: json.integer('upcoming'),
        today: json.integer('today'),
        completed: json.integer('completed'),
        cancelled: json.integer('cancelled'),
        noShow: json.integer('no_show'),
      );

  final int total;
  final int patients;
  final int activeDoctors;
  final int invitedDoctors;
  final int upcoming;
  final int today;
  final int completed;
  final int cancelled;
  final int noShow;
}

/// What the admin home screen shows. [permissions] are the signed-in admin's keys; they only decide what is
/// SHOWN (the server returns no appointment rows, and 403s the list, without `manage_appointments`).
class AdminDashboard {
  const AdminDashboard({
    required this.stats,
    required this.timezone,
    required this.permissions,
    required this.upcoming,
  });

  factory AdminDashboard.fromJson(Json json) => AdminDashboard(
        stats: AdminStats.fromJson(json.obj('stats') ?? const {}),
        timezone: json.str('timezone'),
        permissions: json.strings('permissions'),
        upcoming: json.objects('upcoming').map(Appointment.fromJson).toList(),
      );

  final AdminStats stats;
  final String timezone;
  final List<String> permissions;
  final List<Appointment> upcoming;

  bool can(String permission) => permissions.contains(permission);
  bool get canSeeAppointments => can('manage_appointments');
}
