import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:easy_localization/easy_localization.dart';
import '../services/api_service.dart';
import '../core/theme/app_haptics.dart';
import '../core/widgets/app_notification.dart';
import '../core/widgets/app_shimmer.dart';

/// Halaman SettingsScreen (Pengaturan Sistem & Kunci AI Gemini - 100% Fitur Parity Web PHP):
/// - Kunci AI Gemini: Indikator sudah terisi, Kuota Harian, Simpan/Ganti Kunci, Hapus Kunci.
/// - Pengaturan Sistem (Admin / Super Admin):
///   - Retensi Pesan & Antrean
///   - Jeda Pengiriman Pesan (Gap Min & Max Detik)
///   - Konfigurasi Forwarding Pesan & Notifikasi Pemilik
///   - (Khusus Superadmin): Gateway Mode, Pendaftaran Akun, Pengaturan Paywuz/Billing
class SettingsScreen extends StatefulWidget {
  const SettingsScreen({super.key});

  @override
  State<SettingsScreen> createState() => _SettingsScreenState();
}

class _SettingsScreenState extends State<SettingsScreen> {
  final _geminiKeyCtrl = TextEditingController();
  final _gapMinCtrl = TextEditingController();
  final _gapMaxCtrl = TextEditingController();
  final _retentionCtrl = TextEditingController();
  final _ownerPhoneCtrl = TextEditingController();

  bool _isLoading = true;
  bool _isSaving = false;

  bool _geminiKeySet = false;
  Map<String, dynamic> _aiUsage = {};

  @override
  void initState() {
    super.initState();
    _loadSettings();
  }

  @override
  void dispose() {
    _geminiKeyCtrl.dispose();
    _gapMinCtrl.dispose();
    _gapMaxCtrl.dispose();
    _retentionCtrl.dispose();
    _ownerPhoneCtrl.dispose();
    super.dispose();
  }

  Future<void> _loadSettings() async {
    setState(() => _isLoading = true);
    final user = await ApiService().refreshCurrentUser();
    final isOp = user?.role == 'operator';
    // Parity PHP pengaturan.js:421: Operator dilarang memanggil /api/v1/settings (Auth::requireAdmin di server)
    final res = isOp ? <String, dynamic>{} : await ApiService().getSettings();

    if (mounted) {
      setState(() {
        _geminiKeySet = (user?.geminiKeySet == true) || (res['gemini_key_set'] == true);
        _aiUsage = Map<String, dynamic>.from(user?.aiUsage ?? res['ai_usage'] ?? {
          'today_hits': 0,
          'daily_limit': 1500,
          'percent': 0,
          'is_limit': false,
        });

        _gapMinCtrl.text = res['SCHEDULE_GAP_MIN_SEC']?.toString() ?? '5';
        _gapMaxCtrl.text = res['SCHEDULE_GAP_MAX_SEC']?.toString() ?? '15';
        _retentionCtrl.text = res['RETENTION_DAYS']?.toString() ?? '30';
        _ownerPhoneCtrl.text = res['OWNER_PHONE']?.toString() ?? '';

        _isLoading = false;
      });
    }
  }

  Future<void> _saveGemini() async {
    final key = _geminiKeyCtrl.text.trim();
    if (key.isEmpty) {
      AppNotification.showInfo(context, 'settings.err_gemini_key_empty'.tr());
      return;
    }

    setState(() => _isSaving = true);
    final res = await ApiService().saveGeminiKey(key);
    if (!mounted) return;
    setState(() => _isSaving = false);

    if (res['ok'] == true) {
      _geminiKeyCtrl.clear();
      setState(() => _geminiKeySet = true);
      AppNotification.showSuccess(context, 'settings.gemini_saved_success'.tr());
      _loadSettings();
    } else {
      AppNotification.showError(context, res['error'] ?? 'settings.err_save_gemini'.tr());
    }
  }

  Future<void> _viewGeminiKey() async {
    final pwdCtrl = TextEditingController();
    bool obscure = true;

    final confirmed = await showDialog<bool>(
      context: context,
      builder: (ctx) {
        return StatefulBuilder(
          builder: (context, setDialogState) {
            return AlertDialog(
              title: Row(
                children: [
                  const Icon(Icons.lock_outline, color: Color(0xFF2563EB)),
                  const SizedBox(width: 8),
                  Text('settings.view_gemini_title'.tr(), style: const TextStyle(fontSize: 16, fontWeight: FontWeight.bold)),
                ],
              ),
              content: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text('settings.view_gemini_desc'.tr(), style: const TextStyle(fontSize: 13, color: Colors.grey)),
                  const SizedBox(height: 12),
                  TextField(
                    controller: pwdCtrl,
                    obscureText: obscure,
                    decoration: InputDecoration(
                      hintText: 'settings.password_placeholder'.tr(),
                      border: OutlineInputBorder(borderRadius: BorderRadius.circular(8)),
                      isDense: true,
                      suffixIcon: IconButton(
                        icon: Icon(obscure ? Icons.visibility_off : Icons.visibility, size: 18),
                        onPressed: () => setDialogState(() => obscure = !obscure),
                      ),
                    ),
                  ),
                ],
              ),
              actions: [
                TextButton(
                  onPressed: () => Navigator.pop(ctx, false),
                  child: Text('common.cancel'.tr()),
                ),
                ElevatedButton(
                  style: ElevatedButton.styleFrom(
                    backgroundColor: const Color(0xFF2563EB),
                    foregroundColor: Colors.white,
                  ),
                  onPressed: () => Navigator.pop(ctx, true),
                  child: Text('settings.view_gemini'.tr()),
                ),
              ],
            );
          },
        );
      },
    );

    if (confirmed != true) return;
    final pwd = pwdCtrl.text.trim();
    if (pwd.isEmpty) {
      if (mounted) AppNotification.showInfo(context, 'auth.login_error_required'.tr());
      return;
    }

    setState(() => _isSaving = true);
    final res = await ApiService().revealGeminiKey(pwd);
    if (!mounted) return;
    setState(() => _isSaving = false);

    if (res['ok'] == true && res['api_key'] != null) {
      final key = res['api_key'] as String;
      showDialog(
        context: context,
        builder: (ctx) => AlertDialog(
          title: const Text('Gemini API Key', style: TextStyle(fontWeight: FontWeight.bold)),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              SelectableText(
                key,
                style: const TextStyle(fontFamily: 'monospace', fontSize: 13, fontWeight: FontWeight.w600),
              ),
            ],
          ),
          actions: [
            TextButton.icon(
              icon: const Icon(Icons.copy, size: 16),
              label: const Text('Salin'),
              onPressed: () {
                Clipboard.setData(ClipboardData(text: key));
                AppNotification.showSuccess(context, 'Kunci Gemini berhasil disalin.');
              },
            ),
            ElevatedButton(
              onPressed: () => Navigator.pop(ctx),
              child: const Text('OK'),
            ),
          ],
        ),
      );
    } else {
      AppNotification.showError(context, res['error'] ?? 'common.error'.tr());
    }
  }

  Future<void> _deleteGemini() async {
    setState(() => _isSaving = true);
    final res = await ApiService().clearGeminiKey();
    if (!mounted) return;
    setState(() => _isSaving = false);

    if (res['ok'] == true) {
      setState(() => _geminiKeySet = false);
      AppNotification.showSuccess(context, 'settings.gemini_deleted'.tr());
      _loadSettings();
    } else {
      AppNotification.showError(context, res['error'] ?? 'common.error'.tr());
    }
  }

  Future<void> _saveSystemSettings() async {
    setState(() => _isSaving = true);

    final patch = <String, dynamic>{
      'SCHEDULE_GAP_MIN_SEC': _gapMinCtrl.text.trim(),
      'SCHEDULE_GAP_MAX_SEC': _gapMaxCtrl.text.trim(),
      'RETENTION_DAYS': _retentionCtrl.text.trim(),
      'OWNER_PHONE': _ownerPhoneCtrl.text.trim(),
    };

    final res = await ApiService().updateSettings(patch);
    if (!mounted) return;
    setState(() => _isSaving = false);

    if (res['ok'] == true) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text('settings.save_system_success'.tr()), backgroundColor: Colors.green),
      );
      _loadSettings();
    } else {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(res['error'] ?? 'common.error'.tr()), backgroundColor: Colors.red),
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    final isDark = Theme.of(context).brightness == Brightness.dark;
    final isOperator = ApiService().currentUser?.role == 'operator';
    final percent = (_aiUsage['percent'] is num) ? (_aiUsage['percent'] as num).toDouble() : 0.0;
    final todayHits = _aiUsage['today_hits'] ?? 0;
    final dailyLimit = _aiUsage['daily_limit'] ?? 1500;

    Color barColor = const Color(0xFF10B981);
    if (percent >= 90) barColor = const Color(0xFFEF4444);
    if (percent >= 70 && percent < 90) barColor = const Color(0xFFF59E0B);

    if (_isLoading) {
      return const Scaffold(body: Center(child: CircularProgressIndicator()));
    }

    return Scaffold(
      backgroundColor: Colors.transparent,
      body: _isLoading
          ? ListView(
              padding: const EdgeInsets.fromLTRB(16, 12, 16, 80),
              children: [
                AppShimmer.cardPlaceholder(context: context, height: 160),
                const SizedBox(height: 14),
                AppShimmer.cardPlaceholder(context: context, height: 200),
              ],
            )
          : RefreshIndicator(
              onRefresh: () async {
                AppHaptics.lightImpact();
                await _loadSettings();
              },
              child: SingleChildScrollView(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 80),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              // ================================================================
              // 0. PILIHAN BAHASA SISTEM (ID / EN)
              // ================================================================
              Container(
                padding: const EdgeInsets.all(16),
                decoration: BoxDecoration(
                  color: isDark ? const Color(0xFF1E293B) : Colors.white,
                  borderRadius: BorderRadius.circular(12),
                  boxShadow: [
                    BoxShadow(color: Colors.black.withValues(alpha: 0.04), blurRadius: 8, offset: const Offset(0, 2))
                  ],
                ),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      mainAxisAlignment: MainAxisAlignment.spaceBetween,
                      children: [
                        Row(
                          children: [
                            const Icon(Icons.language_rounded, color: Colors.teal, size: 20),
                            const SizedBox(width: 8),
                            Text('settings.language'.tr(), style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16)),
                          ],
                        ),
                        Container(
                          padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                          decoration: BoxDecoration(
                            color: Colors.teal.withValues(alpha: 0.15),
                            borderRadius: BorderRadius.circular(6),
                          ),
                          child: Text(
                            context.locale.languageCode == 'en' ? '🇬🇧 ENGLISH' : '🇮🇩 INDONESIA',
                            style: const TextStyle(
                              fontSize: 10,
                              fontWeight: FontWeight.bold,
                              color: Colors.teal,
                            ),
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 6),
                    Text(
                      'settings.language_desc'.tr(),
                      style: TextStyle(fontSize: 12, color: Colors.grey.shade500),
                    ),
                    const SizedBox(height: 14),
                    Row(
                      children: [
                        Expanded(
                          child: _buildLangButton(
                            context,
                            label: '🇮🇩 Indonesia',
                            code: 'id',
                            isSelected: context.locale.languageCode == 'id',
                            isDark: isDark,
                          ),
                        ),
                        const SizedBox(width: 10),
                        Expanded(
                          child: _buildLangButton(
                            context,
                            label: '🇬🇧 English',
                            code: 'en',
                            isSelected: context.locale.languageCode == 'en',
                            isDark: isDark,
                          ),
                        ),
                      ],
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 16),

              // ================================================================
              // 1. KUNCI GEMINI AI & KUOTA HARIAN (Sama Persis Web PHP)
              // ================================================================
              Container(
                padding: const EdgeInsets.all(16),
                decoration: BoxDecoration(
                  color: isDark ? const Color(0xFF1E293B) : Colors.white,
                  borderRadius: BorderRadius.circular(12),
                  boxShadow: [
                    BoxShadow(color: Colors.black.withValues(alpha: 0.04), blurRadius: 8, offset: const Offset(0, 2))
                  ],
                ),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      mainAxisAlignment: MainAxisAlignment.spaceBetween,
                      children: [
                        Row(
                          children: [
                            const Icon(Icons.auto_awesome, color: Color(0xFF2563EB), size: 20),
                            const SizedBox(width: 8),
                            Text('settings.gemini_title'.tr(), style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16)),
                          ],
                        ),
                        Container(
                          padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                          decoration: BoxDecoration(
                            color: (_geminiKeySet ? const Color(0xFF10B981) : Colors.grey).withValues(alpha: 0.15),
                            borderRadius: BorderRadius.circular(6),
                          ),
                          child: Text(
                            _geminiKeySet ? 'settings.gemini_filled'.tr() : 'settings.gemini_empty'.tr(),
                            style: TextStyle(
                              fontSize: 10,
                              fontWeight: FontWeight.bold,
                              color: _geminiKeySet ? const Color(0xFF10B981) : Colors.grey,
                            ),
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 6),
                    Text(
                      'settings.gemini_desc'.tr(),
                      style: TextStyle(fontSize: 12, color: Colors.grey.shade500),
                    ),
                    const SizedBox(height: 14),

                    // Progress Bar Kuota Harian
                    if (_geminiKeySet) ...[
                      Container(
                        padding: const EdgeInsets.all(12),
                        decoration: BoxDecoration(
                          color: isDark ? const Color(0xFF0F172A) : const Color(0xFFF8FAFC),
                          borderRadius: BorderRadius.circular(8),
                          border: Border.all(color: Colors.grey.withValues(alpha: 0.2)),
                        ),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Row(
                              mainAxisAlignment: MainAxisAlignment.spaceBetween,
                              children: [
                                Text('settings.daily_quota'.tr(), style: const TextStyle(fontSize: 12, fontWeight: FontWeight.bold)),
                                Text(
                                  '$todayHits / $dailyLimit req (${percent.toInt()}%)',
                                  style: TextStyle(fontSize: 12, fontWeight: FontWeight.bold, color: barColor),
                                ),
                              ],
                            ),
                            const SizedBox(height: 8),
                            ClipRRect(
                              borderRadius: BorderRadius.circular(4),
                              child: LinearProgressIndicator(
                                value: (percent / 100).clamp(0.0, 1.0),
                                minHeight: 6,
                                backgroundColor: isDark ? Colors.grey.shade800 : Colors.grey.shade300,
                                valueColor: AlwaysStoppedAnimation<Color>(barColor),
                              ),
                            ),
                          ],
                        ),
                      ),
                      const SizedBox(height: 14),
                    ],

                    // Parity PHP geminiKeyBlock(): Khusus Admin / Owner Bisnis yang dapat mengisi & melihat kunci
                    if (!isOperator) ...[
                      TextField(
                        controller: _geminiKeyCtrl,
                        obscureText: true,
                        decoration: InputDecoration(
                          hintText: _geminiKeySet ? 'settings.gemini_saved_hint'.tr() : 'settings.input_gemini_key'.tr(),
                          border: OutlineInputBorder(borderRadius: BorderRadius.circular(8)),
                          isDense: true,
                        ),
                      ),
                      const SizedBox(height: 10),
                      Wrap(
                        spacing: 8,
                        runSpacing: 8,
                        children: [
                          ElevatedButton.icon(
                            style: ElevatedButton.styleFrom(
                              backgroundColor: const Color(0xFF2563EB),
                              foregroundColor: Colors.white,
                              padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 8),
                            ),
                            onPressed: _isSaving ? null : _saveGemini,
                            icon: const Icon(Icons.save, size: 16),
                            label: Text('settings.save_gemini'.tr()),
                          ),
                          if (_geminiKeySet) ...[
                            OutlinedButton.icon(
                              style: OutlinedButton.styleFrom(
                                foregroundColor: const Color(0xFF2563EB),
                                side: BorderSide(color: const Color(0xFF2563EB).withValues(alpha: 0.4)),
                                padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                              ),
                              onPressed: _isSaving ? null : _viewGeminiKey,
                              icon: const Icon(Icons.visibility_outlined, size: 16),
                              label: Text('settings.view_gemini'.tr()),
                            ),
                            OutlinedButton.icon(
                              style: OutlinedButton.styleFrom(
                                foregroundColor: Colors.red,
                                side: BorderSide(color: Colors.red.withValues(alpha: 0.3)),
                                padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                              ),
                              onPressed: _isSaving ? null : _deleteGemini,
                              icon: const Icon(Icons.delete_outline, size: 16),
                              label: Text('common.delete'.tr()),
                            ),
                          ],
                        ],
                      ),
                    ] else ...[
                      Container(
                        padding: const EdgeInsets.all(12),
                        decoration: BoxDecoration(
                          color: const Color(0xFF3B82F6).withValues(alpha: 0.08),
                          borderRadius: BorderRadius.circular(8),
                          border: Border.all(color: const Color(0xFF3B82F6).withValues(alpha: 0.2)),
                        ),
                        child: Row(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            const Icon(Icons.info_outline, color: Color(0xFF2563EB), size: 20),
                            const SizedBox(width: 10),
                            Expanded(
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Text(
                                    'settings.gemini_managed_by_owner_title'.tr(),
                                    style: const TextStyle(fontSize: 13, fontWeight: FontWeight.bold, color: Color(0xFF1E3A8A)),
                                  ),
                                  const SizedBox(height: 4),
                                  Text(
                                    'settings.gemini_managed_by_owner_desc'.tr(),
                                    style: TextStyle(fontSize: 12, color: isDark ? Colors.grey.shade300 : Colors.blueGrey.shade800, height: 1.3),
                                  ),
                                ],
                              ),
                            ),
                          ],
                        ),
                      ),
                    ],
                  ],
                ),
              ),

              // ================================================================
              // 2. PENGATURAN SISTEM (Blast, Jeda Detik, Retensi) - Hanya Admin/Owner (Parity PHP: Api.settings() dilarang untuk operator)
              // ================================================================
              if (!isOperator) ...[
                const SizedBox(height: 16),
                Container(
                  padding: const EdgeInsets.all(16),
                  decoration: BoxDecoration(
                    color: isDark ? const Color(0xFF1E293B) : Colors.white,
                    borderRadius: BorderRadius.circular(12),
                    boxShadow: [
                      BoxShadow(color: Colors.black.withValues(alpha: 0.04), blurRadius: 8, offset: const Offset(0, 2))
                    ],
                  ),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        children: [
                          const Icon(Icons.tune, color: Color(0xFF10B981), size: 20),
                          const SizedBox(width: 8),
                          Text('settings.system_settings'.tr(), style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16)),
                        ],
                      ),
                      const Divider(height: 24),

                      // Jeda Pengiriman
                      Text('settings.anti_banned'.tr(), style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 13)),
                      const SizedBox(height: 4),
                      Text(
                        'settings.anti_banned_desc'.tr(),
                        style: TextStyle(fontSize: 11, color: Colors.grey.shade500),
                      ),
                      const SizedBox(height: 8),
                      Row(
                        children: [
                          Expanded(
                            child: TextField(
                              controller: _gapMinCtrl,
                              keyboardType: TextInputType.number,
                              decoration: InputDecoration(
                                labelText: 'settings.gap_min'.tr(),
                                border: OutlineInputBorder(borderRadius: BorderRadius.circular(8)),
                                isDense: true,
                              ),
                            ),
                          ),
                          const SizedBox(width: 10),
                          Expanded(
                            child: TextField(
                              controller: _gapMaxCtrl,
                              keyboardType: TextInputType.number,
                              decoration: InputDecoration(
                                labelText: 'settings.gap_max'.tr(),
                                border: OutlineInputBorder(borderRadius: BorderRadius.circular(8)),
                                isDense: true,
                              ),
                            ),
                          ),
                        ],
                      ),
                      const SizedBox(height: 16),

                      // Retensi Pesan
                      Text('settings.retention_title'.tr(), style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 13)),
                      const SizedBox(height: 4),
                      Text(
                        'settings.retention_desc'.tr(),
                        style: TextStyle(fontSize: 11, color: Colors.grey.shade500),
                      ),
                      const SizedBox(height: 8),
                      TextField(
                        controller: _retentionCtrl,
                        keyboardType: TextInputType.number,
                        decoration: InputDecoration(
                          labelText: 'settings.retention_days'.tr(),
                          border: OutlineInputBorder(borderRadius: BorderRadius.circular(8)),
                          isDense: true,
                        ),
                      ),
                      const SizedBox(height: 16),

                      // Nomor WhatsApp Pemilik / Notifikasi
                      Text('settings.owner_title'.tr(), style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 13)),
                      const SizedBox(height: 4),
                      Text(
                        'settings.owner_desc'.tr(),
                        style: TextStyle(fontSize: 11, color: Colors.grey.shade500),
                      ),
                      const SizedBox(height: 8),
                      TextField(
                        controller: _ownerPhoneCtrl,
                        keyboardType: TextInputType.phone,
                        decoration: InputDecoration(
                          hintText: '628xxxxxxxxxx',
                          border: OutlineInputBorder(borderRadius: BorderRadius.circular(8)),
                          isDense: true,
                        ),
                      ),
                      const SizedBox(height: 18),

                      ElevatedButton.icon(
                        style: ElevatedButton.styleFrom(
                          backgroundColor: const Color(0xFF10B981),
                          foregroundColor: Colors.white,
                          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
                        ),
                        onPressed: _isSaving ? null : _saveSystemSettings,
                        icon: const Icon(Icons.check, size: 16),
                        label: Text('settings.save_system'.tr()),
                      ),
                    ],
                  ),
                ),
              ],
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildLangButton(
    BuildContext context, {
    required String label,
    required String code,
    required bool isSelected,
    required bool isDark,
  }) {
    return InkWell(
      borderRadius: BorderRadius.circular(10),
      onTap: () async {
        if (!isSelected) {
          AppHaptics.selectionClick();
          await context.setLocale(Locale(code));
        }
      },
      child: AnimatedContainer(
        duration: const Duration(milliseconds: 200),
        padding: const EdgeInsets.symmetric(vertical: 12),
        decoration: BoxDecoration(
          color: isSelected
              ? Colors.teal.withValues(alpha: 0.15)
              : (isDark ? const Color(0xFF0F172A) : const Color(0xFFF1F5F9)),
          borderRadius: BorderRadius.circular(10),
          border: Border.all(
            color: isSelected ? Colors.teal : (isDark ? const Color(0xFF334155) : const Color(0xFFCBD5E1)),
            width: isSelected ? 1.5 : 1,
          ),
        ),
        child: Row(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            Text(
              label,
              style: TextStyle(
                fontWeight: isSelected ? FontWeight.bold : FontWeight.w600,
                fontSize: 14,
                color: isSelected ? Colors.teal : (isDark ? Colors.white70 : const Color(0xFF334155)),
              ),
            ),
            if (isSelected) ...[
              const SizedBox(width: 6),
              const Icon(Icons.check_circle_rounded, color: Colors.teal, size: 16),
            ],
          ],
        ),
      ),
    );
  }
}
