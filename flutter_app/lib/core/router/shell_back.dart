import 'package:flutter/services.dart';
import 'package:flutter/widgets.dart';
import 'package:go_router/go_router.dart';

/// Riwayat layar dashboard. Back kembali ke layar sebelumnya, bukan selalu ke Beranda.
class ShellHistory {
  static final List<String> stack = [];
  static String? last;
  // Diset saat back memindahkan layar, supaya perpindahan itu tidak dicatat lagi.
  static bool navigatingBack = false;

  /// Dipanggil dari shell tiap build. Mencatat layar sebelumnya kalau layar berganti karena navigasi biasa.
  static void track(String current) {
    if (last != current) {
      if (last != null && !navigatingBack && (stack.isEmpty || stack.last != last)) {
        stack.add(last!);
      }
      navigatingBack = false;
      last = current;
    }
  }
}

/// Aksi tombol back (Android dan tombol panah). Kembali ke layar sebelumnya; di Beranda tanpa riwayat, keluar.
void shellBack(BuildContext context) {
  final cur = ShellHistory.last;
  while (ShellHistory.stack.isNotEmpty) {
    final prev = ShellHistory.stack.removeLast();
    if (prev != cur) {
      ShellHistory.navigatingBack = true;
      context.go(prev);
      return;
    }
  }
  if (cur == null || cur == '/dashboard/home') {
    SystemNavigator.pop();
    return;
  }
  ShellHistory.navigatingBack = true;
  context.go('/dashboard/home');
}
