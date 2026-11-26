import 'package:flutter/material.dart';

enum AppPaletteTheme {
  serumaWarm,
  emeraldWa,
  oceanSapphire,
  royalViolet,
  sunsetAmber,
}

class PaletteConfig {
  final String id;
  final String name;
  final String description;
  final Color primary;
  final Color primaryDark;
  final Color accent;
  final Color surfaceLight;
  final Color surfaceDark;
  final Color cardLight;
  final Color cardDark;
  final List<Color> heroGradientLight;
  final List<Color> heroGradientDark;
  final Map<String, ({Color bg, Color fg})> menuColors;

  const PaletteConfig({
    required this.id,
    required this.name,
    required this.description,
    required this.primary,
    required this.primaryDark,
    required this.accent,
    required this.surfaceLight,
    required this.surfaceDark,
    required this.cardLight,
    required this.cardDark,
    required this.heroGradientLight,
    required this.heroGradientDark,
    required this.menuColors,
  });
}

class AppPalettes {
  static const serumaWarm = PaletteConfig(
    id: 'seruma',
    name: 'Seruma Warmth',
    description: 'Earthy cream paper & forest green aesthetic',
    primary: Color(0xFF1E382B),
    primaryDark: Color(0xFF2C4C38),
    accent: Color(0xFFC99738),
    surfaceLight: Color(0xFFF9F7F2),
    surfaceDark: Color(0xFF121516),
    cardLight: Color(0xFFFFFFFF),
    cardDark: Color(0xFF1E2325),
    heroGradientLight: [Color(0xFF2C4C38), Color(0xFF1E382B), Color(0xFF162A20)],
    heroGradientDark: [Color(0xFF1E382B), Color(0xFF162A20), Color(0xFF121516)],
    menuColors: {
      'devices': (bg: Color(0xFFD68A2E), fg: Colors.white),
      'kirim': (bg: Color(0xFF457B9D), fg: Colors.white),
      'blast': (bg: Color(0xFFC67B5C), fg: Colors.white),
      'bot': (bg: Color(0xFFB56576), fg: Colors.white),
      'contacts': (bg: Color(0xFF2A9D8F), fg: Colors.white),
      'laporan': (bg: Color(0xFF6B705C), fg: Colors.white),
      'template': (bg: Color(0xFF7B2CBF), fg: Colors.white),
      'antrean': (bg: Color(0xFFE76F51), fg: Colors.white),
      'pengaturan': (bg: Color(0xFF4A4E69), fg: Colors.white),
      'users': (bg: Color(0xFF3D5A80), fg: Colors.white),
      'servers': (bg: Color(0xFF2B2D42), fg: Colors.white),
    },
  );

  static const emeraldWa = PaletteConfig(
    id: 'emerald',
    name: 'WhatsApp Emerald',
    description: 'Classic crisp enterprise WhatsApp green',
    primary: Color(0xFF15803D),
    primaryDark: Color(0xFF22C55E),
    accent: Color(0xFF10B981),
    surfaceLight: Color(0xFFF8FAFC),
    surfaceDark: Color(0xFF0F172A),
    cardLight: Color(0xFFFFFFFF),
    cardDark: Color(0xFF1E293B),
    heroGradientLight: [Color(0xFF15803D), Color(0xFF166534), Color(0xFF0F172A)],
    heroGradientDark: [Color(0xFF166534), Color(0xFF14532D), Color(0xFF0F172A)],
    menuColors: {
      'devices': (bg: Color(0xFF0E7490), fg: Colors.white),
      'kirim': (bg: Color(0xFF15803D), fg: Colors.white),
      'blast': (bg: Color(0xFFEA580C), fg: Colors.white),
      'bot': (bg: Color(0xFF7C3AED), fg: Colors.white),
      'contacts': (bg: Color(0xFFE11D48), fg: Colors.white),
      'laporan': (bg: Color(0xFF2563EB), fg: Colors.white),
      'template': (bg: Color(0xFF059669), fg: Colors.white),
      'antrean': (bg: Color(0xFFD97706), fg: Colors.white),
      'pengaturan': (bg: Color(0xFF475569), fg: Colors.white),
      'users': (bg: Color(0xFF2563EB), fg: Colors.white),
      'servers': (bg: Color(0xFF1E293B), fg: Colors.white),
    },
  );

  static const oceanSapphire = PaletteConfig(
    id: 'ocean',
    name: 'Ocean Sapphire',
    description: 'Clean modern high-tech corporate blue',
    primary: Color(0xFF0284C7),
    primaryDark: Color(0xFF38BDF8),
    accent: Color(0xFF06B6D4),
    surfaceLight: Color(0xFFF0F9FF),
    surfaceDark: Color(0xFF082F49),
    cardLight: Color(0xFFFFFFFF),
    cardDark: Color(0xFF0C4A6E),
    heroGradientLight: [Color(0xFF0284C7), Color(0xFF0369A1), Color(0xFF082F49)],
    heroGradientDark: [Color(0xFF0369A1), Color(0xFF075985), Color(0xFF082F49)],
    menuColors: {
      'devices': (bg: Color(0xFF0284C7), fg: Colors.white),
      'kirim': (bg: Color(0xFF0EA5E9), fg: Colors.white),
      'blast': (bg: Color(0xFFF97316), fg: Colors.white),
      'bot': (bg: Color(0xFF6366F1), fg: Colors.white),
      'contacts': (bg: Color(0xFF0D9488), fg: Colors.white),
      'laporan': (bg: Color(0xFF3B82F6), fg: Colors.white),
      'template': (bg: Color(0xFF8B5CF6), fg: Colors.white),
      'antrean': (bg: Color(0xFFF59E0B), fg: Colors.white),
      'pengaturan': (bg: Color(0xFF64748B), fg: Colors.white),
      'users': (bg: Color(0xFF0284C7), fg: Colors.white),
      'servers': (bg: Color(0xFF0369A1), fg: Colors.white),
    },
  );

  static const royalViolet = PaletteConfig(
    id: 'violet',
    name: 'Royal Velvet',
    description: 'Creative and luxurious deep purple tint',
    primary: Color(0xFF7C3AED),
    primaryDark: Color(0xFFA78BFA),
    accent: Color(0xFFC084FC),
    surfaceLight: Color(0xFFFAF5FF),
    surfaceDark: Color(0xFF1E112A),
    cardLight: Color(0xFFFFFFFF),
    cardDark: Color(0xFF2E1A40),
    heroGradientLight: [Color(0xFF7C3AED), Color(0xFF6D28D9), Color(0xFF1E112A)],
    heroGradientDark: [Color(0xFF6D28D9), Color(0xFF5B21B6), Color(0xFF1E112A)],
    menuColors: {
      'devices': (bg: Color(0xFF7C3AED), fg: Colors.white),
      'kirim': (bg: Color(0xFF8B5CF6), fg: Colors.white),
      'blast': (bg: Color(0xFFEC4899), fg: Colors.white),
      'bot': (bg: Color(0xFFA855F7), fg: Colors.white),
      'contacts': (bg: Color(0xFF06B6D4), fg: Colors.white),
      'laporan': (bg: Color(0xFF3B82F6), fg: Colors.white),
      'template': (bg: Color(0xFFD946EF), fg: Colors.white),
      'antrean': (bg: Color(0xFFF43F5E), fg: Colors.white),
      'pengaturan': (bg: Color(0xFF64748B), fg: Colors.white),
      'users': (bg: Color(0xFF9333EA), fg: Colors.white),
      'servers': (bg: Color(0xFF4C1D95), fg: Colors.white),
    },
  );

  static const sunsetAmber = PaletteConfig(
    id: 'amber',
    name: 'Sunset Amber',
    description: 'Vibrant energetic copper terracotta',
    primary: Color(0xFFD97706),
    primaryDark: Color(0xFFFBBF24),
    accent: Color(0xFFF59E0B),
    surfaceLight: Color(0xFFFFFBEB),
    surfaceDark: Color(0xFF1C1308),
    cardLight: Color(0xFFFFFFFF),
    cardDark: Color(0xFF2D1E0C),
    heroGradientLight: [Color(0xFFD97706), Color(0xFFB45309), Color(0xFF1C1308)],
    heroGradientDark: [Color(0xFFB45309), Color(0xFF92400E), Color(0xFF1C1308)],
    menuColors: {
      'devices': (bg: Color(0xFFD97706), fg: Colors.white),
      'kirim': (bg: Color(0xFFF59E0B), fg: Colors.white),
      'blast': (bg: Color(0xFFEA580C), fg: Colors.white),
      'bot': (bg: Color(0xFFE11D48), fg: Colors.white),
      'contacts': (bg: Color(0xFF10B981), fg: Colors.white),
      'laporan': (bg: Color(0xFF2563EB), fg: Colors.white),
      'template': (bg: Color(0xFFF97316), fg: Colors.white),
      'antrean': (bg: Color(0xFFDC2626), fg: Colors.white),
      'pengaturan': (bg: Color(0xFF78716C), fg: Colors.white),
      'users': (bg: Color(0xFFB45309), fg: Colors.white),
      'servers': (bg: Color(0xFF451A03), fg: Colors.white),
    },
  );

  static const List<PaletteConfig> all = [
    emeraldWa,
    serumaWarm,
    oceanSapphire,
    royalViolet,
    sunsetAmber,
  ];

  static PaletteConfig getById(String id) {
    return all.firstWhere((p) => p.id == id, orElse: () => emeraldWa);
  }
}

