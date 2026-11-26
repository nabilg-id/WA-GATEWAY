import 'package:flutter/material.dart';
import '../theme/app_haptics.dart';

/// Floating toast/snackbar notifikasi bergaya pill premium
class AppNotification {
  AppNotification._();

  static void showSuccess(BuildContext context, String message) {
    AppHaptics.success();
    _showFloatingPill(
      context: context,
      message: message,
      icon: Icons.check_circle_rounded,
      backgroundColor: const Color(0xFF15803D),
      textColor: Colors.white,
    );
  }

  static void showError(BuildContext context, String message) {
    AppHaptics.heavyImpact();
    _showFloatingPill(
      context: context,
      message: message,
      icon: Icons.error_rounded,
      backgroundColor: const Color(0xFFDC2626),
      textColor: Colors.white,
    );
  }

  static void showWarning(BuildContext context, String message) {
    AppHaptics.mediumImpact();
    _showFloatingPill(
      context: context,
      message: message,
      icon: Icons.warning_amber_rounded,
      backgroundColor: const Color(0xFFD97706),
      textColor: Colors.white,
    );
  }

  static void showInfo(BuildContext context, String message) {
    AppHaptics.lightImpact();
    _showFloatingPill(
      context: context,
      message: message,
      icon: Icons.info_rounded,
      backgroundColor: const Color(0xFF0369A1),
      textColor: Colors.white,
    );
  }

  static void _showFloatingPill({
    required BuildContext context,
    required String message,
    required IconData icon,
    required Color backgroundColor,
    required Color textColor,
  }) {
    final messenger = ScaffoldMessenger.maybeOf(context);
    if (messenger == null) return;

    messenger.clearSnackBars();
    messenger.showSnackBar(
      SnackBar(
        elevation: 6,
        behavior: SnackBarBehavior.floating,
        backgroundColor: Colors.transparent,
        margin: const EdgeInsets.only(bottom: 24, left: 20, right: 20),
        padding: EdgeInsets.zero,
        duration: const Duration(seconds: 3),
        content: Container(
          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
          decoration: BoxDecoration(
            color: backgroundColor,
            borderRadius: BorderRadius.circular(30),
            boxShadow: [
              BoxShadow(
                color: backgroundColor.withValues(alpha: 0.35),
                blurRadius: 12,
                offset: const Offset(0, 4),
              ),
            ],
          ),
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              Icon(icon, color: textColor, size: 20),
              const SizedBox(width: 10),
              Expanded(
                child: Text(
                  message,
                  style: TextStyle(
                    color: textColor,
                    fontSize: 13,
                    fontWeight: FontWeight.w600,
                  ),
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

