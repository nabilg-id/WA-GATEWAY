import 'package:flutter/material.dart';
import 'folk_button.dart';

/// Legacy adapter for backward compatibility.
/// Redirects internally to [FolkButton] for genuine FolkPatch physics:
/// - 80ms squeeze down to 0.97
/// - Spring bounce release (dampingRatio = 0.7, stiffness = 700)
/// - Authentic haptic feedback
class AppBouncingButton extends StatelessWidget {
  final Widget child;
  final VoidCallback? onPressed;
  final double scaleFactor;
  final Duration? duration;

  const AppBouncingButton({
    super.key,
    required this.child,
    required this.onPressed,
    this.scaleFactor = 0.97,
    this.duration,
  });

  @override
  Widget build(BuildContext context) {
    return FolkButton(
      onPressed: onPressed,
      scaleFactor: scaleFactor,
      child: child,
    );
  }
}
