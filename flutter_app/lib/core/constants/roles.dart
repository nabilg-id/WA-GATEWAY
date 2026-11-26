class AppRole {
  static const String superadmin = 'superadmin';
  static const String admin = 'admin';
  static const String operator = 'operator';

  static bool isSuperAdmin(String role) => role == superadmin;

  static bool isAdminOrAbove(String role) => role == admin || role == superadmin;

  static bool isKnownRole(String role) =>
      role == superadmin || role == admin || role == operator;
}
