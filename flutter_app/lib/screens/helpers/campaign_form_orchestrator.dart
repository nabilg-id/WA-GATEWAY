import 'package:easy_localization/easy_localization.dart';

/// CAMPAIGN FORM ORCHESTRATOR (Deep Module - In-Process)
///
/// Modul murni (pure Dart logic) yang mengisolasi perhitungan, normalisasi nomor,
/// validasi placeholder template, dan penyusunan payload kampanye Blast & Schedule.
///
/// Membebaskan widget tree dari kalkulasi berat sehingga rendering tetap mulus (60-120 FPS).
class CampaignFormOrchestrator {
  static final _placeholderOk = {'nama', 'name', 'nomor', 'phone'};

  /// Normalisasi teks baris nomor/kontak manual menjadi daftar penerima terstruktur.
  static List<Map<String, String>> parseManualNumbers(String text) {
    final out = <Map<String, String>>[];
    for (final line in text.split('\n')) {
      final parts = line.split(RegExp(r'[,;]'));
      final phone = parts.first.trim();
      if (phone.isEmpty) continue;
      out.add({
        'phone': phone,
        'name': parts.length > 1 ? parts[1].trim() : '',
      });
    }
    return out;
  }

  /// Ekstraksi penerima dari kontak address book.
  static Map<String, String> recipientFromContact(Map<String, dynamic> c) {
    final fallback = c['name_is_fallback'] == true;
    return {
      'phone': (c['phone_number'] ?? '').toString(),
      'name': fallback ? '' : (c['display_name'] ?? '').toString(),
      'category': (c['category'] ?? '').toString(),
    };
  }

  /// Deteksi placeholder tidak dikenal di dalam template pesan.
  /// Hanya {nama}, {name}, {nomor}, {phone} yang diperbolehkan.
  static List<String> findUnknownPlaceholders(String text) {
    final out = <String>[];
    for (final m in RegExp(r'\{([^{}]+)\}').allMatches(text)) {
      final k = m.group(1)!.trim();
      if (!_placeholderOk.contains(k) && !out.contains(k)) {
        out.add(k);
      }
    }
    return out;
  }

  /// Perhitungan delay acak atau tetap dalam satuan detik.
  /// Menghasilkan pasangan min & max detik, atau null jika tidak valid.
  static ({int min, int max})? calculateDelay({
    required String preset,
    required String customH,
    required String customM,
    required String customS,
  }) {
    if (preset != 'custom') {
      final m = int.tryParse(preset);
      if (m == null || m < 1) return null;
      return (min: m * 60, max: m * 60 + 59);
    }

    final h = int.tryParse(customH.trim());
    final mi = int.tryParse(customM.trim());
    final s = int.tryParse(customS.trim());
    if (h == null || mi == null || s == null) return null;

    final total = h * 3600 + mi * 60 + s;
    if (total < 5 || total > 65535) return null;
    return (min: total, max: total);
  }

  /// Membangun format string waktu mulai YYYY-MM-DD HH:MM:SS.
  static String formatStartAt(DateTime? date, int? hour, int? minute) {
    if (date == null || hour == null) return '';
    final m = minute ?? 0;
    final y = date.year;
    final mo = date.month.toString().padLeft(2, '0');
    final d = date.day.toString().padLeft(2, '0');
    final hh = hour.toString().padLeft(2, '0');
    final mm = m.toString().padLeft(2, '0');
    return '$y-$mo-$d $hh:$mm:00';
  }

  /// Validasi menyeluruh terhadap form kampanye sebelum dikirim ke backend.
  static String? validateForm({
    required String? deviceCode,
    required List<Map<String, String>> recipients,
    required String message,
    required List<String> templateBodies,
    required DateTime? startDate,
    required int? hour,
    required ({int min, int max})? delay,
    required String recurrence,
    required Set<String> weeklyDays,
  }) {
    if (deviceCode == null || deviceCode.trim().isEmpty) {
      return 'blast.err_pick_device_first'.tr();
    }
    if (recipients.isEmpty) {
      return 'blast.err_no_recipients'.tr();
    }

    final effectiveMsg = templateBodies.length >= 2 ? templateBodies.first : message;
    if (effectiveMsg.trim().isEmpty) {
      return 'blast.err_empty_message'.tr();
    }

    final allTexts = [effectiveMsg, ...templateBodies].join(' ');
    final unknown = findUnknownPlaceholders(allTexts);
    if (unknown.isNotEmpty) {
      return 'blast.err_unknown_placeholder'.tr(args: ['{${unknown.join('}, {')}}']);
    }

    if (startDate != null && hour == null) {
      return 'blast.err_fill_start_hour'.tr();
    }

    if (delay == null) {
      return 'blast.err_invalid_delay'.tr();
    }

    if (recurrence == 'weekly' && weeklyDays.isEmpty) {
      return 'blast.err_pick_weekly_days'.tr();
    }

    return null; // Valid
  }
}
