import 'package:flutter/material.dart';
import 'package:flutter/foundation.dart';
import 'package:go_router/go_router.dart';
import 'package:easy_localization/easy_localization.dart';
import '../core/utils/app_url_launcher.dart';
import 'package:google_sign_in/google_sign_in.dart';
import 'package:provider/provider.dart';
import 'package:shared_preferences/shared_preferences.dart';
import '../core/constants/country_codes.dart';
import '../core/router/auth_notifier.dart';
import '../core/theme/app_haptics.dart';
import '../core/widgets/folk_button.dart';
import '../services/api_service.dart';

class RegisterScreen extends StatefulWidget {
  final Map<String, dynamic>? initialData;

  const RegisterScreen({super.key, this.initialData});

  @override
  State<RegisterScreen> createState() => _RegisterScreenState();
}

class _RegisterScreenState extends State<RegisterScreen> {
  final _usernameCtrl = TextEditingController();
  final _fullNameCtrl = TextEditingController();
  final _phoneCtrl = TextEditingController();
  final _passwordCtrl = TextEditingController();
  final _password2Ctrl = TextEditingController();
  final _birthDateCtrl = TextEditingController();

  CountryCode _selectedCountry = kCountryCodes.firstWhere(
    (c) => c.code == 'ID',
    orElse: () => kCountryCodes[0],
  );

  String? _gender = '';
  DateTime? _selectedBirthDate;

  bool _obscurePassword = true;
  bool _obscurePassword2 = true;
  bool _isLoading = false;
  bool _isGoogleLoading = false;
  String? _errorMsg;

  // Strength score: 0 = none/empty, 1 = weak, 2 = medium, 3 = good
  int _passwordStrength = 0;

  final GoogleSignIn _googleSignIn = GoogleSignIn(
    serverClientId: '836380532650-ft34nsglpqkqfi2i09qkvmick45m25li.apps.googleusercontent.com',
    scopes: ['email', 'profile'],
  );

  String? _googleIdToken;
  bool get _isGoogleOnboarding => _googleIdToken != null && _googleIdToken!.isNotEmpty;
  Map<String, dynamic>? _customizerConfig;

  @override
  void initState() {
    super.initState();
    _fetchCustomizerConfig();
    _googleIdToken = widget.initialData?['googleIdToken'] as String?;
    final prefillUsername = widget.initialData?['prefillUsername'] as String?;
    final prefillFullName = widget.initialData?['prefillFullName'] as String?;
    final prefillPhone = widget.initialData?['prefillPhone'] as String?;

    if (prefillUsername != null && prefillUsername.isNotEmpty) {
      _usernameCtrl.text = prefillUsername;
    }
    if (prefillFullName != null && prefillFullName.isNotEmpty) {
      _fullNameCtrl.text = prefillFullName;
    }
    if (prefillPhone != null && prefillPhone.isNotEmpty) {
      _phoneCtrl.text = prefillPhone;
    }

    _passwordCtrl.addListener(_calcStrength);
  }

  void _calcStrength() {
    final val = _passwordCtrl.text;
    if (val.isEmpty) {
      setState(() => _passwordStrength = 0);
      return;
    }
    int score = 0;
    if (val.length >= 8) score++;
    if (RegExp(r'[A-Z]').hasMatch(val) && RegExp(r'[a-z]').hasMatch(val)) score++;
    if (RegExp(r'[0-9]').hasMatch(val) || RegExp(r'[^A-Za-z0-9]').hasMatch(val)) score++;

    if (score == 0) score = 1;
    setState(() => _passwordStrength = score);
  }

  Future<void> _fetchCustomizerConfig() async {
    try {
      final cfg = await ApiService().getAppCustomizer();
      if (mounted && cfg != null) {
        setState(() => _customizerConfig = cfg);
      }
    } catch (_) {}
  }

  @override
  void dispose() {
    _usernameCtrl.dispose();
    _fullNameCtrl.dispose();
    _phoneCtrl.dispose();
    _passwordCtrl.dispose();
    _password2Ctrl.dispose();
    _birthDateCtrl.dispose();
    super.dispose();
  }

  Future<void> _pickBirthDate() async {
    final now = DateTime.now();
    final initial = _selectedBirthDate ?? DateTime(now.year - 20, 1, 1);
    final first = DateTime(1900);
    final last = now;

    final picked = await showDatePicker(
      context: context,
      initialDate: initial,
      firstDate: first,
      lastDate: last,
    );

    if (picked != null) {
      setState(() {
        _selectedBirthDate = picked;
        _birthDateCtrl.text = DateFormat('MM/dd/yyyy').format(picked);
      });
    }
  }

  Future<void> _handleGoogleRegister() async {
    AppHaptics.lightImpact();
    setState(() {
      _isGoogleLoading = true;
      _errorMsg = null;
    });

    try {
      try {
        await _googleSignIn.signOut();
      } catch (_) {}

      final account = await _googleSignIn.signIn();
      if (account == null) {
        if (mounted) setState(() => _isGoogleLoading = false);
        return;
      }

      final auth = await account.authentication;
      final idToken = auth.idToken;

      if (idToken == null || idToken.isEmpty) {
        throw Exception('Gagal mendapatkan ID Token dari Google.');
      }

      final res = await ApiService().loginWithGoogle(
        idToken: idToken,
        action: 'login',
        fullName: account.displayName,
      );

      if (!mounted) return;
      setState(() => _isGoogleLoading = false);

      if (res['ok'] == true) {
        AppHaptics.success();
        context.read<AuthNotifier>().markAuthenticated();
        if (mounted) context.go('/dashboard/home');
      } else if (res['unregistered'] == true) {
        AppHaptics.selectionClick();
        final profile = res['google_profile'] as Map<String, dynamic>?;
        setState(() {
          _googleIdToken = idToken;
          _usernameCtrl.text = profile?['suggested_username'] ?? '';
          _fullNameCtrl.text = profile?['name'] ?? account.displayName ?? '';
        });
      } else {
        AppHaptics.heavyImpact();
        setState(() => _errorMsg = (res['error'] as String?) ?? 'Google Sign In gagal');
      }
    } catch (e, st) {
      if (kDebugMode) print('[GOOGLE SIGN IN ERROR] $e\n$st');
      if (mounted) {
        setState(() {
          _isGoogleLoading = false;
          _errorMsg = 'Google Sign In error: $e';
        });
      }
    }
  }

  void _openCountryPicker() {
    AppHaptics.selectionClick();
    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (ctx) {
        String filter = '';
        return StatefulBuilder(
          builder: (ctx, setModalState) {
            final isDark = Theme.of(ctx).brightness == Brightness.dark;
            final bg = isDark ? const Color(0xFF1E293B) : Colors.white;
            final textCol = isDark ? Colors.white : const Color(0xFF0F172A);
            final textSub = isDark ? const Color(0xFF94A3B8) : const Color(0xFF64748B);
            final borderCol = isDark ? const Color(0xFF334155) : const Color(0xFFE2E8F0);

            final filtered = kCountryCodes.where((c) {
              final q = filter.toLowerCase().trim();
              if (q.isEmpty) return true;
              return c.name.toLowerCase().contains(q) ||
                  c.code.toLowerCase().contains(q) ||
                  c.dial.contains(q);
            }).toList();

            return Container(
              height: MediaQuery.of(ctx).size.height * 0.72,
              decoration: BoxDecoration(
                color: bg,
                borderRadius: const BorderRadius.vertical(top: Radius.circular(20)),
              ),
              child: Column(
                children: [
                  const SizedBox(height: 10),
                  Container(
                    width: 36,
                    height: 4,
                    decoration: BoxDecoration(
                      color: borderCol,
                      borderRadius: BorderRadius.circular(2),
                    ),
                  ),
                  Padding(
                    padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
                    child: Row(
                      children: [
                        Text(
                          'Pilih Negara / Kode Panggil',
                          style: TextStyle(
                            fontSize: 16,
                            fontWeight: FontWeight.w700,
                            color: textCol,
                          ),
                        ),
                        const Spacer(),
                        IconButton(
                          icon: const Icon(Icons.close_rounded),
                          onPressed: () => Navigator.pop(ctx),
                        ),
                      ],
                    ),
                  ),
                  Padding(
                    padding: const EdgeInsets.symmetric(horizontal: 16),
                    child: TextField(
                      autofocus: false,
                      style: TextStyle(color: textCol, fontSize: 14),
                      decoration: InputDecoration(
                        hintText: 'Cari negara atau kode (misal: Sweden, 46)...',
                        hintStyle: TextStyle(color: textSub),
                        prefixIcon: const Icon(Icons.search_rounded, size: 20),
                        contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                        filled: true,
                        fillColor: isDark ? const Color(0xFF0F172A) : const Color(0xFFF8FAFC),
                        border: OutlineInputBorder(
                          borderRadius: BorderRadius.circular(10),
                          borderSide: BorderSide(color: borderCol),
                        ),
                      ),
                      onChanged: (val) {
                        setModalState(() => filter = val);
                      },
                    ),
                  ),
                  const SizedBox(height: 8),
                  Expanded(
                    child: ListView.separated(
                      padding: const EdgeInsets.symmetric(horizontal: 8),
                      itemCount: filtered.length,
                      separatorBuilder: (_, index) => Divider(height: 1, color: borderCol.withValues(alpha: 0.5)),
                      itemBuilder: (ctx, i) {
                        final c = filtered[i];
                        final isSelected = c.code == _selectedCountry.code;
                        return ListTile(
                          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(8)),
                          leading: Text(c.flag, style: const TextStyle(fontSize: 24)),
                          title: Text(
                            c.name,
                            style: TextStyle(
                              color: textCol,
                              fontSize: 14,
                              fontWeight: isSelected ? FontWeight.w700 : FontWeight.w500,
                            ),
                          ),
                          trailing: Container(
                            padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                            decoration: BoxDecoration(
                              color: isSelected
                                  ? const Color(0xFF2E7D32).withValues(alpha: 0.15)
                                  : borderCol.withValues(alpha: 0.3),
                              borderRadius: BorderRadius.circular(6),
                            ),
                            child: Text(
                              '+${c.dial}',
                              style: TextStyle(
                                color: isSelected ? const Color(0xFF2E7D32) : textSub,
                                fontWeight: FontWeight.w600,
                                fontSize: 13,
                              ),
                            ),
                          ),
                          onTap: () {
                            AppHaptics.selectionClick();
                            setState(() => _selectedCountry = c);
                            Navigator.pop(ctx);
                          },
                        );
                      },
                    ),
                  ),
                ],
              ),
            );
          },
        );
      },
    );
  }

  Future<void> _handleRegister() async {
    final username = _usernameCtrl.text.trim();
    final fullName = _fullNameCtrl.text.trim();
    final rawPhone = _phoneCtrl.text.trim();
    final birthDateStr = _selectedBirthDate != null
        ? DateFormat('yyyy-MM-dd').format(_selectedBirthDate!)
        : '';

    // 1. Username validation (min 3 chars, max 64)
    if (username.isEmpty || username.length < 3) {
      setState(() => _errorMsg = 'auth.err_username_min'.tr());
      return;
    }

    // 2. Phone validation (required for standard registration with Country Code)
    String fullPhone = '';
    if (!_isGoogleOnboarding) {
      if (rawPhone.isEmpty) {
        setState(() => _errorMsg = 'auth.err_phone_required'.tr());
        return;
      }
      var cleanPhone = rawPhone.replaceAll(RegExp(r'\D'), '');
      if (cleanPhone.startsWith(_selectedCountry.dial) &&
          cleanPhone.length > _selectedCountry.dial.length + 6) {
        cleanPhone = cleanPhone.substring(_selectedCountry.dial.length);
      }
      if (cleanPhone.startsWith('0')) {
        cleanPhone = cleanPhone.substring(1);
      }
      if (cleanPhone.isEmpty) {
        setState(() => _errorMsg = 'auth.err_phone_required'.tr());
        return;
      }
      fullPhone = '${_selectedCountry.dial}$cleanPhone';
      if (fullPhone.length < 8 || fullPhone.length > 15) {
        setState(() => _errorMsg = 'auth.err_phone_invalid'.tr());
        return;
      }
    } else if (rawPhone.isNotEmpty) {
      var cleanPhone = rawPhone.replaceAll(RegExp(r'\D'), '');
      if (cleanPhone.startsWith(_selectedCountry.dial) &&
          cleanPhone.length > _selectedCountry.dial.length + 6) {
        cleanPhone = cleanPhone.substring(_selectedCountry.dial.length);
      }
      if (cleanPhone.startsWith('0')) {
        cleanPhone = cleanPhone.substring(1);
      }
      fullPhone = '${_selectedCountry.dial}$cleanPhone';
    }

    // 3. Password validation (if not Google Onboarding)
    final password = _passwordCtrl.text;
    final password2 = _password2Ctrl.text;
    if (!_isGoogleOnboarding) {
      if (password.length < 8) {
        setState(() => _errorMsg = 'auth.err_password_min'.tr());
        return;
      }
      if (password == username) {
        setState(() => _errorMsg = 'auth.password_helper'.tr());
        return;
      }
      if (password != password2) {
        setState(() => _errorMsg = 'auth.err_password_mismatch'.tr());
        return;
      }
    }

    setState(() {
      _isLoading = true;
      _errorMsg = null;
    });

    try {
      if (_isGoogleOnboarding) {
        // Complete Google Registration
        final res = await ApiService().loginWithGoogle(
          idToken: _googleIdToken!,
          action: 'register',
          username: username,
          fullName: fullName.isNotEmpty ? fullName : null,
          phone: fullPhone.isNotEmpty ? fullPhone : null,
          gender: _gender != null && _gender!.isNotEmpty ? _gender : null,
          birthDate: birthDateStr.isNotEmpty ? birthDateStr : null,
        );

        if (!mounted) return;
        setState(() => _isLoading = false);

        if (res['ok'] == true) {
          final prefs = await SharedPreferences.getInstance();
          await prefs.setBool('just_registered', true);

          if (!mounted) return;
          AppHaptics.success();
          context.read<AuthNotifier>().markAuthenticated();
          ScaffoldMessenger.of(context).showSnackBar(
            SnackBar(content: Text('auth.register_success'.tr())),
          );
          context.go('/dashboard/home');
        } else {
          AppHaptics.heavyImpact();
          setState(() => _errorMsg = (res['error'] as String?) ?? 'Register failed');
        }
      } else {
        // Standard Registration
        final res = await ApiService().register(
          username: username,
          fullName: fullName,
          password: password,
          phone: fullPhone,
          gender: _gender != null && _gender!.isNotEmpty ? _gender : null,
          birthDate: birthDateStr.isNotEmpty ? birthDateStr : null,
        );

        if (!mounted) return;
        setState(() => _isLoading = false);

        if (res['ok'] == true) {
          final prefs = await SharedPreferences.getInstance();
          await prefs.setBool('just_registered', true);

          AppHaptics.success();
          if (mounted) {
            ScaffoldMessenger.of(context).showSnackBar(
              SnackBar(content: Text('auth.register_success'.tr())),
            );
            context.go('/login', extra: {'prefillUsername': username});
          }
        } else {
          AppHaptics.heavyImpact();
          setState(() => _errorMsg = (res['error'] as String?) ?? 'Register failed');
        }
      }
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _isLoading = false;
        _errorMsg = 'Error: $e';
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final isDark = Theme.of(context).brightness == Brightness.dark;
    final currentLocale = context.locale;

    final bgColor = isDark ? const Color(0xFF0F172A) : const Color(0xFFF1F5F9);
    final cardBg = isDark ? const Color(0xFF1E293B) : Colors.white;
    final borderColor = isDark ? const Color(0xFF334155) : const Color(0xFFE2E8F0);
    final labelColor = isDark ? const Color(0xFFCBD5E1) : const Color(0xFF334155);
    final inputBg = isDark ? const Color(0xFF0F172A) : Colors.white;
    final textMain = isDark ? const Color(0xFFF8FAFC) : const Color(0xFF0F172A);
    final textSub = isDark ? const Color(0xFF94A3B8) : const Color(0xFF475569);
    final btnGreen = const Color(0xFF2E7D32);

    String strengthLabel = '−';
    Color strengthColor = const Color(0xFFDC2626);
    if (_passwordStrength == 1) {
      strengthLabel = 'Lemah';
      strengthColor = const Color(0xFFDC2626);
    } else if (_passwordStrength == 2) {
      strengthLabel = 'Sedang';
      strengthColor = const Color(0xFFD97706);
    } else if (_passwordStrength == 3) {
      strengthLabel = 'Kuat';
      strengthColor = const Color(0xFF16A34A);
    }

    return Scaffold(
      backgroundColor: bgColor,
      body: SafeArea(
        child: Center(
          child: SingleChildScrollView(
            padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 24),
            child: Column(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                // Language Switcher (Top-right pill)
                Align(
                  alignment: Alignment.topRight,
                  child: Container(
                    padding: const EdgeInsets.all(3),
                    decoration: BoxDecoration(
                      color: isDark ? const Color(0xFF1E293B) : Colors.white,
                      borderRadius: BorderRadius.circular(20),
                      border: Border.all(color: borderColor),
                    ),
                    child: Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        _buildLangOption(
                          context,
                          label: '🇮🇩 ID',
                          isSelected: currentLocale.languageCode == 'id',
                          locale: const Locale('id'),
                          isDark: isDark,
                        ),
                        const SizedBox(width: 2),
                        _buildLangOption(
                          context,
                          label: '🇬🇧 EN',
                          isSelected: currentLocale.languageCode == 'en',
                          locale: const Locale('en'),
                          isDark: isDark,
                        ),
                      ],
                    ),
                  ),
                ),
                const SizedBox(height: 12),

                // Card Container Form (Max 420px width)
                ConstrainedBox(
                  constraints: const BoxConstraints(maxWidth: 420),
                  child: Container(
                    padding: const EdgeInsets.symmetric(horizontal: 28, vertical: 36),
                    decoration: BoxDecoration(
                      color: cardBg,
                      borderRadius: BorderRadius.circular(24),
                      border: Border.all(color: borderColor),
                      boxShadow: [
                        BoxShadow(
                          color: Colors.black.withValues(alpha: isDark ? 0.3 : 0.05),
                          blurRadius: 24,
                          offset: const Offset(0, 10),
                        ),
                      ],
                    ),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        // Logo icon with rounded corners & green glow
                        Center(
                          child: Container(
                            decoration: BoxDecoration(
                              borderRadius: BorderRadius.circular(20),
                              boxShadow: [
                                BoxShadow(
                                  color: const Color(0xFF10B981).withValues(alpha: 0.3),
                                  blurRadius: 20,
                                  offset: const Offset(0, 8),
                                ),
                              ],
                            ),
                            child: ClipRRect(
                              borderRadius: BorderRadius.circular(20),
                              child: Image.asset(
                                'assets/logo.png',
                                width: 72,
                                height: 72,
                                fit: BoxFit.contain,
                                errorBuilder: (_, _, _) => const Icon(
                                  Icons.bolt,
                                  size: 72,
                                  color: Color(0xFF2E7D32),
                                ),
                              ),
                            ),
                          ),
                        ),
                        const SizedBox(height: 18),

                        // Title WA-Blast
                        Center(
                          child: RichText(
                            text: TextSpan(
                              style: TextStyle(
                                fontSize: 32,
                                fontWeight: FontWeight.w800,
                                color: textMain,
                                letterSpacing: -0.5,
                              ),
                              children: const [
                                TextSpan(text: 'WA'),
                                TextSpan(
                                  text: '-',
                                  style: TextStyle(color: Color(0xFF2E7D32)),
                                ),
                                TextSpan(text: 'Blast'),
                              ],
                            ),
                          ),
                        ),
                        const SizedBox(height: 6),

                        // Subtitle
                        Center(
                          child: Text(
                            'auth.register_subtitle'.tr(),
                            style: TextStyle(
                              fontSize: 14,
                              color: textSub,
                              fontWeight: FontWeight.w400,
                            ),
                          ),
                        ),
                        const SizedBox(height: 20),

                        // Dynamic Register Promo / Welcome Banner
                        Builder(
                          builder: (context) {
                            final isEn = context.locale.languageCode == 'en';
                            final regBanner = _customizerConfig?['onboarding_custom']?['register_banner'] as Map<String, dynamic>?;
                            final isBannerEnabled = regBanner != null && (regBanner['enabled'] == true || regBanner['enabled'] == 1 || regBanner['enabled'] == '1');
                            if (!isBannerEnabled) return const SizedBox.shrink();

                            String? title = isEn
                                ? regBanner['title_en']?.toString().trim()
                                : regBanner['title_id']?.toString().trim();
                            String? desc = isEn
                                ? regBanner['desc_en']?.toString().trim()
                                : regBanner['desc_id']?.toString().trim();

                            // Teks bilingual mandiri: jika EN kosong, gunakan default EN (jangan pernah fallback ke teks ID)
                            final finalTitle = (title != null && title.isNotEmpty)
                                ? title
                                : (isEn ? 'Sign Up & Get a Free Account' : 'Daftar & Dapatkan Akun Free');
                            final finalDesc = (desc != null && desc.isNotEmpty)
                                ? desc
                                : (isEn ? 'Enjoy 1 WhatsApp device and daily broadcast quota.' : 'Nikmati 1 perangkat WhatsApp dan kuota kirim pesan harian.');

                            return Container(
                              margin: const EdgeInsets.only(bottom: 20),
                              padding: const EdgeInsets.all(14),
                              decoration: BoxDecoration(
                                color: const Color(0xFF10B981).withValues(alpha: isDark ? 0.12 : 0.08),
                                borderRadius: BorderRadius.circular(14),
                                border: Border.all(
                                  color: const Color(0xFF10B981).withValues(alpha: 0.35),
                                  width: 1.2,
                                ),
                              ),
                              child: Row(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Container(
                                    padding: const EdgeInsets.all(6),
                                    decoration: BoxDecoration(
                                      color: const Color(0xFF10B981).withValues(alpha: 0.2),
                                      shape: BoxShape.circle,
                                    ),
                                    child: const Icon(
                                      Icons.stars_rounded,
                                      color: Color(0xFF10B981),
                                      size: 20,
                                    ),
                                  ),
                                  const SizedBox(width: 10),
                                  Expanded(
                                    child: Column(
                                      crossAxisAlignment: CrossAxisAlignment.start,
                                      children: [
                                        Text(
                                          finalTitle,
                                          style: TextStyle(
                                            fontSize: 13.5,
                                            fontWeight: FontWeight.w700,
                                            color: isDark ? const Color(0xFF6EE7B7) : const Color(0xFF047857),
                                          ),
                                        ),
                                        const SizedBox(height: 3),
                                        Text(
                                          finalDesc,
                                          style: TextStyle(
                                            fontSize: 12,
                                            color: textSub,
                                            height: 1.35,
                                          ),
                                        ),
                                      ],
                                    ),
                                  ),
                                ],
                              ),
                            );
                          },
                        ),
                        const SizedBox(height: 4),

                        // Google Onboarding notice
                        if (_isGoogleOnboarding) ...[
                          Container(
                            padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
                            margin: const EdgeInsets.only(bottom: 16),
                            decoration: BoxDecoration(
                              color: const Color(0xFF2E7D32).withValues(alpha: 0.1),
                              borderRadius: BorderRadius.circular(10),
                              border: Border.all(color: const Color(0xFF2E7D32).withValues(alpha: 0.3)),
                            ),
                            child: Text(
                              'auth.google_unregistered_banner'.tr(),
                              style: TextStyle(color: textMain, fontSize: 13),
                            ),
                          ),
                        ],

                        // Error message alert banner
                        if (_errorMsg != null) ...[
                          Container(
                            padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
                            margin: const EdgeInsets.only(bottom: 16),
                            decoration: BoxDecoration(
                              color: const Color(0xFFDC2626).withValues(alpha: 0.1),
                              borderRadius: BorderRadius.circular(10),
                              border: Border.all(color: const Color(0xFFDC2626).withValues(alpha: 0.4)),
                            ),
                            child: Text(
                              _errorMsg!,
                              style: const TextStyle(color: Color(0xFFDC2626), fontSize: 13),
                            ),
                          ),
                        ],

                        // 1. Username Field
                        Text(
                          'auth.username'.tr(),
                          style: TextStyle(
                            fontSize: 14,
                            fontWeight: FontWeight.w600,
                            color: labelColor,
                          ),
                        ),
                        const SizedBox(height: 6),
                        TextFormField(
                          controller: _usernameCtrl,
                          style: TextStyle(color: textMain, fontSize: 14),
                          decoration: InputDecoration(
                            hintText: 'auth.username_reg_hint'.tr(),
                            hintStyle: TextStyle(color: textSub.withValues(alpha: 0.6)),
                            filled: true,
                            fillColor: inputBg,
                            contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                            enabledBorder: OutlineInputBorder(
                              borderRadius: BorderRadius.circular(10),
                              borderSide: BorderSide(color: borderColor),
                            ),
                            focusedBorder: OutlineInputBorder(
                              borderRadius: BorderRadius.circular(10),
                              borderSide: const BorderSide(color: Color(0xFF2E7D32), width: 1.5),
                            ),
                          ),
                        ),
                        const SizedBox(height: 4),
                        Text(
                          'auth.username_helper'.tr(),
                          style: TextStyle(fontSize: 12, color: textSub),
                        ),
                        const SizedBox(height: 16),

                        // 2. Full Name Field (optional)
                        RichText(
                          text: TextSpan(
                            style: TextStyle(
                              fontSize: 14,
                              fontWeight: FontWeight.w600,
                              color: labelColor,
                            ),
                            children: [
                              TextSpan(text: 'auth.full_name'.tr()),
                              const TextSpan(text: ' '),
                              TextSpan(
                                text: 'auth.optional_tag'.tr(),
                                style: TextStyle(
                                  fontWeight: FontWeight.w400,
                                  color: textSub,
                                ),
                              ),
                            ],
                          ),
                        ),
                        const SizedBox(height: 6),
                        TextFormField(
                          controller: _fullNameCtrl,
                          style: TextStyle(color: textMain, fontSize: 14),
                          decoration: InputDecoration(
                            hintText: 'auth.full_name_hint'.tr(),
                            hintStyle: TextStyle(color: textSub.withValues(alpha: 0.6)),
                            filled: true,
                            fillColor: inputBg,
                            contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                            enabledBorder: OutlineInputBorder(
                              borderRadius: BorderRadius.circular(10),
                              borderSide: BorderSide(color: borderColor),
                            ),
                            focusedBorder: OutlineInputBorder(
                              borderRadius: BorderRadius.circular(10),
                              borderSide: const BorderSide(color: Color(0xFF2E7D32), width: 1.5),
                            ),
                          ),
                        ),
                        const SizedBox(height: 4),
                        Text(
                          'auth.full_name_helper'.tr(),
                          style: TextStyle(fontSize: 12, color: textSub),
                        ),
                        const SizedBox(height: 16),

                        // 2.5. Phone Number Field (Required with Country Picker)
                        RichText(
                          text: TextSpan(
                            style: TextStyle(
                              fontSize: 14,
                              fontWeight: FontWeight.w600,
                              color: labelColor,
                            ),
                            children: [
                              TextSpan(text: 'auth.phone_number'.tr()),
                              const TextSpan(
                                text: ' *',
                                style: TextStyle(
                                  color: Color(0xFFDC2626),
                                  fontWeight: FontWeight.w700,
                                ),
                              ),
                            ],
                          ),
                        ),
                        const SizedBox(height: 6),
                        Row(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            // Country Code Button
                            InkWell(
                              onTap: _openCountryPicker,
                              borderRadius: BorderRadius.circular(10),
                              child: Container(
                                height: 48,
                                padding: const EdgeInsets.symmetric(horizontal: 10),
                                decoration: BoxDecoration(
                                  color: inputBg,
                                  borderRadius: BorderRadius.circular(10),
                                  border: Border.all(color: borderColor),
                                ),
                                child: Row(
                                  mainAxisSize: MainAxisSize.min,
                                  children: [
                                    Text(_selectedCountry.flag, style: const TextStyle(fontSize: 19)),
                                    const SizedBox(width: 5),
                                    Text(
                                      '+${_selectedCountry.dial}',
                                      style: TextStyle(
                                        color: textMain,
                                        fontWeight: FontWeight.w600,
                                        fontSize: 13.5,
                                      ),
                                    ),
                                    const SizedBox(width: 2),
                                    Icon(
                                      Icons.arrow_drop_down_rounded,
                                      size: 20,
                                      color: textSub,
                                    ),
                                  ],
                                ),
                              ),
                            ),
                            const SizedBox(width: 8),
                            // National Phone Input
                            Expanded(
                              child: TextFormField(
                                controller: _phoneCtrl,
                                keyboardType: TextInputType.phone,
                                style: TextStyle(color: textMain, fontSize: 14),
                                onChanged: (val) {
                                  if (val.trim().startsWith('+')) {
                                    final digits = val.replaceAll(RegExp(r'\D'), '');
                                    final sortedByDial = List<CountryCode>.from(kCountryCodes)
                                      ..sort((a, b) => b.dial.length.compareTo(a.dial.length));
                                    for (final c in sortedByDial) {
                                      if (digits.startsWith(c.dial) && digits.length > c.dial.length) {
                                        setState(() => _selectedCountry = c);
                                        var nat = digits.substring(c.dial.length);
                                        if (nat.startsWith('0')) nat = nat.substring(1);
                                        _phoneCtrl.text = nat;
                                        _phoneCtrl.selection = TextSelection.fromPosition(
                                          TextPosition(offset: nat.length),
                                        );
                                        break;
                                      }
                                    }
                                  }
                                },
                                decoration: InputDecoration(
                                  hintText: 'auth.phone_number_hint'.tr(),
                                  hintStyle: TextStyle(color: textSub.withValues(alpha: 0.6)),
                                  filled: true,
                                  fillColor: inputBg,
                                  contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 13),
                                  enabledBorder: OutlineInputBorder(
                                    borderRadius: BorderRadius.circular(10),
                                    borderSide: BorderSide(color: borderColor),
                                  ),
                                  focusedBorder: OutlineInputBorder(
                                    borderRadius: BorderRadius.circular(10),
                                    borderSide: const BorderSide(color: Color(0xFF2E7D32), width: 1.5),
                                  ),
                                ),
                              ),
                            ),
                          ],
                        ),
                        const SizedBox(height: 4),
                        Text(
                          'auth.phone_number_helper'.tr(),
                          style: TextStyle(fontSize: 12, color: textSub),
                        ),
                        const SizedBox(height: 16),

                        // 3. Gender & Birth Date (2-column grid)
                        Row(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            // Gender Column
                            Expanded(
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  RichText(
                                    text: TextSpan(
                                      style: TextStyle(
                                        fontSize: 13,
                                        fontWeight: FontWeight.w600,
                                        color: labelColor,
                                      ),
                                      children: [
                                        TextSpan(text: 'auth.gender_label'.tr()),
                                        const TextSpan(text: ' '),
                                        TextSpan(
                                          text: 'auth.optional_tag'.tr(),
                                          style: TextStyle(
                                            fontWeight: FontWeight.w400,
                                            color: textSub,
                                          ),
                                        ),
                                      ],
                                    ),
                                  ),
                                  const SizedBox(height: 6),
                                  DropdownButtonFormField<String>(
                                    initialValue: _gender,
                                    dropdownColor: cardBg,
                                    style: TextStyle(color: textMain, fontSize: 13),
                                    decoration: InputDecoration(
                                      filled: true,
                                      fillColor: inputBg,
                                      contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 12),
                                      enabledBorder: OutlineInputBorder(
                                        borderRadius: BorderRadius.circular(10),
                                        borderSide: BorderSide(color: borderColor),
                                      ),
                                      focusedBorder: OutlineInputBorder(
                                        borderRadius: BorderRadius.circular(10),
                                        borderSide: const BorderSide(color: Color(0xFF2E7D32), width: 1.5),
                                      ),
                                    ),
                                    hint: Text(
                                      'auth.gender_select'.tr(),
                                      style: TextStyle(color: textSub, fontSize: 13),
                                    ),
                                    items: [
                                      DropdownMenuItem<String>(
                                        value: '',
                                        child: Text(
                                          'auth.gender_select'.tr(),
                                          style: TextStyle(color: textSub, fontSize: 13),
                                        ),
                                      ),
                                      DropdownMenuItem<String>(
                                        value: 'L',
                                        child: Text('auth.gender_male'.tr(), style: TextStyle(color: textMain, fontSize: 13)),
                                      ),
                                      DropdownMenuItem<String>(
                                        value: 'P',
                                        child: Text('auth.gender_female'.tr(), style: TextStyle(color: textMain, fontSize: 13)),
                                      ),
                                    ],
                                    onChanged: (val) {
                                      setState(() {
                                        _gender = val ?? '';
                                      });
                                    },
                                  ),
                                ],
                              ),
                            ),
                            const SizedBox(width: 12),

                            // Birth Date Column
                            Expanded(
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  RichText(
                                    text: TextSpan(
                                      style: TextStyle(
                                        fontSize: 13,
                                        fontWeight: FontWeight.w600,
                                        color: labelColor,
                                      ),
                                      children: [
                                        TextSpan(text: 'auth.birth_date_label'.tr()),
                                        const TextSpan(text: ' '),
                                        TextSpan(
                                          text: 'auth.optional_tag'.tr(),
                                          style: TextStyle(
                                            fontWeight: FontWeight.w400,
                                            color: textSub,
                                          ),
                                        ),
                                      ],
                                    ),
                                  ),
                                  const SizedBox(height: 6),
                                  TextFormField(
                                    controller: _birthDateCtrl,
                                    readOnly: true,
                                    onTap: _pickBirthDate,
                                    style: TextStyle(color: textMain, fontSize: 13),
                                    decoration: InputDecoration(
                                      hintText: 'auth.birth_date_hint'.tr(),
                                      hintStyle: TextStyle(color: textSub.withValues(alpha: 0.6)),
                                      filled: true,
                                      fillColor: inputBg,
                                      contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 12),
                                      suffixIcon: const Icon(
                                        Icons.calendar_today_outlined,
                                        size: 18,
                                        color: Color(0xFF475569),
                                      ),
                                      enabledBorder: OutlineInputBorder(
                                        borderRadius: BorderRadius.circular(10),
                                        borderSide: BorderSide(color: borderColor),
                                      ),
                                      focusedBorder: OutlineInputBorder(
                                        borderRadius: BorderRadius.circular(10),
                                        borderSide: const BorderSide(color: Color(0xFF2E7D32), width: 1.5),
                                      ),
                                    ),
                                  ),
                                ],
                              ),
                            ),
                          ],
                        ),
                        const SizedBox(height: 16),

                        // 4. Password & Confirm Password (if not Google onboarding)
                        if (!_isGoogleOnboarding) ...[
                          Text(
                            'auth.password'.tr(),
                            style: TextStyle(
                              fontSize: 14,
                              fontWeight: FontWeight.w600,
                              color: labelColor,
                            ),
                          ),
                          const SizedBox(height: 6),
                          TextFormField(
                            controller: _passwordCtrl,
                            obscureText: _obscurePassword,
                            style: TextStyle(color: textMain, fontSize: 14),
                            decoration: InputDecoration(
                              hintText: 'auth.password_hint'.tr(),
                              hintStyle: TextStyle(color: textSub.withValues(alpha: 0.6)),
                              filled: true,
                              fillColor: inputBg,
                              contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                              suffixIcon: IconButton(
                                icon: Icon(
                                  _obscurePassword
                                      ? Icons.visibility_outlined
                                      : Icons.visibility_off_outlined,
                                  size: 20,
                                  color: textSub,
                                ),
                                onPressed: () {
                                  setState(() => _obscurePassword = !_obscurePassword);
                                },
                              ),
                              enabledBorder: OutlineInputBorder(
                                borderRadius: BorderRadius.circular(10),
                                borderSide: BorderSide(color: borderColor),
                              ),
                              focusedBorder: OutlineInputBorder(
                                borderRadius: BorderRadius.circular(10),
                                borderSide: const BorderSide(color: Color(0xFF2E7D32), width: 1.5),
                              ),
                            ),
                          ),
                          const SizedBox(height: 4),
                          Text(
                            'auth.password_helper'.tr(),
                            style: TextStyle(fontSize: 12, color: textSub),
                          ),
                          const SizedBox(height: 4),
                          Text(
                            '${'auth.strength_prefix'.tr()}$strengthLabel',
                            style: TextStyle(
                              fontSize: 12,
                              fontWeight: FontWeight.w600,
                              color: strengthColor,
                            ),
                          ),
                          const SizedBox(height: 16),

                          // Ulangi Password
                          Text(
                            'auth.confirm_password'.tr(),
                            style: TextStyle(
                              fontSize: 14,
                              fontWeight: FontWeight.w600,
                              color: labelColor,
                            ),
                          ),
                          const SizedBox(height: 6),
                          TextFormField(
                            controller: _password2Ctrl,
                            obscureText: _obscurePassword2,
                            style: TextStyle(color: textMain, fontSize: 14),
                            decoration: InputDecoration(
                              hintText: 'auth.confirm_password_hint'.tr(),
                              hintStyle: TextStyle(color: textSub.withValues(alpha: 0.6)),
                              filled: true,
                              fillColor: inputBg,
                              contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                              suffixIcon: IconButton(
                                icon: Icon(
                                  _obscurePassword2
                                      ? Icons.visibility_outlined
                                      : Icons.visibility_off_outlined,
                                  size: 20,
                                  color: textSub,
                                ),
                                onPressed: () {
                                  setState(() => _obscurePassword2 = !_obscurePassword2);
                                },
                              ),
                              enabledBorder: OutlineInputBorder(
                                borderRadius: BorderRadius.circular(10),
                                borderSide: BorderSide(color: borderColor),
                              ),
                              focusedBorder: OutlineInputBorder(
                                borderRadius: BorderRadius.circular(10),
                                borderSide: const BorderSide(color: Color(0xFF2E7D32), width: 1.5),
                              ),
                            ),
                          ),
                          const SizedBox(height: 22),
                        ],

                        // Primary Button "Daftar"
                        SizedBox(
                          height: 48,
                          child: ElevatedButton(
                            onPressed: _isLoading ? null : _handleRegister,
                            style: ElevatedButton.styleFrom(
                              backgroundColor: btnGreen,
                              foregroundColor: Colors.white,
                              elevation: 0,
                              shape: RoundedRectangleBorder(
                                borderRadius: BorderRadius.circular(10),
                              ),
                            ),
                            child: _isLoading
                                ? const SizedBox(
                                    width: 20,
                                    height: 20,
                                    child: CircularProgressIndicator(
                                      strokeWidth: 2,
                                      valueColor: AlwaysStoppedAnimation<Color>(Colors.white),
                                    ),
                                  )
                                : Text(
                                    _isGoogleOnboarding
                                        ? 'auth.google_finish_register'.tr()
                                        : 'auth.register_button'.tr(),
                                    style: const TextStyle(
                                      fontSize: 15,
                                      fontWeight: FontWeight.w700,
                                    ),
                                  ),
                          ),
                        ),
                        const SizedBox(height: 20),

                        // Divider "ATAU"
                        Row(
                          children: [
                            Expanded(child: Divider(color: borderColor)),
                            Padding(
                              padding: const EdgeInsets.symmetric(horizontal: 12),
                              child: Text(
                                'auth.or_divider'.tr(),
                                style: TextStyle(
                                  fontSize: 12,
                                  color: textSub.withValues(alpha: 0.8),
                                  fontWeight: FontWeight.w600,
                                  letterSpacing: 0.5,
                                ),
                              ),
                            ),
                            Expanded(child: Divider(color: borderColor)),
                          ],
                        ),
                        const SizedBox(height: 20),

                        // Google Sign Up Button (Box with border and logo)
                        FolkButton(
                          onPressed: _isGoogleLoading ? null : _handleGoogleRegister,
                          child: Container(
                            height: 46,
                            decoration: BoxDecoration(
                              color: cardBg,
                              borderRadius: BorderRadius.circular(10),
                              border: Border.all(color: borderColor),
                              boxShadow: [
                                BoxShadow(
                                  color: Colors.black.withValues(alpha: 0.02),
                                  blurRadius: 4,
                                  offset: const Offset(0, 1),
                                ),
                              ],
                            ),
                            child: _isGoogleLoading
                                ? const Center(
                                    child: SizedBox(
                                      width: 20,
                                      height: 20,
                                      child: CircularProgressIndicator(strokeWidth: 2),
                                    ),
                                  )
                                : Row(
                                    mainAxisAlignment: MainAxisAlignment.center,
                                    children: [
                                      Image.asset(
                                        'assets/google_logo.png',
                                        width: 18,
                                        height: 18,
                                        errorBuilder: (_, _, _) => const Icon(
                                          Icons.g_mobiledata_rounded,
                                          size: 22,
                                          color: Colors.red,
                                        ),
                                      ),
                                      const SizedBox(width: 10),
                                      Text(
                                        'auth.sign_up_google'.tr(),
                                        style: TextStyle(
                                          fontSize: 14,
                                          fontWeight: FontWeight.w600,
                                          color: textMain,
                                        ),
                                      ),
                                    ],
                                  ),
                          ),
                        ),
                        const SizedBox(height: 22),

                        // Link text "Sudah punya akun? Masuk"
                        Center(
                          child: GestureDetector(
                            onTap: () => context.pop(),
                            child: Text(
                              'auth.have_account'.tr(),
                              style: const TextStyle(
                                fontSize: 13,
                                fontWeight: FontWeight.w600,
                                color: Color(0xFF2E7D32),
                                decoration: TextDecoration.underline,
                                decorationColor: Color(0xFF2E7D32),
                              ),
                            ),
                          ),
                        ),
                        const SizedBox(height: 16),
                        Center(
                          child: GestureDetector(
                            onTap: () async {
                              AppHaptics.lightImpact();
                              await AppUrlLauncher.openPrivacyPolicy();
                            },
                            child: Text(
                              'profile.privacy_policy'.tr(),
                              style: TextStyle(
                                fontSize: 11.5,
                                color: isDark ? const Color(0xFF94A3B8) : const Color(0xFF64748B),
                                decoration: TextDecoration.underline,
                              ),
                            ),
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
      ),
    );
  }

  Widget _buildLangOption(
    BuildContext context, {
    required String label,
    required bool isSelected,
    required Locale locale,
    required bool isDark,
  }) {
    return InkWell(
      borderRadius: BorderRadius.circular(16),
      onTap: () async {
        if (!isSelected) {
          AppHaptics.selectionClick();
          await context.setLocale(locale);
        }
      },
      child: AnimatedContainer(
        duration: const Duration(milliseconds: 200),
        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
        decoration: BoxDecoration(
          color: isSelected
              ? (isDark ? const Color(0xFF334155) : const Color(0xFFF1F5F9))
              : Colors.transparent,
          borderRadius: BorderRadius.circular(16),
        ),
        child: Text(
          label,
          style: TextStyle(
            fontSize: 12,
            fontWeight: isSelected ? FontWeight.w700 : FontWeight.w500,
            color: isSelected
                ? (isDark ? Colors.white : const Color(0xFF0F172A))
                : (isDark ? const Color(0xFF94A3B8) : const Color(0xFF64748B)),
          ),
        ),
      ),
    );
  }
}
