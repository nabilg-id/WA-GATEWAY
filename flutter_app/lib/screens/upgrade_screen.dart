import 'dart:async';
import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_svg/flutter_svg.dart';
import 'package:intl/intl.dart';
import 'package:qr/qr.dart';
import 'package:url_launcher/url_launcher.dart';
import '../core/theme/app_haptics.dart';
import '../core/theme/app_theme.dart';
import '../services/api_service.dart';

class _PaymentOption {
  final String code;
  final String name;
  final String subtitle;
  final String group;
  final String badge;
  final String assetLogo;
  final IconData icon;

  const _PaymentOption({
    required this.code,
    required this.name,
    required this.subtitle,
    required this.group,
    required this.badge,
    required this.assetLogo,
    required this.icon,
  });
}

const List<_PaymentOption> _kPaymentMethods = [
  _PaymentOption(
    code: 'QRIS',
    name: 'QRIS Instan',
    subtitle: 'GoPay, OVO, DANA, ShopeePay & Semua Mobile Banking',
    group: 'qris',
    badge: 'REKOMENDASI',
    assetLogo: 'assets/banks/qris.svg',
    icon: Icons.qr_code_2_rounded,
  ),
  _PaymentOption(
    code: 'BCAVA',
    name: 'BCA Virtual Account',
    subtitle: 'BCA Mobile (m-BCA), KlikBCA & ATM BCA',
    group: 'va',
    badge: 'BCA',
    assetLogo: 'assets/banks/bca.svg',
    icon: Icons.account_balance_rounded,
  ),
  _PaymentOption(
    code: 'BRIVA',
    name: 'BRI Virtual Account (BRIVA)',
    subtitle: 'BRImo, Internet Banking BRI & ATM BRI',
    group: 'va',
    badge: 'BRI',
    assetLogo: 'assets/banks/bri.svg',
    icon: Icons.account_balance_rounded,
  ),
  _PaymentOption(
    code: 'MANDIRIVA',
    name: 'Mandiri Virtual Account',
    subtitle: 'Livin\' by Mandiri & ATM Mandiri',
    group: 'va',
    badge: 'MDR',
    assetLogo: 'assets/banks/mandiri.svg',
    icon: Icons.account_balance_rounded,
  ),
  _PaymentOption(
    code: 'BNIVA',
    name: 'BNI Virtual Account',
    subtitle: 'wondr by BNI, BNI Mobile & ATM BNI',
    group: 'va',
    badge: 'BNI',
    assetLogo: 'assets/banks/bni.svg',
    icon: Icons.account_balance_rounded,
  ),
  _PaymentOption(
    code: 'BSIVA',
    name: 'BSI Virtual Account',
    subtitle: 'BYOND / BSI Mobile & ATM BSI',
    group: 'va',
    badge: 'BSI',
    assetLogo: 'assets/banks/bsi.svg',
    icon: Icons.account_balance_rounded,
  ),
  _PaymentOption(
    code: 'PERMATAVA',
    name: 'Permata Virtual Account',
    subtitle: 'PermataME & Jaringan ATM Bersama',
    group: 'va',
    badge: 'PRM',
    assetLogo: 'assets/banks/permata.svg',
    icon: Icons.account_balance_rounded,
  ),
  _PaymentOption(
    code: 'CIMBVA',
    name: 'CIMB Niaga Virtual Account',
    subtitle: 'OCTO Mobile, OCTO Clicks & ATM CIMB',
    group: 'va',
    badge: 'CIMB',
    assetLogo: 'assets/banks/cimb.svg',
    icon: Icons.account_balance_rounded,
  ),
  _PaymentOption(
    code: 'ALFAMART',
    name: 'Alfamart / Alfamidi',
    subtitle: 'Bayar tunai di kasir gerai terdekat',
    group: 'retail',
    badge: 'ALFA',
    assetLogo: 'assets/banks/alfamart.svg',
    icon: Icons.storefront_rounded,
  ),
  _PaymentOption(
    code: 'INDOMARET',
    name: 'Indomaret',
    subtitle: 'Bayar tunai di kasir Indomaret terdekat',
    group: 'retail',
    badge: 'INDO',
    assetLogo: 'assets/banks/indomaret.svg',
    icon: Icons.storefront_rounded,
  ),
];

class UpgradeScreen extends StatefulWidget {
  const UpgradeScreen({super.key});

  @override
  State<UpgradeScreen> createState() => _UpgradeScreenState();
}

class _UpgradeScreenState extends State<UpgradeScreen> {
  String _selectedPlan = 'yearly';
  String _selectedMethod = 'QRIS';
  String _methodFilter = 'all';
  bool _loadingConfig = true;
  bool _submitting = false;
  bool _qrisEnabled = true;
  int _monthlyPrice = 49999;
  int _yearlyPrice = 499999;
  int _monthlyOriginalPrice = 0;
  int _yearlyOriginalPrice = 0;
  String _monthlyLabel = 'Unlimited Pesan';
  String _yearlyLabel = 'Unlimited Pesan';

  final NumberFormat _idrFmt = NumberFormat.currency(
    locale: 'id_ID',
    symbol: 'Rp ',
    decimalDigits: 0,
  );

  @override
  void initState() {
    super.initState();
    _loadConfig();
  }

  Future<void> _loadConfig() async {
    final res = await ApiService().getBillingConfig();
    if (!mounted) return;
    if (res['ok'] == true && res['data'] is Map) {
      final d = res['data'] as Map<String, dynamic>;
      final plans = d['plans'] is Map ? d['plans'] as Map : {};
      final m = plans['monthly'] is Map ? plans['monthly'] as Map : {};
      final y = plans['yearly'] is Map ? plans['yearly'] as Map : {};
      setState(() {
        _monthlyPrice = (m['amount'] as num?)?.toInt() ?? 49999;
        _yearlyPrice = (y['amount'] as num?)?.toInt() ?? 499999;
        _monthlyOriginalPrice = (m['original_amount'] as num?)?.toInt() ?? 0;
        _yearlyOriginalPrice = (y['original_amount'] as num?)?.toInt() ?? 0;
        _monthlyLabel = (d['PRO_MONTHLY_LABEL']?.toString().trim().isNotEmpty == true)
            ? d['PRO_MONTHLY_LABEL'].toString().trim()
            : 'Unlimited Pesan';
        _yearlyLabel = (d['PRO_YEARLY_LABEL']?.toString().trim().isNotEmpty == true)
            ? d['PRO_YEARLY_LABEL'].toString().trim()
            : 'Unlimited Pesan';
        _qrisEnabled = d['qris_enabled'] != false;
        if (!_qrisEnabled && _selectedMethod == 'QRIS') {
          _selectedMethod = 'BCAVA';
        }
        _loadingConfig = false;
      });
    } else {
      setState(() => _loadingConfig = false);
    }
  }

  int _estimateFee(String code, int amount) {
    if (code == 'QRIS') return (290 + (amount * 0.007)).round();
    if (code == 'BCAVA') return 4900;
    if (code == 'ALFAMART' || code == 'INDOMARET') return 3000;
    if (code.endsWith('VA')) return 3400;
    return 0;
  }

  Future<void> _submitOrder() async {
    AppHaptics.mediumImpact();
    setState(() => _submitting = true);
    try {
      final res = await ApiService().createBillingInvoice(
        plan: _selectedPlan,
        paymentMethod: _selectedMethod,
      );
      if (!mounted) return;
      if (res['ok'] != true || res['data'] == null) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            backgroundColor: AppColors.errorLight,
            content: Text(res['error']?.toString() ?? 'Gagal membuat tagihan pembayaran.'),
          ),
        );
        return;
      }

      final invoice = res['data'] as Map<String, dynamic>;
      final paid = await showModalBottomSheet<bool>(
        context: context,
        useRootNavigator: true,
        isScrollControlled: true,
        isDismissible: false,
        backgroundColor: Colors.transparent,
        builder: (_) => _InvoicePaymentSheet(
          invoice: invoice,
          idrFmt: _idrFmt,
        ),
      );

      if (paid == true && mounted) {
        await _showSuccessDialog();
      }
    } finally {
      if (mounted) setState(() => _submitting = false);
    }
  }

  Future<void> _showSuccessDialog() async {
    final isYearly = _selectedPlan == 'yearly';
    await showDialog<void>(
      context: context,
      builder: (ctx) => AlertDialog(
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(20)),
        title: const Row(
          children: [
            Icon(Icons.verified_rounded, color: Color(0xFF16A34A), size: 28),
            SizedBox(width: 10),
            Expanded(child: Text('Paket Pro Aktif!', style: TextStyle(fontWeight: FontWeight.w800))),
          ],
        ),
        content: Text(
          isYearly
              ? 'Selamat! Paket Tahunan WA-Blast Pro Anda telah aktif penuh selama 12 bulan dengan kuota 5 Device WhatsApp, 30 Staf CS, dan 25.000 pesan/bulan.'
              : 'Selamat! Paket Bulanan WA-Blast Pro Anda telah aktif selama 30 hari dengan kuota 3 Device WhatsApp, 10 Staf CS, dan 10.000 pesan/bulan.',
          style: const TextStyle(height: 1.45),
        ),
        actions: [
          FilledButton(
            style: FilledButton.styleFrom(backgroundColor: AppColors.primaryLight),
            onPressed: () {
              Navigator.of(ctx).pop();
              Navigator.of(context).pop(true);
            },
            child: const Text('Mulai Gunakan Pro'),
          ),
        ],
      ),
    );
  }

  void _openHistorySheet() {
    AppHaptics.selectionClick();
    showModalBottomSheet<void>(
      context: context,
      useRootNavigator: true,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (_) => _BillingHistorySheet(
        idrFmt: _idrFmt,
        onResumeOrder: _resumePendingOrder,
      ),
    );
  }

  Future<void> _resumePendingOrder(String orderId) async {
    if (orderId.isEmpty) return;
    setState(() => _submitting = true);
    final res = await ApiService().getBillingStatus(orderId);
    if (!mounted) return;
    setState(() => _submitting = false);
    if (res['ok'] == true && res['data'] is Map) {
      final d = Map<String, dynamic>.from(res['data'] as Map);
      final st = (d['status'] ?? 'pending').toString().toLowerCase();
      if (st == 'paid') {
        _showSuccessDialog();
        return;
      }
      if (st == 'pending') {
        final paid = await showModalBottomSheet<bool>(
          context: context,
          useRootNavigator: true,
          isScrollControlled: true,
          isDismissible: false,
          enableDrag: false,
          backgroundColor: Colors.transparent,
          builder: (_) => _InvoicePaymentSheet(
            invoice: d,
            idrFmt: _idrFmt,
          ),
        );
        if (paid == true && mounted) {
          _showSuccessDialog();
        }
        return;
      }
    }
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        content: Text(res['error']?.toString() ?? 'Tagihan sudah kedaluwarsa atau dibatalkan.'),
        backgroundColor: const Color(0xFFEF4444),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final isDark = Theme.of(context).brightness == Brightness.dark;
    final bgColor = isDark ? AppColors.surfaceDark : AppColors.surfaceLight;
    final cardColor = isDark ? AppColors.cardDark : AppColors.cardLight;
    final borderColor = isDark ? AppColors.outlineDark : AppColors.sandBorder;
    final textMain = isDark ? AppColors.textPrimaryDark : AppColors.textPrimaryLight;
    final textSub = isDark ? AppColors.textSecondaryDark : AppColors.textSecondaryLight;
    final emerald = isDark ? AppColors.primaryDark : AppColors.primaryLight;

    final baseAmount = _selectedPlan == 'yearly' ? _yearlyPrice : _monthlyPrice;
    final estFee = _estimateFee(_selectedMethod, baseAmount);
    final estTotal = baseAmount + estFee;

    final methods = _kPaymentMethods.where((m) {
      if (!_qrisEnabled && m.code == 'QRIS') return false;
      if (_methodFilter == 'all') return true;
      return m.group == _methodFilter;
    }).toList();

    return Scaffold(
      backgroundColor: bgColor,
      appBar: AppBar(
        title: const Text('Upgrade WA-Blast Pro', style: TextStyle(fontWeight: FontWeight.w700)),
        elevation: 0,
        actions: [
          TextButton.icon(
            onPressed: _openHistorySheet,
            icon: Icon(Icons.receipt_long_rounded, size: 18, color: emerald),
            label: Text('Riwayat', style: TextStyle(color: emerald, fontWeight: FontWeight.w700)),
          ),
          const SizedBox(width: 8),
        ],
      ),
      bottomNavigationBar: SafeArea(
        top: false,
        child: Container(
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 14),
          decoration: BoxDecoration(
            color: cardColor,
            border: Border(top: BorderSide(color: borderColor.withValues(alpha: 0.7))),
            boxShadow: [
              BoxShadow(
                color: Colors.black.withValues(alpha: isDark ? 0.35 : 0.06),
                blurRadius: 16,
                offset: const Offset(0, -4),
              ),
            ],
          ),
          child: Row(
            children: [
              Expanded(
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text('Estimasi Total Tagihan', style: TextStyle(fontSize: 11.5, color: textSub)),
                    const SizedBox(height: 2),
                    Text(
                      _idrFmt.format(estTotal),
                      style: TextStyle(fontSize: 18, fontWeight: FontWeight.w800, color: emerald),
                    ),
                    Text(
                      'Termasuk biaya layanan $_selectedMethod',
                      style: TextStyle(fontSize: 10.5, color: textSub),
                    ),
                  ],
                ),
              ),
              const SizedBox(width: 12),
              SizedBox(
                height: 48,
                child: FilledButton.icon(
                  style: FilledButton.styleFrom(
                    backgroundColor: AppColors.primaryLight,
                    foregroundColor: Colors.white,
                    padding: const EdgeInsets.symmetric(horizontal: 20),
                    shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
                  ),
                  onPressed: _submitting ? null : _submitOrder,
                  icon: _submitting
                      ? const SizedBox(
                          width: 18,
                          height: 18,
                          child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
                        )
                      : const Icon(Icons.lock_rounded, size: 18),
                  label: Text(
                    _submitting ? 'Memproses...' : 'Bayar Sekarang',
                    style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 14),
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
      body: _loadingConfig
          ? const Center(child: CircularProgressIndicator())
          : ListView(
              padding: const EdgeInsets.fromLTRB(16, 12, 16, 28),
              children: [
                // Header Value Proposition Banner
                Container(
                  padding: const EdgeInsets.all(16),
                  decoration: BoxDecoration(
                    borderRadius: BorderRadius.circular(18),
                    gradient: const LinearGradient(
                      colors: [Color(0xFF075E54), Color(0xFF15803D)],
                      begin: Alignment.topLeft,
                      end: Alignment.bottomRight,
                    ),
                  ),
                  child: const Row(
                    children: [
                      Icon(Icons.workspace_premium_rounded, color: Color(0xFFFCD34D), size: 36),
                      SizedBox(width: 12),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              'Buka Seluruh Kapasitas Bisnis Anda',
                              style: TextStyle(color: Colors.white, fontWeight: FontWeight.w800, fontSize: 15),
                            ),
                            SizedBox(height: 4),
                            Text(
                              'Aktif otomatis 24/7 begitu pembayaran QRIS atau Virtual Account terverifikasi.',
                              style: TextStyle(color: Color(0xFFD1FAE5), fontSize: 12, height: 1.35),
                            ),
                          ],
                        ),
                      ),
                    ],
                  ),
                ),
                const SizedBox(height: 18),

                Text(
                  '1. PILIH PAKET LANGGANAN',
                  style: TextStyle(fontSize: 11.5, fontWeight: FontWeight.w800, letterSpacing: 0.6, color: emerald),
                ),
                const SizedBox(height: 10),

                // PAKET TAHUNAN DITARUH & DITONJOLKAN PERTAMA
                _buildPlanCard(
                  id: 'yearly',
                  title: 'Paket Tahunan Pro',
                  price: _idrFmt.format(_yearlyPrice),
                  originalPrice: _yearlyOriginalPrice > _yearlyPrice ? _idrFmt.format(_yearlyOriginalPrice) : null,
                  period: '/ 12 bulan',
                  savingNote: 'Setara ${_idrFmt.format((_yearlyPrice / 12).round())}/bln · Hemat 2 Bulan!',
                  badgeText: 'PALING HEMAT & POPULER',
                  isFeatured: true,
                  features: [
                    'Hingga 5 Device WhatsApp Aktif Bersamaan',
                    'Hingga 30 Staf Operator CS Terintegrasi',
                    _yearlyLabel,
                    'Auto Reply AI Unlimited (gunakan API Key sendiri)',
                    'Sinkronisasi Web, Chrome Extension & Android',
                  ],
                  isDark: isDark,
                  cardColor: cardColor,
                  borderColor: borderColor,
                  textMain: textMain,
                  textSub: textSub,
                  emerald: emerald,
                ),
                const SizedBox(height: 12),

                _buildPlanCard(
                  id: 'monthly',
                  title: 'Paket Bulanan Pro',
                  price: _idrFmt.format(_monthlyPrice),
                  originalPrice: _monthlyOriginalPrice > _monthlyPrice ? _idrFmt.format(_monthlyOriginalPrice) : null,
                  period: '/ 30 hari',
                  savingNote: 'Fleksibel diperpanjang setiap bulan',
                  badgeText: null,
                  isFeatured: false,
                  features: [
                    'Hingga 3 Device WhatsApp Aktif',
                    'Hingga 10 Staf Operator CS',
                    _monthlyLabel,
                    'Auto Reply AI Unlimited (gunakan API Key sendiri)',
                    'Sinkronisasi Web, Chrome Extension & Android',
                  ],
                  isDark: isDark,
                  cardColor: cardColor,
                  borderColor: borderColor,
                  textMain: textMain,
                  textSub: textSub,
                  emerald: emerald,
                ),

                const SizedBox(height: 22),
                Text(
                  '2. PILIH METODE PEMBAYARAN INSTAN',
                  style: TextStyle(fontSize: 11.5, fontWeight: FontWeight.w800, letterSpacing: 0.6, color: emerald),
                ),
                const SizedBox(height: 10),

                // Filter Kategori Pembayaran
                SingleChildScrollView(
                  scrollDirection: Axis.horizontal,
                  child: Row(
                    children: [
                      _buildFilterChip('all', 'misc.all'.tr(), isDark, emerald),
                      const SizedBox(width: 8),
                      if (_qrisEnabled) ...[
                        _buildFilterChip('qris', 'QRIS / E-Wallet', isDark, emerald),
                        const SizedBox(width: 8),
                      ],
                      _buildFilterChip('va', 'Virtual Account Bank', isDark, emerald),
                      const SizedBox(width: 8),
                      _buildFilterChip('retail', 'Alfamart / Indomaret', isDark, emerald),
                    ],
                  ),
                ),
                const SizedBox(height: 12),

                ...methods.map((m) => Padding(
                      padding: const EdgeInsets.only(bottom: 8),
                      child: _buildMethodTile(
                        option: m,
                        fee: _estimateFee(m.code, baseAmount),
                        isDark: isDark,
                        cardColor: cardColor,
                        borderColor: borderColor,
                        textMain: textMain,
                        textSub: textSub,
                        emerald: emerald,
                      ),
                    )),
              ],
            ),
    );
  }

  Widget _buildFilterChip(String id, String label, bool isDark, Color emerald) {
    final active = _methodFilter == id;
    return ChoiceChip(
      label: Text(label),
      selected: active,
      onSelected: (_) {
        AppHaptics.selectionClick();
        setState(() => _methodFilter = id);
      },
      selectedColor: emerald.withValues(alpha: 0.18),
      labelStyle: TextStyle(
        fontSize: 12,
        fontWeight: active ? FontWeight.w700 : FontWeight.w500,
        color: active ? emerald : (isDark ? Colors.grey.shade300 : Colors.grey.shade700),
      ),
      side: BorderSide(color: active ? emerald : (isDark ? AppColors.outlineDark : AppColors.outlineLight)),
    );
  }

  Widget _buildPlanCard({
    required String id,
    required String title,
    required String price,
    String? originalPrice,
    required String period,
    required String savingNote,
    required String? badgeText,
    required bool isFeatured,
    required List<String> features,
    required bool isDark,
    required Color cardColor,
    required Color borderColor,
    required Color textMain,
    required Color textSub,
    required Color emerald,
  }) {
    final selected = _selectedPlan == id;
    final activeAccent = isFeatured ? const Color(0xFFD97706) : emerald;

    return InkWell(
      borderRadius: BorderRadius.circular(16),
      onTap: () {
        AppHaptics.selectionClick();
        setState(() => _selectedPlan = id);
      },
      child: AnimatedContainer(
        duration: const Duration(milliseconds: 180),
        padding: const EdgeInsets.all(16),
        decoration: BoxDecoration(
          color: selected
              ? (isDark ? emerald.withValues(alpha: 0.12) : const Color(0xFFF0FDF4))
              : cardColor,
          borderRadius: BorderRadius.circular(16),
          border: Border.all(
            color: selected ? emerald : (isFeatured ? activeAccent.withValues(alpha: 0.6) : borderColor),
            width: selected ? 2.2 : 1.2,
          ),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            if (badgeText != null) ...[
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                decoration: BoxDecoration(
                  color: const Color(0xFFF59E0B).withValues(alpha: isDark ? 0.22 : 0.16),
                  borderRadius: BorderRadius.circular(20),
                ),
                child: Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    const Icon(Icons.star_rounded, size: 14, color: Color(0xFFD97706)),
                    const SizedBox(width: 4),
                    Text(
                      badgeText,
                      style: TextStyle(
                        fontSize: 10.5,
                        fontWeight: FontWeight.w800,
                        color: isDark ? const Color(0xFFFCD34D) : const Color(0xFFB45309),
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 8),
            ],
            Row(
              children: [
                Expanded(
                  child: Text(title, style: TextStyle(fontSize: 16, fontWeight: FontWeight.w800, color: textMain)),
                ),
                Icon(
                  selected ? Icons.check_circle_rounded : Icons.radio_button_unchecked_rounded,
                  color: selected ? emerald : textSub,
                  size: 24,
                ),
              ],
            ),
            const SizedBox(height: 6),
            Row(
              crossAxisAlignment: CrossAxisAlignment.end,
              children: [
                if (originalPrice != null) ...[
                  Text(
                    originalPrice,
                    style: TextStyle(
                      fontSize: 13,
                      decoration: TextDecoration.lineThrough,
                      color: isDark ? Colors.white54 : Colors.black45,
                    ),
                  ),
                  const SizedBox(width: 6),
                ],
                Text(price, style: TextStyle(fontSize: 22, fontWeight: FontWeight.w900, color: emerald)),
                const SizedBox(width: 4),
                Padding(
                  padding: const EdgeInsets.only(bottom: 3),
                  child: Text(period, style: TextStyle(fontSize: 12.5, color: textSub)),
                ),
              ],
            ),
            const SizedBox(height: 4),
            Text(
              savingNote,
              style: TextStyle(
                fontSize: 12,
                fontWeight: FontWeight.w600,
                color: isFeatured ? (isDark ? const Color(0xFF86EFAC) : const Color(0xFF15803D)) : textSub,
              ),
            ),
            const Padding(
              padding: EdgeInsets.symmetric(vertical: 10),
              child: Divider(height: 1),
            ),
            ...features.map((f) => Padding(
                  padding: const EdgeInsets.only(bottom: 6),
                  child: Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Icon(Icons.check_rounded, size: 16, color: emerald),
                      const SizedBox(width: 8),
                      Expanded(
                        child: Text(f, style: TextStyle(fontSize: 12.5, color: textMain, height: 1.3)),
                      ),
                    ],
                  ),
                )),
          ],
        ),
      ),
    );
  }

  Widget _buildMethodTile({
    required _PaymentOption option,
    required int fee,
    required bool isDark,
    required Color cardColor,
    required Color borderColor,
    required Color textMain,
    required Color textSub,
    required Color emerald,
  }) {
    final selected = _selectedMethod == option.code;
    return InkWell(
      borderRadius: BorderRadius.circular(14),
      onTap: () {
        AppHaptics.selectionClick();
        setState(() => _selectedMethod = option.code);
      },
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
        decoration: BoxDecoration(
          color: selected ? (isDark ? emerald.withValues(alpha: 0.12) : const Color(0xFFF0FDF4)) : cardColor,
          borderRadius: BorderRadius.circular(14),
          border: Border.all(
            color: selected ? emerald : borderColor,
            width: selected ? 1.8 : 1,
          ),
        ),
        child: Row(
          children: [
            Container(
              width: 60,
              height: 40,
              padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 6),
              decoration: BoxDecoration(
                color: Colors.white,
                borderRadius: BorderRadius.circular(10),
                border: Border.all(
                  color: selected ? emerald.withValues(alpha: 0.45) : const Color(0xFFE2E8F0),
                ),
              ),
              alignment: Alignment.center,
              child: SvgPicture.asset(
                option.assetLogo,
                fit: BoxFit.contain,
                placeholderBuilder: (_) => Icon(option.icon, color: emerald, size: 22),
              ),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    children: [
                      Flexible(
                        child: Text(
                          option.name,
                          style: TextStyle(fontWeight: FontWeight.w700, fontSize: 13.5, color: textMain),
                        ),
                      ),
                      if (option.code == 'QRIS') ...[
                        const SizedBox(width: 6),
                        Container(
                          padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
                          decoration: BoxDecoration(
                            color: emerald.withValues(alpha: 0.16),
                            borderRadius: BorderRadius.circular(6),
                          ),
                          child: Text(
                            'Instan',
                            style: TextStyle(fontSize: 10, fontWeight: FontWeight.w800, color: emerald),
                          ),
                        ),
                      ],
                    ],
                  ),
                  const SizedBox(height: 2),
                  Text(option.subtitle, style: TextStyle(fontSize: 11.5, color: textSub)),
                  const SizedBox(height: 3),
                  Text(
                    'Biaya admin +${_idrFmt.format(fee)}',
                    style: TextStyle(fontSize: 11, fontWeight: FontWeight.w600, color: textSub),
                  ),
                ],
              ),
            ),
            Icon(
              selected ? Icons.radio_button_checked_rounded : Icons.radio_button_off_rounded,
              color: selected ? emerald : textSub,
            ),
          ],
        ),
      ),
    );
  }
}

/// Bottom Sheet Pembayaran In-App (Menampilkan QRIS Native Canvas / Nomor VA + Auto-Polling Status)
class _InvoicePaymentSheet extends StatefulWidget {
  final Map<String, dynamic> invoice;
  final NumberFormat idrFmt;

  const _InvoicePaymentSheet({required this.invoice, required this.idrFmt});

  @override
  State<_InvoicePaymentSheet> createState() => _InvoicePaymentSheetState();
}

class _InvoicePaymentSheetState extends State<_InvoicePaymentSheet> {
  Timer? _pollTimer;
  Timer? _countdownTimer;
  bool _checking = false;
  bool _cancelling = false;
  late int _secondsLeft;

  @override
  void initState() {
    super.initState();
    _secondsLeft = (widget.invoice['expires_in'] as num?)?.toInt() ?? 3600;
    _pollTimer = Timer.periodic(const Duration(seconds: 4), (_) => _checkStatus(silent: true));
    _countdownTimer = Timer.periodic(const Duration(seconds: 1), (_) {
      if (!mounted) return;
      if (_secondsLeft > 0) setState(() => _secondsLeft--);
    });
  }

  @override
  void dispose() {
    _pollTimer?.cancel();
    _countdownTimer?.cancel();
    super.dispose();
  }

  Future<void> _checkStatus({bool silent = false}) async {
    if (_checking) return;
    final orderId = widget.invoice['order_id']?.toString() ?? '';
    if (orderId.isEmpty) return;

    if (!silent) setState(() => _checking = true);
    final res = await ApiService().getBillingStatus(orderId);
    if (!mounted) return;
    if (!silent) setState(() => _checking = false);

    if (res['ok'] == true && res['data'] is Map) {
      final st = (res['data']['status'] ?? '').toString().toLowerCase();
      if (st == 'paid') {
        _pollTimer?.cancel();
        AppHaptics.mediumImpact();
        Navigator.of(context).pop(true);
      } else if (!silent) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Pembayaran masih menunggu konfirmasi bank/QRIS. Coba beberapa saat lagi.')),
        );
      }
    }
  }

  Future<void> _cancelInvoice() async {
    final orderId = widget.invoice['order_id']?.toString() ?? '';
    if (orderId.isEmpty) {
      Navigator.of(context).pop(false);
      return;
    }
    setState(() => _cancelling = true);
    await ApiService().cancelBillingInvoice(orderId);
    if (!mounted) return;
    Navigator.of(context).pop(false);
  }

  String _formatCountdown(int sec) {
    final m = (sec ~/ 60).toString().padLeft(2, '0');
    final s = (sec % 60).toString().padLeft(2, '0');
    return '$m:$s';
  }

  @override
  Widget build(BuildContext context) {
    final isDark = Theme.of(context).brightness == Brightness.dark;
    final sheetBg = isDark ? AppColors.surfaceDark : Colors.white;
    final cardBg = isDark ? AppColors.cardDark : AppColors.surfaceVariantLight;
    final textMain = isDark ? AppColors.textPrimaryDark : AppColors.textPrimaryLight;
    final textSub = isDark ? AppColors.textSecondaryDark : AppColors.textSecondaryLight;
    final emerald = isDark ? AppColors.primaryDark : AppColors.primaryLight;

    final orderId = widget.invoice['order_id']?.toString() ?? '-';
    final method = widget.invoice['payment_method']?.toString() ?? '-';
    final total = (widget.invoice['total_payment'] as num?)?.toInt() ??
        (widget.invoice['amount'] as num?)?.toInt() ??
        0;
    final qrString = widget.invoice['qr_string']?.toString() ?? '';
    final vaNumber = widget.invoice['va_number']?.toString() ?? '';
    final checkoutUrl = widget.invoice['checkout_url']?.toString() ?? '';

    return Container(
      constraints: BoxConstraints(maxHeight: MediaQuery.sizeOf(context).height * 0.9),
      decoration: BoxDecoration(
        color: sheetBg,
        borderRadius: const BorderRadius.vertical(top: Radius.circular(24)),
      ),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(20, 16, 12, 8),
            child: Row(
              children: [
                if (_kPaymentMethods.any((m) => m.code == method)) ...[
                  Container(
                    width: 48,
                    height: 32,
                    padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 4),
                    decoration: BoxDecoration(
                      color: Colors.white,
                      borderRadius: BorderRadius.circular(8),
                      border: Border.all(color: const Color(0xFFE2E8F0)),
                    ),
                    child: SvgPicture.asset(
                      _kPaymentMethods.firstWhere((m) => m.code == method).assetLogo,
                      fit: BoxFit.contain,
                    ),
                  ),
                  const SizedBox(width: 10),
                ],
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text('Selesaikan Pembayaran', style: TextStyle(fontSize: 16, fontWeight: FontWeight.w800, color: textMain)),
                      Text('Order $orderId · Batas waktu ${_formatCountdown(_secondsLeft)}', style: TextStyle(fontSize: 12, color: textSub)),
                    ],
                  ),
                ),
                IconButton(
                  onPressed: () => Navigator.of(context).pop(false),
                  icon: Icon(Icons.close_rounded, color: textSub),
                ),
              ],
            ),
          ),
          const Divider(height: 1),
          Flexible(
            child: ListView(
              shrinkWrap: true,
              padding: const EdgeInsets.all(20),
              children: [
                Container(
                  padding: const EdgeInsets.all(14),
                  decoration: BoxDecoration(
                    color: cardBg,
                    borderRadius: BorderRadius.circular(14),
                  ),
                  child: Row(
                    children: [
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text('Total Bayar ($method)', style: TextStyle(fontSize: 12, color: textSub)),
                            const SizedBox(height: 2),
                            Text(widget.idrFmt.format(total), style: TextStyle(fontSize: 22, fontWeight: FontWeight.w900, color: emerald)),
                          ],
                        ),
                      ),
                      OutlinedButton.icon(
                        onPressed: () {
                          Clipboard.setData(ClipboardData(text: total.toString()));
                          ScaffoldMessenger.of(context).showSnackBar(
                            const SnackBar(content: Text('Nominal pembayaran disalin.')),
                          );
                        },
                        icon: const Icon(Icons.copy_rounded, size: 15),
                        label: const Text('Salin'),
                      ),
                    ],
                  ),
                ),
                const SizedBox(height: 16),

                if (qrString.isNotEmpty) ...[
                  Center(
                    child: Container(
                      padding: const EdgeInsets.all(16),
                      decoration: BoxDecoration(
                        color: Colors.white,
                        borderRadius: BorderRadius.circular(16),
                        border: Border.all(color: Colors.grey.shade300),
                      ),
                      child: Column(
                        children: [
                          const Text(
                            'SCAN QRIS DI BAWAH INI',
                            style: TextStyle(fontSize: 12, fontWeight: FontWeight.w800, color: Color(0xFF0F172A)),
                          ),
                          const SizedBox(height: 12),
                          SizedBox(
                            width: 220,
                            height: 220,
                            child: CustomPaint(
                              painter: _NativeQrPainter(qrString),
                            ),
                          ),
                          const SizedBox(height: 10),
                          const Text(
                            'Tips 1 HP: Screenshot layar ini, lalu buka aplikasi GoPay / DANA / OVO / Mobile Banking > Pilih Bayar QRIS dari Galeri.',
                            textAlign: TextAlign.center,
                            style: TextStyle(fontSize: 11.5, color: Color(0xFF475569), height: 1.35),
                          ),
                        ],
                      ),
                    ),
                  ),
                ] else if (vaNumber.isNotEmpty) ...[
                  Container(
                    padding: const EdgeInsets.all(16),
                    decoration: BoxDecoration(
                      color: cardBg,
                      borderRadius: BorderRadius.circular(16),
                      border: Border.all(color: emerald.withValues(alpha: 0.4)),
                    ),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text('Nomor Virtual Account / Kode Bayar ($method)', style: TextStyle(fontSize: 12, color: textSub)),
                        const SizedBox(height: 8),
                        SelectableText(
                          vaNumber,
                          style: TextStyle(fontSize: 22, fontWeight: FontWeight.w900, letterSpacing: 1.2, color: textMain),
                        ),
                        const SizedBox(height: 12),
                        SizedBox(
                          width: double.infinity,
                          child: FilledButton.icon(
                            style: FilledButton.styleFrom(backgroundColor: AppColors.primaryLight),
                            onPressed: () {
                              Clipboard.setData(ClipboardData(text: vaNumber));
                              AppHaptics.selectionClick();
                              ScaffoldMessenger.of(context).showSnackBar(
                                const SnackBar(content: Text('Nomor Virtual Account berhasil disalin!')),
                              );
                            },
                            icon: const Icon(Icons.copy_rounded, size: 16),
                            label: const Text('Salin Nomor Virtual Account'),
                          ),
                        ),
                      ],
                    ),
                  ),
                ] else if (checkoutUrl.isNotEmpty) ...[
                  FilledButton.icon(
                    style: FilledButton.styleFrom(backgroundColor: AppColors.primaryLight),
                    onPressed: () => launchUrl(Uri.parse(checkoutUrl), mode: LaunchMode.externalApplication),
                    icon: const Icon(Icons.open_in_new_rounded, size: 18),
                    label: const Text('Buka Halaman Pembayaran'),
                  ),
                ],

                const SizedBox(height: 18),
                SizedBox(
                  height: 46,
                  child: FilledButton.icon(
                    style: FilledButton.styleFrom(
                      backgroundColor: AppColors.primaryLight,
                      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                    ),
                    onPressed: _checking ? null : () => _checkStatus(silent: false),
                    icon: _checking
                        ? const SizedBox(width: 16, height: 16, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                        : const Icon(Icons.sync_rounded, size: 18),
                    label: Text(_checking ? 'Memeriksa...' : 'Saya Sudah Bayar (Cek Status)'),
                  ),
                ),
                const SizedBox(height: 8),
                TextButton(
                  onPressed: _cancelling ? null : _cancelInvoice,
                  child: Text(
                    _cancelling ? 'misc.cancelling'.tr() : 'misc.cancel_and_change_method'.tr(),
                    style: const TextStyle(color: Color(0xFFDC2626), fontWeight: FontWeight.w600),
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

/// CustomPainter QRIS murni dari package `qr` (tanpa jaringan eksternal)
class _NativeQrPainter extends CustomPainter {
  final String data;
  _NativeQrPainter(this.data);

  @override
  void paint(Canvas canvas, Size size) {
    final qrCode = QrCode.fromData(data: data, errorCorrectLevel: QrErrorCorrectLevel.M);
    final qrImage = QrImage(qrCode);
    final count = qrImage.moduleCount;
    if (count <= 0) return;

    final cell = size.width / count;
    final darkPaint = Paint()
      ..color = const Color(0xFF0F172A)
      ..style = PaintingStyle.fill;

    for (int x = 0; x < count; x++) {
      for (int y = 0; y < count; y++) {
        if (qrImage.isDark(y, x)) {
          canvas.drawRect(Rect.fromLTWH(x * cell, y * cell, cell + 0.35, cell + 0.35), darkPaint);
        }
      }
    }
  }

  @override
  bool shouldRepaint(covariant _NativeQrPainter oldDelegate) => oldDelegate.data != data;
}

/// Riwayat Tagihan Akun
class _BillingHistorySheet extends StatefulWidget {
  final NumberFormat idrFmt;
  final Future<void> Function(String orderId)? onResumeOrder;
  const _BillingHistorySheet({required this.idrFmt, this.onResumeOrder});

  @override
  State<_BillingHistorySheet> createState() => _BillingHistorySheetState();
}

class _BillingHistorySheetState extends State<_BillingHistorySheet> {
  bool _loading = true;
  String? _busyOrderId;
  List<Map<String, dynamic>> _items = [];

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    final rows = await ApiService().getBillingHistory();
    if (!mounted) return;
    setState(() {
      _items = rows;
      _loading = false;
    });
  }

  @override
  Widget build(BuildContext context) {
    final isDark = Theme.of(context).brightness == Brightness.dark;
    final bg = isDark ? AppColors.surfaceDark : Colors.white;
    final textMain = isDark ? AppColors.textPrimaryDark : AppColors.textPrimaryLight;
    final textSub = isDark ? AppColors.textSecondaryDark : AppColors.textSecondaryLight;

    return Container(
      constraints: BoxConstraints(maxHeight: MediaQuery.sizeOf(context).height * 0.8),
      decoration: BoxDecoration(
        color: bg,
        borderRadius: const BorderRadius.vertical(top: Radius.circular(24)),
      ),
      child: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(20, 16, 12, 8),
            child: Row(
              children: [
                Expanded(child: Text('Riwayat Tagihan', style: TextStyle(fontSize: 16, fontWeight: FontWeight.w800, color: textMain))),
                IconButton(onPressed: () => Navigator.of(context).pop(), icon: Icon(Icons.close_rounded, color: textSub)),
              ],
            ),
          ),
          const Divider(height: 1),
          Expanded(
            child: _loading
                ? const Center(child: CircularProgressIndicator())
                : _items.isEmpty
                    ? Center(child: Text('misc.no_tx_history'.tr(), style: TextStyle(color: textSub)))
                    : ListView.separated(
                        padding: const EdgeInsets.all(16),
                        itemCount: _items.length,
                        separatorBuilder: (_, _) => const Divider(height: 16),
                        itemBuilder: (_, i) {
                          final r = _items[i];
                          final orderId = (r['order_id'] ?? '').toString();
                          final st = (r['status'] ?? 'pending').toString().toLowerCase();
                          final isPending = st == 'pending';
                          final isBusy = _busyOrderId == orderId;
                          final color = st == 'paid'
                              ? const Color(0xFF16A34A)
                              : (isPending ? const Color(0xFFD97706) : const Color(0xFF64748B));
                          return Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Row(
                                children: [
                                  Expanded(
                                    child: Column(
                                      crossAxisAlignment: CrossAxisAlignment.start,
                                      children: [
                                        Text(
                                          '${r['plan'] == 'yearly' ? 'Paket Tahunan Pro' : 'Paket Bulanan Pro'} (${r['payment_method'] ?? '-'})',
                                          style: TextStyle(fontWeight: FontWeight.w700, color: textMain),
                                        ),
                                        const SizedBox(height: 2),
                                        Text('$orderId · ${r['created_at'] ?? ''}', style: TextStyle(fontSize: 11.5, color: textSub)),
                                      ],
                                    ),
                                  ),
                                  Column(
                                    crossAxisAlignment: CrossAxisAlignment.end,
                                    children: [
                                      Text(
                                        widget.idrFmt.format((r['amount'] as num?)?.toInt() ?? 0),
                                        style: TextStyle(fontWeight: FontWeight.w800, color: textMain),
                                      ),
                                      Text(st.toUpperCase(), style: TextStyle(fontSize: 11, fontWeight: FontWeight.w800, color: color)),
                                    ],
                                  ),
                                ],
                              ),
                              if (isPending && orderId.isNotEmpty) ...[
                                const SizedBox(height: 10),
                                Row(
                                  children: [
                                    Expanded(
                                      child: ElevatedButton.icon(
                                        onPressed: isBusy
                                            ? null
                                            : () async {
                                                Navigator.of(context).pop();
                                                await widget.onResumeOrder?.call(orderId);
                                              },
                                        style: ElevatedButton.styleFrom(
                                          backgroundColor: const Color(0xFF10B981),
                                          foregroundColor: Colors.white,
                                          padding: const EdgeInsets.symmetric(vertical: 8),
                                          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                                        ),
                                        icon: const Icon(Icons.qr_code_2_rounded, size: 16),
                                        label: const Text('Lanjutkan Bayar', style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700)),
                                      ),
                                    ),
                                    const SizedBox(width: 8),
                                    OutlinedButton(
                                      onPressed: isBusy
                                          ? null
                                          : () async {
                                              final messenger = ScaffoldMessenger.of(context);
                                              setState(() => _busyOrderId = orderId);
                                              final res = await ApiService().cancelBillingInvoice(orderId);
                                              if (!mounted) return;
                                              setState(() => _busyOrderId = null);
                                              if (res['ok'] == true) {
                                                setState(() {
                                                  _items.removeWhere((item) => (item['order_id'] ?? '').toString() == orderId);
                                                });
                                                messenger.showSnackBar(
                                                  const SnackBar(
                                                    content: Text('Tagihan dibatalkan dan dihapus.'),
                                                    backgroundColor: Color(0xFF16A34A),
                                                  ),
                                                );
                                              } else {
                                                messenger.showSnackBar(
                                                  SnackBar(
                                                    content: Text(res['error']?.toString() ?? 'Gagal membatalkan tagihan.'),
                                                    backgroundColor: const Color(0xFFEF4444),
                                                  ),
                                                );
                                              }
                                            },
                                      style: OutlinedButton.styleFrom(
                                        foregroundColor: const Color(0xFFEF4444),
                                        side: const BorderSide(color: Color(0xFFEF4444)),
                                        padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 8),
                                        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                                      ),
                                      child: Text(isBusy ? '...' : 'misc.cancel'.tr(), style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700)),
                                    ),
                                  ],
                                ),
                              ],
                            ],
                          );
                        },
                      ),
          ),
        ],
      ),
    );
  }
}
