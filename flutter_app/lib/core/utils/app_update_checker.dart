import 'package:flutter/material.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:url_launcher/url_launcher.dart';
import 'package:package_info_plus/package_info_plus.dart';

class AppUpdateChecker {
  static bool _hasShownPromptThisSession = false;
  static String? _cachedCurrentVersion;

  /// Mendapatkan versi asli aplikasi dari package info Android/iOS secara otomatis.
  static Future<String> getInstalledAppVersion() async {
    if (_cachedCurrentVersion != null) return _cachedCurrentVersion!;
    try {
      final info = await PackageInfo.fromPlatform();
      _cachedCurrentVersion = info.version;
      return info.version;
    } catch (_) {
      _cachedCurrentVersion = '1.0.0';
      return '1.0.0';
    }
  }

  /// Membandingkan 2 string versi SemVer (contoh: "1.0.0" vs "1.0.1").
  /// Return:
  ///  < 0 jika v1 < v2  (v1 lebih usang/lama)
  ///  = 0 jika v1 == v2 (versi sama persis)
  ///  > 0 jika v1 > v2  (v1 lebih baru)
  static int compareSemVer(String v1, String v2) {
    try {
      final clean1 = v1.split('+').first.trim();
      final clean2 = v2.split('+').first.trim();

      final parts1 = clean1.split('.').map((p) => int.tryParse(p) ?? 0).toList();
      final parts2 = clean2.split('.').map((p) => int.tryParse(p) ?? 0).toList();

      final maxLen = parts1.length > parts2.length ? parts1.length : parts2.length;
      for (int i = 0; i < maxLen; i++) {
        final num1 = i < parts1.length ? parts1[i] : 0;
        final num2 = i < parts2.length ? parts2[i] : 0;
        if (num1 != num2) {
          return num1.compareTo(num2);
        }
      }
      return 0;
    } catch (_) {
      return 0;
    }
  }

  /// Mengevaluasi konfigurasi update dari backend dan menampilkan dialog jika perlu.
  static Future<void> check(BuildContext context, Map<String, dynamic>? customizerConfig) async {
    if (customizerConfig == null) return;
    final updateConfig = customizerConfig['update'] as Map<String, dynamic>?;
    if (updateConfig == null) return;

    final isEnabled = updateConfig['enabled'] == true || updateConfig['enabled'] == 1 || updateConfig['enabled'] == '1';
    if (!isEnabled) return;

    final isEn = context.locale.languageCode == 'en';
    final latestVersion = updateConfig['latest_version']?.toString().trim() ?? '1.0.0';
    final minVersion = updateConfig['min_version']?.toString().trim() ?? '1.0.0';
    final updateUrl = updateConfig['update_url']?.toString().trim() ?? '';

    // Resolusi Judul Bilingual
    final titleId = updateConfig['title_id']?.toString().trim() ?? updateConfig['title']?.toString().trim() ?? '';
    final titleEn = updateConfig['title_en']?.toString().trim() ?? '';
    final String customTitle;
    if (isEn) {
      customTitle = titleEn.isNotEmpty ? titleEn : '';
    } else {
      customTitle = (titleId.isNotEmpty && titleId != 'Pembaruan Aplikasi Tersedia') ? titleId : '';
    }

    // Resolusi Catatan Rilis Bilingual
    final notesId = updateConfig['notes_id']?.toString().trim() ?? updateConfig['notes']?.toString().trim() ?? '';
    final notesEn = updateConfig['notes_en']?.toString().trim() ?? '';
    final notes = isEn ? notesEn : notesId;

    // Ambil versi real aplikasi yang sedang terinstall di HP pengguna secara otomatis
    final currentAppVersion = await getInstalledAppVersion();

    // Logika Pembanding:
    // 1. Force Update HANYA muncul jika currentAppVersion < minVersion
    //    Jika user SUDAH UPDATE (currentAppVersion >= minVersion), Force Update 100% TIDAK AKAN MUNCUL!
    final isForceUpdate = compareSemVer(currentAppVersion, minVersion) < 0;

    // 2. Soft Update HANYA muncul jika:
    //    - Tidak sedang Force Update
    //    - currentAppVersion < latestVersion
    //    Jika user sudah di versi terbaru (currentAppVersion >= latestVersion), dialog TIDAK AKAN MUNCUL!
    final hasNewVersion = compareSemVer(currentAppVersion, latestVersion) < 0;

    if (isForceUpdate) {
      // Force update selalu muncul mengunci aplikasi selama versi HP masih usang
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (context.mounted) {
          _showUpdateDialog(
            context,
            isForce: true,
            title: customTitle.isNotEmpty ? customTitle : 'update.force_title'.tr(),
            notes: notes,
            updateUrl: updateUrl,
            latestVersion: latestVersion,
          );
        }
      });
    } else if (hasNewVersion && !_hasShownPromptThisSession) {
      // Soft update hanya dimunculkan 1x per sesi agar tidak mengganggu user
      _hasShownPromptThisSession = true;
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (context.mounted) {
          _showUpdateDialog(
            context,
            isForce: false,
            title: customTitle.isNotEmpty ? customTitle : 'update.soft_title'.tr(),
            notes: notes,
            updateUrl: updateUrl,
            latestVersion: latestVersion,
          );
        }
      });
    }
  }

  static void _showUpdateDialog(
    BuildContext context, {
    required bool isForce,
    required String title,
    required String notes,
    required String updateUrl,
    required String latestVersion,
  }) {
    showDialog(
      context: context,
      barrierDismissible: !isForce,
      builder: (ctx) {
        final content = PopScope(
          canPop: !isForce,
          child: AlertDialog(
            shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(20)),
            backgroundColor: const Color(0xFF1E293B),
            titlePadding: const EdgeInsets.fromLTRB(24, 24, 24, 12),
            contentPadding: const EdgeInsets.symmetric(horizontal: 24),
            actionsPadding: const EdgeInsets.fromLTRB(16, 16, 16, 20),
            title: Row(
              children: [
                Container(
                  padding: const EdgeInsets.all(10),
                  decoration: BoxDecoration(
                    color: isForce
                        ? const Color(0xFFEF4444).withValues(alpha: 0.2)
                        : const Color(0xFF10B981).withValues(alpha: 0.2),
                    borderRadius: BorderRadius.circular(12),
                  ),
                  child: Icon(
                    isForce ? Icons.system_security_update_rounded : Icons.rocket_launch_rounded,
                    color: isForce ? const Color(0xFFEF4444) : const Color(0xFF10B981),
                    size: 26,
                  ),
                ),
                const SizedBox(width: 14),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        title,
                        style: const TextStyle(
                          fontSize: 16,
                          fontWeight: FontWeight.bold,
                          color: Colors.white,
                        ),
                      ),
                      const SizedBox(height: 2),
                      Text(
                        'update.latest_version'.tr(args: [latestVersion]),
                        style: const TextStyle(
                          fontSize: 12,
                          color: Color(0xFF94A3B8),
                        ),
                      ),
                    ],
                  ),
                ),
              ],
            ),
            content: SingleChildScrollView(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const SizedBox(height: 8),
                  if (isForce) ...[
                    Container(
                      padding: const EdgeInsets.all(10),
                      decoration: BoxDecoration(
                        color: const Color(0xFFEF4444).withValues(alpha: 0.1),
                        borderRadius: BorderRadius.circular(10),
                        border: Border.all(color: const Color(0xFFEF4444).withValues(alpha: 0.3)),
                      ),
                      child: Row(
                        children: [
                          const Icon(Icons.warning_amber_rounded, color: Color(0xFFEF4444), size: 20),
                          const SizedBox(width: 8),
                          Expanded(
                            child: Text(
                              'update.force_desc'.tr(),
                              style: const TextStyle(fontSize: 12, color: Color(0xFFFCA5A5), height: 1.3),
                            ),
                          ),
                        ],
                      ),
                    ),
                    const SizedBox(height: 12),
                  ],
                  if (notes.isNotEmpty) ...[
                    Text(
                      'update.notes_label'.tr(),
                      style: const TextStyle(
                        fontSize: 13,
                        fontWeight: FontWeight.w600,
                        color: Color(0xFFCBD5E1),
                      ),
                    ),
                    const SizedBox(height: 6),
                    Container(
                      width: double.infinity,
                      padding: const EdgeInsets.all(12),
                      decoration: BoxDecoration(
                        color: const Color(0xFF0F172A),
                        borderRadius: BorderRadius.circular(12),
                      ),
                      child: Text(
                        notes,
                        style: const TextStyle(
                          fontSize: 12.5,
                          color: Color(0xFF94A3B8),
                          height: 1.45,
                        ),
                      ),
                    ),
                  ] else ...[
                    Text(
                      isForce
                          ? 'update.force_desc'.tr()
                          : 'update.soft_desc'.tr(),
                      style: const TextStyle(fontSize: 13, color: Color(0xFF94A3B8), height: 1.4),
                    ),
                  ],
                ],
              ),
            ),
            actions: [
              if (!isForce)
                TextButton(
                  onPressed: () => Navigator.of(ctx).pop(),
                  child: Text(
                    'update.later_btn'.tr(),
                    style: const TextStyle(color: Color(0xFF94A3B8), fontWeight: FontWeight.w600),
                  ),
                ),
              ElevatedButton.icon(
                style: ElevatedButton.styleFrom(
                  backgroundColor: const Color(0xFF10B981),
                  foregroundColor: Colors.white,
                  shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                  padding: const EdgeInsets.symmetric(horizontal: 18, vertical: 10),
                ),
                onPressed: () async {
                  if (updateUrl.isNotEmpty) {
                    final uri = Uri.tryParse(updateUrl);
                    if (uri != null) {
                      await launchUrl(uri, mode: LaunchMode.externalApplication);
                    }
                  }
                  if (!isForce && ctx.mounted) {
                    Navigator.of(ctx).pop();
                  }
                },
                icon: const Icon(Icons.download_rounded, size: 18),
                label: Text('update.update_btn'.tr(), style: const TextStyle(fontWeight: FontWeight.bold)),
              ),
            ],
          ),
        );
        return content;
      },
    );
  }
}
