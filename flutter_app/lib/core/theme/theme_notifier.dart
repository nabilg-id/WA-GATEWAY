import 'package:flutter/material.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'app_palettes.dart';

class ThemeNotifier extends ChangeNotifier {
  ThemeMode _themeMode = ThemeMode.system;
  String _paletteId = 'emerald';

  ThemeMode get themeMode => _themeMode;
  String get paletteId => _paletteId;
  PaletteConfig get currentPalette => AppPalettes.getById(_paletteId);

  Future<void> init() async {
    final prefs = await SharedPreferences.getInstance();
    final savedTheme = prefs.getString('theme_mode') ?? 'system';
    _themeMode = switch (savedTheme) {
      'dark' => ThemeMode.dark,
      'light' => ThemeMode.light,
      _ => ThemeMode.system,
    };
    _paletteId = prefs.getString('app_palette_id') ?? 'emerald';
    notifyListeners();
  }

  Future<void> setPalette(String paletteId) async {
    if (_paletteId == paletteId) return;
    _paletteId = paletteId;
    notifyListeners();

    try {
      final prefs = await SharedPreferences.getInstance();
      await prefs.setString('app_palette_id', paletteId);
    } catch (_) {}
  }

  Future<void> setThemeMode(ThemeMode mode) async {
    if (_themeMode == mode) return;
    _themeMode = mode;
    notifyListeners();

    // Persist ke storage di latar belakang tanpa memblokir UI thread / frame rendering
    try {
      final prefs = await SharedPreferences.getInstance();
      final modeStr = switch (mode) {
        ThemeMode.dark => 'dark',
        ThemeMode.light => 'light',
        ThemeMode.system => 'system',
      };
      await prefs.setString('theme_mode', modeStr);
    } catch (_) {
      // Ignored: SharedPreferences fallback
    }
  }

  void toggleTheme(BuildContext context) {
    final currentBrightness = Theme.of(context).brightness;
    final isDark = currentBrightness == Brightness.dark;
    final newMode = isDark ? ThemeMode.light : ThemeMode.dark;
    setThemeMode(newMode);
  }
}
