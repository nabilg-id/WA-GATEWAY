import 'dart:convert';
import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;
import 'package:shared_preferences/shared_preferences.dart';
import 'package:url_launcher/url_launcher.dart';
import '../services/api_service.dart';

class UpgradeScreen extends StatefulWidget {
  const UpgradeScreen({super.key});

  @override
  State<UpgradeScreen> createState() => _UpgradeScreenState();
}

class _UpgradeScreenState extends State<UpgradeScreen> {
  String _selectedPlan = 'yearly';
  String _paymentMethod = 'auto';
  bool _agreed = true;
  bool _loading = false;
  final _voucherCtrl = TextEditingController();
  String? _voucherMsg;

  @override
  void dispose() {
    _voucherCtrl.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (!_agreed) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Setujui Ketentuan Layanan terlebih dahulu.')),
      );
      return;
    }
    setState(() => _loading = true);
    try {
      final api = ApiService();
      final prefs = await SharedPreferences.getInstance();
      final token = prefs.getString('api_token') ?? '';
      final httpRes = await http.post(
        Uri.parse('${api.baseUrl}/billing/create'),
        headers: {
          'Content-Type': 'application/json',
          if (token.isNotEmpty) 'Authorization': 'Bearer $token',
        },
        body: jsonEncode({
          'plan': _selectedPlan,
          'method': _paymentMethod,
          'voucher': _voucherCtrl.text.trim(),
        }),
      );
      final decoded = jsonDecode(httpRes.body);
      final res = (decoded is Map && decoded['data'] is Map) ? decoded['data'] as Map : (decoded is Map ? decoded : {});
      if (!mounted) return;
      final url = (res['payment_url'] ?? res['redirect_url'] ?? '').toString();
      if (url.isNotEmpty) {
        await launchUrl(Uri.parse(url), mode: LaunchMode.externalApplication);
      } else {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text(res['message']?.toString() ?? 'Order dibuat. Silakan selesaikan pembayaran.')),
        );
      }
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text('Gagal membuat pembayaran: $e')),
      );
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Widget _planCard({
    required String id,
    required String title,
    required String subtitle,
    required String price,
    required String oldPrice,
    required String badge,
    String? topTag,
  }) {
    final selected = _selectedPlan == id;
    return GestureDetector(
      onTap: () => setState(() => _selectedPlan = id),
      child: Container(
        padding: const EdgeInsets.all(14),
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(14),
          border: Border.all(
            color: selected ? const Color(0xFF0EA5E9) : Colors.grey.shade300,
            width: selected ? 2 : 1,
          ),
          color: selected ? const Color(0xFFF0F9FF) : Colors.white,
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            if (topTag != null) ...[
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                decoration: BoxDecoration(
                  color: const Color(0xFFFEF3C7),
                  borderRadius: BorderRadius.circular(6),
                ),
                child: Text(topTag, style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w700, color: Color(0xFFB45309))),
              ),
              const SizedBox(height: 6),
            ],
            Row(
              children: [
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(title, style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w700)),
                      const SizedBox(height: 2),
                      Text(subtitle, style: TextStyle(fontSize: 12, color: Colors.grey.shade600)),
                    ],
                  ),
                ),
                Icon(
                  selected ? Icons.check_circle : Icons.radio_button_unchecked,
                  color: selected ? const Color(0xFF0EA5E9) : Colors.grey,
                ),
              ],
            ),
            const SizedBox(height: 10),
            Row(
              children: [
                Text(price, style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w800, color: Color(0xFF0284C7))),
                const SizedBox(width: 8),
                Text(oldPrice, style: TextStyle(fontSize: 12, decoration: TextDecoration.lineThrough, color: Colors.grey.shade500)),
                const Spacer(),
                Container(
                  padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                  decoration: BoxDecoration(
                    color: const Color(0xFFE0F2FE),
                    borderRadius: BorderRadius.circular(8),
                  ),
                  child: Text(badge, style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w600, color: Color(0xFF0369A1))),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Upgrade ke Paket Pro')),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          const Text('PILIH PAKET BERLANGGANAN', style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700, color: Color(0xFF0284C7))),
          const SizedBox(height: 10),
          _planCard(
            id: 'monthly',
            title: 'Paket Bulanan',
            subtitle: '3 Device WA · 10 Staf CS · 10.000 pesan/bln · AI Unlimited',
            price: 'Rp 49.999',
            oldPrice: 'Rp 79.000',
            badge: 'Per 30 Hari',
          ),
          const SizedBox(height: 10),
          _planCard(
            id: 'yearly',
            title: 'Paket Tahunan',
            subtitle: '5 Device WA · 30 Staf CS · 25.000 pesan/bln · AI Unlimited',
            price: 'Rp 499.999',
            oldPrice: 'Rp 599.988',
            badge: 'Hemat 2 Bulan',
            topTag: 'Paling Hemat & Populer',
          ),
          const SizedBox(height: 16),
          Container(
            padding: const EdgeInsets.all(12),
            decoration: BoxDecoration(
              borderRadius: BorderRadius.circular(12),
              border: Border.all(color: Colors.grey.shade300),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Text('Punya Kode Voucher Promo?', style: TextStyle(fontWeight: FontWeight.w600)),
                const SizedBox(height: 8),
                Row(
                  children: [
                    Expanded(
                      child: TextField(
                        controller: _voucherCtrl,
                        decoration: const InputDecoration(
                          hintText: 'Masukkan kode voucher',
                          isDense: true,
                          border: OutlineInputBorder(),
                        ),
                      ),
                    ),
                    const SizedBox(width: 8),
                    ElevatedButton(
                      onPressed: () {
                        setState(() {
                          _voucherMsg = _voucherCtrl.text.trim().isEmpty ? null : 'Kode akan diterapkan saat checkout.';
                        });
                      },
                      child: const Text('Terapkan'),
                    ),
                  ],
                ),
                if (_voucherMsg != null) ...[
                  const SizedBox(height: 6),
                  Text(_voucherMsg!, style: const TextStyle(fontSize: 12, color: Colors.green)),
                ],
              ],
            ),
          ),
          const SizedBox(height: 16),
          const Text('METODE PEMBAYARAN', style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700, color: Color(0xFF0284C7))),
          const SizedBox(height: 8),
          RadioListTile<String>(
            value: 'auto',
            groupValue: _paymentMethod,
            onChanged: (v) => setState(() => _paymentMethod = v ?? 'auto'),
            title: const Text('Pembayaran Otomatis (Instan)'),
            subtitle: const Text('Virtual Account (BCA, Mandiri, BRI, dll), QRIS, & Gerai Retail.'),
          ),
          RadioListTile<String>(
            value: 'manual',
            groupValue: _paymentMethod,
            onChanged: (v) => setState(() => _paymentMethod = v ?? 'manual'),
            title: const Text('Transfer Bank Manual'),
            subtitle: const Text('Transfer ke rekening admin & konfirmasi via WhatsApp.'),
          ),
          CheckboxListTile(
            value: _agreed,
            onChanged: (v) => setState(() => _agreed = v ?? false),
            controlAffinity: ListTileControlAffinity.leading,
            title: const Text('Saya menyetujui Ketentuan Layanan serta Kebijakan Privasi WA-Blast.', style: TextStyle(fontSize: 12.5)),
          ),
          const SizedBox(height: 12),
          SizedBox(
            height: 48,
            child: ElevatedButton.icon(
              onPressed: _loading ? null : _submit,
              icon: _loading
                  ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2))
                  : const Icon(Icons.arrow_forward),
              label: const Text('Pilih Metode Pembayaran'),
            ),
          ),
        ],
      ),
    );
  }
}
