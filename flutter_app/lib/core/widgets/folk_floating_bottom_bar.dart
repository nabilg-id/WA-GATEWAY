import 'dart:ui';
import 'package:flutter/material.dart';
import '../theme/app_haptics.dart';

class FolkNavItem {
  final IconData icon;
  final IconData? activeIcon;
  final String label;
  final String route;
  final int? badgeCount;

  const FolkNavItem({
    required this.icon,
    this.activeIcon,
    required this.label,
    required this.route,
    this.badgeCount,
  });
}

/// Floating Pill Capsule Bottom Navigation Bar terinspirasi dari FolkPatch (Material Expressive / MD3E).
/// - Mengapung di tengah bawah layar (floating pill).
/// - Border radius kapsul bulat penuh (999.dp).
/// - Soft liquid glass blur (BackdropFilter) & border halus.
/// - Active item dengan container pill pill highlight pastel yang empuk dan halus.
class FolkFloatingBottomBar extends StatelessWidget {
  final int selectedIndex;
  final List<FolkNavItem> items;
  final ValueChanged<int> onItemSelected;
  final bool visible;

  const FolkFloatingBottomBar({
    super.key,
    required this.selectedIndex,
    required this.items,
    required this.onItemSelected,
    this.visible = true,
  });

  @override
  Widget build(BuildContext context) {
    final isDark = Theme.of(context).brightness == Brightness.dark;
    final colorScheme = Theme.of(context).colorScheme;

    // Palette sesuai FolkPatch MD3E:
    // Light mode: container soft white milky glass (#F0F4F9 / #FFFFFF with 85% opacity)
    // Dark mode: container dark obsidian slate glass (#1E293B / #0F172A with 85% opacity)
    final barBg = isDark
        ? const Color(0xFF1E293B).withValues(alpha: 0.88)
        : Colors.white.withValues(alpha: 0.88);

    final borderColor = isDark
        ? Colors.white.withValues(alpha: 0.12)
        : Colors.black.withValues(alpha: 0.08);

    final activePillColor = isDark
        ? colorScheme.primary.withValues(alpha: 0.28)
        : colorScheme.primary.withValues(alpha: 0.16);

    final activeItemColor = isDark
        ? const Color(0xFF86EFAC)
        : colorScheme.primary;

    final inactiveItemColor = isDark
        ? const Color(0xFF94A3B8)
        : const Color(0xFF64748B);

    return Align(
      alignment: Alignment.bottomCenter,
      child: AnimatedSlide(
        duration: const Duration(milliseconds: 280),
        curve: Curves.fastOutSlowIn,
        offset: visible ? Offset.zero : const Offset(0, 1.4),
        child: AnimatedOpacity(
          duration: const Duration(milliseconds: 240),
          curve: Curves.fastOutSlowIn,
          opacity: visible ? 1.0 : 0.0,
          child: IgnorePointer(
            ignoring: !visible,
            child: SafeArea(
              top: false,
              child: Padding(
                padding: const EdgeInsets.fromLTRB(16, 0, 16, 12),
                child: ClipRRect(
                  borderRadius: BorderRadius.circular(999),
                  child: BackdropFilter(
                    filter: ImageFilter.blur(sigmaX: 20, sigmaY: 20),
                    child: Container(
                      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 6),
                      decoration: BoxDecoration(
                        color: barBg,
                        borderRadius: BorderRadius.circular(999),
                        border: Border.all(color: borderColor, width: 1.2),
                        boxShadow: [
                          BoxShadow(
                            color: Colors.black.withValues(alpha: isDark ? 0.35 : 0.08),
                            blurRadius: 24,
                            offset: const Offset(0, 8),
                            spreadRadius: 0,
                          ),
                        ],
                      ),
                      child: Row(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          for (int i = 0; i < items.length; i++)
                            _FolkNavItemWidget(
                              item: items[i],
                              isSelected: selectedIndex == i,
                              activePillColor: activePillColor,
                              activeColor: activeItemColor,
                              inactiveColor: inactiveItemColor,
                              onTap: () {
                                AppHaptics.selectionClick();
                                onItemSelected(i);
                              },
                            ),
                        ],
                      ),
                    ),
                  ),
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class _FolkNavItemWidget extends StatelessWidget {
  final FolkNavItem item;
  final bool isSelected;
  final Color activePillColor;
  final Color activeColor;
  final Color inactiveColor;
  final VoidCallback onTap;

  const _FolkNavItemWidget({
    required this.item,
    required this.isSelected,
    required this.activePillColor,
    required this.activeColor,
    required this.inactiveColor,
    required this.onTap,
  });

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(999),
      splashColor: activeColor.withValues(alpha: 0.12),
      highlightColor: Colors.transparent,
      child: AnimatedContainer(
        duration: const Duration(milliseconds: 260),
        curve: Curves.easeOutCubic,
        padding: EdgeInsets.symmetric(
          horizontal: isSelected ? 16 : 12,
          vertical: 8,
        ),
        decoration: BoxDecoration(
          color: isSelected ? activePillColor : Colors.transparent,
          borderRadius: BorderRadius.circular(999),
        ),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Stack(
              clipBehavior: Clip.none,
              children: [
                Icon(
                  isSelected ? (item.activeIcon ?? item.icon) : item.icon,
                  size: 22,
                  color: isSelected ? activeColor : inactiveColor,
                ),
                if (item.badgeCount != null && item.badgeCount! > 0)
                  Positioned(
                    right: -6,
                    top: -4,
                    child: Container(
                      padding: const EdgeInsets.symmetric(horizontal: 4, vertical: 1),
                      decoration: const BoxDecoration(
                        color: Color(0xFFEF4444),
                        shape: BoxShape.circle,
                      ),
                      constraints: const BoxConstraints(minWidth: 14, minHeight: 14),
                      child: Center(
                        child: Text(
                          item.badgeCount! > 99 ? '99+' : '${item.badgeCount}',
                          style: const TextStyle(
                            color: Colors.white,
                            fontSize: 9,
                            fontWeight: FontWeight.bold,
                          ),
                        ),
                      ),
                    ),
                  ),
              ],
            ),
            AnimatedCrossFade(
              duration: const Duration(milliseconds: 240),
              firstCurve: Curves.easeOutCubic,
              secondCurve: Curves.easeInCubic,
              crossFadeState: isSelected
                  ? CrossFadeState.showFirst
                  : CrossFadeState.showSecond,
              firstChild: Padding(
                padding: const EdgeInsets.only(left: 6),
                child: Text(
                  item.label,
                  style: TextStyle(
                    fontSize: 12.5,
                    fontWeight: FontWeight.w700,
                    color: activeColor,
                    letterSpacing: -0.2,
                  ),
                ),
              ),
              secondChild: const SizedBox.shrink(),
            ),
          ],
        ),
      ),
    );
  }
}
