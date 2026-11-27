import 'dart:async';

import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/services.dart' show rootBundle;
import 'package:flutter_test/flutter_test.dart' show TestWidgetsFlutterBinding;
import 'package:flutter/services.dart' show FontLoader;

/// Loads the bundled Poppins so text is measured with real glyph widths. Without it flutter_test falls back to a
/// font whose letters are all one em wide, which makes every layout check meaningless.
Future<void> loadPoppins() async {
  TestWidgetsFlutterBinding.ensureInitialized();
  final loader = FontLoader('Poppins');
  for (final f in ['Regular', 'Medium', 'SemiBold', 'Bold']) {
    loader.addFont(rootBundle.load('assets/fonts/Poppins-$f.ttf'));
  }
  await loader.load();
}

Specialty specialty(int id, String name) =>
    Specialty(id: id, name: name, icon: 'heart');

Doctor doctor(int id, String name, Specialty s, String qualifications,
        {int years = 8, int fee = 600}) =>
    Doctor(
      id: id,
      name: name,
      displayName: 'Dr. $name',
      qualifications: qualifications,
      experienceYears: years,
      consultationFee: fee,
      currency: 'INR',
      durationMinutes: 30,
      modes: const [],
      specialtyId: s.id,
      specialtyName: s.name,
    );

/// One request as the repository saw it.
typedef DoctorCall = ({
  String? query,
  int? specialtyId,
  String sort,
  int page,
  int perPage,
});

/// A catalog that behaves like the real API (name / specialty / qualification search, specialty filter, paging)
/// over an in-memory list, records every request, and can hold an answer back so a test can reorder responses.
class ScriptedCatalog extends CatalogRepository {
  ScriptedCatalog({required this.allDoctors, required this.allSpecialties})
      : super(ApiClient(
            baseUrl: 'https://test.invalid', tokenProvider: () async => null));

  final List<Doctor> allDoctors;
  final List<Specialty> allSpecialties;
  final calls = <DoctorCall>[];
  int specialtyCalls = 0;

  /// Return a future to hold this request until it completes; null answers immediately.
  Future<void>? Function(DoctorCall call)? hold;

  @override
  Future<List<Specialty>> specialties() async {
    specialtyCalls++;
    return allSpecialties;
  }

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
    final q = (query ?? '').trim();
    final call = (
      query: q.isEmpty ? null : q,
      specialtyId: specialtyId,
      sort: sort,
      page: page,
      perPage: perPage,
    );
    calls.add(call);
    final gate = hold?.call(call);
    if (gate != null) await gate;

    final needle = q.toLowerCase();
    final matches = allDoctors.where((d) {
      if (specialtyId != null && d.specialtyId != specialtyId) return false;
      if (needle.isEmpty) return true;
      return d.name.toLowerCase().contains(needle) ||
          (d.specialtyName ?? '').toLowerCase().contains(needle) ||
          d.qualifications.toLowerCase().contains(needle);
    }).toList()
      ..sort((a, b) => a.name.compareTo(b.name));

    final start = (page - 1) * perPage;
    final items = matches.skip(start).take(perPage).toList();
    final last = matches.isEmpty ? 1 : (matches.length / perPage).ceil();
    return Paged(
        items: items, currentPage: page, lastPage: last, total: matches.length);
  }
}

/// The directory used across the search tests (the specialties of the real seed plus one with a long name).
final derm = specialty(3, 'Dermatology');
final general = specialty(1, 'General Medicine');
final paeds = specialty(4, 'Paediatrics');
final physio = specialty(5, 'Physiotherapy');
final psych = specialty(2, 'Psychiatry & Therapy');
final obgyn = specialty(6, 'Obstetrics & Gynaecology');

List<Specialty> get testSpecialties =>
    [derm, general, paeds, physio, psych, obgyn];

List<Doctor> get testDoctors => [
      doctor(1, 'Asha Menon', general, 'MBBS, MD (Internal Medicine)',
          years: 12),
      doctor(2, 'Karthik Raja', physio, 'BPT, MPT (Ortho)', years: 10),
      doctor(3, 'Meera Nair', derm, 'MBBS, DDVL', years: 7),
      doctor(4, 'Rohan Iyer', psych, 'MBBS, MD (Psychiatry)', years: 9),
      doctor(5, 'Anita Desai', derm, 'MBBS, MD (Dermatology)', years: 5),
    ];
