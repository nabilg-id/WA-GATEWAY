import 'package:flutter/material.dart';
import 'app_palettes.dart';

// Color Palette
class AppColors {
  // Primary Colors (WA-Blast brand green, sesuai PHP)
  static const Color primaryLight = Color(0xFF15803D);
  static const Color primaryDark = Color(0xFF22C55E);
  static const Color primaryContainer = Color(0xFFD1FAE5);
  static const Color onPrimary = Color(0xFFFFFFFF);

  // Secondary Colors (Blue accent)
  static const Color secondaryLight = Color(0xFF075E54);
  static const Color secondaryDark = Color(0xFF128C7E);
  static const Color secondaryContainer = Color(0xFFE0F2F1);
  static const Color onSecondary = Color(0xFFFFFFFF);

  // Surface Colors (Crisp Enterprise WhatsApp Light & High-Contrast Dark)
  static const Color surfaceLight = Color(0xFFF8FAFC); // Clean Slate Ice Light
  static const Color surfaceDark = Color(0xFF0F172A); // Deep Obsidian Slate
  static const Color surfaceVariantLight = Color(0xFFF1F5F9); // Light Slate Tint
  static const Color surfaceVariantDark = Color(0xFF1E293B); // Slate Charcoal Card
  static const Color cardLight = Color(0xFFFFFFFF); // Clean Soft White Card
  static const Color cardDark = Color(0xFF1E293B); // Dark Slate Card

  // WhatsApp Emerald Brand Accent & Borders
  static const Color forestDeep = Color(0xFF15803D); // WhatsApp Emerald Dark
  static const Color mustardAccent = Color(0xFF10B981); // Emerald Bright Accent
  static const Color sandBorder = Color(0xFFE2E8F0); // Subtle Slate Border

  // Error Colors
  static const Color errorLight = Color(0xFFDC2626);
  static const Color errorDark = Color(0xFFFCA5A5);
  static const Color errorContainer = Color(0xFFFEE2E2);
  static const Color onError = Color(0xFFFFFFFF);

  // Neutral Colors
  static const Color outlineLight = Color(0xFFCBD5E1);
  static const Color outlineDark = Color(0xFF475569);
  static const Color scrimLight = Color(0xFF000000);
  static const Color scrimDark = Color(0xFF000000);

  // Additional Semantic Colors
  static const Color successLight = Color(0xFF16A34A);
  static const Color successDark = Color(0xFF86EFAC);
  static const Color warningLight = Color(0xFFD97706);
  static const Color warningDark = Color(0xFFFCD34D);
  static const Color infoLight = Color(0xFF0284C7);
  static const Color infoDark = Color(0xFF38BDF8);

  // Text Colors
  static const Color textPrimaryLight = Color(0xFF0F172A);
  static const Color textPrimaryDark = Color(0xFFF8FAFC);
  static const Color textSecondaryLight = Color(0xFF475569);
  static const Color textSecondaryDark = Color(0xFFCBD5E1);
  static const Color textTertiaryLight = Color(0xFF94A3B8);
  static const Color textTertiaryDark = Color(0xFF64748B);

  // Message Bubble Colors
  static const Color incomingBubbleLight = Color(0xFFE2E8F0);
  static const Color incomingBubbleDark = Color(0xFF1E293B);
  static const Color outgoingBubbleLight = Color(0xFFD1FAE5);
  static const Color outgoingBubbleDark = Color(0xFF064E3B);
}

// Typography
class AppTypography {
  static const String fontFamilyPrimary = 'Roboto';
  static const String fontFamilySecondary = 'Ubuntu';

  // Display Styles
  static const TextStyle displayLarge = TextStyle(
    fontFamily: fontFamilyPrimary,
    fontSize: 32,
    fontWeight: FontWeight.w700,
    height: 1.2,
    letterSpacing: 0,
  );

  static const TextStyle displayMedium = TextStyle(
    fontFamily: fontFamilyPrimary,
    fontSize: 28,
    fontWeight: FontWeight.w700,
    height: 1.25,
    letterSpacing: 0,
  );

  static const TextStyle displaySmall = TextStyle(
    fontFamily: fontFamilyPrimary,
    fontSize: 24,
    fontWeight: FontWeight.w700,
    height: 1.3,
    letterSpacing: 0,
  );

  // Headline Styles
  static const TextStyle headlineLarge = TextStyle(
    fontFamily: fontFamilyPrimary,
    fontSize: 20,
    fontWeight: FontWeight.w600,
    height: 1.35,
    letterSpacing: 0.15,
  );

  static const TextStyle headlineMedium = TextStyle(
    fontFamily: fontFamilyPrimary,
    fontSize: 18,
    fontWeight: FontWeight.w600,
    height: 1.4,
    letterSpacing: 0.15,
  );

  static const TextStyle headlineSmall = TextStyle(
    fontFamily: fontFamilyPrimary,
    fontSize: 16,
    fontWeight: FontWeight.w600,
    height: 1.45,
    letterSpacing: 0.1,
  );

  // Title Styles
  static const TextStyle titleLarge = TextStyle(
    fontFamily: fontFamilyPrimary,
    fontSize: 16,
    fontWeight: FontWeight.w500,
    height: 1.5,
    letterSpacing: 0.1,
  );

  static const TextStyle titleMedium = TextStyle(
    fontFamily: fontFamilyPrimary,
    fontSize: 14,
    fontWeight: FontWeight.w500,
    height: 1.43,
    letterSpacing: 0.1,
  );

  static const TextStyle titleSmall = TextStyle(
    fontFamily: fontFamilyPrimary,
    fontSize: 12,
    fontWeight: FontWeight.w600,
    height: 1.33,
    letterSpacing: 0.1,
  );

  // Body Styles
  static const TextStyle bodyLarge = TextStyle(
    fontFamily: fontFamilyPrimary,
    fontSize: 16,
    fontWeight: FontWeight.w400,
    height: 1.5,
    letterSpacing: 0.5,
  );

  static const TextStyle bodyMedium = TextStyle(
    fontFamily: fontFamilyPrimary,
    fontSize: 14,
    fontWeight: FontWeight.w400,
    height: 1.43,
    letterSpacing: 0.25,
  );

  static const TextStyle bodySmall = TextStyle(
    fontFamily: fontFamilyPrimary,
    fontSize: 12,
    fontWeight: FontWeight.w400,
    height: 1.33,
    letterSpacing: 0.4,
  );

  // Label Styles
  static const TextStyle labelLarge = TextStyle(
    fontFamily: fontFamilyPrimary,
    fontSize: 14,
    fontWeight: FontWeight.w500,
    height: 1.43,
    letterSpacing: 0.1,
  );

  static const TextStyle labelMedium = TextStyle(
    fontFamily: fontFamilyPrimary,
    fontSize: 12,
    fontWeight: FontWeight.w500,
    height: 1.33,
    letterSpacing: 0.5,
  );

  static const TextStyle labelSmall = TextStyle(
    fontFamily: fontFamilyPrimary,
    fontSize: 11,
    fontWeight: FontWeight.w500,
    height: 1.45,
    letterSpacing: 0.5,
  );
}

// Spacing (xs: 4 → huge: 64)
class AppSpacing {
  static const double xs = 4.0;
  static const double sm = 8.0;
  static const double md = 12.0;
  static const double lg = 16.0;
  static const double xl = 20.0;
  static const double xxl = 24.0;
  static const double xxxl = 32.0;
  static const double huge = 48.0;
  static const double massive = 64.0;
}

// Border Radius (xs: 4 → full: 999)
class AppRadius {
  static const double xs = 4.0;
  static const double sm = 8.0;
  static const double md = 12.0;
  static const double lg = 16.0;
  static const double xl = 20.0;
  static const double xxl = 24.0;
  static const double full = 999.0;

  static const Radius radiusXs = Radius.circular(xs);
  static const Radius radiusSm = Radius.circular(sm);
  static const Radius radiusMd = Radius.circular(md);
  static const Radius radiusLg = Radius.circular(lg);
  static const Radius radiusXl = Radius.circular(xl);
  static const Radius radiusXxl = Radius.circular(xxl);
  static const Radius radiusFull = Radius.circular(full);

  static const BorderRadius borderRadiusXs = BorderRadius.all(radiusXs);
  static const BorderRadius borderRadiusSm = BorderRadius.all(radiusSm);
  static const BorderRadius borderRadiusMd = BorderRadius.all(radiusMd);
  static const BorderRadius borderRadiusLg = BorderRadius.all(radiusLg);
  static const BorderRadius borderRadiusXl = BorderRadius.all(radiusXl);
  static const BorderRadius borderRadiusXxl = BorderRadius.all(radiusXxl);
  static const BorderRadius borderRadiusFull = BorderRadius.all(radiusFull);
}

ThemeData buildLightTheme(PaletteConfig palette) {
  return ThemeData(
    useMaterial3: true,
    brightness: Brightness.light,
    colorScheme: ColorScheme.light(
      primary: palette.primary,
      onPrimary: AppColors.onPrimary,
      primaryContainer: palette.primary.withValues(alpha: 0.15),
      onPrimaryContainer: palette.primary,
      secondary: palette.accent,
      onSecondary: Colors.white,
      secondaryContainer: palette.accent.withValues(alpha: 0.15),
      onSecondaryContainer: palette.accent,
      tertiary: AppColors.infoLight,
      onTertiary: Colors.white,
      tertiaryContainer: const Color(0xFFCFF2FF),
      onTertiaryContainer: AppColors.infoDark,
      error: AppColors.errorLight,
      onError: AppColors.onError,
      errorContainer: AppColors.errorContainer,
      onErrorContainer: AppColors.errorLight,
      outline: AppColors.outlineLight,
      surface: palette.surfaceLight,
      onSurface: AppColors.textPrimaryLight,
      surfaceContainerHighest: palette.surfaceLight == const Color(0xFFF9F7F2)
          ? const Color(0xFFF1EDE4)
          : const Color(0xFFF1F5F9),
      scrim: AppColors.scrimLight,
    ),
    scaffoldBackgroundColor: palette.surfaceLight,
    appBarTheme: AppBarTheme(
      backgroundColor: palette.surfaceLight,
      foregroundColor: AppColors.textPrimaryLight,
      elevation: 0,
      centerTitle: false,
      titleTextStyle: AppTypography.headlineLarge.copyWith(
        color: AppColors.textPrimaryLight,
      ),
    ),
    pageTransitionsTheme: const PageTransitionsTheme(
      builders: {
        TargetPlatform.android: ZoomPageTransitionsBuilder(),
        TargetPlatform.iOS: ZoomPageTransitionsBuilder(),
      },
    ),
    switchTheme: SwitchThemeData(
      thumbColor: WidgetStateProperty.resolveWith((states) {
        if (states.contains(WidgetState.selected)) {
          return palette.primary;
        }
        return Colors.grey.shade400;
      }),
      trackColor: WidgetStateProperty.resolveWith((states) {
        if (states.contains(WidgetState.selected)) {
          return palette.primary.withValues(alpha: 0.35);
        }
        return Colors.grey.shade300;
      }),
      trackOutlineColor: WidgetStateProperty.all(Colors.transparent),
    ),
    cardTheme: CardThemeData(
      color: palette.cardLight,
      elevation: 1,
      shape: const RoundedRectangleBorder(
        borderRadius: AppRadius.borderRadiusMd,
      ),
    ),
    filledButtonTheme: FilledButtonThemeData(
      style: FilledButton.styleFrom(
        backgroundColor: palette.primary,
        foregroundColor: AppColors.onPrimary,
        shape: const RoundedRectangleBorder(
          borderRadius: AppRadius.borderRadiusMd,
        ),
        padding: EdgeInsets.symmetric(
          horizontal: AppSpacing.lg,
          vertical: AppSpacing.md,
        ),
        textStyle: AppTypography.labelLarge,
      ),
    ),
    outlinedButtonTheme: OutlinedButtonThemeData(
      style: OutlinedButton.styleFrom(
        foregroundColor: palette.primary,
        side: BorderSide(color: palette.primary),
        shape: const RoundedRectangleBorder(
          borderRadius: AppRadius.borderRadiusMd,
        ),
        padding: EdgeInsets.symmetric(
          horizontal: AppSpacing.lg,
          vertical: AppSpacing.md,
        ),
      ),
    ),
    textButtonTheme: TextButtonThemeData(
      style: TextButton.styleFrom(
        foregroundColor: palette.primary,
        textStyle: AppTypography.labelLarge,
      ),
    ),
    textTheme: TextTheme(
      displayLarge: AppTypography.displayLarge.copyWith(
        color: AppColors.textPrimaryLight,
      ),
      displayMedium: AppTypography.displayMedium.copyWith(
        color: AppColors.textPrimaryLight,
      ),
      displaySmall: AppTypography.displaySmall.copyWith(
        color: AppColors.textPrimaryLight,
      ),
      headlineLarge: AppTypography.headlineLarge.copyWith(
        color: AppColors.textPrimaryLight,
      ),
      headlineMedium: AppTypography.headlineMedium.copyWith(
        color: AppColors.textPrimaryLight,
      ),
      headlineSmall: AppTypography.headlineSmall.copyWith(
        color: AppColors.textPrimaryLight,
      ),
      titleLarge: AppTypography.titleLarge.copyWith(
        color: AppColors.textPrimaryLight,
      ),
      titleMedium: AppTypography.titleMedium.copyWith(
        color: AppColors.textPrimaryLight,
      ),
      titleSmall: AppTypography.titleSmall.copyWith(
        color: AppColors.textPrimaryLight,
      ),
      bodyLarge: AppTypography.bodyLarge.copyWith(
        color: AppColors.textPrimaryLight,
      ),
      bodyMedium: AppTypography.bodyMedium.copyWith(
        color: AppColors.textSecondaryLight,
      ),
      bodySmall: AppTypography.bodySmall.copyWith(
        color: AppColors.textTertiaryLight,
      ),
      labelLarge: AppTypography.labelLarge.copyWith(
        color: palette.primary,
      ),
      labelMedium: AppTypography.labelMedium.copyWith(
        color: AppColors.textSecondaryLight,
      ),
      labelSmall: AppTypography.labelSmall.copyWith(
        color: AppColors.textTertiaryLight,
      ),
    ),
    inputDecorationTheme: InputDecorationTheme(
      filled: true,
      fillColor: palette.surfaceLight == const Color(0xFFF9F7F2)
          ? const Color(0xFFF1EDE4)
          : const Color(0xFFF1F5F9),
      border: const OutlineInputBorder(
        borderRadius: AppRadius.borderRadiusMd,
        borderSide: BorderSide.none,
      ),
      enabledBorder: const OutlineInputBorder(
        borderRadius: AppRadius.borderRadiusMd,
        borderSide: BorderSide(
          color: AppColors.outlineLight,
          width: 1,
        ),
      ),
      focusedBorder: OutlineInputBorder(
        borderRadius: AppRadius.borderRadiusMd,
        borderSide: BorderSide(
          color: palette.primary,
          width: 2,
        ),
      ),
      errorBorder: const OutlineInputBorder(
        borderRadius: AppRadius.borderRadiusMd,
        borderSide: BorderSide(
          color: AppColors.errorLight,
          width: 1,
        ),
      ),
      focusedErrorBorder: const OutlineInputBorder(
        borderRadius: AppRadius.borderRadiusMd,
        borderSide: BorderSide(
          color: AppColors.errorLight,
          width: 2,
        ),
      ),
      contentPadding: EdgeInsets.symmetric(
        horizontal: AppSpacing.lg,
        vertical: AppSpacing.md,
      ),
      labelStyle: AppTypography.labelLarge.copyWith(
        color: AppColors.textSecondaryLight,
      ),
      hintStyle: AppTypography.bodyMedium.copyWith(
        color: AppColors.textTertiaryLight,
      ),
    ),
    floatingActionButtonTheme: FloatingActionButtonThemeData(
      backgroundColor: palette.primary,
      foregroundColor: AppColors.onPrimary,
      elevation: 4,
      shape: const RoundedRectangleBorder(
        borderRadius: AppRadius.borderRadiusFull,
      ),
    ),
    dividerTheme: DividerThemeData(
      color: AppColors.surfaceVariantLight,
      thickness: 1,
      space: AppSpacing.lg,
    ),
    chipTheme: ChipThemeData(
      backgroundColor: AppColors.surfaceVariantLight,
      selectedColor: palette.primary,
      disabledColor: Colors.grey.shade300,
      labelStyle: AppTypography.labelMedium.copyWith(
        color: AppColors.textPrimaryLight,
      ),
      shape: const RoundedRectangleBorder(
        borderRadius: AppRadius.borderRadiusXl,
      ),
      padding: EdgeInsets.symmetric(
        horizontal: AppSpacing.md,
        vertical: AppSpacing.xs,
      ),
    ),
    bottomNavigationBarTheme: BottomNavigationBarThemeData(
      backgroundColor: palette.surfaceLight,
      selectedItemColor: palette.accent,
      unselectedItemColor: AppColors.textTertiaryLight,
      elevation: 4,
    ),
    snackBarTheme: SnackBarThemeData(
      backgroundColor: AppColors.textPrimaryLight,
      contentTextStyle: AppTypography.bodyMedium.copyWith(
        color: palette.surfaceLight,
      ),
      shape: const RoundedRectangleBorder(
        borderRadius: AppRadius.borderRadiusMd,
      ),
    ),
    dialogTheme: DialogThemeData(
      backgroundColor: palette.cardLight,
      elevation: 8,
      shape: const RoundedRectangleBorder(
        borderRadius: AppRadius.borderRadiusLg,
      ),
      titleTextStyle: AppTypography.headlineMedium.copyWith(
        color: AppColors.textPrimaryLight,
      ),
      contentTextStyle: AppTypography.bodyMedium.copyWith(
        color: AppColors.textSecondaryLight,
      ),
    ),
  );
}

// Light Theme (Default WhatsApp Emerald)
ThemeData get lightTheme => buildLightTheme(AppPalettes.emeraldWa);

// Dark Theme (Default WhatsApp Emerald)
ThemeData get darkTheme => buildDarkTheme(AppPalettes.emeraldWa);

ThemeData buildDarkTheme(PaletteConfig palette) {
  return ThemeData(
    useMaterial3: true,
    brightness: Brightness.dark,
    colorScheme: ColorScheme.dark(
      primary: palette.primaryDark,
      onPrimary: const Color(0xFF000000),
      primaryContainer: palette.heroGradientDark[0],
      onPrimaryContainer: palette.primary,
      secondary: palette.accent,
      onSecondary: const Color(0xFF000000),
      secondaryContainer: palette.heroGradientDark[1],
      onSecondaryContainer: palette.accent,
      tertiary: AppColors.infoDark,
      onTertiary: const Color(0xFF001C3D),
      tertiaryContainer: const Color(0xFF003D82),
      onTertiaryContainer: AppColors.infoLight,
      error: AppColors.errorDark,
      onError: const Color(0xFF601410),
      errorContainer: const Color(0xFF8B1D18),
      onErrorContainer: AppColors.errorDark,
      outline: const Color(0xFF2E3844),
      surface: const Color(0xFF141920),
      onSurface: AppColors.textPrimaryDark,
      surfaceContainerHighest: const Color(0xFF1E2630),
      scrim: AppColors.scrimDark,
    ),
    scaffoldBackgroundColor: const Color(0xFF10141A),
    appBarTheme: AppBarTheme(
      backgroundColor: const Color(0xFF141920),
      foregroundColor: AppColors.textPrimaryDark,
      elevation: 0,
      centerTitle: false,
      titleTextStyle: AppTypography.headlineLarge.copyWith(
        color: AppColors.textPrimaryDark,
      ),
    ),
    pageTransitionsTheme: const PageTransitionsTheme(
      builders: {
        TargetPlatform.android: ZoomPageTransitionsBuilder(),
        TargetPlatform.iOS: ZoomPageTransitionsBuilder(),
      },
    ),
    switchTheme: SwitchThemeData(
      thumbColor: WidgetStateProperty.resolveWith((states) {
        if (states.contains(WidgetState.selected)) {
          return palette.primary;
        }
        return Colors.grey.shade400;
      }),
      trackColor: WidgetStateProperty.resolveWith((states) {
        if (states.contains(WidgetState.selected)) {
          return palette.primary.withValues(alpha: 0.35);
        }
        return Colors.grey.shade300;
      }),
      trackOutlineColor: WidgetStateProperty.all(Colors.transparent),
    ),
    cardTheme: CardThemeData(
      color: const Color(0xFF1A222C),
      elevation: 0,
      shape: RoundedRectangleBorder(
        borderRadius: AppRadius.borderRadiusMd,
      ),
    ),
    filledButtonTheme: FilledButtonThemeData(
      style: FilledButton.styleFrom(
        backgroundColor: palette.primaryDark,
        foregroundColor: Color(0xFF000000),
        shape: RoundedRectangleBorder(
          borderRadius: AppRadius.borderRadiusMd,
        ),
        padding: EdgeInsets.symmetric(
          horizontal: AppSpacing.lg,
          vertical: AppSpacing.md,
        ),
        textStyle: AppTypography.labelLarge,
      ),
    ),
    outlinedButtonTheme: OutlinedButtonThemeData(
      style: OutlinedButton.styleFrom(
        foregroundColor: AppColors.primaryLight,
        side: BorderSide(color: AppColors.primaryDark),
        shape: RoundedRectangleBorder(
          borderRadius: AppRadius.borderRadiusMd,
        ),
        padding: EdgeInsets.symmetric(
          horizontal: AppSpacing.lg,
          vertical: AppSpacing.md,
        ),
      ),
    ),
    textButtonTheme: TextButtonThemeData(
      style: TextButton.styleFrom(
        foregroundColor: AppColors.primaryLight,
        textStyle: AppTypography.labelLarge,
      ),
    ),
    textTheme: TextTheme(
      displayLarge: AppTypography.displayLarge.copyWith(
        color: AppColors.textPrimaryDark,
      ),
      displayMedium: AppTypography.displayMedium.copyWith(
        color: AppColors.textPrimaryDark,
      ),
      displaySmall: AppTypography.displaySmall.copyWith(
        color: AppColors.textPrimaryDark,
      ),
      headlineLarge: AppTypography.headlineLarge.copyWith(
        color: AppColors.textPrimaryDark,
      ),
      headlineMedium: AppTypography.headlineMedium.copyWith(
        color: AppColors.textPrimaryDark,
      ),
      headlineSmall: AppTypography.headlineSmall.copyWith(
        color: AppColors.textPrimaryDark,
      ),
      titleLarge: AppTypography.titleLarge.copyWith(
        color: AppColors.textPrimaryDark,
      ),
      titleMedium: AppTypography.titleMedium.copyWith(
        color: AppColors.textPrimaryDark,
      ),
      titleSmall: AppTypography.titleSmall.copyWith(
        color: AppColors.textTertiaryDark,
      ),
      bodyLarge: AppTypography.bodyLarge.copyWith(
        color: AppColors.textPrimaryDark,
      ),
      bodyMedium: AppTypography.bodyMedium.copyWith(
        color: AppColors.textSecondaryDark,
      ),
      bodySmall: AppTypography.bodySmall.copyWith(
        color: AppColors.textTertiaryDark,
      ),
      labelLarge: AppTypography.labelLarge.copyWith(
        color: AppColors.primaryLight,
      ),
      labelMedium: AppTypography.labelMedium.copyWith(
        color: AppColors.textSecondaryDark,
      ),
      labelSmall: AppTypography.labelSmall.copyWith(
        color: AppColors.textTertiaryDark,
      ),
    ),
    inputDecorationTheme: InputDecorationTheme(
      filled: true,
      fillColor: AppColors.surfaceVariantDark,
      border: OutlineInputBorder(
        borderRadius: AppRadius.borderRadiusMd,
        borderSide: BorderSide.none,
      ),
      enabledBorder: OutlineInputBorder(
        borderRadius: AppRadius.borderRadiusMd,
        borderSide: BorderSide(
          color: AppColors.outlineDark,
          width: 1,
        ),
      ),
      focusedBorder: OutlineInputBorder(
        borderRadius: AppRadius.borderRadiusMd,
        borderSide: BorderSide(
          color: AppColors.primaryDark,
          width: 2,
        ),
      ),
      errorBorder: OutlineInputBorder(
        borderRadius: AppRadius.borderRadiusMd,
        borderSide: BorderSide(
          color: AppColors.errorDark,
          width: 1,
        ),
      ),
      focusedErrorBorder: OutlineInputBorder(
        borderRadius: AppRadius.borderRadiusMd,
        borderSide: BorderSide(
          color: AppColors.errorDark,
          width: 2,
        ),
      ),
      contentPadding: EdgeInsets.symmetric(
        horizontal: AppSpacing.lg,
        vertical: AppSpacing.md,
      ),
      labelStyle: AppTypography.labelLarge.copyWith(
        color: AppColors.textSecondaryDark,
      ),
      hintStyle: AppTypography.bodyMedium.copyWith(
        color: AppColors.textTertiaryDark,
      ),
    ),
    floatingActionButtonTheme: FloatingActionButtonThemeData(
      backgroundColor: AppColors.primaryDark,
      foregroundColor: Color(0xFF000000),
      elevation: 4,
      shape: RoundedRectangleBorder(
        borderRadius: AppRadius.borderRadiusFull,
      ),
    ),
    dividerTheme: DividerThemeData(
      color: AppColors.surfaceVariantDark,
      thickness: 1,
      space: AppSpacing.lg,
    ),
    chipTheme: ChipThemeData(
      backgroundColor: AppColors.surfaceVariantDark,
      selectedColor: AppColors.primaryDark,
      disabledColor: Colors.grey.shade700,
      labelStyle: AppTypography.labelMedium.copyWith(
        color: AppColors.textPrimaryDark,
      ),
      shape: RoundedRectangleBorder(
        borderRadius: AppRadius.borderRadiusXl,
      ),
      padding: EdgeInsets.symmetric(
        horizontal: AppSpacing.md,
        vertical: AppSpacing.xs,
      ),
    ),
    bottomNavigationBarTheme: BottomNavigationBarThemeData(
      backgroundColor: const Color(0xFF1E293B),
      selectedItemColor: palette.primaryDark,
      unselectedItemColor: AppColors.textTertiaryDark,
      elevation: 4,
    ),
    snackBarTheme: SnackBarThemeData(
      backgroundColor: AppColors.textPrimaryDark,
      contentTextStyle: AppTypography.bodyMedium.copyWith(
        color: AppColors.surfaceDark,
      ),
      shape: RoundedRectangleBorder(
        borderRadius: AppRadius.borderRadiusMd,
      ),
    ),
    dialogTheme: DialogThemeData(
      backgroundColor: AppColors.surfaceVariantDark,
      elevation: 8,
      shape: RoundedRectangleBorder(
        borderRadius: AppRadius.borderRadiusLg,
      ),
      titleTextStyle: AppTypography.headlineMedium.copyWith(
        color: AppColors.textPrimaryDark,
      ),
      contentTextStyle: AppTypography.bodyMedium.copyWith(
        color: AppColors.textSecondaryDark,
      ),
    ),
  );
}
