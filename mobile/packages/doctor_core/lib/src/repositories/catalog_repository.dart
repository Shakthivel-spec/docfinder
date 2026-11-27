import '../api/api_client.dart';
import '../models/doctor.dart';
import '../models/hospital.dart';
import '../models/json.dart';
import '../models/page.dart';
import '../models/platform_config.dart';
import '../models/slot.dart';
import '../models/specialty.dart';

/// Public discovery endpoints. Doctors that are inactive or unapproved are never returned.
class CatalogRepository {
  CatalogRepository(this._api);

  final ApiClient _api;

  Future<PlatformConfig> config() async => PlatformConfig.fromJson(
      (await _api.get('config')).obj('data') ?? const {});

  /// Hospitals a patient can book at.
  Future<List<Hospital>> hospitals() async =>
      (await _api.get('hospitals')).objects('data').map(Hospital.fromJson).toList();

  Future<List<Specialty>> specialties() async => (await _api.get('specialties'))
      .objects('data')
      .map(Specialty.fromJson)
      .toList();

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
    final json = await _api.get('doctors', query: {
      if (query != null && query.trim().isNotEmpty) 'q': query.trim(),
      if (specialtyId != null) 'specialty_id': specialtyId,
      if (hospitalId != null) 'hospital_id': hospitalId,
      if (mode != null) 'mode': mode,
      if (feeMax != null) 'fee_max': feeMax,
      'sort': sort,
      'page': page,
      'per_page': perPage,
    });
    return Paged.fromJson(json, Doctor.fromJson);
  }

  Future<Doctor> doctor(int id) async =>
      Doctor.fromJson((await _api.get('doctors/$id')).obj('data') ?? const {});

  Future<List<AvailableDate>> dates(int doctorId) async =>
      (await _api.get('doctors/$doctorId/dates'))
          .objects('data')
          .map(AvailableDate.fromJson)
          .toList();

  /// [date] is `yyyy-MM-dd` in the platform timezone (as returned by [dates]).
  Future<SlotsResult> slots(int doctorId, String date) async {
    final json =
        await _api.get('doctors/$doctorId/slots', query: {'date': date});
    final meta = json.obj('meta') ?? const {};
    return SlotsResult(
      slots: json.objects('data').map(Slot.fromJson).toList(),
      timezone: meta.str('timezone'),
      durationMinutes: meta.integer('duration_minutes'),
    );
  }
}
