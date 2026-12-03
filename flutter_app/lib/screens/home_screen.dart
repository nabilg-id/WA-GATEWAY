import 'dart:async';
import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:provider/provider.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:url_launcher/url_launcher.dart';
import '../core/theme/app_haptics.dart';
import '../core/widgets/auto_refresh_pill.dart';
import '../core/widgets/folk_button.dart';
import '../core/widgets/welcome_onboarding_modal.dart';
import '../core/widgets/in_app_announcement_modal.dart';
import '../core/widgets/guided_setup_card.dart';
import '../core/utils/app_update_checker.dart';
import '../providers/home_provider.dart';
import '../providers/device_provider.dart';
import '../services/api_service.dart';
import 'maintenance_screen.dart';
import 'upgrade_screen.dart';

class HomeScreen extends StatefulWidget {
  const HomeScreen({super.key});

  @override
  State<HomeScreen> createState() => _HomeScreenState();
}

class _HomeScreenState extends State<HomeScreen> {
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      final homeProv = context.read<HomeProvider>();
      final deviceProv = context.read<DeviceProvider>();

      if (!homeProv.loaded) {
        homeProv.loadOverview().then((_) {
          if (!mounted) return;
          _checkJustRegisteredOnboarding(homeProv.customizerConfig);
          AppUpdateChecker.check(context, homeProv.customizerConfig);
          InAppAnnouncementModal.check(context, homeProv.customizerConfig);
        });
      } else {
        AppUpdateChecker.check(context, homeProv.customizerConfig);
        InAppAnnouncementModal.check(context, homeProv.customizerConfig);
      }
      homeProv.startAutoRefresh();

      if (deviceProv.devices.isEmpty && !deviceProv.isLoading) {
        deviceProv.loadDevices();
      }
    });
  }

  @override
  void dispose() {
    super.dispose();
  }

  Future<void> _checkJustRegisteredOnboarding(Map<String, dynamic>? customizerConfig) async {
    try {
      final prefs = await SharedPreferences.getInstance();
      final justRegistered = prefs.getBool('just_registered') ?? false;
      if (justRegistered) {
        await prefs.remove('just_registered');
        if (mounted) {
          WidgetsBinding.instance.addPostFrameCallback((_) {
            if (mounted) WelcomeOnboardingModal.show(context, customizerConfig);
          });
        }
      }
    } catch (_) {}
  }

  @override
  Widget build(BuildContext context) {
    final home = context.watch<HomeProvider>();
    final deviceProv = context.watch<DeviceProvider>();

    if (!home.loaded) return const Center(child: CircularProgressIndicator());

    final user = ApiService().currentUser;
    final isSuperAdmin = user?.role == 'superadmin';

    // Evaluasi status Maintenance Mode
    final maintenance = home.maintenanceConfig;
    final isMaintenanceActive = home.isMaintenanceActive;

    // Jika maintenance aktif dan BUKAN superadmin -> Kunci ke layar Maintenance penuh
    if (isMaintenanceActive && !isSuperAdmin) {
      final isEn = context.locale.languageCode == 'en';
      final resolvedTitle = home.resolveMaintenanceTitle(isEn: isEn);
      final resolvedMessage = home.resolveMaintenanceMessage(isEn: isEn);

      return MaintenanceScreen(
        title: resolvedTitle,
        message: resolvedMessage,
        until: maintenance?['until']?.toString() ?? '',
        contactUrl: maintenance?['contact_url']?.toString() ?? '',
        isRetrying: home.isAutoRefreshing,
        onRetry: () async {
          await home.silentRefresh();
        },
      );
    }

    final name = user == null ? 'Pengguna' : (user.fullName.isNotEmpty ? user.fullName : user.username);
    final hour = DateTime.now().hour;
    final salam = hour < 11
        ? 'home.greeting_morning'.tr()
        : hour < 15
            ? 'home.greeting_noon'.tr()
            : hour < 18
                ? 'home.greeting_afternoon'.tr()
                : 'home.greeting_night'.tr();
    final roleLabel = user?.getRoleLabel() ?? 'plans.free'.tr();

    // Map kustomizer menu dari server (jika diubah superadmin)
    final menuMap = home.menuMap;

    // Helper untuk resolve URL gambar relatif ke backend
    String? resolveUrl(String? path) {
      if (path == null || path.isEmpty) return null;
      if (path.startsWith('http://') || path.startsWith('https://')) return path;
      final base = ApiService().baseUrl.replaceAll(RegExp(r'/api\.php/?$'), '').replaceAll(RegExp(r'/+$'), '');
      final clean = path.startsWith('/') ? path.substring(1) : path;
      return '$base/$clean';
    }

    final rawBannerUrl = home.rawBannerUrl;
    final resolvedBannerUrl = resolveUrl(rawBannerUrl);

    // Hanya total 6 fitur utama sesuai permintaan: Devices, WA Sender, Blast & Schedule, Bot Auto Reply, Kontak, Dan Laporan
    // Layout persis 3 kolom x 2 baris (total 6) ala gambar ke-2 (BizPromo)
    // Teks menu dilokalisasi: untuk English gunakan translasi menu.<key>.tr(), jangan pakai teks kustom ID jika EN
    final isEn = context.locale.languageCode == 'en';
    String resolveMenuTitle(String route, String defaultKey) {
      if (!isEn) {
        final custom = menuMap[route]?['title']?.toString().trim();
        if (custom != null && custom.isNotEmpty) return custom;
      }
      return defaultKey.tr();
    }

    final gridItems = [
      _BizMenuItem(
        icon: Icons.devices_rounded,
        title: resolveMenuTitle('/devices', 'menu.devices'),
        route: '/dashboard/devices',
        color: const Color(0xFF0F766E), // Emerald dark
        customIconUrl: resolveUrl(menuMap['/devices']?['icon_url']?.toString()),
      ),
      _BizMenuItem(
        icon: Icons.send_rounded,
        title: resolveMenuTitle('/kirim', 'menu.kirim'),
        route: '/dashboard/kirim',
        color: const Color(0xFF0D9488), // Teal
        customIconUrl: resolveUrl(menuMap['/kirim']?['icon_url']?.toString()),
      ),
      _BizMenuItem(
        icon: Icons.campaign_rounded,
        title: resolveMenuTitle('/blast', 'menu.blast'),
        route: '/dashboard/blast',
        color: const Color(0xFF14B8A6), // Emerald light
        customIconUrl: resolveUrl(menuMap['/blast']?['icon_url']?.toString()),
      ),
      _BizMenuItem(
        icon: Icons.smart_toy_outlined,
        title: resolveMenuTitle('/bot', 'menu.bot'),
        route: '/dashboard/bot',
        color: const Color(0xFF0284C7), // Sky blue
        customIconUrl: resolveUrl(menuMap['/bot']?['icon_url']?.toString()),
      ),
      _BizMenuItem(
        icon: Icons.contacts_rounded,
        title: resolveMenuTitle('/contacts', 'menu.contacts'),
        route: '/dashboard/contacts',
        color: const Color(0xFF2563EB), // Indigo blue
        customIconUrl: resolveUrl(menuMap['/contacts']?['icon_url']?.toString()),
      ),
      _BizMenuItem(
        icon: Icons.assessment_rounded,
        title: resolveMenuTitle('/laporan', 'menu.laporan'),
        route: '/dashboard/laporan',
        color: const Color(0xFF7C3AED), // Purple
        customIconUrl: resolveUrl(menuMap['/laporan']?['icon_url']?.toString()),
      ),
    ];

    return RefreshIndicator(
      onRefresh: () => home.loadOverview(force: true),
      child: ListView(
        physics: const AlwaysScrollableScrollPhysics(parent: BouncingScrollPhysics()),
        padding: const EdgeInsets.fromLTRB(16, 12, 16, 80),
        children: [
          // Banner Peringatan Khusus Super Admin jika Maintenance Mode Aktif
          if (isMaintenanceActive && isSuperAdmin) ...[
            Container(
              margin: const EdgeInsets.only(bottom: 14),
              padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
              decoration: BoxDecoration(
                color: const Color(0xFFF59E0B).withValues(alpha: 0.18),
                borderRadius: BorderRadius.circular(12),
                border: Border.all(color: const Color(0xFFF59E0B).withValues(alpha: 0.4)),
              ),
              child: const Row(
                children: [
                  Icon(Icons.warning_amber_rounded, size: 20, color: Color(0xFFFBBF24)),
                  SizedBox(width: 10),
                  Expanded(
                    child: Text(
                      'Mode Maintenance Aktif untuk Pengguna Umum (Akses Super Admin Terbuka)',
                      style: TextStyle(
                        fontSize: 12,
                        fontWeight: FontWeight.bold,
                        color: Color(0xFFFBBF24),
                        height: 1.3,
                      ),
                    ),
                  ),
                ],
              ),
            ),
          ],

          // 1. BANNER CARD (Placeholder Hijau Emerald WhatsApp + Mempertahankan Live Pill)
          _PromoBannerHeader(
            bannerUrl: resolvedBannerUrl,
            greeting: '$salam, $name',
            planLabel: roleLabel,
            isRefreshing: home.isAutoRefreshing,
            lastUpdated: home.lastUpdated,
            onlineDevicesCount: deviceProv.onlineCount,
            totalDevicesCount: deviceProv.totalCount,
            onManualRefresh: () {
              AppHaptics.selectionClick();
              home.silentRefresh();
            },
          ),

          const SizedBox(height: 16),

          // 1b. BANNER INFO PAKET FREE & UPGRADE PRO (Khusus Akun Free / Demo)
          if (user != null && user.hasProAccess != true && user.role != 'superadmin' && user.role != 'operator') ...[
            Container(
              margin: const EdgeInsets.only(bottom: 14),
              padding: const EdgeInsets.all(14),
              decoration: BoxDecoration(
                borderRadius: BorderRadius.circular(16),
                gradient: const LinearGradient(
                  colors: [Color(0xFF065F46), Color(0xFF15803D)],
                  begin: Alignment.centerLeft,
                  end: Alignment.centerRight,
                ),
              ),
              child: Row(
                children: [
                  const Icon(Icons.workspace_premium_rounded, color: Color(0xFFFCD34D), size: 26),
                  const SizedBox(width: 12),
                  const Expanded(
                    child: Text(
                      'Paket Free: Maksimal 10 pesan, 1 device, & 1 staf. Upgrade ke PRO untuk kuota lebih besar!',
                      style: TextStyle(
                        color: Colors.white,
                        fontWeight: FontWeight.w600,
                        fontSize: 12.5,
                        height: 1.35,
                      ),
                    ),
                  ),
                  const SizedBox(width: 10),
                  ElevatedButton(
                    onPressed: () async {
                      AppHaptics.selectionClick();
                      await Navigator.of(context).push(
                        MaterialPageRoute(builder: (_) => const UpgradeScreen()),
                      );
                      if (mounted) home.silentRefresh();
                    },
                    style: ElevatedButton.styleFrom(
                      backgroundColor: const Color(0xFFFCD34D),
                      foregroundColor: const Color(0xFF064E3B),
                      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                      minimumSize: Size.zero,
                      tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                      shape: RoundedRectangleBorder(
                        borderRadius: BorderRadius.circular(10),
                      ),
                      elevation: 0,
                    ),
                    child: const Text(
                      'Upgrade',
                      style: TextStyle(fontWeight: FontWeight.w800, fontSize: 12),
                    ),
                  ),
                ],
              ),
            ),
          ],

          // 2. KOTAK "Fitur Utama Blast" + Tombol Buka Ulang Tutorial
          const _FiturUtamaBlastHeaderCard(),

          const SizedBox(height: 14),

          // 3. GRID 6 KOTAK (Layout 3 kolom x 2 baris persis gambar ke-2)
          GridView.builder(
            shrinkWrap: true,
            physics: const NeverScrollableScrollPhysics(),
            itemCount: gridItems.length,
            gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
              crossAxisCount: 3,
              mainAxisSpacing: 12,
              crossAxisSpacing: 12,
              childAspectRatio: 0.98,
            ),
            itemBuilder: (context, index) {
              final item = gridItems[index];
              return _BizPromoGridCard(item: item);
            },
          ),

          const SizedBox(height: 18),

          // 4. KARTU PANDUAN AKTIVASI 3 LANGKAH (Diletakkan di bawah agar Home tetap ringkas)
          if (user?.role != 'operator')
            GuidedSetupCard(
              totalDevices: deviceProv.totalCount,
              onlineDevices: deviceProv.onlineCount,
              hasSentMessage: (home.overview?.sender.sentToday ?? 0) > 0 ||
                  (home.overview?.antrean.sentToday ?? 0) > 0 ||
                  (home.overview?.blast.sent ?? 0) > 0,
              hasBotOrBlast: (home.overview?.bot.rulesActive ?? 0) > 0 ||
                  (home.overview?.blast.sent ?? 0) > 0 ||
                  (home.overview?.blast.pending ?? 0) > 0,
            ),

          const SizedBox(height: 16),

          // 5. PROMO EKOSISTEM & TOOLS LAINNYA (Website, Chrome Extension, WA Contact Saver)
          const _EcosystemPromoCard(),
        ],
      ),
    );
  }
}

/// Header Banner Card dengan Placeholder Hijau Emerald WhatsApp & Live Pill
class _PromoBannerHeader extends StatelessWidget {
  final String? bannerUrl;
  final String greeting;
  final String planLabel;
  final bool isRefreshing;
  final DateTime lastUpdated;
  final int onlineDevicesCount;
  final int totalDevicesCount;
  final VoidCallback onManualRefresh;

  const _PromoBannerHeader({
    this.bannerUrl,
    required this.greeting,
    required this.planLabel,
    required this.isRefreshing,
    required this.lastUpdated,
    this.onlineDevicesCount = 0,
    this.totalDevicesCount = 0,
    required this.onManualRefresh,
  });

  @override
  Widget build(BuildContext context) {
    return AspectRatio(
      aspectRatio: 441 / 212.55, // Rasio presisi 2.075 sesuai inspect devtools (441 x 212.55)
      child: Container(
        width: double.infinity,
        clipBehavior: Clip.antiAlias,
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(20),
          gradient: const LinearGradient(
            colors: [
              Color(0xFF075E54), // WhatsApp Dark Emerald
              Color(0xFF128C7E), // WhatsApp Medium Emerald
              Color(0xFF25D366), // WhatsApp Light Emerald
            ],
            begin: Alignment.topLeft,
            end: Alignment.bottomRight,
          ),
          boxShadow: [
            BoxShadow(
              color: const Color(0xFF075E54).withValues(alpha: 0.35),
              blurRadius: 16,
              offset: const Offset(0, 6),
            ),
          ],
        ),
        child: Stack(
          fit: StackFit.expand,
          children: [
          // Jika ada Custom Banner Image dari superadmin, render di layer terbawah dengan overlay gradient
          if (bannerUrl != null && bannerUrl!.isNotEmpty)
            Image.network(
              bannerUrl!,
              fit: BoxFit.cover,
              frameBuilder: (context, child, frame, wasSynchronouslyLoaded) {
                // Tampilkan gambar + overlay gelap hanya jika frame gambar berhasil di-decode
                if (frame != null || wasSynchronouslyLoaded) {
                  return Stack(
                    fit: StackFit.expand,
                    children: [
                      child,
                      Container(
                        decoration: BoxDecoration(
                          gradient: LinearGradient(
                            colors: [
                              Colors.black.withValues(alpha: 0.72),
                              Colors.black.withValues(alpha: 0.35),
                              Colors.black.withValues(alpha: 0.65),
                            ],
                            begin: Alignment.topLeft,
                            end: Alignment.bottomRight,
                          ),
                        ),
                      ),
                    ],
                  );
                }
                return const SizedBox.shrink();
              },
              errorBuilder: (_, _, _) => const SizedBox.shrink(),
            ),

          // Background Decorative Subtle Circle Rings jika bannerUrl kosong
          Positioned(
            right: -30,
            bottom: -30,
            child: Container(
              width: 160,
              height: 160,
              decoration: BoxDecoration(
                shape: BoxShape.circle,
                color: Colors.white.withValues(alpha: 0.08),
              ),
            ),
          ),
          Positioned(
            right: 35,
            bottom: 25,
            child: Container(
              width: 70,
              height: 70,
              decoration: BoxDecoration(
                shape: BoxShape.circle,
                color: Colors.white.withValues(alpha: 0.05),
              ),
            ),
          ),

          // Teks & AutoRefresh Live Pill (Mempertahankan yang Ijo Live)
          Padding(
            padding: const EdgeInsets.all(16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                // Baris Atas: Sapaan Selamat xx, {User} & Live Ijo Pill
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            greeting,
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: const TextStyle(
                              color: Colors.white,
                              fontSize: 17,
                              fontWeight: FontWeight.w800,
                              letterSpacing: -0.3,
                            ),
                          ),
                          const SizedBox(height: 3),
                          Text(
                            planLabel,
                            style: TextStyle(
                              color: Colors.white.withValues(alpha: 0.88),
                              fontSize: 12,
                              fontWeight: FontWeight.w500,
                            ),
                          ),
                        ],
                      ),
                    ),
                    const SizedBox(width: 8),
                    // Indikator Auto-Refresh Live Pill yang Ijo Menyala
                    AutoRefreshPill(
                      isRefreshing: isRefreshing,
                      lastUpdated: lastUpdated,
                      onManualRefresh: onManualRefresh,
                      compact: true,
                    ),
                  ],
                ),

                // Badge Tagline di pojok bawah banner (Gaya Gambar 1)
                Container(
                  padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
                  decoration: BoxDecoration(
                    color: Colors.white.withValues(alpha: 0.95),
                    borderRadius: BorderRadius.circular(10),
                    boxShadow: [
                      BoxShadow(
                        color: Colors.black.withValues(alpha: 0.12),
                        blurRadius: 6,
                        offset: const Offset(0, 2),
                      ),
                    ],
                  ),
                  child: Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Container(
                        padding: const EdgeInsets.all(3),
                        decoration: BoxDecoration(
                          color: const Color(0xFF25D366).withValues(alpha: 0.25),
                          shape: BoxShape.circle,
                        ),
                        child: const Icon(Icons.bolt_rounded, size: 14, color: Color(0xFF075E54)),
                      ),
                      const SizedBox(width: 6),
                      Text(
                        onlineDevicesCount > 0
                            ? '${'home.gateway_online'.tr()} ($onlineDevicesCount)'
                            : 'home.gateway_online'.tr(),
                        style: const TextStyle(
                          fontSize: 11,
                          fontWeight: FontWeight.w700,
                          color: Color(0xFF075E54),
                        ),
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    ),
  );
}
}

/// Kotak "Fitur Utama Blast" persis tata letak kotak Welcome Rahul di Gambar ke-2
class _FiturUtamaBlastHeaderCard extends StatelessWidget {
  const _FiturUtamaBlastHeaderCard();

  @override
  Widget build(BuildContext context) {
    final isDark = Theme.of(context).brightness == Brightness.dark;

    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
      decoration: BoxDecoration(
        color: isDark ? const Color(0xFF1E293B) : Colors.white,
        borderRadius: BorderRadius.circular(16),
        border: Border.all(
          color: isDark ? Colors.white.withValues(alpha: 0.08) : Colors.black.withValues(alpha: 0.05),
        ),
        boxShadow: [
          BoxShadow(
            color: Colors.black.withValues(alpha: isDark ? 0.2 : 0.04),
            blurRadius: 10,
            offset: const Offset(0, 3),
          ),
        ],
      ),
      child: Row(
        children: [
          // Bulatan ikon seperti huruf R di gambar ke-2 (warna mint pastel)
          Container(
            width: 44,
            height: 44,
            decoration: BoxDecoration(
              shape: BoxShape.circle,
              color: const Color(0xFFD1FAE5), // Mint pastel
              border: Border.all(color: const Color(0xFFA7F3D0), width: 1.5),
            ),
            child: const Center(
              child: Icon(
                Icons.campaign_rounded,
                size: 22,
                color: Color(0xFF0F766E),
              ),
            ),
          ),
          const SizedBox(width: 14),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  'home.main_feature_title'.tr(),
                  style: TextStyle(
                    fontSize: 15,
                    fontWeight: FontWeight.w800,
                    color: isDark ? Colors.white : const Color(0xFF0F172A),
                  ),
                ),
                const SizedBox(height: 2),
                Text(
                  'home.main_feature_subtitle'.tr(),
                  style: TextStyle(
                    fontSize: 11.5,
                    fontWeight: FontWeight.w500,
                    color: isDark ? Colors.grey.shade400 : Colors.grey.shade600,
                  ),
                ),
              ],
            ),
          ),
          // Tombol buka ulang tutorial kapan saja
          InkWell(
            borderRadius: BorderRadius.circular(20),
            onTap: () => GuidedSetupCard.showInteractiveTour(context),
            child: Container(
              padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
              decoration: BoxDecoration(
                color: const Color(0xFF10B981).withValues(alpha: 0.14),
                borderRadius: BorderRadius.circular(20),
              ),
              child: const Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Icon(Icons.help_outline_rounded, size: 15, color: Color(0xFF10B981)),
                  SizedBox(width: 4),
                  Text(
                    'Panduan',
                    style: TextStyle(fontSize: 11.5, fontWeight: FontWeight.w700, color: Color(0xFF10B981)),
                  ),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _EcosystemPromoCard extends StatelessWidget {
  const _EcosystemPromoCard();

  Future<void> _openUrl(String url) async {
    final uri = Uri.parse(url);
    await launchUrl(uri, mode: LaunchMode.externalApplication);
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final isDark = theme.brightness == Brightness.dark;
    final cardBg = isDark ? const Color(0xFF14181F) : Colors.white;
    final borderColor = isDark ? const Color(0xFF232933) : const Color(0xFFE5E7EB);

    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: cardBg,
        borderRadius: BorderRadius.circular(18),
        border: Border.all(color: borderColor),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Container(
                padding: const EdgeInsets.all(6),
                decoration: BoxDecoration(
                  color: const Color(0xFF10B981).withValues(alpha: 0.14),
                  borderRadius: BorderRadius.circular(8),
                ),
                child: const Icon(Icons.hub_rounded, size: 16, color: Color(0xFF10B981)),
              ),
              const SizedBox(width: 8),
              Expanded(
                child: Text(
                  'Ekosistem & Tools WA-Blast',
                  style: TextStyle(
                    fontSize: 13.5,
                    fontWeight: FontWeight.w800,
                    color: isDark ? Colors.white : const Color(0xFF0F172A),
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: 10),
          _EcoLinkTile(
            icon: Icons.language_rounded,
            color: const Color(0xFF10B981),
            title: 'Website Dashboard',
            subtitle: 'wablast.mikro.co.id',
            onTap: () => _openUrl('https://wablast.mikro.co.id/app/'),
          ),
          const SizedBox(height: 8),
          _EcoLinkTile(
            icon: Icons.extension_rounded,
            color: const Color(0xFF3B82F6),
            title: 'Chrome Extension (PC)',
            subtitle: 'Blast langsung dari WhatsApp Web',
            onTap: () => _openUrl('https://chromewebstore.google.com/detail/ladjcfkfckghfmbbapahibgdpjjciahm'),
          ),
          const SizedBox(height: 8),
          _EcoLinkTile(
            icon: Icons.contact_phone_rounded,
            color: const Color(0xFFF59E0B),
            title: 'WA Contact Saver',
            subtitle: 'wacontact.mikro.co.id (Tools Lainnya)',
            onTap: () => _openUrl('https://wacontact.mikro.co.id/'),
          ),
        ],
      ),
    );
  }
}

class _EcoLinkTile extends StatelessWidget {
  final IconData icon;
  final Color color;
  final String title;
  final String subtitle;
  final VoidCallback onTap;

  const _EcoLinkTile({
    required this.icon,
    required this.color,
    required this.title,
    required this.subtitle,
    required this.onTap,
  });

  @override
  Widget build(BuildContext context) {
    final isDark = Theme.of(context).brightness == Brightness.dark;
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(12),
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
        decoration: BoxDecoration(
          color: isDark ? const Color(0xFF1B212A) : const Color(0xFFF8FAFC),
          borderRadius: BorderRadius.circular(12),
          border: Border.all(
            color: isDark ? const Color(0xFF28303D) : const Color(0xFFE2E8F0),
          ),
        ),
        child: Row(
          children: [
            Container(
              padding: const EdgeInsets.all(8),
              decoration: BoxDecoration(
                color: color.withValues(alpha: 0.14),
                borderRadius: BorderRadius.circular(10),
              ),
              child: Icon(icon, size: 18, color: color),
            ),
            const SizedBox(width: 10),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    title,
                    style: TextStyle(
                      fontSize: 12.5,
                      fontWeight: FontWeight.w700,
                      color: isDark ? Colors.white : const Color(0xFF0F172A),
                    ),
                  ),
                  Text(
                    subtitle,
                    style: TextStyle(
                      fontSize: 11,
                      color: isDark ? const Color(0xFF94A3B8) : const Color(0xFF64748B),
                    ),
                  ),
                ],
              ),
            ),
            Icon(
              Icons.open_in_new_rounded,
              size: 16,
              color: isDark ? const Color(0xFF94A3B8) : const Color(0xFF64748B),
            ),
          ],
        ),
      ),
    );
  }
}

/// Item Model untuk Grid BizPromo
class _BizMenuItem {
  final IconData icon;
  final String title;
  final String route;
  final Color color;
  final String? customIconUrl;

  const _BizMenuItem({
    required this.icon,
    required this.title,
    required this.route,
    required this.color,
    this.customIconUrl,
  });
}

/// Kotak Grid Penataan persis Gambar ke-2 (BizPromo Style)
class _BizPromoGridCard extends StatelessWidget {
  final _BizMenuItem item;

  const _BizPromoGridCard({required this.item});

  @override
  Widget build(BuildContext context) {
    final isDark = Theme.of(context).brightness == Brightness.dark;

    return FolkButton(
      onPressed: () => context.go(item.route),
      child: Container(
        decoration: BoxDecoration(
          color: isDark ? const Color(0xFF1E293B) : Colors.white,
          borderRadius: BorderRadius.circular(16),
          border: Border.all(
            color: isDark ? Colors.white.withValues(alpha: 0.08) : Colors.black.withValues(alpha: 0.06),
          ),
          boxShadow: [
            BoxShadow(
              color: Colors.black.withValues(alpha: isDark ? 0.2 : 0.03),
              blurRadius: 8,
              offset: const Offset(0, 3),
            ),
          ],
        ),
        padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 12),
        child: Column(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            // Ikon Kotak Squircle Halus seperti referensi gambar 2
            Container(
              width: 44,
              height: 44,
              decoration: BoxDecoration(
                color: item.color.withValues(alpha: 0.12),
                borderRadius: BorderRadius.circular(12),
              ),
              child: Center(
                child: (item.customIconUrl != null && item.customIconUrl!.isNotEmpty)
                    ? Padding(
                        padding: const EdgeInsets.all(8.0),
                        child: Image.network(
                          item.customIconUrl!,
                          fit: BoxFit.contain,
                          errorBuilder: (_, _, _) => Icon(
                            item.icon,
                            size: 22,
                            color: item.color,
                          ),
                        ),
                      )
                    : Icon(
                        item.icon,
                        size: 22,
                        color: item.color,
                      ),
              ),
            ),
            const SizedBox(height: 8),
            // Judul Menu
            Text(
              item.title,
              textAlign: TextAlign.center,
              maxLines: 2,
              overflow: TextOverflow.ellipsis,
              style: TextStyle(
                fontSize: 11.5,
                fontWeight: FontWeight.w600,
                height: 1.2,
                color: isDark ? Colors.white.withValues(alpha: 0.9) : const Color(0xFF1E293B),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
