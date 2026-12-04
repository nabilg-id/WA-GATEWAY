import 'package:flutter/material.dart';
import 'package:flutter/foundation.dart';
import 'package:go_router/go_router.dart';
import 'package:google_sign_in/google_sign_in.dart';
import 'package:provider/provider.dart';
import 'package:easy_localization/easy_localization.dart';
import '../core/router/auth_notifier.dart';
import '../core/theme/app_haptics.dart';
import '../core/utils/app_url_launcher.dart';
import '../core/widgets/folk_button.dart';
import '../services/api_service.dart';

class LoginScreen extends StatefulWidget {
  const LoginScreen({super.key});

  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  final _usernameCtrl = TextEditingController();
  final _passwordCtrl = TextEditingController();

  bool _obscurePassword = true;
  bool _isLoading = false;
  bool _isGoogleLoading = false;
  String? _errorMsg;

  // Developer Debug Mode Gesture
  int _devTapCount = 0;
  DateTime? _lastDevTap;

  final GoogleSignIn _googleSignIn = GoogleSignIn(
    serverClientId: '836380532650-ft34nsglpqkqfi2i09qkvmick45m25li.apps.googleusercontent.com',
    scopes: ['email', 'profile'],
  );

  @override
  void initState() {
    super.initState();
  }

  @override
  void dispose() {
    _usernameCtrl.dispose();
    _passwordCtrl.dispose();
    super.dispose();
  }

  Future<void> _handleGoogleSignIn() async {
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
        if (mounted) {
          context.push('/register', extra: {
            'googleIdToken': idToken,
            'prefillUsername': profile?['suggested_username'] ?? '',
            'prefillFullName': profile?['name'] ?? account.displayName ?? '',
          });
        }
      } else {
        AppHaptics.heavyImpact();
        setState(() => _errorMsg = (res['error'] as String?) ?? 'Login Google gagal');
      }
    } catch (e, st) {
      if (kDebugMode) {
        print('[GOOGLE SIGN IN ERROR] $e\n$st');
      }
      if (mounted) {
        setState(() {
          _isGoogleLoading = false;
          _errorMsg = 'Google Sign In error: $e';
        });
      }
    }
  }

  Future<void> _handleLogin() async {
    final username = _usernameCtrl.text.trim();
    final password = _passwordCtrl.text;

    if (username.isEmpty || password.isEmpty) {
      setState(() => _errorMsg = 'auth.login_error_required'.tr());
      return;
    }

    setState(() {
      _isLoading = true;
      _errorMsg = null;
    });

    final res = await ApiService().login(username, password);

    if (!mounted) return;
    setState(() => _isLoading = false);

    if (res['ok'] == true) {
      context.read<AuthNotifier>().markAuthenticated();
      if (mounted) context.go('/dashboard/home');
    } else {
      setState(() => _errorMsg = (res['error'] as String?) ?? 'Login failed');
    }
  }

  void _onLogoTapped() {
    // Hanya aktif pada Debug Mode (saat Anda kompilasi testing di lokal)
    // Pada Release Mode (Play Store), kode ini langsung berhenti dan tidak mengeksekusi apapun.
    if (!kDebugMode) return;

    final now = DateTime.now();
    if (_lastDevTap != null && now.difference(_lastDevTap!) > const Duration(seconds: 2)) {
      _devTapCount = 0;
    }
    _lastDevTap = now;
    _devTapCount++;

    if (_devTapCount >= 7) {
      _devTapCount = 0;
      AppHaptics.mediumImpact();
      _showDevConfigDialog();
    }
  }

  void _showDevConfigDialog() {
    final urlController = TextEditingController(text: ApiService().baseUrl);
    final isDark = Theme.of(context).brightness == Brightness.dark;

    showDialog(
      context: context,
      barrierDismissible: false,
      builder: (ctx) {
        return AlertDialog(
          backgroundColor: isDark ? const Color(0xFF1E293B) : Colors.white,
          title: Row(
            children: const [
              Icon(Icons.developer_mode, color: Color(0xFF2E7D32)),
              SizedBox(width: 8),
              Text('Developer Options', style: TextStyle(fontSize: 18, fontWeight: FontWeight.bold)),
            ],
          ),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              const Text(
                'Debug Mode Only (Inactive in Play Store):\nUbah target server backend untuk pengujian lokal.',
                style: TextStyle(fontSize: 12, color: Colors.grey),
              ),
              const SizedBox(height: 14),
              TextField(
                controller: urlController,
                decoration: const InputDecoration(
                  labelText: 'API Base URL',
                  hintText: 'https://... atau http://192.168.x.x/...',
                  border: OutlineInputBorder(),
                  contentPadding: EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                ),
                style: const TextStyle(fontSize: 13),
              ),
            ],
          ),
          actions: [
            TextButton(
              onPressed: () async {
                await ApiService().setBaseUrl('https://wablast.mikro.co.id/app/api.php');
                if (ctx.mounted) Navigator.pop(ctx);
                if (mounted) {
                  ScaffoldMessenger.of(context).showSnackBar(
                    const SnackBar(content: Text('Reset ke server hosting production')),
                  );
                }
              },
              child: const Text('Reset Production', style: TextStyle(color: Colors.red)),
            ),
            TextButton(
              onPressed: () => Navigator.pop(ctx),
              child: Text('misc.cancel'.tr()),
            ),
            ElevatedButton(
              style: ElevatedButton.styleFrom(
                backgroundColor: const Color(0xFF2E7D32),
                foregroundColor: Colors.white,
              ),
              onPressed: () async {
                final newUrl = urlController.text.trim();
                if (newUrl.isNotEmpty) {
                  await ApiService().setBaseUrl(newUrl);
                  if (ctx.mounted) Navigator.pop(ctx);
                  if (mounted) {
                    ScaffoldMessenger.of(context).showSnackBar(
                      SnackBar(content: Text('Server URL diubah: $newUrl')),
                    );
                  }
                }
              },
              child: Text('misc.save'.tr()),
            ),
          ],
        );
      },
    );
  }

  @override
  Widget build(BuildContext context) {
    final isDark = Theme.of(context).brightness == Brightness.dark;
    final currentLocale = context.locale;

    // Palette sesuai web app/index.html & app.css
    final bgColor = isDark ? const Color(0xFF0F172A) : const Color(0xFFF1F5F9);
    final cardBg = isDark ? const Color(0xFF1E293B) : Colors.white;
    final borderColor = isDark ? const Color(0xFF334155) : const Color(0xFFE2E8F0);
    final labelColor = isDark ? const Color(0xFFCBD5E1) : const Color(0xFF334155);
    final inputBg = isDark ? const Color(0xFF0F172A) : Colors.white;
    final textMain = isDark ? const Color(0xFFF8FAFC) : const Color(0xFF0F172A);
    final textSub = isDark ? const Color(0xFF94A3B8) : const Color(0xFF475569);
    final btnGreen = const Color(0xFF2E7D32); // Warna tombol hijau presisi seperti di gambar PHP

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
                        // Logo icon with rounded corners & green glow (Tap 7x for developer debug settings in debug mode)
                        Center(
                          child: GestureDetector(
                            onTap: _onLogoTapped,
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
                            'auth.login_subtitle'.tr(),
                            style: TextStyle(
                              fontSize: 14,
                              color: textSub,
                              fontWeight: FontWeight.w400,
                            ),
                          ),
                        ),
                        const SizedBox(height: 24),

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

                        // Username Field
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
                            hintText: 'auth.username_hint'.tr(),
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
                        const SizedBox(height: 18),

                        // Password Field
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
                        const SizedBox(height: 22),

                        // Primary Button "Masuk"
                        SizedBox(
                          height: 48,
                          child: ElevatedButton(
                            onPressed: _isLoading ? null : _handleLogin,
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
                                    'auth.login_button'.tr(),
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

                        // Google Sign In Button (Box with border and logo)
                        FolkButton(
                          onPressed: _isGoogleLoading ? null : _handleGoogleSignIn,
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
                                        'auth.sign_in_google'.tr(),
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

                        // Link text "Belum punya akun? Daftar"
                        Center(
                          child: GestureDetector(
                            onTap: () => context.push('/register'),
                            child: Text(
                              'auth.no_account'.tr(),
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
                const SizedBox(height: 24),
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
