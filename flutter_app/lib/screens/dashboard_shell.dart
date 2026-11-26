import 'dart:async';
import 'dart:io';
import 'package:flutter/material.dart';
import 'package:flutter/rendering.dart';
import 'package:go_router/go_router.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:provider/provider.dart';
import '../core/constants/menu_items.dart';
import '../core/router/auth_notifier.dart';
import '../core/router/shell_back.dart';
import '../core/widgets/folk_button.dart';
import '../core/widgets/folk_floating_bottom_bar.dart';
import '../models/models.dart';
import '../services/api_service.dart';
import 'profile_screen.dart';
import 'maintenance_screen.dart';

class DashboardShell extends StatefulWidget {
  final StatefulNavigationShell navigationShell;

  const DashboardShell({super.key, required this.navigationShell});

  @override
  State<DashboardShell> createState() => _DashboardShellState();
}

class _DashboardShellState extends State<DashboardShell> with SingleTickerProviderStateMixin, WidgetsBindingObserver {
  late final AnimationController _animController;
  late final Animation<double> _scaleAnimation;
  late final Animation<double> _fadeAnimation;
  bool _isBottomBarVisible = true;
  Map<String, dynamic>? _maintenanceConfig;
  bool _isCheckingMaintenance = false;
  Timer? _maintenanceHeartbeatTimer;

  // Bottom nav: Navigasi level sistem & manajemen agar tidak tumpang tindih dengan 6 menu di Beranda
  static const _tabs = [
    (route: '/dashboard/home', labelKey: 'tabs.home', icon: Icons.home_outlined, activeIcon: Icons.home_rounded),
    (route: '/dashboard/antrean', labelKey: 'tabs.antrean', icon: Icons.queue_outlined, activeIcon: Icons.queue_rounded),
    (route: '/dashboard/template', labelKey: 'tabs.template', icon: Icons.mail_outline_rounded, activeIcon: Icons.mark_email_read_rounded),
    (route: '/dashboard/pengaturan', labelKey: 'tabs.pengaturan', icon: Icons.settings_outlined, activeIcon: Icons.settings_rounded),
    (route: '/dashboard/lainnya', labelKey: 'tabs.lainnya', icon: Icons.grid_view_outlined, activeIcon: Icons.grid_view_rounded),
  ];

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    _checkMaintenance();
    _startMaintenanceHeartbeat();
    _animController = AnimationController(
      vsync: this,
      duration: const Duration(milliseconds: 320),
    );
    final curved = CurvedAnimation(
      parent: _animController,
      curve: Curves.fastOutSlowIn,
    );
    _scaleAnimation = Tween<double>(begin: 0.94, end: 1.0).animate(curved);
    _fadeAnimation = Tween<double>(begin: 0.0, end: 1.0).animate(curved);
    _animController.value = 1.0;
  }

  void _startMaintenanceHeartbeat() {
    _maintenanceHeartbeatTimer?.cancel();
    // Heartbeat setiap 10 detik saat foreground agar instan mengunci jika admin menyalakan maintenance
    _maintenanceHeartbeatTimer = Timer.periodic(const Duration(seconds: 10), (_) {
      if (mounted) {
        _checkMaintenance();
      }
    });
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) {
      _checkMaintenance();
      _startMaintenanceHeartbeat();
    } else if (state == AppLifecycleState.paused || state == AppLifecycleState.detached) {
      _maintenanceHeartbeatTimer?.cancel();
    }
  }

  @override
  void didUpdateWidget(DashboardShell oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.navigationShell.currentIndex != widget.navigationShell.currentIndex) {
      _checkMaintenance();
      _animController.forward(from: 0.0);
      if (!_isBottomBarVisible) {
        setState(() => _isBottomBarVisible = true);
      }
    }
  }

  Future<void> _checkMaintenance() async {
    try {
      final config = await ApiService().getAppCustomizer();
      final mnt = config?['maintenance'] as Map<String, dynamic>?;
      if (mounted) {
        setState(() {
          _maintenanceConfig = mnt;
        });
      }
    } catch (_) {}
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    _maintenanceHeartbeatTimer?.cancel();
    _animController.dispose();
    super.dispose();
  }

  void _showNotificationSheet(BuildContext context) {
    final isDark = Theme.of(context).brightness == Brightness.dark;
    final primary = Theme.of(context).colorScheme.primary;

    showModalBottomSheet(
      context: context,
      backgroundColor: Colors.transparent,
      isScrollControlled: true,
      builder: (ctx) {
        return Container(
          decoration: BoxDecoration(
            color: isDark ? const Color(0xFF1E293B) : Colors.white,
            borderRadius: const BorderRadius.vertical(top: Radius.circular(24)),
            boxShadow: [
              BoxShadow(
                color: Colors.black.withValues(alpha: isDark ? 0.4 : 0.1),
                blurRadius: 20,
                offset: const Offset(0, -4),
              ),
            ],
          ),
          padding: const EdgeInsets.fromLTRB(20, 12, 20, 28),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Center(
                child: Container(
                  width: 40,
                  height: 4,
                  decoration: BoxDecoration(
                    color: isDark ? Colors.white24 : Colors.black12,
                    borderRadius: BorderRadius.circular(2),
                  ),
                ),
              ),
              const SizedBox(height: 18),
              Row(
                children: [
                  Container(
                    padding: const EdgeInsets.all(8),
                    decoration: BoxDecoration(
                      color: primary.withValues(alpha: 0.15),
                      shape: BoxShape.circle,
                    ),
                    child: Icon(Icons.notifications_active_rounded, color: primary, size: 20),
                  ),
                  const SizedBox(width: 12),
                  const Text(
                    'Pemberitahuan Sistem',
                    style: TextStyle(fontSize: 17, fontWeight: FontWeight.bold),
                  ),
                ],
              ),
              const SizedBox(height: 18),
              // Item Notifikasi 1: Status Gateway
              Container(
                padding: const EdgeInsets.all(14),
                decoration: BoxDecoration(
                  color: isDark ? const Color(0xFF0F172A) : const Color(0xFFF1F5F9),
                  borderRadius: BorderRadius.circular(16),
                  border: Border.all(
                    color: const Color(0xFF10B981).withValues(alpha: 0.25),
                  ),
                ),
                child: Row(
                  children: [
                    Container(
                      padding: const EdgeInsets.all(6),
                      decoration: const BoxDecoration(
                        color: Color(0xFF10B981),
                        shape: BoxShape.circle,
                      ),
                      child: const Icon(Icons.check, size: 14, color: Colors.white),
                    ),
                    const SizedBox(width: 12),
                    const Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            'Koneksi Gateway Stabil',
                            style: TextStyle(fontSize: 13.5, fontWeight: FontWeight.w700),
                          ),
                          SizedBox(height: 2),
                          Text(
                            'Node server WhatsApp API terhubung normal.',
                            style: TextStyle(fontSize: 12, color: Colors.grey),
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 10),
              // Item Notifikasi 2: Info Broadcast
              Container(
                padding: const EdgeInsets.all(14),
                decoration: BoxDecoration(
                  color: isDark ? const Color(0xFF0F172A) : const Color(0xFFF1F5F9),
                  borderRadius: BorderRadius.circular(16),
                  border: Border.all(
                    color: primary.withValues(alpha: 0.20),
                  ),
                ),
                child: Row(
                  children: [
                    Container(
                      padding: const EdgeInsets.all(6),
                      decoration: BoxDecoration(
                        color: primary,
                        shape: BoxShape.circle,
                      ),
                      child: const Icon(Icons.campaign_rounded, size: 14, color: Colors.white),
                    ),
                    const SizedBox(width: 12),
                    const Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            'Siap Melakukan Blast Pesan',
                            style: TextStyle(fontSize: 13.5, fontWeight: FontWeight.w700),
                          ),
                          SizedBox(height: 2),
                          Text(
                            'Gunakan menu Antrean & Template untuk mulai.',
                            style: TextStyle(fontSize: 12, color: Colors.grey),
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 18),
              SizedBox(
                width: double.infinity,
                child: FolkButton(
                  onPressed: () => Navigator.pop(ctx),
                  child: Container(
                    padding: const EdgeInsets.symmetric(vertical: 12),
                    decoration: BoxDecoration(
                      color: primary,
                      borderRadius: BorderRadius.circular(12),
                    ),
                    child: const Center(
                      child: Text(
                        'Tutup',
                        style: TextStyle(color: Colors.white, fontWeight: FontWeight.bold),
                      ),
                    ),
                  ),
                ),
              ),
            ],
          ),
        );
      },
    );
  }

  Widget _buildTopBarAvatar(BuildContext context, UserModel user) {
    final primary = Theme.of(context).colorScheme.primary;
    final avatarUrl = user.avatarUrl;

    if (avatarUrl != null && avatarUrl.startsWith('preset:')) {
      final preset = kAvatarPresets.firstWhere(
        (p) => p.id == avatarUrl,
        orElse: () => kAvatarPresets.first,
      );
      return Container(
        width: 34,
        height: 34,
        decoration: BoxDecoration(
          gradient: LinearGradient(
            colors: [preset.bgGradientStart, preset.bgGradientEnd],
            begin: Alignment.topLeft,
            end: Alignment.bottomRight,
          ),
          borderRadius: BorderRadius.circular(11),
        ),
        child: Icon(preset.icon, color: Colors.white, size: 18),
      );
    } else if (avatarUrl != null && avatarUrl.isNotEmpty) {
      final isLocal = File(avatarUrl).existsSync();
      final networkUrl = avatarUrl.startsWith('http')
          ? avatarUrl
          : '${ApiService().baseUrl.replaceAll(RegExp(r'/api\.php.*$'), '')}/$avatarUrl';

      return Container(
        width: 34,
        height: 34,
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(11),
          boxShadow: [
            BoxShadow(
              color: primary.withValues(alpha: 0.25),
              blurRadius: 4,
            ),
          ],
        ),
        clipBehavior: Clip.antiAlias,
        child: isLocal
            ? Image.file(
                File(avatarUrl),
                fit: BoxFit.cover,
                errorBuilder: (_, _, _) => _buildInitialsTop(primary, user),
              )
            : Image.network(
                networkUrl,
                fit: BoxFit.cover,
                errorBuilder: (_, _, _) => _buildInitialsTop(primary, user),
              ),
      );
    }

    return _buildInitialsTop(primary, user);
  }

  Widget _buildInitialsTop(Color primary, UserModel user) {
    return Container(
      width: 34,
      height: 34,
      decoration: BoxDecoration(
        color: primary,
        borderRadius: BorderRadius.circular(11),
      ),
      child: Center(
        child: Text(
          user.fullName.isNotEmpty ? user.fullName[0].toUpperCase() : user.username[0].toUpperCase(),
          style: const TextStyle(color: Colors.white, fontWeight: FontWeight.bold, fontSize: 15),
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    // watch: shell dibangun ulang saat login selesai (markAuthenticated). Tanpa ini,
    // shell yang sudah terlanjur dibangun tanpa user tidak pernah tahu user sudah ada.
    context.watch<AuthNotifier>();
    final user = ApiService().currentUser;
    if (user == null) {
      return const Scaffold(
        body: Center(
          child: Column(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              CircularProgressIndicator(),
              SizedBox(height: 16),
              Text('Loading user data...', style: TextStyle(fontSize: 14)),
            ],
          ),
        ),
      );
    }

    final isSuperAdmin = user.role == 'superadmin';
    final mnt = _maintenanceConfig;
    final isMaintenanceActive = mnt != null && (mnt['enabled'] == true || mnt['enabled'] == 1 || mnt['enabled'] == '1');

    // Jika mode maintenance aktif dan user BUKAN superadmin -> Kunci SELURUH dashboard shell
    if (isMaintenanceActive && !isSuperAdmin) {
      final isEn = context.locale.languageCode == 'en';
      final titleId = mnt['title_id']?.toString().trim();
      final titleEn = mnt['title_en']?.toString().trim();
      final legacyTitle = mnt['title']?.toString().trim();
      String resolvedTitle = '';
      if (isEn) {
        // Mode English: Hanya gunakan title_en kustom jika diisi admin.
        // Jika title_en kosong, JANGAN PERNAH mengambil teks Indonesia (title_id / legacyTitle),
        // melainkan langsung gunakan terjemahan default bahasa Inggris.
        if (titleEn != null && titleEn.isNotEmpty) {
          resolvedTitle = titleEn;
        } else {
          resolvedTitle = 'maintenance.default_title'.tr();
        }
      } else {
        if (titleId != null && titleId.isNotEmpty) {
          resolvedTitle = titleId;
        } else if (legacyTitle != null && legacyTitle.isNotEmpty) {
          resolvedTitle = legacyTitle;
        } else {
          resolvedTitle = 'maintenance.default_title'.tr();
        }
      }

      final messageId = mnt['message_id']?.toString().trim();
      final messageEn = mnt['message_en']?.toString().trim();
      final legacyMsg = mnt['message']?.toString().trim();

      String resolvedMessage = '';
      if (isEn) {
        // Mode English: Hanya gunakan message_en kustom jika diisi admin.
        // Jika message_en kosong, JANGAN PERNAH mengambil teks Indonesia (message_id / legacyMsg),
        // melainkan langsung gunakan terjemahan default bahasa Inggris.
        if (messageEn != null && messageEn.isNotEmpty) {
          resolvedMessage = messageEn;
        } else {
          resolvedMessage = 'maintenance.default_desc'.tr();
        }
      } else {
        if (messageId != null && messageId.isNotEmpty) {
          resolvedMessage = messageId;
        } else if (legacyMsg != null && legacyMsg.isNotEmpty) {
          resolvedMessage = legacyMsg;
        } else {
          resolvedMessage = 'maintenance.default_desc'.tr();
        }
      }

      return MaintenanceScreen(
        title: resolvedTitle,
        message: resolvedMessage,
        until: mnt['until']?.toString() ?? '',
        contactUrl: mnt['contact_url']?.toString() ?? '',
        isRetrying: _isCheckingMaintenance,
        onRetry: () async {
          setState(() => _isCheckingMaintenance = true);
          await _checkMaintenance();
          if (mounted) setState(() => _isCheckingMaintenance = false);
        },
      );
    }

    final currentRoute = GoRouterState.of(context).matchedLocation;
    final tabIndex = _tabs.indexWhere((t) => t.route == currentRoute);
    // Halaman di luar tab (mis. Users, Servers) tetap menandai "Lainnya".
    final selected = tabIndex >= 0 ? tabIndex : _tabs.length - 1;
    final isHome = currentRoute == '/dashboard/home';
    final isProfile = currentRoute == '/dashboard/profile';
    final isTopLevelTab = _tabs.any((t) => t.route == currentRoute);
    final shouldShowBottomBar = isTopLevelTab && !isProfile;
    ShellHistory.track(currentRoute);
    final curUser = ApiService().currentUser;
    final isSuper = curUser?.role == 'superadmin';
    final title = isProfile
        ? 'profile.title'.tr()
        : (currentRoute == '/dashboard/users'
            ? (isSuper ? 'users.manage_users'.tr() : 'users.manage_cs'.tr())
            : (kMenuItems
                .where((m) => m.route == currentRoute)
                .map((m) => m.labelKey.tr())
                .firstOrNull ?? 'lainnya.title'.tr()));

    return PopScope(
      // Back Android ditangani di sini, bukan oleh go_router. Di Beranda aplikasi keluar;
      // di halaman lain kembali ke Beranda. Kalau go_router yang menangani, back di
      // Beranda kembali ke halaman sebelumnya (Blast), bukan keluar.
      canPop: false,
      onPopInvokedWithResult: (didPop, _) {
        if (didPop) return;
        shellBack(context);
      },
      child: Scaffold(
        extendBody: true, // Memungkinkan content memanjang di belakang floating bottom bar
        appBar: isHome
            ? AppBar(
                automaticallyImplyLeading: false,
                titleSpacing: 16,
                title: Row(
                  children: [
                    Image.asset(
                      'assets/logo.png',
                      width: 32,
                      height: 32,
                      errorBuilder: (_, _, _) => const Icon(Icons.bolt, size: 32),
                    ),
                    const SizedBox(width: 10),
                    Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        const Text('WA-Blast', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 16)),
                        Text(
                          'Business Gateway',
                          style: TextStyle(
                            fontSize: 11,
                            fontWeight: FontWeight.w500,
                            color: Theme.of(context).textTheme.bodySmall?.color,
                          ),
                        ),
                      ],
                    ),
                  ],
                ),
                actions: [
                  IconButton(
                    icon: const Icon(Icons.notifications_none),
                    tooltip: 'common.notifications'.tr(),
                    onPressed: () => _showNotificationSheet(context),
                  ),
                  Padding(
                    padding: const EdgeInsets.only(right: 12),
                    child: FolkButton(
                      onPressed: () => context.go('/dashboard/profile'),
                      child: _buildTopBarAvatar(context, user),
                    ),
                  ),
                ],
              )
            : currentRoute == '/dashboard/lainnya' || currentRoute == '/dashboard/kirim' || currentRoute == '/dashboard/devices' || isProfile
                ? null
                : AppBar(
                    automaticallyImplyLeading: false,
                    leading: IconButton(
                      icon: const Icon(Icons.arrow_back),
                      tooltip: 'common.back'.tr(),
                      onPressed: () => shellBack(context),
                    ),
                    title: Text(title),
                  ),
        body: NotificationListener<UserScrollNotification>(
          onNotification: (notification) {
            // Abaikan scroll horizontal (seperti tabel horizontal pada laporan / perangkat)
            if (notification.metrics.axis != Axis.vertical) return false;

            // Jika posisi scroll masih dekat dengan puncak (<= 24px), pastikan bottom bar selalu tampil
            if (notification.metrics.pixels <= 24) {
              if (!_isBottomBarVisible) {
                setState(() => _isBottomBarVisible = true);
              }
              return false;
            }

            // Logika Scroll FolkPatch (ScrollState.kt):
            // Scroll ke bawah (ScrollDirection.reverse): hide bottom bar
            // Scroll ke atas (ScrollDirection.forward): show bottom bar
            if (notification.direction == ScrollDirection.reverse) {
              if (_isBottomBarVisible) {
                setState(() => _isBottomBarVisible = false);
              }
            } else if (notification.direction == ScrollDirection.forward) {
              if (!_isBottomBarVisible) {
                setState(() => _isBottomBarVisible = true);
              }
            }
            return false;
          },
          child: Stack(
            children: [
              Positioned.fill(
                child: FadeTransition(
                  opacity: _fadeAnimation,
                  child: ScaleTransition(
                    scale: _scaleAnimation,
                    child: widget.navigationShell,
                  ),
                ),
              ),
              if (shouldShowBottomBar)
                FolkFloatingBottomBar(
                  visible: _isBottomBarVisible,
                  selectedIndex: selected,
                  items: [
                    for (final t in _tabs)
                      FolkNavItem(
                        icon: t.icon,
                        activeIcon: t.activeIcon,
                        label: t.labelKey.tr(),
                        route: t.route,
                      ),
                  ],
                  onItemSelected: (i) {
                    context.go(_tabs[i].route);
                  },
                ),
            ],
          ),
        ),
      ),
    );
  }
}
