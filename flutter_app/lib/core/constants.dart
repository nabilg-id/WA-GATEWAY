import 'package:flutter/material.dart';

class AppConstants {
  // PENTING: URL berbeda untuk setiap environment:
  // 1. Apache/cPanel hosting (production):
  //    https://domain.com/app/api.php
  // 2. Local with Apache/Nginx:
  //    http://192.168.1.XXX/wa-gateway/app/api.php
  // 3. PHP dev server (php -S localhost:8000):
  //    http://10.0.2.2:8000/api.php (untuk emulator)
  //    http://192.168.1.XXX:8000/api.php (untuk device fisik)
  //
  // Catatan: PHP dev server tidak support virtual routing (/api/v1/...).
  // Semua request harus ke /api.php, dan routing dihandle di dalam api.php.
  static const String defaultBaseUrl = 'https://wablast.mikro.co.id/app/api.php';
  
  static const Color primaryColor = Color(0xFF15803D); // WA-Blast brand green
  static const Color primaryDark = Color(0xFF22C55E);
  static const Color darkBg = Color(0xFF0F172A);
  static const Color cardDark = Color(0xFF1E293B);
  static const Color textDark = Color(0xFF0F172A);
  static const Color textMuted = Color(0xFF64748B);
  static const Color bgLight = Color(0xFFF8FAFC);
}

