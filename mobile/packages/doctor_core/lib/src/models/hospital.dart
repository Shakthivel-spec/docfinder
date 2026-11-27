import 'json.dart';

/// A hospital a patient can book at (`GET hospitals`): only active hospitals with a bookable doctor are listed.
class Hospital {
  const Hospital({required this.id, required this.name, this.city, this.address});

  factory Hospital.fromJson(Json json) => Hospital(
        id: json.integer('id'),
        name: json.str('name'),
        city: json.strOrNull('city'),
        address: json.strOrNull('address'),
      );

  final int id;
  final String name;
  final String? city;
  final String? address;

  String get subtitle => [city, address].where((e) => e != null && e.isNotEmpty).join(' · ');
}
