import 'package:flutter/material.dart';
import '../theme/app_theme.dart';

class CustomButton extends StatelessWidget {
  final String label;
  final VoidCallback onPressed;
  final bool isLoading;
  final bool isEnabled;
  final Color? backgroundColor;
  final Color? textColor;
  final double? width;
  final double? height;
  final EdgeInsets? padding;
  final ButtonVariant variant;

  const CustomButton({
    super.key,
    required this.label,
    required this.onPressed,
    this.isLoading = false,
    this.isEnabled = true,
    this.backgroundColor,
    this.textColor,
    this.width,
    this.height,
    this.padding,
    this.variant = ButtonVariant.filled,
  });

  @override
  Widget build(BuildContext context) {
    final isDark = Theme.of(context).brightness == Brightness.dark;

    Widget child = isLoading
        ? SizedBox(
            height: 20,
            width: 20,
            child: CircularProgressIndicator(
              strokeWidth: 2,
              valueColor: AlwaysStoppedAnimation<Color>(
                textColor ??
                    (variant == ButtonVariant.filled
                        ? AppColors.onPrimary
                        : AppColors.primaryLight),
              ),
            ),
          )
        : Text(
            label,
            style: AppTypography.labelLarge.copyWith(
              color: textColor ??
                  (variant == ButtonVariant.filled
                      ? AppColors.onPrimary
                      : AppColors.primaryLight),
            ),
          );

    final buttonContent = SizedBox(
      width: width,
      height: height ?? 48,
      child: Center(child: child),
    );

    switch (variant) {
      case ButtonVariant.filled:
        return FilledButton(
          onPressed: isEnabled && !isLoading ? onPressed : null,
          style: FilledButton.styleFrom(
            backgroundColor:
                backgroundColor ?? (isDark ? AppColors.primaryDark : AppColors.primaryLight),
            disabledBackgroundColor: Colors.grey.shade400,
            shape: RoundedRectangleBorder(
              borderRadius: AppRadius.borderRadiusMd,
            ),
            padding: padding ?? EdgeInsets.zero,
          ),
          child: buttonContent,
        );

      case ButtonVariant.outlined:
        return OutlinedButton(
          onPressed: isEnabled && !isLoading ? onPressed : null,
          style: OutlinedButton.styleFrom(
            side: BorderSide(
              color: isEnabled
                  ? (isDark ? AppColors.primaryDark : AppColors.primaryLight)
                  : Colors.grey.shade400,
              width: 1.5,
            ),
            disabledForegroundColor: Colors.grey.shade400,
            shape: RoundedRectangleBorder(
              borderRadius: AppRadius.borderRadiusMd,
            ),
            padding: padding ?? EdgeInsets.zero,
          ),
          child: buttonContent,
        );

      case ButtonVariant.text:
        return TextButton(
          onPressed: isEnabled && !isLoading ? onPressed : null,
          style: TextButton.styleFrom(
            foregroundColor: isDark ? AppColors.primaryDark : AppColors.primaryLight,
            disabledForegroundColor: Colors.grey.shade400,
            padding: padding ?? EdgeInsets.zero,
          ),
          child: buttonContent,
        );

      case ButtonVariant.error:
        return FilledButton(
          onPressed: isEnabled && !isLoading ? onPressed : null,
          style: FilledButton.styleFrom(
            backgroundColor: AppColors.errorLight,
            disabledBackgroundColor: Colors.grey.shade400,
            shape: RoundedRectangleBorder(
              borderRadius: AppRadius.borderRadiusMd,
            ),
            padding: padding ?? EdgeInsets.zero,
          ),
          child: buttonContent,
        );
    }
  }
}

enum ButtonVariant { filled, outlined, text, error }
