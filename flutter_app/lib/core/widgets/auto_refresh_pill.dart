import 'package:flutter/material.dart';
import 'package:easy_localization/easy_localization.dart';
import '../theme/app_haptics.dart';

/// Controller untuk Auto Refresh Status & Visual State
class AutoRefreshController extends ChangeNotifier {
  final Duration interval;
  final Future<void> Function() onRefresh;
  bool _isRefreshing = false;
  DateTime _lastRefresh = DateTime.now();
  int _secondsLeft = 0;

  AutoRefreshController({
    required this.onRefresh,
    this.interval = const Duration(seconds: 10),
  }) {
    _secondsLeft = interval.inSeconds;
  }

  bool get isRefreshing => _isRefreshing;
  DateTime get lastRefresh => _lastRefresh;
  int get secondsLeft => _secondsLeft;
  double get progress => (_secondsLeft / interval.inSeconds).clamp(0.0, 1.0);

  void updateTick(int remainingSeconds) {
    _secondsLeft = remainingSeconds;
    notifyListeners();
  }

  Future<void> triggerManualRefresh() async {
    if (_isRefreshing) return;
    _isRefreshing = true;
    notifyListeners();
    AppHaptics.selectionClick();

    try {
      await onRefresh();
      _lastRefresh = DateTime.now();
      _secondsLeft = interval.inSeconds;
    } finally {
      _isRefreshing = false;
      notifyListeners();
    }
  }

  void markSuccess() {
    _lastRefresh = DateTime.now();
    _isRefreshing = false;
    _secondsLeft = interval.inSeconds;
    notifyListeners();
  }
}

/// Pill Badge Auto Refresh yang "Menyala Abangku" & "Smooth Like Butter"
/// Dilengkapi glowing neon pulse ring, spinning dynamic icon, countdown indicator,
/// dan ripple wave saat refresh selesai.
class AutoRefreshPill extends StatefulWidget {
  final bool isRefreshing;
  final DateTime lastUpdated;
  final VoidCallback onManualRefresh;
  final Duration interval;
  final bool compact;

  const AutoRefreshPill({
    super.key,
    required this.isRefreshing,
    required this.lastUpdated,
    required this.onManualRefresh,
    this.interval = const Duration(seconds: 10),
    this.compact = false,
  });

  @override
  State<AutoRefreshPill> createState() => _AutoRefreshPillState();
}

class _AutoRefreshPillState extends State<AutoRefreshPill> with TickerProviderStateMixin {
  late AnimationController _glowController;
  late Animation<double> _glowAnimation;
  late AnimationController _spinController;
  late AnimationController _pulseSuccessController;
  late Animation<double> _successScale;

  @override
  void initState() {
    super.initState();
    // Glowing pulse menyala abangku
    _glowController = AnimationController(
      vsync: this,
      duration: const Duration(milliseconds: 1400),
    )..repeat(reverse: true);

    _glowAnimation = Tween<double>(begin: 0.25, end: 0.85).animate(
      CurvedAnimation(parent: _glowController, curve: Curves.easeInOutCubic),
    );

    // Smooth like a butter continuous spin saat refreshing
    _spinController = AnimationController(
      vsync: this,
      duration: const Duration(milliseconds: 900),
    );

    // Pop scale efek saat refresh berhasil
    _pulseSuccessController = AnimationController(
      vsync: this,
      duration: const Duration(milliseconds: 400),
    );
    _successScale = Tween<double>(begin: 1.0, end: 1.12).animate(
      CurvedAnimation(parent: _pulseSuccessController, curve: Curves.easeOutBack),
    );
  }

  @override
  void didUpdateWidget(covariant AutoRefreshPill oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (widget.isRefreshing && !oldWidget.isRefreshing) {
      _spinController.repeat();
    } else if (!widget.isRefreshing && oldWidget.isRefreshing) {
      _spinController.stop();
      _spinController.reset();
      _pulseSuccessController.forward().then((_) => _pulseSuccessController.reverse());
    }
  }

  @override
  void dispose() {
    _glowController.dispose();
    _spinController.dispose();
    _pulseSuccessController.dispose();
    super.dispose();
  }

  String _formatTime(DateTime dt) {
    final h = dt.hour.toString().padLeft(2, '0');
    final m = dt.minute.toString().padLeft(2, '0');
    final s = dt.second.toString().padLeft(2, '0');
    return '$h:$m:$s';
  }

  @override
  Widget build(BuildContext context) {
    final isDark = Theme.of(context).brightness == Brightness.dark;

    return ScaleTransition(
      scale: _successScale,
      child: AnimatedBuilder(
        animation: _glowAnimation,
        builder: (context, child) {
          final glowVal = _glowAnimation.value;
          final isRef = widget.isRefreshing;

          // Palet Emerald Menyala (Live glowing)
          final glowColor = isRef
              ? const Color(0xFF3B82F6) // Electric blue saat refresh
              : const Color(0xFF10B981); // Emerald menyala saat live

          return InkWell(
            onTap: isRef ? null : widget.onManualRefresh,
            borderRadius: BorderRadius.circular(30),
            splashColor: glowColor.withValues(alpha: 0.2),
            highlightColor: glowColor.withValues(alpha: 0.1),
            child: Container(
              padding: EdgeInsets.symmetric(
                horizontal: widget.compact ? 8 : 12,
                vertical: widget.compact ? 4 : 6,
              ),
              decoration: BoxDecoration(
                color: isDark
                    ? const Color(0xFF1E293B).withValues(alpha: 0.9)
                    : Colors.white.withValues(alpha: 0.95),
                borderRadius: BorderRadius.circular(30),
                border: Border.all(
                  color: glowColor.withValues(alpha: 0.35 + (glowVal * 0.35)),
                  width: 1.2,
                ),
                boxShadow: [
                  BoxShadow(
                    color: glowColor.withValues(alpha: isRef ? 0.4 : 0.22 * glowVal),
                    blurRadius: isRef ? 14 : 10 * glowVal,
                    spreadRadius: isRef ? 2 : 1 * glowVal,
                  ),
                ],
              ),
              child: Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  // Glowing pulsating dot indicator (Menyala Abangku)
                  Container(
                    width: 7,
                    height: 7,
                    decoration: BoxDecoration(
                      shape: BoxShape.circle,
                      color: glowColor,
                      boxShadow: [
                        BoxShadow(
                          color: glowColor.withValues(alpha: 0.8),
                          blurRadius: 6 * glowVal,
                          spreadRadius: 2 * glowVal,
                        ),
                      ],
                    ),
                  ),
                  const SizedBox(width: 7),

                  // Animated Refreshing Icon (Butter smooth rotation)
                  RotationTransition(
                    turns: _spinController,
                    child: Icon(
                      Icons.sync_rounded,
                      size: widget.compact ? 13 : 15,
                      color: isRef ? glowColor : (isDark ? Colors.grey.shade300 : Colors.grey.shade700),
                    ),
                  ),
                  const SizedBox(width: 5),

                  // Status Text & Jam Terakhir
                  Text(
                    isRef
                        ? 'common.updating'.tr()
                        : (widget.compact
                            ? _formatTime(widget.lastUpdated)
                            : 'common.live_at'.tr(args: [_formatTime(widget.lastUpdated)])),
                    style: TextStyle(
                      fontSize: widget.compact ? 11 : 12,
                      fontWeight: FontWeight.w600,
                      letterSpacing: 0.2,
                      color: isRef
                          ? glowColor
                          : (isDark ? Colors.white.withValues(alpha: 0.9) : const Color(0xFF334155)),
                    ),
                  ),
                ],
              ),
            ),
          );
        },
      ),
    );
  }
}

/// Banner Bar Auto-Refresh yang diletakkan di header halaman (Devices, Blast, dll)
class AutoRefreshStatusBar extends StatelessWidget {
  final bool isRefreshing;
  final DateTime lastUpdated;
  final VoidCallback onRefresh;
  final int totalItems;
  final String label;

  const AutoRefreshStatusBar({
    super.key,
    required this.isRefreshing,
    required this.lastUpdated,
    required this.onRefresh,
    this.totalItems = 0,
    this.label = 'Data',
  });

  @override
  Widget build(BuildContext context) {
    final isDark = Theme.of(context).brightness == Brightness.dark;

    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 8),
      margin: const EdgeInsets.only(bottom: 12),
      decoration: BoxDecoration(
        color: isDark ? const Color(0xFF1E293B).withValues(alpha: 0.6) : Colors.white.withValues(alpha: 0.8),
        borderRadius: BorderRadius.circular(14),
        border: Border.all(
          color: isDark ? Colors.white.withValues(alpha: 0.08) : Colors.black.withValues(alpha: 0.06),
        ),
      ),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          Row(
            children: [
              Icon(
                Icons.sensors_rounded,
                size: 16,
                color: const Color(0xFF10B981),
              ),
              const SizedBox(width: 6),
              Text(
                'Sinkron Otomatis (Realtime)',
                style: TextStyle(
                  fontSize: 12,
                  fontWeight: FontWeight.w500,
                  color: isDark ? Colors.grey.shade400 : Colors.grey.shade600,
                ),
              ),
            ],
          ),
          AutoRefreshPill(
            isRefreshing: isRefreshing,
            lastUpdated: lastUpdated,
            onManualRefresh: onRefresh,
            compact: true,
          ),
        ],
      ),
    );
  }
}
