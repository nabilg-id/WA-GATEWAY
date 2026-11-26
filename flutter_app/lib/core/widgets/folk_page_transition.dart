import 'package:flutter/material.dart';

/// Transisi halaman ala FolkPatch (NavTransitions.kt):
/// - Masuk: Fade in (340ms) + Scale in halus (0.95 -> 1.0) dengan Curves.fastOutSlowIn
/// - Keluar: Fade out (280ms) + Scale down (1.0 -> 0.95)
class FolkPageTransition extends PageRouteBuilder {
  final Widget child;

  FolkPageTransition({
    required this.child,
    super.settings,
  }) : super(
          pageBuilder: (context, animation, secondaryAnimation) => child,
          transitionDuration: const Duration(milliseconds: 340),
          reverseTransitionDuration: const Duration(milliseconds: 280),
          transitionsBuilder: (context, animation, secondaryAnimation, child) {
            // Animasi Halaman Baru Masuk (Push)
            final curvedIn = CurvedAnimation(
              parent: animation,
              curve: Curves.fastOutSlowIn,
            );

            final scaleIn = Tween<double>(begin: 0.95, end: 1.0).animate(curvedIn);
            final fadeIn = Tween<double>(begin: 0.0, end: 1.0).animate(curvedIn);

            // Animasi Halaman Lama Saat Tertimpa Halaman Baru (Secondary)
            final curvedSecondary = CurvedAnimation(
              parent: secondaryAnimation,
              curve: Curves.fastOutSlowIn,
            );
            final scaleOut = Tween<double>(begin: 1.0, end: 0.96).animate(curvedSecondary);
            final fadeOut = Tween<double>(begin: 1.0, end: 0.75).animate(curvedSecondary);

            return FadeTransition(
              opacity: fadeOut,
              child: ScaleTransition(
                scale: scaleOut,
                child: FadeTransition(
                  opacity: fadeIn,
                  child: ScaleTransition(
                    scale: scaleIn,
                    child: child,
                  ),
                ),
              ),
            );
          },
        );
}

/// Helper untuk GoRouter CustomTransitionPage ala FolkPatch
Widget folkTransitionsBuilder(
  BuildContext context,
  Animation<double> animation,
  Animation<double> secondaryAnimation,
  Widget child,
) {
  final curvedIn = CurvedAnimation(
    parent: animation,
    curve: Curves.fastOutSlowIn,
  );

  final scaleIn = Tween<double>(begin: 0.94, end: 1.0).animate(curvedIn);
  final fadeIn = Tween<double>(begin: 0.0, end: 1.0).animate(curvedIn);

  final curvedSecondary = CurvedAnimation(
    parent: secondaryAnimation,
    curve: Curves.fastOutSlowIn,
  );
  final scaleOut = Tween<double>(begin: 1.0, end: 0.96).animate(curvedSecondary);
  final fadeOut = Tween<double>(begin: 1.0, end: 0.75).animate(curvedSecondary);

  return FadeTransition(
    opacity: fadeOut,
    child: ScaleTransition(
      scale: scaleOut,
      child: FadeTransition(
        opacity: fadeIn,
        child: ScaleTransition(
          scale: scaleIn,
          child: child,
        ),
      ),
    ),
  );
}
