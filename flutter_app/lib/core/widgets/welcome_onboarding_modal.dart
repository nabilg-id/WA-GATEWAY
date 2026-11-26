import 'package:flutter/material.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:go_router/go_router.dart';
import '../theme/app_haptics.dart';
import 'folk_button.dart';

/// Modal Sambutan Akun Baru (Executive Bento Grid Onboarding):
/// - Menghilangkan tampilan "AI slop" (tanpa emoji mentah, tanpa teks terpotong, tanpa kartu bertumpuk membosankan).
/// - Desain Bento Grid 2x2 modern ala Linear/Vercel dengan ikon vektor pendar (soft-tinted glow).
/// - Tipografi berwibawa, status pill hijau halus, dan kartu aktivasi utama yang tegas.
class WelcomeOnboardingModal extends StatelessWidget {
  final Map<String, dynamic>? customizerConfig;

  const WelcomeOnboardingModal({super.key, this.customizerConfig});

  static Future<void> show(BuildContext context, [Map<String, dynamic>? customizerConfig]) {
    return showDialog(
      context: context,
      barrierDismissible: true,
      builder: (ctx) => WelcomeOnboardingModal(customizerConfig: customizerConfig),
    );
  }

  @override
  Widget build(BuildContext context) {
    final isDark = Theme.of(context).brightness == Brightness.dark;
    final cardBg = isDark ? const Color(0xFF0F172A) : Colors.white;
    final borderColor = isDark ? const Color(0xFF334155) : const Color(0xFFE2E8F0);
    final textMain = isDark ? const Color(0xFFF8FAFC) : const Color(0xFF0F172A);
    final textSub = isDark ? const Color(0xFF94A3B8) : const Color(0xFF64748B);
    final itemBg = isDark ? const Color(0xFF1E293B) : const Color(0xFFF8FAFC);
    final isEn = context.locale.languageCode == 'en';

    // Ambil teks dinamis dari backend customizer jika diisi oleh admin
    final onbCustom = customizerConfig?['onboarding_custom']?['onboarding'];
    String? customTitle;
    String? customDesc;
    if (onbCustom is Map) {
      if (isEn) {
        customTitle = onbCustom['title_en']?.toString().trim();
        customDesc = onbCustom['desc_en']?.toString().trim();
      } else {
        customTitle = onbCustom['title_id']?.toString().trim();
        customDesc = onbCustom['desc_id']?.toString().trim();
      }
    }

    final String titleText = (customTitle != null && customTitle.isNotEmpty)
        ? customTitle
        : 'onboarding.welcome_title'.tr();
    final String descText = (customDesc != null && customDesc.isNotEmpty)
        ? customDesc
        : 'onboarding.welcome_desc'.tr();

    return Dialog(
      backgroundColor: Colors.transparent,
      insetPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 24),
      child: ConstrainedBox(
        constraints: const BoxConstraints(maxWidth: 460, maxHeight: 680),
        child: Container(
          decoration: BoxDecoration(
            color: cardBg,
            borderRadius: BorderRadius.circular(24),
            border: Border.all(color: borderColor.withValues(alpha: isDark ? 0.7 : 0.9)),
            boxShadow: [
              BoxShadow(
                color: Colors.black.withValues(alpha: isDark ? 0.45 : 0.12),
                blurRadius: 32,
                offset: const Offset(0, 12),
              ),
            ],
          ),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              // --- HEADER SECTION ---
              Container(
                padding: const EdgeInsets.fromLTRB(20, 20, 16, 14),
                decoration: BoxDecoration(
                  border: Border(bottom: BorderSide(color: borderColor.withValues(alpha: 0.5))),
                ),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      mainAxisAlignment: MainAxisAlignment.spaceBetween,
                      children: [
                        // Status Pill: Free
                        Container(
                          padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                          decoration: BoxDecoration(
                            color: const Color(0xFF10B981).withValues(alpha: 0.12),
                            borderRadius: BorderRadius.circular(20),
                            border: Border.all(color: const Color(0xFF10B981).withValues(alpha: 0.3)),
                          ),
                          child: Row(
                            mainAxisSize: MainAxisSize.min,
                            children: [
                              const Icon(Icons.verified_rounded, size: 13, color: Color(0xFF10B981)),
                              const SizedBox(width: 5),
                              Text(
                                'onboarding.welcome_badge'.tr(),
                                style: const TextStyle(
                                  fontSize: 11,
                                  fontWeight: FontWeight.w700,
                                  color: Color(0xFF10B981),
                                  letterSpacing: 0.2,
                                ),
                              ),
                            ],
                          ),
                        ),
                        // Close Action
                        IconButton(
                          icon: const Icon(Icons.close_rounded, size: 20),
                          color: textSub,
                          padding: EdgeInsets.zero,
                          constraints: const BoxConstraints(),
                          onPressed: () {
                            AppHaptics.lightImpact();
                            Navigator.of(context).pop();
                          },
                        ),
                      ],
                    ),
                    const SizedBox(height: 12),
                    Text(
                      titleText,
                      style: TextStyle(
                        fontSize: 19,
                        fontWeight: FontWeight.w800,
                        color: textMain,
                        letterSpacing: -0.4,
                      ),
                    ),
                    const SizedBox(height: 4),
                    Text(
                      descText,
                      style: TextStyle(fontSize: 12.5, color: textSub, height: 1.35),
                    ),
                  ],
                ),
              ),

              // --- SCROLLABLE CONTENT (BENTO MATRIX + ACTIVATION HERO) ---
              Flexible(
                child: SingleChildScrollView(
                  padding: const EdgeInsets.fromLTRB(18, 14, 18, 16),
                  child: Column(
                    children: [
                      // --- BENTO GRID 2x2 ---
                      Row(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Expanded(
                            child: _buildBentoTile(
                              icon: Icons.smartphone_rounded,
                              iconColor: const Color(0xFF10B981),
                              title: 'onboarding.feat_device_title'.tr(),
                              badge: 'onboarding.feat_device_badge'.tr(),
                              badgeColor: const Color(0xFF10B981),
                              desc: 'onboarding.feat_device_desc'.tr(),
                              itemBg: itemBg,
                              borderColor: borderColor,
                              textMain: textMain,
                              textSub: textSub,
                            ),
                          ),
                          const SizedBox(width: 10),
                          Expanded(
                            child: _buildBentoTile(
                              icon: Icons.bolt_rounded,
                              iconColor: const Color(0xFF0284C7),
                              title: 'onboarding.feat_sender_title'.tr(),
                              badge: 'onboarding.feat_sender_badge'.tr(),
                              badgeColor: const Color(0xFF0284C7),
                              desc: 'onboarding.feat_sender_desc'.tr(),
                              itemBg: itemBg,
                              borderColor: borderColor,
                              textMain: textMain,
                              textSub: textSub,
                            ),
                          ),
                        ],
                      ),
                      const SizedBox(height: 10),
                      Row(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Expanded(
                            child: _buildBentoTile(
                              icon: Icons.campaign_rounded,
                              iconColor: const Color(0xFFD97706),
                              title: 'onboarding.feat_blast_title'.tr(),
                              badge: 'onboarding.feat_blast_badge'.tr(),
                              badgeColor: const Color(0xFFD97706),
                              desc: 'onboarding.feat_blast_desc'.tr(),
                              itemBg: itemBg,
                              borderColor: borderColor,
                              textMain: textMain,
                              textSub: textSub,
                            ),
                          ),
                          const SizedBox(width: 10),
                          Expanded(
                            child: _buildBentoTile(
                              icon: Icons.auto_awesome_rounded,
                              iconColor: const Color(0xFF8B5CF6),
                              title: 'onboarding.feat_bot_title'.tr(),
                              badge: 'onboarding.feat_bot_badge'.tr(),
                              badgeColor: const Color(0xFF8B5CF6),
                              desc: 'onboarding.feat_bot_desc'.tr(),
                              itemBg: itemBg,
                              borderColor: borderColor,
                              textMain: textMain,
                              textSub: textSub,
                            ),
                          ),
                        ],
                      ),
                      const SizedBox(height: 14),

                      // --- PRIMARY ACTIVATION CARD (LINK WHATSAPP) ---
                      Container(
                        padding: const EdgeInsets.all(14),
                        decoration: BoxDecoration(
                          gradient: LinearGradient(
                            colors: isDark
                                ? [
                                    const Color(0xFF064E3B).withValues(alpha: 0.35),
                                    const Color(0xFF0F172A),
                                  ]
                                : [
                                    const Color(0xFFECFDF5),
                                    const Color(0xFFF0FDF4),
                                  ],
                            begin: Alignment.topLeft,
                            end: Alignment.bottomRight,
                          ),
                          borderRadius: BorderRadius.circular(16),
                          border: Border.all(
                            color: const Color(0xFF10B981).withValues(alpha: isDark ? 0.4 : 0.3),
                          ),
                          boxShadow: [
                            BoxShadow(
                              color: const Color(0xFF10B981).withValues(alpha: 0.08),
                              blurRadius: 16,
                              offset: const Offset(0, 4),
                            ),
                          ],
                        ),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          children: [
                            Row(
                              children: [
                                Container(
                                  padding: const EdgeInsets.all(9),
                                  decoration: BoxDecoration(
                                    color: const Color(0xFF10B981).withValues(alpha: 0.18),
                                    borderRadius: BorderRadius.circular(12),
                                    border: Border.all(
                                      color: const Color(0xFF10B981).withValues(alpha: 0.3),
                                    ),
                                  ),
                                  child: const Icon(
                                    Icons.qr_code_scanner_rounded,
                                    color: Color(0xFF10B981),
                                    size: 22,
                                  ),
                                ),
                                const SizedBox(width: 12),
                                Expanded(
                                  child: Column(
                                    crossAxisAlignment: CrossAxisAlignment.start,
                                    children: [
                                      Text(
                                        'onboarding.step1_title'.tr(),
                                        style: TextStyle(
                                          fontSize: 13.5,
                                          fontWeight: FontWeight.w700,
                                          color: textMain,
                                        ),
                                      ),
                                      const SizedBox(height: 2),
                                      Text(
                                        'onboarding.step1_desc'.tr(),
                                        style: TextStyle(fontSize: 11, color: textSub, height: 1.3),
                                      ),
                                    ],
                                  ),
                                ),
                              ],
                            ),
                            const SizedBox(height: 12),
                            FolkButton(
                              onPressed: () {
                                AppHaptics.selectionClick();
                                Navigator.of(context).pop();
                                context.push('/dashboard/devices');
                              },
                              child: Container(
                                height: 44,
                                decoration: BoxDecoration(
                                  gradient: const LinearGradient(
                                    colors: [Color(0xFF059669), Color(0xFF047857)],
                                  ),
                                  borderRadius: BorderRadius.circular(12),
                                  boxShadow: [
                                    BoxShadow(
                                      color: const Color(0xFF059669).withValues(alpha: 0.3),
                                      blurRadius: 12,
                                      offset: const Offset(0, 4),
                                    ),
                                  ],
                                ),
                                child: Row(
                                  mainAxisAlignment: MainAxisAlignment.center,
                                  children: [
                                    Text(
                                      'onboarding.btn_link_now'.tr(),
                                      style: const TextStyle(
                                        fontSize: 13.5,
                                        fontWeight: FontWeight.w700,
                                        color: Colors.white,
                                        letterSpacing: 0.2,
                                      ),
                                    ),
                                    const SizedBox(width: 6),
                                    const Icon(Icons.arrow_forward_rounded, size: 16, color: Colors.white),
                                  ],
                                ),
                              ),
                            ),
                          ],
                        ),
                      ),
                      const SizedBox(height: 12),

                      // --- PRO TIER FOOTER STRIP ---
                      Container(
                        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                        decoration: BoxDecoration(
                          color: isDark
                              ? const Color(0xFF1E293B).withValues(alpha: 0.5)
                              : const Color(0xFFF1F5F9),
                          borderRadius: BorderRadius.circular(12),
                          border: Border.all(color: borderColor.withValues(alpha: 0.5)),
                        ),
                        child: Row(
                          mainAxisAlignment: MainAxisAlignment.spaceBetween,
                          children: [
                            Flexible(
                              child: Text(
                                'onboarding.pro_promo_title'.tr(),
                                style: TextStyle(
                                  fontSize: 11,
                                  fontWeight: FontWeight.w600,
                                  color: textSub,
                                ),
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                              ),
                            ),
                            const SizedBox(width: 8),
                            InkWell(
                              borderRadius: BorderRadius.circular(6),
                              onTap: () {
                                Navigator.of(context).pop();
                                context.push('/dashboard/profile');
                              },
                              child: Padding(
                                padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
                                child: Row(
                                  mainAxisSize: MainAxisSize.min,
                                  children: [
                                    Text(
                                      'onboarding.btn_view_pro'.tr(),
                                      style: const TextStyle(
                                        fontSize: 11.5,
                                        fontWeight: FontWeight.w700,
                                        color: Color(0xFF10B981),
                                      ),
                                    ),
                                    const SizedBox(width: 3),
                                    const Icon(
                                      Icons.chevron_right_rounded,
                                      size: 14,
                                      color: Color(0xFF10B981),
                                    ),
                                  ],
                                ),
                              ),
                            ),
                          ],
                        ),
                      ),
                    ],
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  /// Komponen Bento Grid Tile yang rapi, kompak, dan bebas text-overflow
  Widget _buildBentoTile({
    required IconData icon,
    required Color iconColor,
    required String title,
    required String badge,
    required Color badgeColor,
    required String desc,
    required Color itemBg,
    required Color borderColor,
    required Color textMain,
    required Color textSub,
  }) {
    return Container(
      constraints: const BoxConstraints(minHeight: 104),
      padding: const EdgeInsets.all(11),
      decoration: BoxDecoration(
        color: itemBg,
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: borderColor.withValues(alpha: 0.6)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              Container(
                width: 28,
                height: 28,
                decoration: BoxDecoration(
                  color: iconColor.withValues(alpha: 0.15),
                  borderRadius: BorderRadius.circular(8),
                ),
                child: Icon(icon, size: 16, color: iconColor),
              ),
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
                decoration: BoxDecoration(
                  color: badgeColor.withValues(alpha: 0.12),
                  borderRadius: BorderRadius.circular(8),
                ),
                child: Text(
                  badge,
                  style: TextStyle(
                    fontSize: 9.5,
                    fontWeight: FontWeight.w700,
                    color: badgeColor,
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: 8),
          Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                title,
                style: TextStyle(
                  fontSize: 12.5,
                  fontWeight: FontWeight.w700,
                  color: textMain,
                  letterSpacing: -0.2,
                ),
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
              ),
              const SizedBox(height: 2),
              Text(
                desc,
                style: TextStyle(
                  fontSize: 10.5,
                  color: textSub,
                  height: 1.25,
                ),
                maxLines: 2,
                overflow: TextOverflow.ellipsis,
              ),
            ],
          ),
        ],
      ),
    );
  }
}
