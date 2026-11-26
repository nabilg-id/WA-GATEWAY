import 'package:flutter/material.dart';
import 'roles.dart';

enum MenuVisibility { all, adminAndAbove, superadminOnly }

class MenuItemDef {
  final String id, labelKey, route;
  final IconData icon;
  final MenuVisibility visibility;

  const MenuItemDef({
    required this.id,
    required this.labelKey,
    required this.icon,
    required this.route,
    required this.visibility,
  });

  bool isVisibleFor(String role) => switch (visibility) {
    MenuVisibility.all => AppRole.isKnownRole(role),
    MenuVisibility.adminAndAbove => AppRole.isAdminOrAbove(role),
    MenuVisibility.superadminOnly => AppRole.isSuperAdmin(role),
  };
}

const List<MenuItemDef> kMenuItems = [
  MenuItemDef(
    id: 'home',
    labelKey: 'menu.home',
    icon: Icons.home,
    route: '/dashboard/home',
    visibility: MenuVisibility.all,
  ),
  MenuItemDef(
    id: 'devices',
    labelKey: 'menu.devices',
    icon: Icons.devices,
    route: '/dashboard/devices',
    visibility: MenuVisibility.all,
  ),
  MenuItemDef(
    id: 'kirim',
    labelKey: 'menu.kirim',
    icon: Icons.send,
    route: '/dashboard/kirim',
    visibility: MenuVisibility.all,
  ),
  MenuItemDef(
    id: 'blast',
    labelKey: 'menu.blast',
    icon: Icons.campaign,
    route: '/dashboard/blast',
    visibility: MenuVisibility.all,
  ),
  MenuItemDef(
    id: 'bot',
    labelKey: 'menu.bot',
    icon: Icons.smart_toy,
    route: '/dashboard/bot',
    visibility: MenuVisibility.all,
  ),
  MenuItemDef(
    id: 'contacts',
    labelKey: 'menu.contacts',
    icon: Icons.contacts,
    route: '/dashboard/contacts',
    visibility: MenuVisibility.all,
  ),
  MenuItemDef(
    id: 'laporan',
    labelKey: 'menu.laporan',
    icon: Icons.assessment,
    route: '/dashboard/laporan',
    visibility: MenuVisibility.all,
  ),
  MenuItemDef(
    id: 'template',
    labelKey: 'menu.template',
    icon: Icons.mail_outline,
    route: '/dashboard/template',
    visibility: MenuVisibility.adminAndAbove,
  ),
  MenuItemDef(
    id: 'antrean',
    labelKey: 'menu.antrean',
    icon: Icons.queue,
    route: '/dashboard/antrean',
    visibility: MenuVisibility.adminAndAbove,
  ),
  MenuItemDef(
    id: 'pengaturan',
    labelKey: 'menu.pengaturan',
    icon: Icons.settings,
    route: '/dashboard/pengaturan',
    visibility: MenuVisibility.adminAndAbove,
  ),
  MenuItemDef(
    id: 'users',
    labelKey: 'menu.users',
    icon: Icons.people,
    route: '/dashboard/users',
    visibility: MenuVisibility.adminAndAbove,
  ),
];
