import 'package:flutter/foundation.dart';
import 'package:url_launcher/url_launcher.dart';

/// Helper peluncur URL dengan toleransi tinggi dan multi-level fallback
class AppUrlLauncher {
  /// URL Kebijakan Privasi Resmi (Clean URL tanpa .php)
  static const String privacyPolicyUrl = 'https://wablast.mikro.co.id/app/privacy';

  /// Membuka URL ke browser eksternal atau browser bawaan dengan fallback berlapis.
  static Future<bool> openUrl(String urlStr) async {
    final uri = Uri.parse(urlStr);

    try {
      final launched = await launchUrl(uri, mode: LaunchMode.externalApplication);
      if (launched) return true;
    } catch (e) {
      if (kDebugMode) {
        print('[AppUrlLauncher] Gagal membuka externalApplication: $e');
      }
    }

    try {
      final launched = await launchUrl(uri, mode: LaunchMode.platformDefault);
      if (launched) return true;
    } catch (e) {
      if (kDebugMode) {
        print('[AppUrlLauncher] Gagal membuka platformDefault: $e');
      }
    }

    try {
      return await launchUrl(uri, mode: LaunchMode.inAppBrowserView);
    } catch (e) {
      if (kDebugMode) {
        print('[AppUrlLauncher] Gagal membuka inAppBrowserView: $e');
      }
      return false;
    }
  }

  /// Membuka Kebijakan Privasi WA-Blast
  static Future<bool> openPrivacyPolicy() => openUrl(privacyPolicyUrl);
}
