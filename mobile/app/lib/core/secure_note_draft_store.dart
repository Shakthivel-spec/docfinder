import 'package:doctor_core/doctor_core.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

/// Unsent consultation notes in the platform keystore (Android Keystore / iOS Keychain): medical text is never
/// written to plain preferences.
class SecureNoteDraftStore implements NoteDraftStore {
  SecureNoteDraftStore([FlutterSecureStorage? storage])
      : _storage = storage ?? const FlutterSecureStorage();

  static const _prefix = 'note_draft_';
  final FlutterSecureStorage _storage;

  @override
  Future<String?> read(String key) => _storage.read(key: key);

  @override
  Future<void> write(String key, String value) =>
      _storage.write(key: key, value: value);

  @override
  Future<void> delete(String key) => _storage.delete(key: key);

  /// Only the draft keys: the auth token lives in the same keystore and is handled by the session.
  @override
  Future<void> clearAll() async {
    final all = await _storage.readAll();
    for (final key in all.keys.where((k) => k.startsWith(_prefix))) {
      await _storage.delete(key: key);
    }
  }
}
