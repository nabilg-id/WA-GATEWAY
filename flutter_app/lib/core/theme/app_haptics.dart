import 'package:flutter/services.dart';

/// Helper untuk haptic feedback mikro yang halus & responsif
class AppHaptics {
  AppHaptics._();

  /// Sentuhan ringan untuk tap tombol, card, filter chip
  static void lightImpact() {
    HapticFeedback.lightImpact();
  }

  /// Sentuhan sedang untuk aksi konfirmasi, submit form
  static void mediumImpact() {
    HapticFeedback.mediumImpact();
  }

  /// Sentuhan seleksi (misal toggle switch, tab switch)
  static void selectionClick() {
    HapticFeedback.selectionClick();
  }

  /// Sentuhan tegas untuk aksi bahaya (delete, disconnect)
  static void heavyImpact() {
    HapticFeedback.heavyImpact();
  }

  /// Getaran sukses
  static void success() {
    HapticFeedback.mediumImpact();
  }
}

