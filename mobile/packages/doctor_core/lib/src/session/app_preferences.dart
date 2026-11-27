/// Small non-secret, device-local settings. The Flutter app backs this with shared_preferences;
/// credentials never go here (they live in the secure [TokenStore]).
abstract interface class AppPreferences {
  /// True once the first-run intro has been finished or skipped. Survives logout on purpose.
  bool get onboardingDone;

  Future<void> setOnboardingDone(bool value);
}

/// Non-persistent implementation for tests and previews.
class MemoryAppPreferences implements AppPreferences {
  MemoryAppPreferences({bool onboardingDone = false})
      : _onboardingDone = onboardingDone;

  bool _onboardingDone;

  @override
  bool get onboardingDone => _onboardingDone;

  @override
  Future<void> setOnboardingDone(bool value) async => _onboardingDone = value;
}
