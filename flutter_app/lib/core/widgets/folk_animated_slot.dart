import 'package:flutter/material.dart';

/// Transisi Slot Animasi bersyarat mengadopsi `FolkAnimations.kt` FolkPatch:
/// - scaleIn(0.7f) + expandHorizontally / vertically
/// - fade in / fade out lembut
/// - Digunakan untuk tombol atau kartu yang muncul/hilang dinamis
class FolkAnimatedSlot extends StatelessWidget {
  final bool visible;
  final Widget child;
  final Axis axis;
  final Duration duration;

  const FolkAnimatedSlot({
    super.key,
    required this.visible,
    required this.child,
    this.axis = Axis.horizontal,
    this.duration = const Duration(milliseconds: 240),
  });

  @override
  Widget build(BuildContext context) {
    return AnimatedSize(
      duration: duration,
      curve: Curves.easeOutCubic,
      child: AnimatedSwitcher(
        duration: duration,
        switchInCurve: Curves.easeOutBack,
        switchOutCurve: Curves.easeInCubic,
        transitionBuilder: (child, animation) {
          return FadeTransition(
            opacity: animation,
            child: ScaleTransition(
              scale: Tween<double>(begin: 0.85, end: 1.0).animate(animation),
              child: child,
            ),
          );
        },
        child: visible ? child : const SizedBox.shrink(),
      ),
    );
  }
}
