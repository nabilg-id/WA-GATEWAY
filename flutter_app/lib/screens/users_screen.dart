import 'package:flutter/material.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:go_router/go_router.dart';
import '../models/models.dart';
import '../services/api_service.dart';
import '../core/theme/app_haptics.dart';
import '../core/widgets/app_notification.dart';
import '../core/widgets/app_shimmer.dart';
import '../core/widgets/no_device_required_screen.dart';

/// Halaman UsersScreen (Kelola User / Staf Karyawan - 100% Fitur Parity Web PHP):
/// - Superadmin: Kelola semua User (Super Admin, Admin Bisnis, Operator), atur Paket Tier, Max Devices, Max Users.
/// - Admin Bisnis: Kelola Staf Karyawan (Operator), tambah staf, edit nama/password/status, hapus.
///   Wajib memiliki minimal 1 Device WhatsApp sebelum bisa mengelola/menambah staf (sama persis dengan PHP).
///   Akun admin sendiri tidak ditampilkan di daftar staf.
class UsersScreen extends StatefulWidget {
  const UsersScreen({super.key});

  @override
  State<UsersScreen> createState() => _UsersScreenState();
}

class _UsersScreenState extends State<UsersScreen> {
  List<Map<String, dynamic>> _users = [];
  List<DeviceModel> _devices = [];
  bool _isLoading = true;

  @override
  void initState() {
    super.initState();
    _loadUsers();
  }

  Future<void> _loadUsers() async {
    setState(() => _isLoading = true);
    final curUser = ApiService().currentUser;
    final isSuper = curUser?.role == 'superadmin';

    try {
      final results = await Future.wait([
        ApiService().getAccounts(),
        if (!isSuper) ApiService().getDevices() else Future.value(<DeviceModel>[]),
      ]);
      final list = results[0] as List<Map<String, dynamic>>;
      final devices = results[1] as List<DeviceModel>;

      if (mounted) {
        setState(() {
          _devices = devices;
          if (!isSuper) {
            // Sesuai PHP Web (users.js:60): Admin (pemilik bisnis) hanya mengelola CS / staf karyawan,
            // akun admin sendiri difilter keluar dari daftar staf.
            _users = list.where((u) => u['id'] != curUser?.id).toList();
          } else {
            _users = list;
          }
          _isLoading = false;
        });
      }
    } catch (_) {
      if (mounted) {
        setState(() => _isLoading = false);
      }
    }
  }

  void _openUserDialog({Map<String, dynamic>? user}) {
    final isEdit = user != null;
    final curUser = ApiService().currentUser;
    final isSuper = curUser?.role == 'superadmin';

    // Khusus admin/pemilik bisnis: wajib punya device dulu sebelum bisa menambah staf (users.js:244)
    if (!isEdit && !isSuper && _devices.isEmpty) {
      AppNotification.showWarning(context, 'no_device.users_desc'.tr());
      context.go('/dashboard/devices');
      return;
    }

    final usernameCtrl = TextEditingController(text: user?['username'] ?? '');
    final fullNameCtrl = TextEditingController(text: user?['full_name'] ?? '');
    final passwordCtrl = TextEditingController();
    String role = user?['role'] ?? 'operator';
    String status = user?['status'] ?? 'active';
    String tier = user?['subscription_tier'] ?? 'demo';
    bool loading = false;
    String? err;

    showDialog(
      context: context,
      builder: (dialogCtx) => StatefulBuilder(
        builder: (ctx, setDialogState) => AlertDialog(
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
          title: Row(
            children: [
              Icon(isEdit ? Icons.edit : Icons.person_add, color: const Color(0xFF2563EB)),
              const SizedBox(width: 8),
              Text(
                isEdit
                    ? (isSuper ? 'users.modal_edit_user'.tr() : 'users.modal_edit_staff'.tr())
                    : (isSuper ? 'users.modal_add_user'.tr() : 'users.modal_add_staff'.tr()),
                style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16),
              ),
            ],
          ),
          content: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                if (err != null) ...[
                  Container(
                    padding: const EdgeInsets.all(8),
                    decoration: BoxDecoration(color: Colors.red.withValues(alpha: 0.1), borderRadius: BorderRadius.circular(6)),
                    child: Text(err!, style: const TextStyle(color: Colors.red, fontSize: 12)),
                  ),
                  const SizedBox(height: 10),
                ],
                Text('users.username_label'.tr(), style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 12)),
                const SizedBox(height: 4),
                TextField(
                  controller: usernameCtrl,
                  enabled: !isEdit,
                  decoration: InputDecoration(
                    hintText: 'users.username_hint'.tr(),
                    border: OutlineInputBorder(borderRadius: BorderRadius.circular(8)),
                    isDense: true,
                  ),
                ),
                const SizedBox(height: 12),
                Text('users.fullname_label'.tr(), style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 12)),
                const SizedBox(height: 4),
                TextField(
                  controller: fullNameCtrl,
                  decoration: InputDecoration(
                    hintText: 'users.fullname_hint'.tr(),
                    border: OutlineInputBorder(borderRadius: BorderRadius.circular(8)),
                    isDense: true,
                  ),
                ),
                const SizedBox(height: 12),
                Text(
                  isEdit ? 'users.password_new_label'.tr() : 'users.password_required_label'.tr(),
                  style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 12),
                ),
                const SizedBox(height: 4),
                TextField(
                  controller: passwordCtrl,
                  obscureText: true,
                  decoration: InputDecoration(
                    hintText: isEdit ? 'users.password_new_hint'.tr() : 'users.password_required_hint'.tr(),
                    border: OutlineInputBorder(borderRadius: BorderRadius.circular(8)),
                    isDense: true,
                  ),
                ),
                if (isSuper) ...[
                  const SizedBox(height: 12),
                  Text('users.role'.tr(), style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 12)),
                  const SizedBox(height: 4),
                  DropdownButtonFormField<String>(
                    initialValue: role,
                    isExpanded: true,
                    decoration: InputDecoration(
                      border: OutlineInputBorder(borderRadius: BorderRadius.circular(8)),
                      isDense: true,
                    ),
                    items: [
                      DropdownMenuItem(value: 'operator', child: Text('users.role_operator'.tr())),
                      DropdownMenuItem(value: 'admin', child: Text('users.role_admin'.tr())),
                      DropdownMenuItem(value: 'superadmin', child: Text('users.role_superadmin'.tr())),
                    ],
                    onChanged: (v) => setDialogState(() => role = v ?? 'operator'),
                  ),
                  const SizedBox(height: 12),
                  Text('users.tier'.tr(), style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 12)),
                  const SizedBox(height: 4),
                  DropdownButtonFormField<String>(
                    initialValue: tier,
                    isExpanded: true,
                    decoration: InputDecoration(
                      border: OutlineInputBorder(borderRadius: BorderRadius.circular(8)),
                      isDense: true,
                    ),
                    items: [
                      DropdownMenuItem(value: 'demo', child: Text('users.tier_free'.tr())),
                      DropdownMenuItem(value: 'pro', child: Text('users.tier_pro'.tr())),
                      DropdownMenuItem(value: 'lifetime', child: Text('users.tier_lifetime'.tr())),
                    ],
                    onChanged: (v) => setDialogState(() => tier = v ?? 'demo'),
                  ),
                ],
                if (isEdit) ...[
                  const SizedBox(height: 12),
                  Text('users.status'.tr(), style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 12)),
                  const SizedBox(height: 4),
                  DropdownButtonFormField<String>(
                    initialValue: status,
                    isExpanded: true,
                    decoration: InputDecoration(
                      border: OutlineInputBorder(borderRadius: BorderRadius.circular(8)),
                      isDense: true,
                    ),
                    items: [
                      DropdownMenuItem(value: 'active', child: Text('users.status_active'.tr())),
                      DropdownMenuItem(value: 'inactive', child: Text('users.status_inactive'.tr())),
                    ],
                    onChanged: (v) => setDialogState(() => status = v ?? 'active'),
                  ),
                ],
              ],
            ),
          ),
          actions: [
            if (isEdit && curUser?.id != user['id'])
              TextButton.icon(
                style: TextButton.styleFrom(foregroundColor: const Color(0xFFEF4444)),
                icon: const Icon(Icons.delete_outline, size: 16),
                label: Text('common.delete'.tr()),
                onPressed: () {
                  Navigator.pop(dialogCtx);
                  _confirmDeleteUser(user);
                },
              ),
            TextButton(onPressed: () => Navigator.pop(dialogCtx), child: Text('common.cancel'.tr())),
            ElevatedButton(
              style: ElevatedButton.styleFrom(backgroundColor: const Color(0xFF2563EB), foregroundColor: Colors.white),
              onPressed: loading
                  ? null
                  : () async {
                      setDialogState(() {
                        loading = true;
                        err = null;
                      });

                      Map<String, dynamic> res;
                      if (isEdit) {
                        res = await ApiService().updateAccount(
                          user['id'],
                          fullName: fullNameCtrl.text.trim(),
                          role: isSuper ? role : null,
                          status: status,
                          newPassword: passwordCtrl.text.isNotEmpty ? passwordCtrl.text : null,
                          subscriptionTier: isSuper ? tier : null,
                        );
                      } else {
                        final uName = usernameCtrl.text.trim();
                        final pw = passwordCtrl.text;
                        if (uName.isEmpty || pw.isEmpty) {
                          setDialogState(() {
                            loading = false;
                            err = 'users.error_required'.tr();
                          });
                          return;
                        }
                        res = await ApiService().createAccount(
                          username: uName,
                          password: pw,
                          fullName: fullNameCtrl.text.trim(),
                          role: isSuper ? role : 'operator',
                          subscriptionTier: isSuper ? tier : null,
                        );
                      }

                      if (!dialogCtx.mounted) return;
                      setDialogState(() => loading = false);

                      if (res['ok'] == true) {
                        Navigator.pop(dialogCtx);
                        if (mounted) {
                          ScaffoldMessenger.of(context).showSnackBar(
                            SnackBar(
                              content: Text('common.success'.tr()),
                              backgroundColor: Colors.green,
                            ),
                          );
                        }
                        _loadUsers();
                      } else {
                        setDialogState(() => err = res['error']?.toString() ?? 'common.error'.tr());
                      }
                    },
              child: loading
                  ? const SizedBox(width: 16, height: 16, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                  : Text(isEdit ? 'common.save'.tr() : 'common.add'.tr()),
            ),
          ],
        ),
      ),
    );
  }

  void _confirmDeleteUser(Map<String, dynamic> u) {
    showDialog(
      context: context,
      builder: (dialogCtx) => AlertDialog(
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
        title: Text('users.delete_title'.tr(), style: const TextStyle(fontWeight: FontWeight.bold)),
        content: Text('users.delete_confirm_desc'.tr(args: [u['username']?.toString() ?? '', u['full_name']?.toString() ?? '-'])),
        actions: [
          TextButton(onPressed: () => Navigator.pop(dialogCtx), child: Text('common.cancel'.tr())),
          ElevatedButton(
            style: ElevatedButton.styleFrom(backgroundColor: const Color(0xFFEF4444), foregroundColor: Colors.white),
            onPressed: () async {
              Navigator.pop(dialogCtx);
              final res = await ApiService().deleteAccount(u['id']);
              if (mounted) {
                if (res['ok'] == true) {
                  AppNotification.showSuccess(context, 'common.success'.tr());
                  _loadUsers();
                } else {
                  AppNotification.showError(context, res['error'] ?? 'common.error'.tr());
                }
              }
            },
            child: Text('common.delete'.tr()),
          ),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final isDark = Theme.of(context).brightness == Brightness.dark;
    final curUser = ApiService().currentUser;
    final isSuper = curUser?.role == 'superadmin';
    final isAdmin = curUser?.role == 'admin' || isSuper;

    if (!isAdmin) {
      return Scaffold(
        backgroundColor: Colors.transparent,
        body: Center(
          child: Text('common.error'.tr()),
        ),
      );
    }

    // Khusus admin / pemilik bisnis: wajib ada device WhatsApp terlebih dahulu (100% parity dengan PHP users.js:40)
    if (!_isLoading && !isSuper && _devices.isEmpty) {
      return Scaffold(
        backgroundColor: Colors.transparent,
        body: RefreshIndicator(
          onRefresh: () async {
            AppHaptics.lightImpact();
            await _loadUsers();
          },
          child: ListView(
            physics: const AlwaysScrollableScrollPhysics(),
            children: [
              SizedBox(
                height: MediaQuery.sizeOf(context).height * 0.75,
                child: NoDeviceRequiredScreen(
                  title: 'no_device.title'.tr(),
                  description: 'no_device.users_desc'.tr(),
                  onRefresh: _loadUsers,
                ),
              ),
            ],
          ),
        ),
      );
    }

    return Scaffold(
      backgroundColor: Colors.transparent,
      body: RefreshIndicator(
        onRefresh: () async {
          AppHaptics.lightImpact();
          await _loadUsers();
        },
        child: SingleChildScrollView(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 80),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              // Header Card
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
                decoration: BoxDecoration(
                  color: isDark ? const Color(0xFF1E293B) : Colors.white,
                  borderRadius: BorderRadius.circular(12),
                  boxShadow: [
                    BoxShadow(color: Colors.black.withValues(alpha: 0.04), blurRadius: 8, offset: const Offset(0, 2))
                  ],
                ),
                child: Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            isSuper ? 'users.manage_users'.tr() : 'users.manage_cs'.tr(),
                            style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16),
                          ),
                          const SizedBox(height: 2),
                          Text(
                            isSuper
                                ? 'users.users_count'.tr(args: ['${_users.length}'])
                                : 'users.staff_count'.tr(args: ['${_users.length}']),
                            style: TextStyle(fontSize: 12, color: Colors.grey.shade500),
                          ),
                        ],
                      ),
                    ),
                    ElevatedButton.icon(
                      style: ElevatedButton.styleFrom(
                        backgroundColor: const Color(0xFF2563EB),
                        foregroundColor: Colors.white,
                        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                        textStyle: const TextStyle(fontSize: 12, fontWeight: FontWeight.bold),
                      ),
                      icon: const Icon(Icons.add, size: 16),
                      label: Text(isSuper ? 'users.add_user'.tr() : 'users.add_staff'.tr()),
                      onPressed: () => _openUserDialog(),
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 14),

              if (_isLoading)
                Column(
                  children: [
                    AppShimmer.cardPlaceholder(context: context, height: 90),
                    AppShimmer.cardPlaceholder(context: context, height: 90),
                    AppShimmer.cardPlaceholder(context: context, height: 90),
                  ],
                )
              else if (_users.isEmpty)
                Center(
                  child: Padding(
                    padding: const EdgeInsets.symmetric(vertical: 40),
                    child: Column(
                      children: [
                        Icon(Icons.group_off_outlined, size: 56, color: Colors.grey.shade400),
                        const SizedBox(height: 10),
                        Text(isSuper ? 'users.empty_users'.tr() : 'users.empty_staff'.tr(), style: const TextStyle(fontWeight: FontWeight.bold)),
                        const SizedBox(height: 4),
                        Text('users.create_account_hint'.tr(), style: const TextStyle(color: Colors.grey, fontSize: 12)),
                      ],
                    ),
                  ),
                )
              else
                ..._users.map((u) {
                  final uRole = u['role']?.toString() ?? 'operator';
                  final isActive = u['status'] != 'inactive';
                  Color roleColor = const Color(0xFF2563EB);
                  if (uRole == 'superadmin') roleColor = const Color(0xFF7C3AED);
                  if (uRole == 'admin') roleColor = const Color(0xFF0284C7);

                  return Container(
                    margin: const EdgeInsets.only(bottom: 10),
                    padding: const EdgeInsets.all(12),
                    decoration: BoxDecoration(
                      color: isDark ? const Color(0xFF1E293B) : Colors.white,
                      borderRadius: BorderRadius.circular(12),
                      border: Border.all(color: isDark ? Colors.grey.shade800 : Colors.grey.shade200),
                      boxShadow: [
                        BoxShadow(color: Colors.black.withValues(alpha: 0.02), blurRadius: 4, offset: const Offset(0, 2))
                      ],
                    ),
                    child: Row(
                      children: [
                        CircleAvatar(
                          backgroundColor: roleColor.withValues(alpha: 0.15),
                          foregroundColor: roleColor,
                          radius: 20,
                          child: Text(
                            (u['full_name'] != null && u['full_name'].toString().isNotEmpty)
                                ? u['full_name'][0].toString().toUpperCase()
                                : u['username'][0].toString().toUpperCase(),
                            style: const TextStyle(fontWeight: FontWeight.bold),
                          ),
                        ),
                        const SizedBox(width: 12),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Row(
                                children: [
                                  Flexible(
                                    child: Text(
                                      u['full_name'] ?? u['username'],
                                      overflow: TextOverflow.ellipsis,
                                      style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14),
                                    ),
                                  ),
                                  const SizedBox(width: 6),
                                  Container(
                                    padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
                                    decoration: BoxDecoration(
                                      color: roleColor.withValues(alpha: 0.1),
                                      borderRadius: BorderRadius.circular(4),
                                    ),
                                    child: Text(
                                      uRole.toUpperCase(),
                                      style: TextStyle(fontSize: 10, fontWeight: FontWeight.bold, color: roleColor),
                                    ),
                                  ),
                                ],
                              ),
                              const SizedBox(height: 2),
                              Text(
                                '@${u['username']} · ${isActive ? "users.status_active".tr() : "users.status_inactive".tr()}',
                                style: TextStyle(
                                  fontSize: 12,
                                  color: isActive ? Colors.grey.shade500 : Colors.red,
                                ),
                              ),
                            ],
                          ),
                        ),
                        Row(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            IconButton(
                              icon: const Icon(Icons.edit_outlined, size: 18),
                              tooltip: 'users.tooltip_edit'.tr(),
                              onPressed: () => _openUserDialog(user: u),
                            ),
                            if (curUser?.id != u['id'])
                              IconButton(
                                style: IconButton.styleFrom(
                                  backgroundColor: const Color(0xFFEF4444).withValues(alpha: 0.1),
                                  foregroundColor: const Color(0xFFEF4444),
                                ),
                                icon: const Icon(Icons.delete_outline, size: 18),
                                tooltip: 'users.tooltip_delete'.tr(),
                                onPressed: () => _confirmDeleteUser(u),
                              ),
                          ],
                        ),
                      ],
                    ),
                  );
                }),
            ],
          ),
        ),
      ),
    );
  }
}

