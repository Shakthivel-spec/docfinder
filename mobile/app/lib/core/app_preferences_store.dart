import 'package:doctor_core/doctor_core.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// [AppPreferences] on top of shared_preferences. Only non-secret flags live here.
class SharedAppPreferences implements AppPreferences {
  SharedAppPreferences(this._prefs);

  static const _onboardingKey = 'onboarding_done';

  final SharedPreferences _prefs;

  @override
  bool get onboardingDone => _prefs.getBool(_onboardingKey) ?? false;

  @override
  Future<void> setOnboardingDone(bool value) async {
    await _prefs.setBool(_onboardingKey, value);
  }
}
