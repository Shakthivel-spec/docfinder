import 'package:flutter/services.dart';

/// Loads the app's real fonts for a test so text is measured like on a phone. Without it `flutter test` falls back to the
/// "Ahem" test font (every glyph one em wide and square), which makes lines wrap far more than they ever do on a device.
Future<void> loadAppFonts() async {
  Future<void> load(String family, List<String> assets) async {
    final loader = FontLoader(family);
    for (final asset in assets) {
      loader.addFont(rootBundle.load(asset));
    }
    await loader.load();
  }

  await load('Poppins', [
    'assets/fonts/Poppins-Regular.ttf',
    'assets/fonts/Poppins-Medium.ttf',
    'assets/fonts/Poppins-SemiBold.ttf',
    'assets/fonts/Poppins-Bold.ttf',
  ]);
  await load('Outfit', ['assets/fonts/Outfit-Variable.ttf']);
}
