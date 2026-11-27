import 'dart:convert';

import '../models/consultation_note.dart';
import '../models/json.dart';

/// Device-local safety copy of consultation notes that are being typed. The server is the only place notes are
/// saved for good; this copy exists so a dropped connection, a crash or a phone call mid-consultation never costs
/// the doctor their typing. It holds patient data, so the Flutter app backs it with the platform keystore
/// (encrypted), and it is wiped on sign-out and after every successful save.
abstract interface class NoteDraftStore {
  Future<String?> read(String key);
  Future<void> write(String key, String value);
  Future<void> delete(String key);

  /// Forget every stored draft (sign-out).
  Future<void> clearAll();
}

class MemoryNoteDraftStore implements NoteDraftStore {
  final values = <String, String>{};

  @override
  Future<String?> read(String key) async => values[key];

  @override
  Future<void> write(String key, String value) async => values[key] = value;

  @override
  Future<void> delete(String key) async => values.remove(key);

  @override
  Future<void> clearAll() async => values.clear();
}

/// What is kept for one consultation: the form contents and when they were last changed.
class LocalNoteCopy {
  const LocalNoteCopy({required this.draft, required this.savedAt});

  final NoteDraft draft;
  final DateTime savedAt;

  /// One key per doctor and consultation, so two accounts on one phone never see each other's typing.
  static String keyFor(int userId, int appointmentId) =>
      'note_draft_${userId}_$appointmentId';

  String encode() => jsonEncode({
        ...draft.toJson(),
        'saved_at': savedAt.toUtc().toIso8601String(),
      });

  static LocalNoteCopy? decode(String? raw) {
    if (raw == null) return null;
    try {
      final json = jsonDecode(raw);
      if (json is! Map<String, dynamic>) return null;
      return LocalNoteCopy(
        draft: NoteDraft.fromStored(json),
        savedAt: json.dateTime('saved_at') ?? DateTime.now(),
      );
    } catch (_) {
      return null; // a damaged copy is ignored, never a crash
    }
  }
}
