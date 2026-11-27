import 'json.dart';
import 'slot.dart';

class ConsultationModeOption {
  const ConsultationModeOption({required this.value, required this.label});

  factory ConsultationModeOption.fromJson(Json json) => ConsultationModeOption(
      value: json.str('value'), label: json.str('label'));

  final String value;
  final String label;

  bool get isVideo => value == 'video';
}

/// Public view of a doctor. [id] is the doctor's USER id: use it for booking and availability calls.
/// The API never exposes a doctor's email or phone number.
class Doctor {
  const Doctor({
    required this.id,
    required this.name,
    required this.displayName,
    required this.qualifications,
    required this.experienceYears,
    required this.consultationFee,
    required this.currency,
    required this.durationMinutes,
    required this.modes,
    this.title,
    this.specialtyId,
    this.specialtyName,
    this.bio,
    this.photoUrl,
    this.hospitalId,
    this.hospitalName,
  });

  factory Doctor.fromJson(Json json) {
    final specialty = json.obj('specialty');
    final hospital = json.obj('hospital');
    return Doctor(
      id: json.integer('id'),
      name: json.str('name'),
      displayName: json.str('display_name', json.str('name')),
      title: json.strOrNull('title'),
      specialtyId: specialty?.integerOrNull('id'),
      specialtyName: specialty?.strOrNull('name'),
      qualifications: json.str('qualifications'),
      experienceYears: json.integer('experience_years'),
      bio: json.strOrNull('bio'),
      consultationFee: json.integer('consultation_fee'),
      currency: json.str('currency', 'INR'),
      durationMinutes: json.integer('duration_minutes', defaultSessionMinutes),
      modes: json
          .objects('consultation_modes')
          .map(ConsultationModeOption.fromJson)
          .toList(),
      photoUrl: json.strOrNull('photo_url'),
      hospitalId: hospital?.integerOrNull('id'),
      hospitalName: hospital?.strOrNull('name'),
    );
  }

  final int id;
  final String name;
  final String displayName;
  final String? title;
  final int? specialtyId;
  final String? specialtyName;
  final String qualifications;
  final int experienceYears;
  final String? bio;
  final int consultationFee;
  final String currency;
  final int durationMinutes;
  final List<ConsultationModeOption> modes;
  final String? photoUrl;
  final int? hospitalId;
  final String? hospitalName;

  bool get isFree => consultationFee <= 0;
}
