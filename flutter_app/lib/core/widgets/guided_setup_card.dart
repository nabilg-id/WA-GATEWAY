import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:shared_preferences/shared_preferences.dart';
import '../theme/app_haptics.dart';
import '../theme/app_theme.dart';

/// Kartu Panduan Aktivasi 3 Langkah & Interactive Tutorial Sheet
/// Dirancang khusus untuk menurunkan churn pengguna baru Android (1 HP):
/// Mengarahkan user langkah demi langkah sampai berhasil menautkan WA & kirim pesan pertama.
class GuidedSetupCard extends StatefulWidget {
  final int totalDevices;
  final int onlineDevices;
  final bool hasSentMessage;
  final bool hasBotOrBlast;
  final VoidCallback? onOpenUpgrade;

  const GuidedSetupCard({
    super.key,
    required this.totalDevices,
    required this.onlineDevices,
    required this.hasSentMessage,
    required this.hasBotOrBlast,
    this.onOpenUpgrade,
  });

  static void showInteractiveTour(BuildContext context) {
    AppHaptics.selectionClick();
    showModalBottomSheet<void>(
      context: context,
      useRootNavigator: true,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (_) => const _InteractiveTourSheet(),
    );
  }

  @override
  State<GuidedSetupCard> createState() => _GuidedSetupCardState();
}

class _GuidedSetupCardState extends State<GuidedSetupCard> {
  bool _dismissed = false;

  @override
  void initState() {
    super.initState();
    _loadDismissed();
  }

  Future<void> _loadDismissed() async {
    final prefs = await SharedPreferences.getInstance();
    if (!mounted) return;
    setState(() {
      _dismissed = prefs.getBool('guided_setup_dismissed_v1') ?? false;
    });
  }

  Future<void> _dismiss() async {
    AppHaptics.lightImpact();
    final prefs = await SharedPreferences.getInstance();
    await prefs.setBool('guided_setup_dismissed_v1', true);
    if (mounted) setState(() => _dismissed = true);
  }

  @override
  Widget build(BuildContext context) {
    final step1Done = widget.onlineDevices > 0;
    final step2Done = widget.hasSentMessage;
    final step3Done = widget.hasBotOrBlast;
    final completedCount = (step1Done ? 1 : 0) + (step2Done ? 1 : 0) + (step3Done ? 1 : 0);

    // Jika sudah 3/3 selesai dan user menutup kartu, tampilkan tombol mini pembuka tutorial saja
    if (_dismissed && completedCount == 3) {
      return const SizedBox.shrink();
    }

    final isDark = Theme.of(context).brightness == Brightness.dark;
    final cardBg = isDark ? AppColors.cardDark : Colors.white;
    final textMain = isDark ? AppColors.textPrimaryDark : AppColors.textPrimaryLight;
    final textSub = isDark ? AppColors.textSecondaryDark : AppColors.textSecondaryLight;
    final emerald = isDark ? AppColors.primaryDark : AppColors.primaryLight;

    String nextCtaLabel;
    String nextRoute;
    if (!step1Done) {
      nextCtaLabel = widget.totalDevices == 0
          ? 'Langkah 1: Buat & Tautkan WA (Cukup 1 HP)'
          : 'Langkah 1: Hubungkan WA Pakai Kode 8 Digit';
      nextRoute = '/dashboard/devices';
    } else if (!step2Done) {
      nextCtaLabel = 'Langkah 2: Tes Kirim Pesan WA Pertama';
      nextRoute = '/dashboard/kirim';
    } else {
      nextCtaLabel = 'Langkah 3: Pasang Bot Balas Otomatis';
      nextRoute = '/dashboard/bot';
    }

    return Container(
      margin: const EdgeInsets.only(bottom: 16),
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: cardBg,
        borderRadius: BorderRadius.circular(18),
        border: Border.all(color: emerald.withValues(alpha: isDark ? 0.45 : 0.35), width: 1.4),
        boxShadow: [
          BoxShadow(
            color: Colors.black.withValues(alpha: isDark ? 0.25 : 0.04),
            blurRadius: 12,
            offset: const Offset(0, 4),
          ),
        ],
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                decoration: BoxDecoration(
                  color: emerald.withValues(alpha: 0.14),
                  borderRadius: BorderRadius.circular(8),
                ),
                child: Text(
                  'PANDUAN MULAI ($completedCount/3)',
                  style: TextStyle(fontSize: 10.5, fontWeight: FontWeight.w800, color: emerald),
                ),
              ),
              const Spacer(),
              TextButton.icon(
                style: TextButton.styleFrom(
                  padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                  minimumSize: Size.zero,
                  tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                ),
                onPressed: () => GuidedSetupCard.showInteractiveTour(context),
                icon: Icon(Icons.play_circle_outline_rounded, size: 16, color: emerald),
                label: Text('Lihat Tutorial', style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700, color: emerald)),
              ),
              if (completedCount == 3) ...[
                const SizedBox(width: 4),
                IconButton(
                  onPressed: _dismiss,
                  icon: Icon(Icons.close_rounded, size: 18, color: textSub),
                  padding: EdgeInsets.zero,
                  constraints: const BoxConstraints(),
                  tooltip: 'Sembunyikan panduan',
                ),
              ],
            ],
          ),
          const SizedBox(height: 8),
          Text(
            completedCount == 3
                ? 'Mantap! Akun WA-Blast Anda Sudah Aktif Penuh'
                : 'Ikuti 3 Langkah Cepat Agar Langsung Bisa Kirim WA',
            style: TextStyle(fontSize: 14.5, fontWeight: FontWeight.w800, color: textMain),
          ),
          const SizedBox(height: 8),
          ClipRRect(
            borderRadius: BorderRadius.circular(6),
            child: LinearProgressIndicator(
              value: completedCount / 3.0,
              minHeight: 6,
              backgroundColor: isDark ? const Color(0xFF334155) : const Color(0xFFE2E8F0),
              valueColor: AlwaysStoppedAnimation<Color>(emerald),
            ),
          ),
          const SizedBox(height: 12),

          _buildStepItem(
            number: '1',
            title: 'Tautkan Nomor WhatsApp (Bisa Pakai 1 HP)',
            subtitle: step1Done
                ? '${widget.onlineDevices} perangkat sudah Online & siap kirim'
                : 'Gunakan Kode Pairing 8 Digit tanpa perlu HP kedua untuk scan QR.',
            done: step1Done,
            active: !step1Done,
            onTap: () => context.go('/dashboard/devices'),
            textMain: textMain,
            textSub: textSub,
            emerald: emerald,
          ),
          const SizedBox(height: 8),
          _buildStepItem(
            number: '2',
            title: 'Tes Kirim Pesan ke Nomor Sendiri',
            subtitle: step2Done
                ? 'Pengiriman pesan berhasil diverifikasi'
                : 'Coba kirim 1 pesan lewat WA Sender untuk memastikan koneksi lancar.',
            done: step2Done,
            active: step1Done && !step2Done,
            onTap: () => context.go('/dashboard/kirim'),
            textMain: textMain,
            textSub: textSub,
            emerald: emerald,
          ),
          const SizedBox(height: 8),
          _buildStepItem(
            number: '3',
            title: 'Aktifkan Bot Balas Otomatis / Broadcast',
            subtitle: step3Done
                ? 'Otomasi chatbot / broadcast sudah berjalan'
                : 'Biar pelanggan dijawab otomatis 24 jam oleh keyword atau AI.',
            done: step3Done,
            active: step1Done && step2Done && !step3Done,
            onTap: () => context.go('/dashboard/bot'),
            textMain: textMain,
            textSub: textSub,
            emerald: emerald,
          ),

          if (completedCount < 3) ...[
            const SizedBox(height: 14),
            SizedBox(
              width: double.infinity,
              height: 44,
              child: FilledButton.icon(
                style: FilledButton.styleFrom(
                  backgroundColor: AppColors.primaryLight,
                  foregroundColor: Colors.white,
                  shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                ),
                onPressed: () {
                  AppHaptics.selectionClick();
                  context.go(nextRoute);
                },
                icon: const Icon(Icons.arrow_forward_rounded, size: 18),
                label: Text(nextCtaLabel, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13)),
              ),
            ),
          ],
        ],
      ),
    );
  }

  Widget _buildStepItem({
    required String number,
    required String title,
    required String subtitle,
    required bool done,
    required bool active,
    required VoidCallback onTap,
    required Color textMain,
    required Color textSub,
    required Color emerald,
  }) {
    return InkWell(
      borderRadius: BorderRadius.circular(12),
      onTap: () {
        AppHaptics.selectionClick();
        onTap();
      },
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: 4, horizontal: 2),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Container(
              width: 24,
              height: 24,
              decoration: BoxDecoration(
                color: done
                    ? emerald
                    : (active ? emerald.withValues(alpha: 0.16) : Colors.grey.withValues(alpha: 0.15)),
                shape: BoxShape.circle,
              ),
              alignment: Alignment.center,
              child: done
                  ? const Icon(Icons.check_rounded, size: 15, color: Colors.white)
                  : Text(
                      number,
                      style: TextStyle(
                        fontSize: 11.5,
                        fontWeight: FontWeight.w800,
                        color: active ? emerald : textSub,
                      ),
                    ),
            ),
            const SizedBox(width: 10),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    title,
                    style: TextStyle(
                      fontSize: 13,
                      fontWeight: FontWeight.w700,
                      color: textMain,
                      decoration: done ? TextDecoration.lineThrough : null,
                    ),
                  ),
                  const SizedBox(height: 2),
                  Text(subtitle, style: TextStyle(fontSize: 11.5, color: textSub, height: 1.3)),
                ],
              ),
            ),
            Icon(Icons.chevron_right_rounded, size: 18, color: textSub),
          ],
        ),
      ),
    );
  }
}

/// Interactive 4-Slide Tutorial Sheet yang mengantar pengguna langsung ke menu terkait
class _InteractiveTourSheet extends StatefulWidget {
  const _InteractiveTourSheet();

  @override
  State<_InteractiveTourSheet> createState() => _InteractiveTourSheetState();
}

class _InteractiveTourSheetState extends State<_InteractiveTourSheet> {
  final PageController _pageCtrl = PageController();
  int _index = 0;

  static const _slides = [
    (
      icon: Icons.phonelink_setup_rounded,
      badge: 'LANGKAH 1 DARI 4',
      title: 'Tautkan WA Cukup Pakai 1 HP!',
      desc: 'Tidak perlu 2 HP untuk scan QR! Buka menu Devices > Buat Device > pilih tab "Kode 8 Digit". Masukkan nomor WA Anda, salin kodenya, lalu tempel di notifikasi WhatsApp Anda.',
      route: '/dashboard/devices',
      cta: 'Buka Menu Devices',
    ),
    (
      icon: Icons.send_rounded,
      badge: 'LANGKAH 2 DARI 4',
      title: 'Tes Kirim WA Pertama Anda',
      desc: 'Setelah status device berubah jadi Hijau (Online), buka menu WA Sender dan coba kirim 1 pesan tes ke nomor teman atau nomor Anda sendiri.',
      route: '/dashboard/kirim',
      cta: 'Coba WA Sender',
    ),
    (
      icon: Icons.campaign_rounded,
      badge: 'LANGKAH 3 DARI 4',
      title: 'Kirim Broadcast & Jadwal Otomatis',
      desc: 'Simpan daftar pelanggan di menu Kontak, lalu kirim promosi massal dengan jeda aman anti-blokir atau jadwalkan pesan di jam tertentu lewat menu Blast & Schedule.',
      route: '/dashboard/blast',
      cta: 'Buka Menu Blast',
    ),
    (
      icon: Icons.smart_toy_rounded,
      badge: 'LANGKAH 4 DARI 4',
      title: 'Pasang Asisten Bot & AI 24 Jam',
      desc: 'Buat balasan kata kunci otomatis atau hubungkan API Key Gemini gratis Anda di menu Bot Auto Reply agar chat pelanggan langsung dijawab walau Anda sedang tidur.',
      route: '/dashboard/bot',
      cta: 'Atur Bot Auto Reply',
    ),
  ];

  @override
  void dispose() {
    _pageCtrl.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final isDark = Theme.of(context).brightness == Brightness.dark;
    final bg = isDark ? AppColors.surfaceDark : Colors.white;
    final textMain = isDark ? AppColors.textPrimaryDark : AppColors.textPrimaryLight;
    final textSub = isDark ? AppColors.textSecondaryDark : AppColors.textSecondaryLight;
    final emerald = isDark ? AppColors.primaryDark : AppColors.primaryLight;
    final slide = _slides[_index];

    return Container(
      padding: const EdgeInsets.fromLTRB(20, 16, 20, 24),
      decoration: BoxDecoration(
        color: bg,
        borderRadius: const BorderRadius.vertical(top: Radius.circular(26)),
      ),
      child: SafeArea(
        top: false,
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Row(
              children: [
                Text('Panduan Cara Pakai WA-Blast', style: TextStyle(fontSize: 15, fontWeight: FontWeight.w800, color: textMain)),
                const Spacer(),
                IconButton(
                  onPressed: () => Navigator.of(context).pop(),
                  icon: Icon(Icons.close_rounded, color: textSub),
                ),
              ],
            ),
            SizedBox(
              height: 250,
              child: PageView.builder(
                controller: _pageCtrl,
                itemCount: _slides.length,
                onPageChanged: (i) => setState(() => _index = i),
                itemBuilder: (_, i) {
                  final s = _slides[i];
                  return Column(
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: [
                      Container(
                        width: 64,
                        height: 64,
                        decoration: BoxDecoration(
                          color: emerald.withValues(alpha: 0.14),
                          borderRadius: BorderRadius.circular(20),
                        ),
                        child: Icon(s.icon, size: 32, color: emerald),
                      ),
                      const SizedBox(height: 12),
                      Text(s.badge, style: TextStyle(fontSize: 11, fontWeight: FontWeight.w800, color: emerald)),
                      const SizedBox(height: 6),
                      Text(
                        s.title,
                        textAlign: TextAlign.center,
                        style: TextStyle(fontSize: 17, fontWeight: FontWeight.w800, color: textMain),
                      ),
                      const SizedBox(height: 8),
                      Padding(
                        padding: const EdgeInsets.symmetric(horizontal: 6),
                        child: Text(
                          s.desc,
                          textAlign: TextAlign.center,
                          style: TextStyle(fontSize: 13, color: textSub, height: 1.45),
                        ),
                      ),
                    ],
                  );
                },
              ),
            ),
            Row(
              mainAxisAlignment: MainAxisAlignment.center,
              children: List.generate(_slides.length, (i) {
                final active = i == _index;
                return AnimatedContainer(
                  duration: const Duration(milliseconds: 200),
                  margin: const EdgeInsets.symmetric(horizontal: 3),
                  width: active ? 22 : 7,
                  height: 7,
                  decoration: BoxDecoration(
                    color: active ? emerald : Colors.grey.withValues(alpha: 0.35),
                    borderRadius: BorderRadius.circular(6),
                  ),
                );
              }),
            ),
            const SizedBox(height: 18),
            Row(
              children: [
                Expanded(
                  child: OutlinedButton(
                    style: OutlinedButton.styleFrom(
                      minimumSize: const Size.fromHeight(46),
                      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                    ),
                    onPressed: () {
                      final target = slide.route;
                      Navigator.of(context).pop();
                      context.go(target);
                    },
                    child: Text(slide.cta, style: TextStyle(fontWeight: FontWeight.w700, color: emerald)),
                  ),
                ),
                const SizedBox(width: 10),
                Expanded(
                  child: FilledButton(
                    style: FilledButton.styleFrom(
                      backgroundColor: AppColors.primaryLight,
                      minimumSize: const Size.fromHeight(46),
                      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                    ),
                    onPressed: () {
                      if (_index < _slides.length - 1) {
                        _pageCtrl.nextPage(duration: const Duration(milliseconds: 250), curve: Curves.easeOut);
                      } else {
                        Navigator.of(context).pop();
                      }
                    },
                    child: Text(
                      _index < _slides.length - 1 ? 'Lanjut →' : 'Mengerti',
                      style: const TextStyle(fontWeight: FontWeight.w700),
                    ),
                  ),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}
