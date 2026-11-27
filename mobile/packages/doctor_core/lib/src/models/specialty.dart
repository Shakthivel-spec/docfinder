import 'json.dart';

class Specialty {
  const Specialty(
      {required this.id,
      required this.name,
      this.description,
      this.icon,
      this.doctorsCount = 0});

  factory Specialty.fromJson(Json json) => Specialty(
        id: json.integer('id'),
        name: json.str('name'),
        description: json.strOrNull('description'),
        icon: json.strOrNull('icon'),
        doctorsCount: json.integer('doctors_count'),
      );

  final int id;
  final String name;
  final String? description;

  /// Icon key chosen by an admin (e.g. `stethoscope`); the UI maps it to an icon with a safe fallback.
  final String? icon;
  final int doctorsCount;
}
