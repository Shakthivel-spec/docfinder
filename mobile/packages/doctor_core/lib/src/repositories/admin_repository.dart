import '../api/api_client.dart';
import '../models/admin.dart';
import '../models/appointment.dart';
import '../models/page.dart';

/// Read-only admin view for the mobile app. The full console is the web; the server applies the same
/// role and permission gates here (`role:admin`, and `manage_appointments` for the list).
class AdminRepository {
  AdminRepository(this._api);

  final ApiClient _api;

  Future<AdminDashboard> dashboard() async =>
      AdminDashboard.fromJson(await _api.get('admin/dashboard'));

  /// [status] is an [AppointmentStatus.value]; [query] matches reference, patient and doctor name.
  Future<Paged<Appointment>> appointments({
    String? query,
    AppointmentStatus? status,
    int page = 1,
    int perPage = 20,
  }) async =>
      Paged.fromJson(
        await _api.get('admin/appointments', query: {
          if (query != null && query.trim().isNotEmpty) 'q': query.trim(),
          if (status != null) 'status': status.value,
          'page': page,
          'per_page': perPage,
        }),
        Appointment.fromJson,
      );
}
