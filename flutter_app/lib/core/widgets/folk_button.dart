import 'package:flutter/material.dart';
import '../theme/app_haptics.dart';

/// Folk Motion Spring Physics Constants (Langsung dari FolkPatch FolkMotion.kt)
class FolkMotion {
  /// Skala susut permukaan saat ditekan (FolkPatch: 0.97f)
  static const double pressedScale = 0.97;

  /// Durasi squeeze in (FolkPatch: tween 80ms)
  static const Duration pressDownDuration = Duration(milliseconds: 80);

  /// Durasi spring return bounce
  static const Duration pressUpDuration = Duration(milliseconds: 260);

  /// Kurva spring overshoot (damping 0.7f, stiffness 700f di Kotlin)
  static const Curve pressUpSpringCurve = ElasticOutCurve(0.7);
}

/// Widget Tombol & Kartu Interaktif mengadopsi fisika FolkPatch `FolkButton.kt` / `FolkMotion.kt`:
/// - Squeeze cepat (80ms) ke 0.97
/// - Spring bounce overshoot halus saat dilepas
/// - Haptic tick feedback
class FolkButton extends StatefulWidget {
  final Widget child;
  final VoidCallback? onPressed;
  final VoidCallback? onLongPress;
  final double scaleFactor;
  final bool enableHaptics;

  const FolkButton({
    super.key,
    required this.child,
    required this.onPressed,
    this.onLongPress,
    this.scaleFactor = FolkMotion.pressedScale,
    this.enableHaptics = true,
  });

  @override
  State<FolkButton> createState() => _FolkButtonState();
}

class _FolkButtonState extends State<FolkButton> with SingleTickerProviderStateMixin {
  late AnimationController _controller;
  late Animation<double> _scaleAnimation;

  @override
  void initState() {
    super.initState();
    _controller = AnimationController(
      vsync: this,
      duration: FolkMotion.pressDownDuration,
      reverseDuration: FolkMotion.pressUpDuration,
    );
    _scaleAnimation = Tween<double>(begin: 1.0, end: widget.scaleFactor).animate(
      CurvedAnimation(
        parent: _controller,
        curve: Curves.easeOutCubic,
        reverseCurve: Curves.easeOutBack, // Memberikan overshoot pegas khas FolkPatch
      ),
    );
  }

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  void _onTapDown(TapDownDetails details) {
    if (widget.onPressed == null) return;
    if (widget.enableHaptics) {
      AppHaptics.lightImpact();
    }
    _controller.forward();
  }

  void _onTapUp(TapUpDetails details) {
    if (widget.onPressed == null) return;
    _controller.reverse();
    widget.onPressed!();
  }

  void _onTapCancel() {
    if (widget.onPressed == null) return;
    _controller.reverse();
  }

  @override
  Widget build(BuildContext context) {
    return GestureDetector(
      behavior: HitTestBehavior.opaque,
      onTapDown: _onTapDown,
      onTapUp: _onTapUp,
      onTapCancel: _onTapCancel,
      onLongPress: widget.onLongPress,
      child: AnimatedBuilder(
        animation: _scaleAnimation,
        builder: (context, child) => Transform.scale(
          scale: _scaleAnimation.value,
          child: widget.child,
        ),
      ),
    );
  }
}
