import 'package:flutter/material.dart';
import '../theme/app_theme.dart';
import 'folk_button.dart';

class CustomCard extends StatelessWidget {
  final Widget child;
  final EdgeInsets? padding;
  final EdgeInsets? margin;
  final VoidCallback? onTap;
  final double? elevation;
  final Color? backgroundColor;
  final BorderRadius? borderRadius;

  const CustomCard({
    super.key,
    required this.child,
    this.padding,
    this.margin,
    this.onTap,
    this.elevation,
    this.backgroundColor,
    this.borderRadius,
  });

  @override
  Widget build(BuildContext context) {
    final isDark = Theme.of(context).brightness == Brightness.dark;

    final card = Card(
      color: backgroundColor ?? (isDark ? AppColors.surfaceVariantDark : AppColors.surfaceLight),
      elevation: elevation ?? 1,
      shape: RoundedRectangleBorder(
        borderRadius: borderRadius ?? AppRadius.borderRadiusMd,
      ),
      child: Padding(
        padding: padding ?? EdgeInsets.all(AppSpacing.lg),
        child: child,
      ),
    );

    if (onTap != null) {
      return Container(
        margin: margin ?? EdgeInsets.zero,
        child: FolkButton(
          onPressed: onTap,
          child: card,
        ),
      );
    }

    return Container(
      margin: margin ?? EdgeInsets.zero,
      child: card,
    );
  }
}
