import 'dart:io';
import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:provider/provider.dart';
import '../core/constants/menu_items.dart';
import '../core/router/auth_notifier.dart';
import '../core/router/shell_back.dart';
import '../core/theme/app_haptics.dart';
import '../core/theme/app_theme.dart';
import '../core/theme/theme_notifier.dart';
import '../core/widgets/custom_card.dart';
import '../core/widgets/folk_button.dart';
import '../core/widgets/folk_theme_reveal.dart';
import '../services/api_service.dart';
import 'profile_screen.dart';
import 'upgrade_screen.dart';

/// Tab "Lainnya": profil, daftar menu, dan keluar. Menggantikan drawer.
class LainnyaScreen extends StatelessWidget {
  const LainnyaScreen({super.key});

  static const _layanan = ['devices', 'kirim', 'blast', 'bot', 'contacts', 'laporan'];
  static const _manajemen = ['template', 'antrean', 'pengaturan', 'users'];

  Future<void> _logout(BuildContext context) async {
    await ApiService().logout();
    if (context.mounted) {
      context.read<AuthNotifier>().markLoggedOut();
      context.go('/login');
    }
  }

  Widget _buildLainnyaAvatar(Color primary, user) {
    final avatarUrl = user?.avatarUrl;
    if (avatarUrl != null && avatarUrl.startsWith('preset:')) {
      final preset = kAvatarPresets.firstWhere(
        (p) => p.id == avatarUrl,
        orElse: () => kAvatarPresets.first,
      );
      return Container(
        width: 52,
        height: 52,
        decoration: BoxDecoration(
          gradient: LinearGradient(
            colors: [preset.bgGradientStart, preset.bgGradientEnd],
            begin: Alignment.topLeft,
            end: Alignment.bottomRight,
          ),
          borderRadius: BorderRadius.circular(16),
        ),
        child: Icon(preset.icon, color: Colors.white, size: 26),
      );
    } else if (avatarUrl != null && avatarUrl.isNotEmpty) {
      final isLocal = File(avatarUrl).existsSync();
      final networkUrl = avatarUrl.startsWith('http')
          ? avatarUrl
          : '${ApiService().baseUrl.replaceAll(RegExp(r'/api\.php.*$'), '')}/$avatarUrl';

      return Container(
        width: 52,
        height: 52,
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(16),
        ),
        clipBehavior: Clip.antiAlias,
        child: isLocal
            ? Image.file(
                File(avatarUrl),
                fit: BoxFit.cover,
                errorBuilder: (_, _, _) => _buildInitials(primary, user),
              )
            : Image.network(
                networkUrl,
                fit: BoxFit.cover,
                errorBuilder: (_, _, _) => _buildInitials(primary, user),
              ),
      );
    }
    return _buildInitials(primary, user);
  }

  Widget _buildInitials(Color primary, user) {
    return Container(
      width: 52,
      height: 52,
      decoration: BoxDecoration(
        color: primary,
        borderRadius: BorderRadius.circular(16),
      ),
      child: Center(
        child: Text(
          (user?.fullName.isNotEmpty ?? false)
              ? user!.fullName[0].toUpperCase()
              : (user?.username ?? '?')[0].toUpperCase(),
          style: const TextStyle(
            color: Colors.white,
            fontWeight: FontWeight.bold,
            fontSize: 22,
          ),
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final user = ApiService().currentUser;
    final role = user?.role;
    final primary = Theme.of(context).colorScheme.primary;
    final dark = Theme.of(context).brightness == Brightness.dark;
    final themeNotifier = context.watch<ThemeNotifier>();
    final currentPalette = themeNotifier.currentPalette;

    // Custom color map per item sesuai palet aktif
    Color getItemColor(String id) {
      return currentPalette.menuColors[id]?.bg ?? switch (id) {
        'devices' => const Color(0xFFD68A2E),
        'kirim' => const Color(0xFF457B9D),
        'blast' => const Color(0xFFC67B5C),
        'bot' => const Color(0xFFB56576),
        'contacts' => const Color(0xFF2A9D8F),
        'laporan' => const Color(0xFF6B705C),
        'template' => const Color(0xFF7B2CBF),
        'antrean' => const Color(0xFFE76F51),
        'pengaturan' => const Color(0xFF4A4E69),
        'users' => const Color(0xFF3D5A80),
        _ => primary,
      };
    }

    List<Widget> rows(List<String> ids) {
      final items = [
        for (final id in ids) kMenuItems.firstWhere((m) => m.id == id),
      ].where((m) => role != null && m.isVisibleFor(role)).toList();
      return [
        for (var i = 0; i < items.length; i++) ...[
          ListTile(
            contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 2),
            leading: Container(
              width: 38,
              height: 38,
              decoration: BoxDecoration(
                color: getItemColor(items[i].id).withValues(alpha: dark ? 0.25 : 0.15),
                borderRadius: BorderRadius.circular(12),
              ),
              child: Icon(
                items[i].icon,
                color: dark ? getItemColor(items[i].id) : getItemColor(items[i].id),
                size: 20,
              ),
            ),
            title: Text(
              items[i].id == 'users'
                  ? (role == 'superadmin' ? 'users.manage_users'.tr() : 'users.manage_cs'.tr())
                  : items[i].labelKey.tr(),
              style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 14),
            ),
            trailing: Icon(Icons.chevron_right, size: 20, color: Colors.grey.shade400),
            onTap: () {
              AppHaptics.selectionClick();
              context.go(items[i].route);
            },
          ),
          if (i < items.length - 1)
            Divider(
              height: 1,
              indent: 68,
              color: Theme.of(context).dividerColor.withValues(alpha: 0.2),
            ),
        ],
      ];
    }

    return ListView(
      padding: EdgeInsets.fromLTRB(
        AppSpacing.lg,
        MediaQuery.paddingOf(context).top + AppSpacing.lg,
        AppSpacing.lg,
        100, // Bottom padding agar tombol logout tidak tertutup floating bottom bar
      ),
      children: [
        Row(children: [
          IconButton(
            icon: const Icon(Icons.arrow_back),
            tooltip: 'common.back'.tr(),
            onPressed: () => shellBack(context),
          ),
          Expanded(
            child: Text(
              'lainnya.title'.tr(),
              style: AppTypography.headlineSmall.copyWith(fontWeight: FontWeight.bold),
            ),
          ),
        ]),
        SizedBox(height: AppSpacing.xs),
        Text(
          'lainnya.subtitle'.tr(),
          style: AppTypography.bodySmall,
        ),
        SizedBox(height: AppSpacing.lg),
        FolkButton(
          onPressed: () => context.go('/dashboard/profile'),
          child: Container(
            padding: const EdgeInsets.all(16),
            decoration: BoxDecoration(
              color: Theme.of(context).cardTheme.color ??
                  (dark ? const Color(0xFF1E293B) : Colors.white),
              borderRadius: BorderRadius.circular(20),
              border: Border.all(
                color: Theme.of(context).dividerColor.withValues(alpha: 0.2),
              ),
              boxShadow: [
                BoxShadow(
                  color: Colors.black.withValues(alpha: dark ? 0.2 : 0.03),
                  blurRadius: 10,
                  offset: const Offset(0, 3),
                ),
              ],
            ),
            child: Row(
              children: [
                _buildLainnyaAvatar(primary, user),
                const SizedBox(width: 14),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        user?.fullName.isNotEmpty == true ? user!.fullName : (user?.username ?? ''),
                        style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16),
                      ),
                      const SizedBox(height: 2),
                      Text(
                        user?.getRoleLabel() ?? '',
                        style: TextStyle(
                          fontSize: 12,
                          color: primary,
                          fontWeight: FontWeight.w600,
                        ),
                      ),
                    ],
                  ),
                ),
                Icon(Icons.chevron_right, color: Colors.grey.shade400),
              ],
            ),
          ),
        ),
        SizedBox(height: AppSpacing.md),
        CustomCard(
          padding: EdgeInsets.zero,
          child: ListTile(
            leading: Container(
              padding: const EdgeInsets.all(8),
              decoration: BoxDecoration(
                color: Colors.amber.withValues(alpha: 0.16),
                borderRadius: BorderRadius.circular(10),
              ),
              child: const Icon(Icons.workspace_premium, color: Colors.amber, size: 22),
            ),
            title: const Text('Upgrade Paket Pro', style: TextStyle(fontWeight: FontWeight.w700)),
            subtitle: Text(
              'Lihat paket Bulanan & Tahunan (Paling Hemat)',
              style: TextStyle(fontSize: 12, color: Colors.grey.shade500),
            ),
            trailing: Icon(Icons.chevron_right, color: Colors.grey.shade400),
            onTap: () {
              AppHaptics.selectionClick();
              Navigator.of(context).push(
                MaterialPageRoute(builder: (_) => const UpgradeScreen()),
              );
            },
          ),
        ),
        SizedBox(height: AppSpacing.lg),
        Text('lainnya.main_services'.tr(), style: AppTypography.labelLarge.copyWith(fontWeight: FontWeight.bold)),
        SizedBox(height: AppSpacing.sm),
        CustomCard(padding: EdgeInsets.zero, child: Column(children: rows(_layanan))),
        SizedBox(height: AppSpacing.lg),
        Text('lainnya.management_system'.tr(), style: AppTypography.labelLarge.copyWith(fontWeight: FontWeight.bold)),
        SizedBox(height: AppSpacing.sm),
        CustomCard(padding: EdgeInsets.zero, child: Column(children: rows(_manajemen))),
        SizedBox(height: AppSpacing.lg),
        CustomCard(
          padding: EdgeInsets.zero,
          child: Column(
            children: [
              Builder(
                builder: (tileContext) {
                  return ListTile(
                    leading: Container(
                      padding: const EdgeInsets.all(8),
                      decoration: BoxDecoration(
                        color: (dark ? Colors.amber : Colors.indigo).withValues(alpha: 0.15),
                        borderRadius: BorderRadius.circular(10),
                      ),
                      child: Icon(
                        dark ? Icons.light_mode : Icons.dark_mode,
                        color: dark ? Colors.amber : Colors.indigo,
                        size: 20,
                      ),
                    ),
                    title: Text('settings.theme'.tr(), style: const TextStyle(fontWeight: FontWeight.w600)),
                    subtitle: Text(
                      dark ? 'settings.theme_dark'.tr() : 'settings.theme_light'.tr(),
                      style: TextStyle(fontSize: 12, color: Colors.grey.shade500),
                    ),
                    trailing: Switch(
                      value: dark,
                      activeThumbColor: AppColors.primaryLight,
                      onChanged: (_) {
                        AppHaptics.selectionClick();
                        final box = tileContext.findRenderObject() as RenderBox?;
                        final origin = box != null
                            ? box.localToGlobal(Offset(box.size.width - 40, box.size.height / 2))
                            : Offset(MediaQuery.sizeOf(context).width - 40, 200);
                        FolkThemeRevealController.instance.triggerReveal(
                          origin: origin,
                          switchThemeCallback: () => context.read<ThemeNotifier>().toggleTheme(context),
                        );
                      },
                    ),
                    onTap: () {
                      AppHaptics.selectionClick();
                      final box = tileContext.findRenderObject() as RenderBox?;
                      final origin = box != null
                          ? box.localToGlobal(Offset(box.size.width - 40, box.size.height / 2))
                          : Offset(MediaQuery.sizeOf(context).width - 40, 200);
                      FolkThemeRevealController.instance.triggerReveal(
                        origin: origin,
                        switchThemeCallback: () => context.read<ThemeNotifier>().toggleTheme(context),
                      );
                    },
                  );
                },
              ),
              Divider(height: 1, color: Theme.of(context).dividerColor.withValues(alpha: 0.1)),
              ListTile(
                leading: Container(
                  padding: const EdgeInsets.all(8),
                  decoration: BoxDecoration(
                    color: Colors.teal.withValues(alpha: 0.15),
                    borderRadius: BorderRadius.circular(10),
                  ),
                  child: const Icon(
                    Icons.language_rounded,
                    color: Colors.teal,
                    size: 20,
                  ),
                ),
                title: Text('settings.language'.tr(), style: const TextStyle(fontWeight: FontWeight.w600)),
                subtitle: Text(
                  context.locale.languageCode == 'en' ? 'English (UK/US)' : 'Bahasa Indonesia',
                  style: TextStyle(fontSize: 12, color: Colors.grey.shade500),
                ),
                trailing: Container(
                  padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                  decoration: BoxDecoration(
                    color: dark ? const Color(0xFF334155) : const Color(0xFFF1F5F9),
                    borderRadius: BorderRadius.circular(12),
                  ),
                  child: Text(
                    context.locale.languageCode == 'en' ? '🇬🇧 EN' : '🇮🇩 ID',
                    style: TextStyle(
                      fontSize: 12,
                      fontWeight: FontWeight.bold,
                      color: primary,
                    ),
                  ),
                ),
                onTap: () {
                  AppHaptics.selectionClick();
                  _showLanguageDialog(context);
                },
              ),
            ],
          ),
        ),
        SizedBox(height: AppSpacing.lg),
        FolkButton(
          onPressed: () => _logout(context),
          child: Container(
            height: 48,
            width: double.infinity,
            decoration: BoxDecoration(
              color: Theme.of(context).colorScheme.error,
              borderRadius: BorderRadius.circular(12),
              boxShadow: [
                BoxShadow(
                  color: Theme.of(context).colorScheme.error.withValues(alpha: 0.3),
                  blurRadius: 8,
                  offset: const Offset(0, 3),
                )
              ],
            ),
            child: Row(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                const Icon(Icons.exit_to_app, color: Colors.white, size: 20),
                const SizedBox(width: 8),
                Text(
                  'dashboard.logout'.tr(),
                  style: const TextStyle(
                    color: Colors.white,
                    fontWeight: FontWeight.bold,
                    fontSize: 15,
                  ),
                ),
              ],
            ),
          ),
        ),
        const SizedBox(height: 80),
      ],
    );
  }

  void _showLanguageDialog(BuildContext context) {
    final currentCode = context.locale.languageCode;
    final isDark = Theme.of(context).brightness == Brightness.dark;

    showModalBottomSheet(
      context: context,
      backgroundColor: Colors.transparent,
      builder: (ctx) => Container(
        padding: const EdgeInsets.fromLTRB(20, 16, 20, 32),
        decoration: BoxDecoration(
          color: isDark ? const Color(0xFF1E293B) : Colors.white,
          borderRadius: const BorderRadius.vertical(top: Radius.circular(24)),
        ),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Center(
              child: Container(
                width: 40,
                height: 4,
                margin: const EdgeInsets.only(bottom: 20),
                decoration: BoxDecoration(
                  color: Colors.grey.shade400,
                  borderRadius: BorderRadius.circular(2),
                ),
              ),
            ),
            Text(
              'settings.language'.tr(),
              style: const TextStyle(fontSize: 18, fontWeight: FontWeight.bold),
            ),
            const SizedBox(height: 4),
            Text(
              'settings.language_desc'.tr(),
              style: TextStyle(fontSize: 13, color: Colors.grey.shade500),
            ),
            const SizedBox(height: 16),
            _buildLangTile(
              ctx,
              title: 'Bahasa Indonesia',
              code: 'id',
              flag: '🇮🇩',
              isSelected: currentCode == 'id',
            ),
            const SizedBox(height: 8),
            _buildLangTile(
              ctx,
              title: 'English (US/UK)',
              code: 'en',
              flag: '🇬🇧',
              isSelected: currentCode == 'en',
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildLangTile(
    BuildContext context, {
    required String title,
    required String code,
    required String flag,
    required bool isSelected,
  }) {
    final primary = Theme.of(context).colorScheme.primary;
    final isDark = Theme.of(context).brightness == Brightness.dark;

    return InkWell(
      borderRadius: BorderRadius.circular(14),
      onTap: () async {
        AppHaptics.selectionClick();
        await context.setLocale(Locale(code));
        if (context.mounted) Navigator.pop(context);
      },
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
        decoration: BoxDecoration(
          color: isSelected
              ? primary.withValues(alpha: 0.1)
              : (isDark ? const Color(0xFF0F172A) : const Color(0xFFF8FAFC)),
          borderRadius: BorderRadius.circular(14),
          border: Border.all(
            color: isSelected ? primary : (isDark ? const Color(0xFF334155) : const Color(0xFFE2E8F0)),
            width: isSelected ? 1.5 : 1,
          ),
        ),
        child: Row(
          children: [
            Text(flag, style: const TextStyle(fontSize: 22)),
            const SizedBox(width: 12),
            Expanded(
              child: Text(
                title,
                style: TextStyle(
                  fontWeight: isSelected ? FontWeight.bold : FontWeight.w500,
                  fontSize: 15,
                  color: isSelected ? primary : null,
                ),
              ),
            ),
            if (isSelected)
              Icon(Icons.check_circle_rounded, color: primary, size: 20),
          ],
        ),
      ),
    );
  }
}
