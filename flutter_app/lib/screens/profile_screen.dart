import 'dart:io';
import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:go_router/go_router.dart';
import 'package:provider/provider.dart';

import '../core/router/auth_notifier.dart';
import '../core/router/shell_back.dart';
import '../core/theme/app_haptics.dart';
import '../core/utils/app_url_launcher.dart';
import '../core/widgets/app_notification.dart';
import '../core/widgets/folk_button.dart';
import '../models/models.dart';
import '../services/api_service.dart';

/// Pilihan Preset Avatar yang modern & ekspresif
class AvatarPreset {
  final String id;
  final String label;
  final IconData icon;
  final Color bgGradientStart;
  final Color bgGradientEnd;

  const AvatarPreset({
    required this.id,
    required this.label,
    required this.icon,
    required this.bgGradientStart,
    required this.bgGradientEnd,
  });
}

const List<AvatarPreset> kAvatarPresets = [
  AvatarPreset(
    id: 'preset:shield',
    label: 'Cyber Shield',
    icon: Icons.security_rounded,
    bgGradientStart: Color(0xFF3B82F6),
    bgGradientEnd: Color(0xFF1D4ED8),
  ),
  AvatarPreset(
    id: 'preset:bolt',
    label: 'Rocket Blast',
    icon: Icons.bolt_rounded,
    bgGradientStart: Color(0xFFF59E0B),
    bgGradientEnd: Color(0xFFD97706),
  ),
  AvatarPreset(
    id: 'preset:crown',
    label: 'Super Admin',
    icon: Icons.workspace_premium_rounded,
    bgGradientStart: Color(0xFF8B5CF6),
    bgGradientEnd: Color(0xFF6D28D9),
  ),
  AvatarPreset(
    id: 'preset:chat',
    label: 'Smart CS',
    icon: Icons.forum_rounded,
    bgGradientStart: Color(0xFF10B981),
    bgGradientEnd: Color(0xFF047857),
  ),
  AvatarPreset(
    id: 'preset:bot',
    label: 'AI Automation',
    icon: Icons.smart_toy_rounded,
    bgGradientStart: Color(0xFF06B6D4),
    bgGradientEnd: Color(0xFF0891B2),
  ),
  AvatarPreset(
    id: 'preset:support',
    label: 'Operator Pro',
    icon: Icons.headset_mic_rounded,
    bgGradientStart: Color(0xFFEC4899),
    bgGradientEnd: Color(0xFFBE185D),
  ),
];

class ProfileScreen extends StatefulWidget {
  const ProfileScreen({super.key});

  @override
  State<ProfileScreen> createState() => _ProfileScreenState();
}

class _ProfileScreenState extends State<ProfileScreen> {
  late TextEditingController _fullNameCtrl;
  late TextEditingController _businessNameCtrl;
  late TextEditingController _passwordCtrl;

  bool _isSaving = false;
  String? _selectedAvatarUrl;
  bool _obscurePassword = true;

  @override
  void initState() {
    super.initState();
    final user = ApiService().currentUser;
    _fullNameCtrl = TextEditingController(text: user?.fullName ?? '');
    _businessNameCtrl = TextEditingController(text: user?.businessName ?? '');
    _passwordCtrl = TextEditingController();
    _selectedAvatarUrl = user?.avatarUrl;
  }

  @override
  void dispose() {
    _fullNameCtrl.dispose();
    _businessNameCtrl.dispose();
    _passwordCtrl.dispose();
    super.dispose();
  }

  Widget _buildAvatarDisplay({double size = 96, bool showEditBadge = true}) {
    final user = ApiService().currentUser;
    final primary = Theme.of(context).colorScheme.primary;

    Widget avatarContent;

    if (_selectedAvatarUrl != null && _selectedAvatarUrl!.startsWith('preset:')) {
      final preset = kAvatarPresets.firstWhere(
        (p) => p.id == _selectedAvatarUrl,
        orElse: () => kAvatarPresets.first,
      );
      avatarContent = Container(
        width: size,
        height: size,
        decoration: BoxDecoration(
          gradient: LinearGradient(
            colors: [preset.bgGradientStart, preset.bgGradientEnd],
            begin: Alignment.topLeft,
            end: Alignment.bottomRight,
          ),
          borderRadius: BorderRadius.circular(size * 0.32),
          boxShadow: [
            BoxShadow(
              color: preset.bgGradientEnd.withValues(alpha: 0.35),
              blurRadius: 16,
              offset: const Offset(0, 6),
            ),
          ],
        ),
        child: Icon(preset.icon, color: Colors.white, size: size * 0.52),
      );
    } else if (_selectedAvatarUrl != null && _selectedAvatarUrl!.isNotEmpty) {
      final isLocal = File(_selectedAvatarUrl!).existsSync();
      final networkUrl = _selectedAvatarUrl!.startsWith('http')
          ? _selectedAvatarUrl!
          : '${ApiService().baseUrl.replaceAll(RegExp(r'/api\.php.*$'), '')}/${_selectedAvatarUrl!}';

      avatarContent = Container(
        width: size,
        height: size,
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(size * 0.32),
          boxShadow: [
            BoxShadow(
              color: primary.withValues(alpha: 0.25),
              blurRadius: 16,
              offset: const Offset(0, 6),
            ),
          ],
        ),
        clipBehavior: Clip.antiAlias,
        child: isLocal
            ? Image.file(
                File(_selectedAvatarUrl!),
                fit: BoxFit.cover,
                errorBuilder: (_, _, _) => _buildInitials(size, user),
              )
            : Image.network(
                networkUrl,
                fit: BoxFit.cover,
                errorBuilder: (_, _, _) => _buildInitials(size, user),
              ),
      );
    } else {
      avatarContent = _buildInitials(size, user);
    }

    if (!showEditBadge) return avatarContent;

    return Stack(
      children: [
        avatarContent,
        Positioned(
          right: 0,
          bottom: 0,
          child: Container(
            padding: const EdgeInsets.all(6),
            decoration: BoxDecoration(
              color: primary,
              shape: BoxShape.circle,
              border: Border.all(
                color: Theme.of(context).scaffoldBackgroundColor,
                width: 2.5,
              ),
              boxShadow: [
                BoxShadow(
                  color: Colors.black.withValues(alpha: 0.2),
                  blurRadius: 6,
                  offset: const Offset(0, 2),
                ),
              ],
            ),
            child: const Icon(
              Icons.camera_alt_rounded,
              color: Colors.white,
              size: 16,
            ),
          ),
        ),
      ],
    );
  }

  Widget _buildInitials(double size, UserModel? user) {
    final primary = Theme.of(context).colorScheme.primary;
    final initial = (user?.fullName.isNotEmpty ?? false)
        ? user!.fullName[0].toUpperCase()
        : (user?.username.isNotEmpty ?? false)
            ? user!.username[0].toUpperCase()
            : 'U';

    return Container(
      width: size,
      height: size,
      decoration: BoxDecoration(
        gradient: LinearGradient(
          colors: [primary, primary.withValues(alpha: 0.8)],
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
        ),
        borderRadius: BorderRadius.circular(size * 0.32),
        boxShadow: [
          BoxShadow(
            color: primary.withValues(alpha: 0.35),
            blurRadius: 16,
            offset: const Offset(0, 6),
          ),
        ],
      ),
      child: Center(
        child: Text(
          initial,
          style: TextStyle(
            fontSize: size * 0.44,
            fontWeight: FontWeight.w800,
            color: Colors.white,
          ),
        ),
      ),
    );
  }

  Future<void> _pickImageFile() async {
    AppHaptics.lightImpact();
    try {
      final files = await FilePicker.pickFiles(
        type: FileType.image,
      );

      if (files.isNotEmpty && files.first.path != null) {
        setState(() {
          _selectedAvatarUrl = files.first.path;
        });
        if (mounted) {
          AppNotification.showSuccess(context, 'Foto profil terpilih');
        }
      }
    } catch (e) {
      if (mounted) {
        AppNotification.showError(context, 'Gagal memilih gambar: $e');
      }
    }
  }

  void _showAvatarPickerModal() {
    AppHaptics.selectionClick();
    final isDark = Theme.of(context).brightness == Brightness.dark;
    final primary = Theme.of(context).colorScheme.primary;

    showModalBottomSheet(
      context: context,
      backgroundColor: Colors.transparent,
      isScrollControlled: true,
      builder: (ctx) {
        return StatefulBuilder(
          builder: (modalCtx, setModalState) {
            return Container(
              decoration: BoxDecoration(
                color: isDark ? const Color(0xFF1E293B) : Colors.white,
                borderRadius: const BorderRadius.vertical(top: Radius.circular(28)),
                boxShadow: [
                  BoxShadow(
                    color: Colors.black.withValues(alpha: isDark ? 0.4 : 0.1),
                    blurRadius: 24,
                    offset: const Offset(0, -6),
                  ),
                ],
              ),
              padding: const EdgeInsets.fromLTRB(20, 12, 20, 32),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Center(
                    child: Container(
                      width: 44,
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
                        child: Icon(Icons.face_retouching_natural_rounded, color: primary, size: 22),
                      ),
                      const SizedBox(width: 12),
                      Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            'profile.choose_avatar'.tr(),
                            style: const TextStyle(fontSize: 17, fontWeight: FontWeight.bold),
                          ),
                          Text(
                            'profile.photo_option_desc'.tr(),
                            style: const TextStyle(fontSize: 12, color: Colors.grey),
                          ),
                        ],
                      ),
                    ],
                  ),
                  const SizedBox(height: 20),

                  // Opsi Ambil Foto dari Galeri
                  ListTile(
                    leading: Container(
                      padding: const EdgeInsets.all(10),
                      decoration: BoxDecoration(
                        color: const Color(0xFF10B981).withValues(alpha: 0.15),
                        borderRadius: BorderRadius.circular(12),
                      ),
                      child: const Icon(Icons.photo_library_rounded, color: Color(0xFF10B981), size: 22),
                    ),
                    title: Text('profile.pick_from_gallery'.tr(), style: const TextStyle(fontWeight: FontWeight.w600)),
                    subtitle: Text('profile.gallery_format_hint'.tr(), style: const TextStyle(fontSize: 12)),
                    trailing: const Icon(Icons.chevron_right),
                    shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
                    tileColor: isDark ? const Color(0xFF0F172A) : const Color(0xFFF8FAFC),
                    onTap: () {
                      Navigator.pop(ctx);
                      _pickImageFile();
                    },
                  ),
                  const SizedBox(height: 14),

                  Text(
                    'profile.preset_avatar_title'.tr(),
                    style: const TextStyle(fontSize: 13, fontWeight: FontWeight.bold, color: Colors.grey),
                  ),
                  const SizedBox(height: 10),

                  // Grid Avatar Karakter Folk
                  Wrap(
                    spacing: 12,
                    runSpacing: 12,
                    children: kAvatarPresets.map((preset) {
                      final isSelected = _selectedAvatarUrl == preset.id;
                      return GestureDetector(
                        onTap: () {
                          AppHaptics.selectionClick();
                          setState(() {
                            _selectedAvatarUrl = preset.id;
                          });
                          Navigator.pop(ctx);
                        },
                        child: Container(
                          width: 72,
                          padding: const EdgeInsets.all(8),
                          decoration: BoxDecoration(
                            color: isDark ? const Color(0xFF0F172A) : const Color(0xFFF8FAFC),
                            borderRadius: BorderRadius.circular(16),
                            border: Border.all(
                              color: isSelected ? primary : Colors.transparent,
                              width: 2.5,
                            ),
                          ),
                          child: Column(
                            mainAxisSize: MainAxisSize.min,
                            children: [
                              Container(
                                width: 48,
                                height: 48,
                                decoration: BoxDecoration(
                                  gradient: LinearGradient(
                                    colors: [preset.bgGradientStart, preset.bgGradientEnd],
                                    begin: Alignment.topLeft,
                                    end: Alignment.bottomRight,
                                  ),
                                  borderRadius: BorderRadius.circular(16),
                                ),
                                child: Icon(preset.icon, color: Colors.white, size: 24),
                              ),
                              const SizedBox(height: 6),
                              Text(
                                preset.label,
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                textAlign: TextAlign.center,
                                style: TextStyle(
                                  fontSize: 10,
                                  fontWeight: isSelected ? FontWeight.bold : FontWeight.w500,
                                  color: isSelected ? primary : null,
                                ),
                              ),
                            ],
                          ),
                        ),
                      );
                    }).toList(),
                  ),

                  if (_selectedAvatarUrl != null) ...[
                    const SizedBox(height: 14),
                    ListTile(
                      leading: const Icon(Icons.refresh_rounded, color: Colors.orangeAccent),
                      title: Text('profile.reset_initials'.tr(), style: const TextStyle(fontWeight: FontWeight.w600)),
                      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
                      tileColor: isDark ? const Color(0xFF0F172A) : const Color(0xFFF8FAFC),
                      onTap: () {
                        AppHaptics.lightImpact();
                        setState(() {
                          _selectedAvatarUrl = '';
                        });
                        Navigator.pop(ctx);
                      },
                    ),
                  ],
                ],
              ),
            );
          },
        );
      },
    );
  }

  Future<void> _saveProfile() async {
    final user = ApiService().currentUser;
    if (user == null) return;

    final newFullName = _fullNameCtrl.text.trim();
    final newBusinessName = _businessNameCtrl.text.trim();
    final newPass = _passwordCtrl.text.trim();

    if (newFullName.isEmpty) {
      AppNotification.showInfo(context, 'profile.err_name_empty'.tr());
      return;
    }

    AppHaptics.mediumImpact();
    setState(() => _isSaving = true);

    try {
      String? finalAvatarUrl = _selectedAvatarUrl;

      // Jika user memilih file baru dari galeri lokal HP, unggah ke server hosting
      if (_selectedAvatarUrl != null &&
          !_selectedAvatarUrl!.startsWith('preset:') &&
          !_selectedAvatarUrl!.startsWith('uploads/') &&
          !_selectedAvatarUrl!.startsWith('http') &&
          File(_selectedAvatarUrl!).existsSync()) {
        final uploadRes = await ApiService().uploadAvatar(_selectedAvatarUrl!);
        if (uploadRes['ok'] == true && uploadRes['avatar_url'] != null) {
          finalAvatarUrl = uploadRes['avatar_url'] as String;
          _selectedAvatarUrl = finalAvatarUrl;
        } else {
          if (mounted) {
            AppNotification.showError(
              context,
              uploadRes['error'] ?? 'Gagal mengunggah foto profil ke server',
            );
          }
          return;
        }
      }

      final isOperator = user.role == 'operator';

      // 1. Simpan perubahan akun & profil ke Server API
      if (newPass.isNotEmpty) {
        await ApiService().updateAccount(
          user.id,
          newPassword: newPass,
        );
      }

      // Parity PHP usahaBlock(): Operator tidak boleh mengirim business_name ke server (akan 403 Forbidden)
      final res = await ApiService().updateProfile(
        fullName: newFullName,
        businessName: isOperator ? null : (newBusinessName.isNotEmpty ? newBusinessName : null),
        avatarUrl: finalAvatarUrl,
      );

      if (res['ok'] == true) {
        // 2. Update status currentUser lokal
        final updatedUser = user.copyWith(
          fullName: newFullName,
          businessName: isOperator ? user.businessName : newBusinessName,
          avatarUrl: finalAvatarUrl,
        );
        await ApiService().updateCurrentUserLocal(updatedUser);

        if (mounted) {
          // Trigger build ulang dashboard shell & notifier
          context.read<AuthNotifier>().markAuthenticated();
          AppNotification.showSuccess(context, 'profile.updated'.tr());
          _passwordCtrl.clear();
        }
      } else {
        if (mounted) {
          AppNotification.showError(
            context,
            res['error'] ?? 'profile.err_update_profile'.tr(),
          );
        }
      }
    } catch (e) {
      if (mounted) {
        AppNotification.showError(context, 'Terjadi kesalahan: $e');
      }
    } finally {
      if (mounted) {
        setState(() => _isSaving = false);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final user = ApiService().currentUser;
    final isOperator = user?.role == 'operator';
    final isDark = Theme.of(context).brightness == Brightness.dark;
    final primary = Theme.of(context).colorScheme.primary;

    if (user == null) {
      return Scaffold(
        appBar: AppBar(title: Text('profile.user_profile'.tr())),
        body: Center(child: Text('profile.not_found'.tr())),
      );
    }

    return Scaffold(
      appBar: AppBar(
        automaticallyImplyLeading: false,
        leading: IconButton(
          icon: const Icon(Icons.arrow_back),
          tooltip: 'common.back'.tr(),
          onPressed: () => shellBack(context),
        ),
        title: Text('profile.title'.tr(), style: const TextStyle(fontWeight: FontWeight.bold)),
      ),
      body: SingleChildScrollView(
        padding: const EdgeInsets.fromLTRB(20, 12, 20, 100),
        child: Column(
          children: [
            // Header Kartu Profil Hero
            Container(
              width: double.infinity,
              padding: const EdgeInsets.symmetric(vertical: 24, horizontal: 20),
              decoration: BoxDecoration(
                gradient: LinearGradient(
                  colors: isDark
                      ? [const Color(0xFF1E293B), const Color(0xFF0F172A)]
                      : [Colors.white, const Color(0xFFF8FAFC)],
                  begin: Alignment.topLeft,
                  end: Alignment.bottomRight,
                ),
                borderRadius: BorderRadius.circular(24),
                border: Border.all(
                  color: isDark ? Colors.white10 : Colors.black.withValues(alpha: 0.05),
                ),
                boxShadow: [
                  BoxShadow(
                    color: Colors.black.withValues(alpha: isDark ? 0.3 : 0.04),
                    blurRadius: 16,
                    offset: const Offset(0, 4),
                  ),
                ],
              ),
              child: Column(
                children: [
                  FolkButton(
                    onPressed: _showAvatarPickerModal,
                    child: _buildAvatarDisplay(size: 96),
                  ),
                  const SizedBox(height: 14),
                  Text(
                    user.fullName.isNotEmpty ? user.fullName : user.username,
                    style: const TextStyle(fontSize: 20, fontWeight: FontWeight.bold),
                  ),
                  const SizedBox(height: 4),
                  Text(
                    '@${user.username}',
                    style: const TextStyle(fontSize: 13.5, color: Colors.grey, fontWeight: FontWeight.w500),
                  ),
                  const SizedBox(height: 10),
                  Container(
                    padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 6),
                    decoration: BoxDecoration(
                      color: primary.withValues(alpha: 0.15),
                      borderRadius: BorderRadius.circular(20),
                    ),
                    child: Text(
                      user.getRoleLabel(),
                      style: TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700, color: primary),
                    ),
                  ),
                ],
              ),
            ),
            const SizedBox(height: 22),

            // Form Pengaturan Tampilan & Identitas
            Container(
              width: double.infinity,
              padding: const EdgeInsets.all(20),
              decoration: BoxDecoration(
                color: isDark ? const Color(0xFF1E293B) : Colors.white,
                borderRadius: BorderRadius.circular(20),
                border: Border.all(
                  color: isDark ? Colors.white10 : Colors.black.withValues(alpha: 0.05),
                ),
              ),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    children: [
                      Icon(Icons.badge_rounded, color: primary, size: 20),
                      const SizedBox(width: 8),
                      Text(
                        'profile.identity_info_title'.tr(),
                        style: const TextStyle(fontSize: 16, fontWeight: FontWeight.bold),
                      ),
                    ],
                  ),
                  const SizedBox(height: 16),

                  // Display Name
                  TextField(
                    controller: _fullNameCtrl,
                    decoration: InputDecoration(
                      labelText: 'profile.display_name_label'.tr(),
                      hintText: 'profile.display_name_hint'.tr(),
                      prefixIcon: const Icon(Icons.person_outline),
                      filled: true,
                      fillColor: isDark ? const Color(0xFF0F172A) : const Color(0xFFF8FAFC),
                      border: OutlineInputBorder(
                        borderRadius: BorderRadius.circular(14),
                        borderSide: BorderSide.none,
                      ),
                    ),
                  ),
                  const SizedBox(height: 14),

                  // Business Name (Parity PHP usahaBlock(): Operator hanya membaca nama usaha pemilik)
                  TextField(
                    controller: _businessNameCtrl,
                    enabled: !isOperator,
                    decoration: InputDecoration(
                      labelText: 'profile.business_name_label'.tr(),
                      hintText: 'profile.business_name_hint'.tr(),
                      helperText: isOperator ? 'profile.business_name_operator_note'.tr() : null,
                      helperStyle: TextStyle(fontSize: 11, color: isDark ? Colors.grey.shade400 : Colors.grey.shade600),
                      prefixIcon: const Icon(Icons.business_rounded),
                      filled: true,
                      fillColor: isOperator
                          ? (isDark ? const Color(0xFF1E293B).withValues(alpha: 0.5) : Colors.grey.shade100)
                          : (isDark ? const Color(0xFF0F172A) : const Color(0xFFF8FAFC)),
                      border: OutlineInputBorder(
                        borderRadius: BorderRadius.circular(14),
                        borderSide: BorderSide.none,
                      ),
                    ),
                  ),
                  const SizedBox(height: 14),

                  // Password Baru (Opsional)
                  TextField(
                    controller: _passwordCtrl,
                    obscureText: _obscurePassword,
                    decoration: InputDecoration(
                      labelText: 'profile.new_password_label'.tr(),
                      hintText: 'profile.new_password_hint'.tr(),
                      prefixIcon: const Icon(Icons.lock_outline),
                      suffixIcon: IconButton(
                        icon: Icon(
                          _obscurePassword ? Icons.visibility_off : Icons.visibility,
                          size: 20,
                        ),
                        onPressed: () => setState(() => _obscurePassword = !_obscurePassword),
                      ),
                      filled: true,
                      fillColor: isDark ? const Color(0xFF0F172A) : const Color(0xFFF8FAFC),
                      border: OutlineInputBorder(
                        borderRadius: BorderRadius.circular(14),
                        borderSide: BorderSide.none,
                      ),
                    ),
                  ),
                  const SizedBox(height: 20),

                  // Tombol Simpan Perubahan
                  SizedBox(
                    width: double.infinity,
                    child: FolkButton(
                      onPressed: _isSaving ? null : _saveProfile,
                      child: Container(
                        padding: const EdgeInsets.symmetric(vertical: 14),
                        decoration: BoxDecoration(
                          color: primary,
                          borderRadius: BorderRadius.circular(14),
                          boxShadow: [
                            BoxShadow(
                              color: primary.withValues(alpha: 0.35),
                              blurRadius: 10,
                              offset: const Offset(0, 4),
                            ),
                          ],
                        ),
                        child: Center(
                          child: _isSaving
                              ? const SizedBox(
                                  width: 20,
                                  height: 20,
                                  child: CircularProgressIndicator(
                                    strokeWidth: 2.5,
                                    color: Colors.white,
                                  ),
                                )
                              : Row(
                                  mainAxisAlignment: MainAxisAlignment.center,
                                  children: [
                                    const Icon(Icons.save_rounded, color: Colors.white, size: 20),
                                    const SizedBox(width: 8),
                                    Text(
                                      'profile.save_changes'.tr(),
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
                    ),
                  ),
                ],
              ),
            ),
            const SizedBox(height: 20),

            // Kartu Paket & Kuota Akun
            Container(
              width: double.infinity,
              padding: const EdgeInsets.all(20),
              decoration: BoxDecoration(
                color: isDark ? const Color(0xFF1E293B) : Colors.white,
                borderRadius: BorderRadius.circular(20),
                border: Border.all(
                  color: isDark ? Colors.white10 : Colors.black.withValues(alpha: 0.05),
                ),
              ),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    children: [
                      const Icon(Icons.verified_user_rounded, color: Color(0xFF10B981), size: 20),
                      const SizedBox(width: 8),
                      Text(
                        'profile.license_status'.tr(),
                        style: const TextStyle(fontSize: 16, fontWeight: FontWeight.bold),
                      ),
                    ],
                  ),
                  const SizedBox(height: 14),
                  _buildInfoRow('profile.account_username'.tr(), user.username, isDark),
                  _buildInfoRow('profile.license_type'.tr(), user.getRoleLabel(), isDark),
                ],
              ),
            ),
            const SizedBox(height: 16),

            // Kartu Kebijakan Privasi (Google Play Requirement)
            Container(
              width: double.infinity,
              decoration: BoxDecoration(
                color: isDark ? const Color(0xFF1E293B) : Colors.white,
                borderRadius: BorderRadius.circular(20),
                border: Border.all(
                  color: isDark ? Colors.white10 : Colors.black.withValues(alpha: 0.05),
                ),
              ),
              child: ListTile(
                contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 4),
                leading: Container(
                  padding: const EdgeInsets.all(8),
                  decoration: BoxDecoration(
                    color: const Color(0xFF10B981).withValues(alpha: 0.12),
                    borderRadius: BorderRadius.circular(10),
                  ),
                  child: const Icon(Icons.privacy_tip_rounded, color: Color(0xFF10B981), size: 20),
                ),
                title: Text(
                  'profile.privacy_policy'.tr(),
                  style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 14.5),
                ),
                subtitle: Text(
                  'profile.privacy_policy_desc'.tr(),
                  style: const TextStyle(fontSize: 12, color: Colors.grey),
                ),
                trailing: const Icon(Icons.open_in_new_rounded, size: 18, color: Colors.grey),
                onTap: () async {
                  AppHaptics.lightImpact();
                  await AppUrlLauncher.openPrivacyPolicy();
                },
              ),
            ),
            const SizedBox(height: 20),

            // Tombol Logout Merah
            SizedBox(
              width: double.infinity,
              child: FolkButton(
                onPressed: () async {
                  AppHaptics.mediumImpact();
                  await ApiService().logout();
                  if (context.mounted) {
                    context.read<AuthNotifier>().markLoggedOut();
                    context.go('/login');
                  }
                },
                child: Container(
                  padding: const EdgeInsets.symmetric(vertical: 14),
                  decoration: BoxDecoration(
                    color: Colors.redAccent.withValues(alpha: 0.12),
                    borderRadius: BorderRadius.circular(14),
                    border: Border.all(color: Colors.redAccent.withValues(alpha: 0.3)),
                  ),
                  child: Center(
                    child: Row(
                      mainAxisAlignment: MainAxisAlignment.center,
                      children: [
                        const Icon(Icons.logout_rounded, color: Colors.redAccent, size: 20),
                        const SizedBox(width: 8),
                        Text(
                          'profile.logout_session'.tr(),
                          style: const TextStyle(
                            color: Colors.redAccent,
                            fontWeight: FontWeight.bold,
                            fontSize: 15,
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildInfoRow(String label, String value, bool isDark) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 6),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          Text(label, style: const TextStyle(fontSize: 13, color: Colors.grey)),
          Text(
            value,
            style: const TextStyle(fontSize: 13.5, fontWeight: FontWeight.w600),
          ),
        ],
      ),
    );
  }
}
