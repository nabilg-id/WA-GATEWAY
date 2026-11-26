import 'dart:math' as math;
import 'dart:ui' as ui;
import 'package:flutter/material.dart';
import 'package:flutter/rendering.dart';

/// Circular Ripple Reveal Effect terinspirasi dari `ThemeReveal.kt` FolkPatch:
/// - Mengambil snapshot frame lama (ImageBitmap) sebelum tema berganti
/// - Menjalankan animasi lingkaran membesar (FastOutSlowInEasing, 550ms) dari titik sentuh saklar (origin)
/// - Menampilkan snapshot lama di luar lingkaran baru, sehingga tema baru menyapu keluar layar secara ekspansif.
class FolkThemeRevealController extends ChangeNotifier {
  static final FolkThemeRevealController instance = FolkThemeRevealController._();
  FolkThemeRevealController._();

  Offset? _origin;
  ui.Image? _snapshot;
  bool _isRevealing = false;

  Offset? get origin => _origin;
  ui.Image? get snapshot => _snapshot;
  bool get isRevealing => _isRevealing;

  GlobalKey? _repaintBoundaryKey;
  void registerRepaintBoundary(GlobalKey key) {
    _repaintBoundaryKey = key;
  }

  /// Panggil fungsi ini tepat saat switch disentuh
  Future<void> triggerReveal({
    required Offset origin,
    required VoidCallback switchThemeCallback,
  }) async {
    try {
      if (_repaintBoundaryKey?.currentContext != null) {
        final boundary = _repaintBoundaryKey!.currentContext!.findRenderObject() as RenderRepaintBoundary?;
        if (boundary != null) {
          final image = await boundary.toImage(pixelRatio: 1.5);
          _snapshot = image;
        }
      }
    } catch (_) {
      // Fallback aman jika snapshot gagal
    }

    _origin = origin;
    _isRevealing = true;
    switchThemeCallback();
    notifyListeners();
  }

  void endReveal() {
    _isRevealing = false;
    _origin = null;
    _snapshot?.dispose();
    _snapshot = null;
    notifyListeners();
  }
}

/// Overlay yang menggambar circular ripple reveal di atas aplikasi
class FolkThemeRevealOverlay extends StatefulWidget {
  final Widget child;

  const FolkThemeRevealOverlay({
    super.key,
    required this.child,
  });

  @override
  State<FolkThemeRevealOverlay> createState() => _FolkThemeRevealOverlayState();
}

class _FolkThemeRevealOverlayState extends State<FolkThemeRevealOverlay> with SingleTickerProviderStateMixin {
  late AnimationController _animController;
  late Animation<double> _animation;
  final FolkThemeRevealController _controller = FolkThemeRevealController.instance;
  final GlobalKey _boundaryKey = GlobalKey();

  @override
  void initState() {
    super.initState();
    _controller.registerRepaintBoundary(_boundaryKey);
    _animController = AnimationController(
      vsync: this,
      duration: const Duration(milliseconds: 550),
    );
    _animation = CurvedAnimation(
      parent: _animController,
      curve: Curves.fastOutSlowIn,
    );
    _controller.addListener(_onControllerChange);
  }

  @override
  void dispose() {
    _controller.removeListener(_onControllerChange);
    _animController.dispose();
    super.dispose();
  }

  void _onControllerChange() {
    if (_controller.isRevealing && _controller.origin != null) {
      _animController.forward(from: 0.0).then((_) {
        _controller.endReveal();
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    return RepaintBoundary(
      key: _boundaryKey,
      child: Stack(
        fit: StackFit.expand,
        children: [
          widget.child,
          AnimatedBuilder(
            animation: _animation,
            builder: (context, _) {
              if (!_controller.isRevealing || _controller.snapshot == null || _controller.origin == null) {
                return const SizedBox.shrink();
              }

              final size = MediaQuery.sizeOf(context);
              final origin = _controller.origin!;
              // Hitung diagonal terjauh dari origin ke 4 sudut layar
              final maxRadius = math.sqrt(
                math.pow(math.max(origin.dx, size.width - origin.dx), 2) +
                math.pow(math.max(origin.dy, size.height - origin.dy), 2),
              );

              final radius = _animation.value * maxRadius;

              // Gambar snapshot lama dengan clip lingkaran terpotong (inverted clip)
              // Bagian dalam lingkaran menampilkan tema baru (child di bawahnya)
              // Bagian luar lingkaran masih menampilkan snapshot tema lama
              return ClipPath(
                clipper: _InvertedCircularClipper(center: origin, radius: radius),
                child: RawImage(
                  image: _controller.snapshot,
                  fit: BoxFit.fill,
                  width: size.width,
                  height: size.height,
                ),
              );
            },
          ),
        ],
      ),
    );
  }
}

/// Clipper yang mengecualikan (hollow) lingkaran di titik sentuh
class _InvertedCircularClipper extends CustomClipper<Path> {
  final Offset center;
  final double radius;

  _InvertedCircularClipper({required this.center, required this.radius});

  @override
  Path getClip(Size size) {
    final path = Path();
    path.addRect(Rect.fromLTWH(0, 0, size.width, size.height));
    if (radius > 0) {
      final circlePath = Path()
        ..addOval(Rect.fromCircle(center: center, radius: radius));
      return Path.combine(PathOperation.difference, path, circlePath);
    }
    return path;
  }

  @override
  bool shouldReclip(_InvertedCircularClipper oldClipper) {
    return oldClipper.radius != radius || oldClipper.center != center;
  }
}
