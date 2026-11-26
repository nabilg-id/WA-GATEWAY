import 'package:flutter/material.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:url_launcher/url_launcher.dart';
import '../../services/api_service.dart';

class InAppAnnouncementModal {
  static const String _prefKey = 'last_seen_announcement_id';

  /// Mengevaluasi apakah ada pengumuman/promo baru yang belum dilihat user.
  static Future<void> check(BuildContext context, Map<String, dynamic>? customizerConfig) async {
    if (customizerConfig == null) return;
    final ann = customizerConfig['announcement'] as Map<String, dynamic>?;
    if (ann == null) return;

    final isEnabled = ann['enabled'] == true || ann['enabled'] == 1 || ann['enabled'] == '1';
    if (!isEnabled) return;

    final id = ann['id']?.toString().trim() ?? '';
    if (id.isEmpty) return;

    final isEn = context.locale.languageCode == 'en';
    final titleId = ann['title_id']?.toString().trim() ?? ann['title']?.toString().trim() ?? '';
    final titleEn = ann['title_en']?.toString().trim() ?? '';
    final title = isEn ? titleEn : titleId;

    final messageId = ann['message_id']?.toString().trim() ?? ann['message']?.toString().trim() ?? '';
    final messageEn = ann['message_en']?.toString().trim() ?? '';
    final message = isEn ? messageEn : messageId;

    final rawImageUrl = ann['image_url']?.toString().trim();

    final btnTextId = ann['btn_text_id']?.toString().trim() ?? ann['btn_text']?.toString().trim() ?? 'Lihat Info';
    final btnTextEn = ann['btn_text_en']?.toString().trim() ?? '';
    final btnText = isEn
        ? (btnTextEn.isNotEmpty ? btnTextEn : 'announcement.view_info'.tr())
        : (btnTextId.isNotEmpty ? btnTextId : 'Lihat Info');

    final btnUrl = ann['btn_url']?.toString().trim() ?? '';

    // Cek apakah user sudah pernah melihat pengumuman dengan id ini
    final prefs = await SharedPreferences.getInstance();
    final lastSeenId = prefs.getString(_prefKey) ?? '';

    if (lastSeenId == id) {
      // Sudah pernah dilihat, jangan ganggu user lagi
      return;
    }

    // Resolve URL gambar jika ada
    String? fullImageUrl;
    if (rawImageUrl != null && rawImageUrl.isNotEmpty) {
      if (rawImageUrl.startsWith('http://') || rawImageUrl.startsWith('https://')) {
        fullImageUrl = rawImageUrl;
      } else {
        final base = ApiService().baseUrl.replaceAll(RegExp(r'/api\.php/?$'), '').replaceAll(RegExp(r'/+$'), '');
        final clean = rawImageUrl.startsWith('/') ? rawImageUrl.substring(1) : rawImageUrl;
        fullImageUrl = '$base/$clean';
      }
    }

    if (context.mounted) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (context.mounted) {
          _showModal(
            context,
            id: id,
            title: title,
            message: message,
            imageUrl: fullImageUrl,
            btnText: btnText,
            btnUrl: btnUrl,
          );
        }
      });
    }
  }

  static void _showModal(
    BuildContext context, {
    required String id,
    required String title,
    required String message,
    required String? imageUrl,
    required String btnText,
    required String btnUrl,
  }) {
    showDialog(
      context: context,
      barrierDismissible: true,
      builder: (ctx) {
        return Dialog(
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(20)),
          backgroundColor: const Color(0xFF1E293B),
          insetPadding: const EdgeInsets.symmetric(horizontal: 24, vertical: 24),
          child: ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 420),
            child: SingleChildScrollView(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  // Poster Gambar jika ada
                  if (imageUrl != null && imageUrl.isNotEmpty)
                    ClipRRect(
                      borderRadius: const BorderRadius.vertical(top: Radius.circular(20)),
                      child: Image.network(
                        imageUrl,
                        fit: BoxFit.cover,
                        height: 180,
                        width: double.infinity,
                        errorBuilder: (context, error, stackTrace) => const SizedBox.shrink(),
                      ),
                    ),

                  // Konten Teks
                  Padding(
                    padding: const EdgeInsets.fromLTRB(20, 20, 20, 16),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        if (title.isNotEmpty)
                          Text(
                            title,
                            style: const TextStyle(
                              fontSize: 17,
                              fontWeight: FontWeight.bold,
                              color: Colors.white,
                              height: 1.3,
                            ),
                          ),
                        if (title.isNotEmpty && message.isNotEmpty) const SizedBox(height: 10),
                        if (message.isNotEmpty)
                          Text(
                            message,
                            style: const TextStyle(
                              fontSize: 13.5,
                              color: Color(0xFF94A3B8),
                              height: 1.5,
                            ),
                          ),
                        const SizedBox(height: 20),

                        // Tombol Aksi & Tutup
                        Row(
                          children: [
                            Expanded(
                              child: OutlinedButton(
                                style: OutlinedButton.styleFrom(
                                  side: BorderValueOrBorder(BorderSide(color: Colors.white.withValues(alpha: 0.15))).side,
                                  shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                                  padding: const EdgeInsets.symmetric(vertical: 12),
                                ),
                                onPressed: () async {
                                  final prefs = await SharedPreferences.getInstance();
                                  await prefs.setString(_prefKey, id);
                                  if (ctx.mounted) Navigator.of(ctx).pop();
                                },
                                child: Text(
                                  'common.close'.tr(),
                                  style: const TextStyle(color: Color(0xFF94A3B8), fontWeight: FontWeight.w600),
                                ),
                              ),
                            ),
                            if (btnUrl.isNotEmpty) ...[
                              const SizedBox(width: 12),
                              Expanded(
                                flex: 2,
                                child: ElevatedButton(
                                  style: ElevatedButton.styleFrom(
                                    backgroundColor: const Color(0xFF10B981),
                                    foregroundColor: Colors.white,
                                    shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                                    padding: const EdgeInsets.symmetric(vertical: 12),
                                  ),
                                  onPressed: () async {
                                    final prefs = await SharedPreferences.getInstance();
                                    await prefs.setString(_prefKey, id);
                                    if (ctx.mounted) Navigator.of(ctx).pop();

                                    final uri = Uri.tryParse(btnUrl);
                                    if (uri != null) {
                                      await launchUrl(uri, mode: LaunchMode.externalApplication);
                                    }
                                  },
                                  child: Text(
                                    btnText.isNotEmpty ? btnText : 'announcement.view_info'.tr(),
                                    style: const TextStyle(fontWeight: FontWeight.bold),
                                  ),
                                ),
                              ),
                            ],
                          ],
                        ),
                      ],
                    ),
                  ),
                ],
              ),
            ),
          ),
        );
      },
    );
  }
}

class BorderValueOrBorder {
  final BorderSide side;
  BorderValueOrBorder(this.side);
}
