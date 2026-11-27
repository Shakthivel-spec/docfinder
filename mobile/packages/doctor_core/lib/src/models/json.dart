/// Helpers for reading loosely-typed JSON defensively. A missing optional field must never crash the app.
typedef Json = Map<String, dynamic>;

extension JsonReader on Map<String, dynamic> {
  String str(String key, [String fallback = '']) {
    final v = this[key];
    return v == null ? fallback : v.toString();
  }

  String? strOrNull(String key) {
    final v = this[key];
    return v?.toString();
  }

  int integer(String key, [int fallback = 0]) {
    final v = this[key];
    if (v is int) return v;
    if (v is num) return v.toInt();
    if (v is String) return int.tryParse(v) ?? fallback;
    return fallback;
  }

  int? integerOrNull(String key) {
    final v = this[key];
    if (v == null) return null;
    if (v is int) return v;
    if (v is num) return v.toInt();
    return int.tryParse(v.toString());
  }

  bool boolean(String key, [bool fallback = false]) {
    final v = this[key];
    return v is bool ? v : fallback;
  }

  Json? obj(String key) {
    final v = this[key];
    return v is Map<String, dynamic> ? v : null;
  }

  List<Json> objects(String key) {
    final v = this[key];
    if (v is! List) return const [];
    return v.whereType<Map<String, dynamic>>().toList();
  }

  List<String> strings(String key) {
    final v = this[key];
    if (v is! List) return const [];
    return v.map((e) => e.toString()).toList();
  }

  DateTime? dateTime(String key) {
    final v = this[key];
    return v is String ? DateTime.tryParse(v) : null;
  }
}
