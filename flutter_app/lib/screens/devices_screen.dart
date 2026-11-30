import 'dart:async';
import 'dart:convert';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:provider/provider.dart';
import '../core/router/shell_back.dart';
import '../models/models.dart';
import '../providers/device_provider.dart';
import '../services/api_service.dart';
import '../core/theme/app_haptics.dart';
import '../core/widgets/app_bouncing_button.dart';
import '../core/widgets/app_notification.dart';
import '../core/widgets/app_shimmer.dart';
import '../core/widgets/auto_refresh_pill.dart';

class DevicesScreen extends StatefulWidget {
  const DevicesScreen({super.key});

  @override
  State<DevicesScreen> createState() => _DevicesScreenState();
}

class _DevicesScreenState extends State<DevicesScreen> {
  final TextEditingController _searchCtrl = TextEditingController();

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) {
        final p = context.read<DeviceProvider>();
        p.loadDevices();
        p.startAutoRefresh();
      }
    });
  }

  @override
  void dispose() {
    _searchCtrl.dispose();
    super.dispose();
  }

  Future<void> _loadDevices() => context.read<DeviceProvider>().loadDevices();
  Future<void> _silentRefresh() => context.read<DeviceProvider>().silentRefresh();

  String _formatClock(DateTime dt) {
    final h = dt.hour.toString().padLeft(2, '0');
    final m = dt.minute.toString().padLeft(2, '0');
    final s = dt.second.toString().padLeft(2, '0');
    return '$h:$m:$s';
  }

  @override
  Widget build(BuildContext context) {
    final isDark = Theme.of(context).brightness == Brightness.dark;
    final deviceProv = context.watch<DeviceProvider>();

    final onlineCount = deviceProv.onlineCount;
    final offlineCount = deviceProv.offlineCount;
    final totalCount = deviceProv.totalCount;
    final devices = deviceProv.devices;
    final rawDevices = deviceProv.rawDevices;
    final isLoading = deviceProv.isLoading;
    final isAutoRefreshing = deviceProv.isAutoRefreshing;
    final lastUpdated = deviceProv.lastUpdated;
    final isOperator = ApiService().currentUser?.role == 'operator';

    return Scaffold(
      backgroundColor: isDark ? const Color(0xFF0F172A) : const Color(0xFFF8FAFC),
      appBar: AppBar(
        automaticallyImplyLeading: false,
        leading: IconButton(
          icon: const Icon(Icons.arrow_back),
          tooltip: 'common.back'.tr(),
          onPressed: () => shellBack(context),
        ),
        title: const Text('Devices', style: TextStyle(fontWeight: FontWeight.bold)),
        elevation: 0,
        actions: [
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 10),
            child: AutoRefreshPill(
              isRefreshing: isAutoRefreshing || isLoading,
              lastUpdated: lastUpdated ?? DateTime.now(),
              onManualRefresh: () {
                AppHaptics.selectionClick();
                _silentRefresh();
              },
            ),
          ),
          const SizedBox(width: 12),
        ],
      ),
      body: RefreshIndicator(
        onRefresh: () async {
          AppHaptics.lightImpact();
          await _loadDevices();
        },
        child: isLoading && rawDevices.isEmpty
            ? ListView(
                padding: const EdgeInsets.all(16),
                children: [
                  Row(
                    children: [
                      Expanded(child: AppShimmer.box(width: double.infinity, height: 75, borderRadius: 12, context: context)),
                      const SizedBox(width: 8),
                      Expanded(child: AppShimmer.box(width: double.infinity, height: 75, borderRadius: 12, context: context)),
                      const SizedBox(width: 8),
                      Expanded(child: AppShimmer.box(width: double.infinity, height: 75, borderRadius: 12, context: context)),
                    ],
                  ),
                  const SizedBox(height: 16),
                  AppShimmer.box(width: double.infinity, height: 100, borderRadius: 12, context: context),
                  const SizedBox(height: 16),
                  AppShimmer.cardPlaceholder(context: context, height: 160),
                  AppShimmer.cardPlaceholder(context: context, height: 160),
                  AppShimmer.cardPlaceholder(context: context, height: 160),
                ],
              )
            : ListView(
                padding: const EdgeInsets.all(16),
                children: [
                  // --- STATS GRID (Persis seperti PHP website) ---
                  Row(
                    children: [
                      Expanded(
                        child: _buildStatCard(
                          title: 'devices.online_devices'.tr(),
                          count: onlineCount,
                          subtitle: 'devices.online_subtitle'.tr(),
                          color: const Color(0xFF10B981), // Emerald green
                          icon: Icons.check_circle_outline,
                        ),
                      ),
                      const SizedBox(width: 8),
                      Expanded(
                        child: _buildStatCard(
                          title: 'devices.offline_devices'.tr(),
                          count: offlineCount,
                          subtitle: 'devices.offline_subtitle'.tr(),
                          color: offlineCount > 0 ? const Color(0xFFF59E0B) : const Color(0xFF6B7280),
                          icon: Icons.error_outline,
                        ),
                      ),
                      const SizedBox(width: 8),
                      Expanded(
                        child: _buildStatCard(
                          title: 'devices.total_devices'.tr(),
                          count: totalCount,
                          subtitle: 'devices.total_subtitle'.tr(),
                          color: const Color(0xFF3B82F6), // Blue
                          icon: Icons.devices,
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 16),

                  // --- SECTION HEADER & SEARCH TOOLS ---
                  Container(
                    padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
                    decoration: BoxDecoration(
                      color: isDark ? const Color(0xFF1E293B) : Colors.white,
                      borderRadius: BorderRadius.circular(12),
                      boxShadow: [
                        BoxShadow(
                          color: Colors.black.withValues(alpha: 0.04),
                          blurRadius: 8,
                          offset: const Offset(0, 2),
                        )
                      ],
                    ),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          mainAxisAlignment: MainAxisAlignment.spaceBetween,
                          children: [
                            Text(
                              'devices.device_history'.tr(),
                              style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16),
                            ),
                            if (!isOperator)
                              ElevatedButton.icon(
                                onPressed: _showAddDeviceDialog,
                                icon: const Icon(Icons.add, size: 16),
                                label: Text('devices.create_device'.tr()),
                                style: ElevatedButton.styleFrom(
                                  backgroundColor: const Color(0xFF2563EB),
                                  foregroundColor: Colors.white,
                                  padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                                  textStyle: const TextStyle(fontSize: 12, fontWeight: FontWeight.bold),
                                  shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(8)),
                                ),
                              ),
                          ],
                        ),
                        const SizedBox(height: 12),
                        TextField(
                          controller: _searchCtrl,
                          decoration: InputDecoration(
                            hintText: 'devices.search_hint'.tr(),
                            hintStyle: const TextStyle(fontSize: 13),
                            prefixIcon: const Icon(Icons.search, size: 20),
                            suffixIcon: deviceProv.searchQuery.isNotEmpty
                                ? IconButton(
                                    icon: const Icon(Icons.clear, size: 18),
                                    onPressed: () {
                                      _searchCtrl.clear();
                                      context.read<DeviceProvider>().setSearchQuery('');
                                    },
                                  )
                                : null,
                            contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                            isDense: true,
                            border: OutlineInputBorder(
                              borderRadius: BorderRadius.circular(8),
                              borderSide: BorderSide(color: Colors.grey.shade300),
                            ),
                            enabledBorder: OutlineInputBorder(
                              borderRadius: BorderRadius.circular(8),
                              borderSide: BorderSide(
                                color: isDark ? Colors.grey.shade700 : Colors.grey.shade300,
                              ),
                            ),
                          ),
                          onChanged: (val) {
                            context.read<DeviceProvider>().setSearchQuery(val);
                          },
                        ),
                        if (lastUpdated != null) ...[
                          const SizedBox(height: 10),
                          Row(
                            children: [
                              Container(
                                width: 6,
                                height: 6,
                                decoration: BoxDecoration(
                                  shape: BoxShape.circle,
                                  color: const Color(0xFF10B981),
                                  boxShadow: [
                                    BoxShadow(
                                      color: const Color(0xFF10B981).withValues(alpha: 0.6),
                                      blurRadius: 4,
                                      spreadRadius: 1,
                                    ),
                                  ],
                                ),
                              ),
                              const SizedBox(width: 6),
                              Text(
                                'devices.auto_refresh_active'.tr(args: [_formatClock(lastUpdated)]),
                                style: TextStyle(
                                  fontSize: 11,
                                  fontWeight: FontWeight.w500,
                                  color: isDark ? Colors.grey.shade400 : Colors.grey.shade600,
                                ),
                              ),
                            ],
                          ),
                        ],
                      ],
                    ),
                  ),
                  const SizedBox(height: 16),

                  // --- LIST OF DEVICES ---
                  if (devices.isEmpty)
                    _buildEmptyState()
                  else
                    ...devices.map((d) => _buildDeviceCard(d, isDark)),
                ],
              ),
      ),
    );
  }

  // --- STAT CARD ---
  Widget _buildStatCard({
    required String title,
    required int count,
    required String subtitle,
    required Color color,
    required IconData icon,
  }) {
    final isDark = Theme.of(context).brightness == Brightness.dark;
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
      decoration: BoxDecoration(
        color: isDark ? const Color(0xFF1E293B) : Colors.white,
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: color.withValues(alpha: 0.25)),
        boxShadow: [
          BoxShadow(
            color: color.withValues(alpha: 0.05),
            blurRadius: 8,
            offset: const Offset(0, 2),
          ),
        ],
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              Container(
                padding: const EdgeInsets.all(6),
                decoration: BoxDecoration(
                  color: color.withValues(alpha: 0.12),
                  borderRadius: BorderRadius.circular(8),
                ),
                child: Icon(icon, size: 16, color: color),
              ),
              Text(
                count.toString(),
                style: TextStyle(
                  fontSize: 20,
                  fontWeight: FontWeight.bold,
                  letterSpacing: -0.5,
                  color: color,
                ),
              ),
            ],
          ),
          const SizedBox(height: 8),
          Text(
            title,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 12),
          ),
          const SizedBox(height: 2),
          Text(
            subtitle,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: TextStyle(fontSize: 10, color: Colors.grey.shade500),
          ),
        ],
      ),
    );
  }

  // --- DEVICE CARD (Mirip 100% PHP Website) ---
  Widget _buildDeviceCard(DeviceModel d, bool isDark) {
    final isOnline = d.status == 'connected';
    final isWaiting = d.status == 'waiting_scan' || d.status == 'initializing';
    final isOperator = ApiService().currentUser?.role == 'operator';

    Color statusColor;
    String statusText;
    if (isOnline) {
      statusColor = const Color(0xFF10B981);
      statusText = 'devices.connected'.tr();
    } else if (isWaiting) {
      statusColor = const Color(0xFFF59E0B);
      statusText = 'devices.waiting_scan'.tr();
    } else {
      statusColor = const Color(0xFFEF4444);
      statusText = d.status == 'disconnected' ? 'devices.disconnected'.tr() : d.status;
    }

    // Parity PHP deviceRowOperator(): Operator hanya melihat nama dan status perangkat, tanpa tombol atau aksi
    if (isOperator) {
      return Container(
        margin: const EdgeInsets.only(bottom: 12),
        decoration: BoxDecoration(
          color: isDark ? const Color(0xFF1E293B) : Colors.white,
          borderRadius: BorderRadius.circular(16),
          border: Border.all(
            color: isOnline
                ? statusColor.withValues(alpha: 0.35)
                : (isDark ? const Color(0xFF334155) : const Color(0xFFE2E8F0)),
            width: isOnline ? 1.4 : 1.0,
          ),
          boxShadow: [
            BoxShadow(
              color: isOnline
                  ? statusColor.withValues(alpha: 0.08)
                  : Colors.black.withValues(alpha: isDark ? 0.2 : 0.04),
              blurRadius: 10,
              offset: const Offset(0, 3),
            ),
          ],
        ),
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.center,
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      d.name.isNotEmpty ? d.name : d.deviceCode,
                      style: TextStyle(
                        fontWeight: FontWeight.bold,
                        fontSize: 16,
                        letterSpacing: -0.2,
                        color: isDark ? Colors.white : const Color(0xFF1E293B),
                      ),
                    ),
                    const SizedBox(height: 2),
                    Text(
                      '#${d.id} · ${d.deviceCode}',
                      style: TextStyle(
                        fontSize: 12,
                        fontFamily: 'monospace',
                        color: Colors.grey.shade500,
                      ),
                    ),
                  ],
                ),
              ),
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
                decoration: BoxDecoration(
                  color: statusColor.withValues(alpha: 0.12),
                  borderRadius: BorderRadius.circular(6),
                  border: Border.all(color: statusColor.withValues(alpha: 0.3)),
                ),
                child: Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Container(
                      width: 7,
                      height: 7,
                      decoration: BoxDecoration(shape: BoxShape.circle, color: statusColor),
                    ),
                    const SizedBox(width: 6),
                    Text(
                      statusText,
                      style: TextStyle(
                        fontSize: 11,
                        fontWeight: FontWeight.bold,
                        color: statusColor,
                      ),
                    ),
                  ],
                ),
              ),
            ],
          ),
        ),
      );
    }

    return Container(
      margin: const EdgeInsets.only(bottom: 12),
      decoration: BoxDecoration(
        color: isDark ? const Color(0xFF1E293B) : Colors.white,
        borderRadius: BorderRadius.circular(16),
        border: Border.all(
          color: isOnline
              ? statusColor.withValues(alpha: 0.35)
              : (isDark ? const Color(0xFF334155) : const Color(0xFFE2E8F0)),
          width: isOnline ? 1.4 : 1.0,
        ),
        boxShadow: [
          BoxShadow(
            color: isOnline
                ? statusColor.withValues(alpha: 0.08)
                : Colors.black.withValues(alpha: isDark ? 0.2 : 0.04),
            blurRadius: 10,
            offset: const Offset(0, 3),
          ),
        ],
      ),
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            // Head: Nama & Badge Status
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      InkWell(
                        borderRadius: BorderRadius.circular(6),
                        onTap: () {
                          AppHaptics.selectionClick();
                          _showDeviceDetailDialog(d);
                        },
                        child: Text(
                          d.name.isNotEmpty ? d.name : d.deviceCode,
                          style: TextStyle(
                            fontWeight: FontWeight.bold,
                            fontSize: 16,
                            letterSpacing: -0.2,
                            color: isDark ? Colors.white : const Color(0xFF1E293B),
                          ),
                        ),
                      ),
                      const SizedBox(height: 2),
                      Text(
                        '#${d.id} · ${d.deviceCode}',
                        style: TextStyle(
                          fontSize: 12,
                          fontFamily: 'monospace',
                          color: Colors.grey.shade500,
                        ),
                      ),
                      if (d.ownerName != null) ...[
                        const SizedBox(height: 2),
                        Row(
                          children: [
                            const Icon(Icons.person, size: 12, color: Color(0xFF0284C7)),
                            const SizedBox(width: 4),
                            Text(
                              d.ownerName!,
                              style: const TextStyle(
                                fontSize: 11,
                                fontWeight: FontWeight.w600,
                                color: Color(0xFF0284C7),
                              ),
                            ),
                          ],
                        ),
                      ]
                    ],
                  ),
                ),
                Container(
                  padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                  decoration: BoxDecoration(
                    color: statusColor.withValues(alpha: 0.12),
                    borderRadius: BorderRadius.circular(6),
                    border: Border.all(color: statusColor.withValues(alpha: 0.3)),
                  ),
                  child: Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Container(
                        width: 6,
                        height: 6,
                        decoration: BoxDecoration(shape: BoxShape.circle, color: statusColor),
                      ),
                      const SizedBox(width: 6),
                      Text(
                        statusText,
                        style: TextStyle(
                          fontSize: 11,
                          fontWeight: FontWeight.bold,
                          color: statusColor,
                        ),
                      ),
                    ],
                  ),
                ),
              ],
            ),
            const Divider(height: 18),

            // Meta Info: Nomor HP, Last Active, Ringkasan Pesan/Rules
            Row(
              children: [
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        'devices.wa_number'.tr(),
                        style: TextStyle(fontSize: 10, color: Colors.grey.shade500),
                      ),
                      Text(
                        d.phoneNumber != null && d.phoneNumber!.isNotEmpty
                            ? (d.prettyPhone ?? d.phoneNumber!)
                            : 'devices.not_set'.tr(),
                        style: TextStyle(
                          fontSize: 12,
                          fontFamily: 'monospace',
                          fontWeight: FontWeight.w600,
                          color: d.phoneNumber != null ? null : Colors.grey.shade400,
                        ),
                      ),
                    ],
                  ),
                ),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        'devices.activity'.tr(),
                        style: TextStyle(fontSize: 10, color: Colors.grey.shade500),
                      ),
                      Text(
                        'devices.activity_summary'.tr(args: ['${d.activeReplies}', '${d.messageCount}']),
                        style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w500),
                      ),
                    ],
                  ),
                ),
              ],
            ),

            if (d.gatewayStatusNote != null && d.gatewayStatusNote!.isNotEmpty) ...[
              const SizedBox(height: 8),
              Container(
                width: double.infinity,
                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                decoration: BoxDecoration(
                  color: isDark ? const Color(0xFF0F172A) : const Color(0xFFF1F5F9),
                  borderRadius: BorderRadius.circular(6),
                ),
                child: Text(
                  d.gatewayStatusNote!,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(fontSize: 11, color: Colors.grey.shade600),
                ),
              ),
            ],
            const SizedBox(height: 12),

            // ACTION BUTTONS (Mirip di Web: QR jika offline, Detail, Edit, Ubah ID, Restart, Hapus)
            SingleChildScrollView(
              scrollDirection: Axis.horizontal,
              child: Row(
                children: [
                  // Tombol QR / Pairing hanya tampil jika perangkat belum terhubung (offline/disconnected)
                  if (!isOnline) ...[
                    AppBouncingButton(
                      onPressed: () {
                        AppHaptics.selectionClick();
                        _openConnectModal(d);
                      },
                      child: Container(
                        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                        decoration: BoxDecoration(
                          color: const Color(0xFF2563EB),
                          borderRadius: BorderRadius.circular(8),
                          boxShadow: [
                            BoxShadow(
                              color: const Color(0xFF2563EB).withValues(alpha: 0.35),
                              blurRadius: 6,
                              offset: const Offset(0, 2),
                            ),
                          ],
                        ),
                        child: Row(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            const Icon(
                              Icons.qr_code_scanner,
                              size: 14,
                              color: Colors.white,
                            ),
                            const SizedBox(width: 6),
                            Text(
                              'devices.btn_pairing'.tr(),
                              style: const TextStyle(
                                fontSize: 11,
                                fontWeight: FontWeight.bold,
                                color: Colors.white,
                              ),
                            ),
                          ],
                        ),
                      ),
                    ),
                    const SizedBox(width: 6),
                  ],

                  _buildOutlineActionBtn(
                    label: 'devices.btn_detail'.tr(),
                    icon: Icons.search,
                    onTap: () => _showDeviceDetailDialog(d),
                  ),
                  const SizedBox(width: 6),

                  _buildOutlineActionBtn(
                    label: 'devices.btn_edit'.tr(),
                    icon: Icons.edit_outlined,
                    onTap: () => _showEditDeviceDialog(d),
                  ),
                  const SizedBox(width: 6),

                  _buildOutlineActionBtn(
                    label: 'devices.btn_change_id'.tr(),
                    icon: Icons.tag,
                    onTap: () => _showChangeIdDialog(d),
                  ),
                  const SizedBox(width: 6),

                  _buildOutlineActionBtn(
                    label: 'devices.btn_restart'.tr(),
                    icon: Icons.refresh,
                    onTap: () => _confirmRestart(d),
                  ),
                  const SizedBox(width: 6),

                  _buildOutlineActionBtn(
                    label: 'devices.btn_delete'.tr(),
                    icon: Icons.delete_outline,
                    color: const Color(0xFFEF4444),
                    onTap: () => _confirmDelete(d),
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildOutlineActionBtn({
    required String label,
    required IconData icon,
    required VoidCallback onTap,
    Color? color,
  }) {
    final isDark = Theme.of(context).brightness == Brightness.dark;
    final btnColor = color ?? (isDark ? Colors.grey.shade300 : const Color(0xFF334155));

    return AppBouncingButton(
      onPressed: onTap,
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 7),
        decoration: BoxDecoration(
          color: isDark ? const Color(0xFF1E293B) : Colors.white,
          borderRadius: BorderRadius.circular(8),
          border: Border.all(
            color: (color ?? (isDark ? Colors.grey.shade700 : Colors.grey.shade300)).withValues(alpha: 0.6),
          ),
          boxShadow: [
            BoxShadow(
              color: Colors.black.withValues(alpha: 0.02),
              blurRadius: 4,
              offset: const Offset(0, 1),
            )
          ],
        ),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(icon, size: 13, color: btnColor),
            const SizedBox(width: 4),
            Text(
              label,
              style: TextStyle(
                fontSize: 11,
                fontWeight: FontWeight.w600,
                color: btnColor,
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildEmptyState() {
    final isOperator = ApiService().currentUser?.role == 'operator';
    return Center(
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: 40),
        child: Column(
          children: [
            Icon(Icons.devices_other, size: 64, color: Colors.grey.shade400),
            const SizedBox(height: 12),
            Text(
              'devices.empty_title'.tr(),
              style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16),
            ),
            const SizedBox(height: 6),
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 32),
              child: Text(
                'devices.empty_desc'.tr(),
                textAlign: TextAlign.center,
                style: const TextStyle(fontSize: 12, color: Colors.grey),
              ),
            ),
            if (!isOperator) ...[
              const SizedBox(height: 16),
              ElevatedButton.icon(
                onPressed: _showAddDeviceDialog,
                icon: const Icon(Icons.add),
                label: Text('devices.create_device_now'.tr()),
                style: ElevatedButton.styleFrom(
                  backgroundColor: const Color(0xFF2563EB),
                  foregroundColor: Colors.white,
                ),
              ),
            ],
          ],
        ),
      ),
    );
  }

  // ===========================================================================
  // FITUR UTAMA: MODAL QR & "LINK WITH PHONE NUMBER INSTEAD" (PAIRING CODE)
  // ===========================================================================
  void _openConnectModal(DeviceModel device) {
    showModalBottomSheet(
      context: context,
      useRootNavigator: true,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (ctx) => _ConnectDeviceSheet(
        device: device,
        onConnected: () {
          _loadDevices();
        },
      ),
    ).then((_) => _loadDevices());
  }

  // --- DIALOG: TAMBAH DEVICE ---
  void _showAddDeviceDialog() {
    final nameCtrl = TextEditingController();
    final phoneCtrl = TextEditingController();
    final codeCtrl = TextEditingController(text: 'device_${DateTime.now().millisecondsSinceEpoch}');
    final idCtrl = TextEditingController();

    showDialog(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text('devices.create_modal_title'.tr(), style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16)),
        content: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              TextField(
                controller: nameCtrl,
                decoration: InputDecoration(
                  labelText: 'devices.display_name_label'.tr(),
                  hintText: 'devices.display_name_hint'.tr(),
                ),
              ),
              const SizedBox(height: 12),
              TextField(
                controller: codeCtrl,
                decoration: InputDecoration(
                  labelText: 'devices.device_code_label'.tr(),
                  hintText: 'devices.device_code_hint'.tr(),
                ),
              ),
              const SizedBox(height: 12),
              TextField(
                controller: phoneCtrl,
                keyboardType: TextInputType.phone,
                decoration: InputDecoration(
                  labelText: 'devices.wa_number_optional'.tr(),
                  hintText: '628123456789',
                ),
              ),
              const SizedBox(height: 12),
              TextField(
                controller: idCtrl,
                keyboardType: TextInputType.number,
                decoration: InputDecoration(
                  labelText: 'devices.wanted_id_label'.tr(),
                  hintText: 'devices.wanted_id_hint'.tr(),
                ),
              ),
            ],
          ),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(ctx),
            child: Text('common.cancel'.tr()),
          ),
          ElevatedButton(
            onPressed: () async {
              if (nameCtrl.text.trim().isEmpty) {
                ScaffoldMessenger.of(context).showSnackBar(
                  SnackBar(content: Text('devices.err_name_required'.tr())),
                );
                return;
              }
              Navigator.pop(ctx);
              final res = await context.read<DeviceProvider>().createDevice(
                deviceCode: codeCtrl.text.trim(),
                name: nameCtrl.text.trim(),
                phoneNumber: phoneCtrl.text.trim().isEmpty ? null : phoneCtrl.text.trim(),
                deviceId: idCtrl.text.trim().isEmpty ? null : idCtrl.text.trim(),
              );
              if (!mounted) return;
              if (res['ok'] == true) {
                ScaffoldMessenger.of(context).showSnackBar(
                  SnackBar(content: Text('devices.device_created_success'.tr())),
                );
              } else {
                ScaffoldMessenger.of(context).showSnackBar(
                  SnackBar(content: Text(res['error'] ?? 'devices.err_create_device'.tr())),
                );
              }
            },
            child: Text('common.save'.tr()),
          ),
        ],
      ),
    );
  }

  // --- DIALOG: EDIT DEVICE ---
  void _showEditDeviceDialog(DeviceModel d) {
    final nameCtrl = TextEditingController(text: d.name);
    final phoneCtrl = TextEditingController(text: d.phoneNumber ?? '');
    final codeCtrl = TextEditingController(text: d.deviceCode);
    final notesCtrl = TextEditingController(text: d.notes ?? '');

    showDialog(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text('devices.edit_modal_title'.tr(args: ['${d.id}']), style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16)),
        content: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              TextField(
                controller: nameCtrl,
                decoration: InputDecoration(labelText: 'devices.display_name_label'.tr()),
              ),
              const SizedBox(height: 12),
              TextField(
                controller: codeCtrl,
                decoration: InputDecoration(labelText: 'devices.device_code_label'.tr()),
              ),
              const SizedBox(height: 12),
              TextField(
                controller: phoneCtrl,
                keyboardType: TextInputType.phone,
                decoration: InputDecoration(labelText: 'devices.wa_number'.tr()),
              ),
              const SizedBox(height: 12),
              TextField(
                controller: notesCtrl,
                maxLines: 2,
                decoration: InputDecoration(labelText: 'devices.notes_label'.tr()),
              ),
            ],
          ),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx), child: Text('common.cancel'.tr())),
          ElevatedButton(
            onPressed: () async {
              Navigator.pop(ctx);
              final res = await context.read<DeviceProvider>().updateDevice(
                d.id,
                name: nameCtrl.text.trim(),
                deviceCode: codeCtrl.text.trim(),
                phoneNumber: phoneCtrl.text.trim(),
                notes: notesCtrl.text.trim(),
              );
              if (!mounted) return;
              if (res['ok'] == true) {
                ScaffoldMessenger.of(context).showSnackBar(
                  SnackBar(content: Text('devices.device_updated_success'.tr())),
                );
              } else {
                ScaffoldMessenger.of(context).showSnackBar(
                  SnackBar(content: Text(res['error'] ?? 'devices.err_update_device'.tr())),
                );
              }
            },
            child: Text('common.save'.tr()),
          ),
        ],
      ),
    );
  }

  // --- DIALOG: UBAH ID (PRIMARY KEY) ---
  void _showChangeIdDialog(DeviceModel d) {
    final idCtrl = TextEditingController(text: d.id.toString());
    showDialog(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text('devices.change_id_title'.tr(), style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16)),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text('devices.current_id'.tr(args: ['${d.id}']), style: const TextStyle(fontWeight: FontWeight.bold)),
            const SizedBox(height: 6),
            Text(
              'devices.change_id_note'.tr(),
              style: const TextStyle(fontSize: 12, color: Colors.grey),
            ),
            const SizedBox(height: 12),
            TextField(
              controller: idCtrl,
              keyboardType: TextInputType.number,
              decoration: InputDecoration(
                labelText: 'devices.new_id_label'.tr(),
                hintText: 'devices.new_id_hint'.tr(),
              ),
            ),
          ],
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx), child: Text('common.cancel'.tr())),
          ElevatedButton(
            onPressed: () async {
              final newId = idCtrl.text.trim();
              if (newId.isEmpty || int.tryParse(newId) == null) {
                ScaffoldMessenger.of(context).showSnackBar(
                  SnackBar(content: Text('devices.err_id_positive_int'.tr())),
                );
                return;
              }
              Navigator.pop(ctx);
              final res = await context.read<DeviceProvider>().updateDeviceId(d.id, newId);
              if (!mounted) return;
              if (res['ok'] == true) {
                ScaffoldMessenger.of(context).showSnackBar(
                  SnackBar(content: Text('devices.change_id_success'.tr(args: [newId]))),
                );
              } else {
                ScaffoldMessenger.of(context).showSnackBar(
                  SnackBar(content: Text(res['error'] ?? 'devices.err_change_id'.tr())),
                );
              }
            },
            child: Text('devices.change_id_btn'.tr()),
          ),
        ],
      ),
    );
  }

  // --- DIALOG: DETAIL LENGKAP ---
  void _showDeviceDetailDialog(DeviceModel d) {
    showDialog(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text(d.name.isNotEmpty ? d.name : d.deviceCode, style: const TextStyle(fontWeight: FontWeight.bold)),
        content: SingleChildScrollView(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            mainAxisSize: MainAxisSize.min,
            children: [
              _detailRow('Device ID', '#${d.id}'),
              _detailRow('devices.device_code_label'.tr(), d.deviceCode),
              _detailRow('common.status'.tr(), d.status),
              _detailRow('devices.wa_number'.tr(), d.phoneNumber ?? '-'),
              _detailRow('devices.last_active'.tr(), d.lastSeenAt ?? 'devices.never_active'.tr()),
              _detailRow('overview.total'.tr(), 'devices.total_messages_count'.tr(args: ['${d.messageCount}'])),
              _detailRow('devices.activity'.tr(), 'devices.auto_replies_count'.tr(args: ['${d.activeReplies}'])),
              if (d.gatewayStatusNote != null) _detailRow('devices.gateway_note'.tr(), d.gatewayStatusNote!),
              if (d.notes != null) _detailRow('devices.additional_notes'.tr(), d.notes!),
            ],
          ),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx), child: Text('common.close'.tr())),
        ],
      ),
    );
  }

  Widget _detailRow(String title, String value) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 8),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(title, style: const TextStyle(fontSize: 11, color: Colors.grey)),
          Text(value, style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w600)),
        ],
      ),
    );
  }

  // --- RESTART CONFIRMATION ---
  void _confirmRestart(DeviceModel d) {
    showDialog(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text('devices.restart_title'.tr()),
        content: Text('devices.restart_desc'.tr(args: [d.name])),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx), child: Text('common.cancel'.tr())),
          ElevatedButton(
            onPressed: () async {
              Navigator.pop(ctx);
              final res = await context.read<DeviceProvider>().restartDevice(d.id);
              if (!mounted) return;
              if (res['ok'] == true) {
                ScaffoldMessenger.of(context).showSnackBar(
                  SnackBar(content: Text('devices.restart_scheduled'.tr())),
                );
              } else {
                ScaffoldMessenger.of(context).showSnackBar(
                  SnackBar(content: Text(res['error'] ?? 'devices.err_restart'.tr())),
                );
              }
            },
            child: Text('devices.btn_restart'.tr()),
          ),
        ],
      ),
    );
  }

  // --- DELETE CONFIRMATION ---
  void _confirmDelete(DeviceModel d) {
    showDialog(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text('devices.delete_device_title'.tr()),
        content: Text('devices.delete_device_desc'.tr(args: [d.name, '${d.id}'])),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx), child: Text('common.cancel'.tr())),
          ElevatedButton(
            style: ElevatedButton.styleFrom(backgroundColor: const Color(0xFFEF4444)),
            onPressed: () async {
              Navigator.pop(ctx);
              final res = await context.read<DeviceProvider>().deleteDevice(d.id);
              if (!mounted) return;
              if (res['ok'] == true) {
                AppNotification.showSuccess(context, 'devices.device_deleted_success'.tr());
              } else {
                AppNotification.showError(context, res['error'] ?? 'devices.err_delete_device'.tr());
              }
            },
            child: Text('common.delete'.tr(), style: const TextStyle(color: Colors.white)),
          ),
        ],
      ),
    );
  }
}

// =============================================================================
// MODAL BOTTOM SHEET: SCAN QR (UTAMA) & "LINK WITH PHONE NUMBER INSTEAD" (OPSIONAL)
// =============================================================================
class _ConnectDeviceSheet extends StatefulWidget {
  final DeviceModel device;
  final VoidCallback? onConnected;
  const _ConnectDeviceSheet({required this.device, this.onConnected});

  @override
  State<_ConnectDeviceSheet> createState() => _ConnectDeviceSheetState();
}

class _ConnectDeviceSheetState extends State<_ConnectDeviceSheet> with TickerProviderStateMixin {
  late TabController _tabController;
  Timer? _qrPollTimer;

  // State Tab QR
  bool _isQrLoading = true;
  String? _qrImageBase64;
  String? _qrStatus;
  String? _qrNote;
  String? _qrError;

  Timer? _pairingPollTimer;

  // State Tab Pairing Code
  final TextEditingController _phoneCtrl = TextEditingController();
  bool _isPairingLoading = false;
  String? _pairingCode;
  String? _pairingError;
  bool _hasNotifiedConnected = false;

  late AnimationController _pulseController;
  late Animation<double> _pulseScaleAnimation;
  late AnimationController _successController;
  late Animation<double> _successScaleAnimation;

  @override
  void initState() {
    super.initState();
    _tabController = TabController(length: 2, vsync: this);
    _phoneCtrl.text = widget.device.phoneNumber ?? '';

    _pulseController = AnimationController(
      vsync: this,
      duration: const Duration(milliseconds: 1400),
    )..repeat(reverse: true);
    _pulseScaleAnimation = Tween<double>(begin: 0.97, end: 1.03).animate(
      CurvedAnimation(parent: _pulseController, curve: Curves.easeInOut),
    );

    _successController = AnimationController(
      vsync: this,
      duration: const Duration(milliseconds: 600),
    );
    _successScaleAnimation = CurvedAnimation(
      parent: _successController,
      curve: Curves.elasticOut,
    );

    _loadQr();
    _startQrPolling();
  }

  @override
  void dispose() {
    _qrPollTimer?.cancel();
    _pairingPollTimer?.cancel();
    _pulseController.dispose();
    _successController.dispose();
    _tabController.dispose();
    _phoneCtrl.dispose();
    super.dispose();
  }

  void _onDeviceConnected() {
    if (_hasNotifiedConnected) return;
    _hasNotifiedConnected = true;
    _successController.forward(from: 0.0);
    AppHaptics.success();

    if (mounted) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Row(
            children: [
              const Icon(Icons.check_circle, color: Colors.white, size: 20),
              const SizedBox(width: 10),
              Expanded(
                child: Text(
                  'Perangkat ${widget.device.name} berhasil terhubung ke WhatsApp!',
                  style: const TextStyle(fontWeight: FontWeight.bold),
                ),
              ),
            ],
          ),
          backgroundColor: const Color(0xFF10B981),
          behavior: SnackBarBehavior.floating,
          duration: const Duration(seconds: 4),
        ),
      );
    }
    widget.onConnected?.call();
  }

  void _startQrPolling() {
    _qrPollTimer?.cancel();
    _qrPollTimer = Timer.periodic(const Duration(seconds: 3), (_) {
      if (mounted) {
        _loadQr(silent: true);
      }
    });
  }

  Future<void> _loadQr({bool silent = false}) async {
    if (!silent) setState(() => _isQrLoading = true);
    final res = await ApiService().getDeviceQr(widget.device.id);
    if (!mounted) return;

    if (res['ok'] == true) {
      final data = res['data'];
      final newStatus = data['status'];
      setState(() {
        _qrImageBase64 = data['qr'];
        _qrStatus = newStatus;
        _qrNote = data['note']?.toString();
        _qrError = null;
        _isQrLoading = false;
      });
      if (newStatus == 'connected') {
        _onDeviceConnected();
      }
    } else {
      setState(() {
        _qrError = res['error'];
        _isQrLoading = false;
      });
    }
  }

  Future<void> _requestPairingCode() async {
    final phone = _phoneCtrl.text.trim();
    if (phone.isEmpty) {
      setState(() => _pairingError = 'Masukkan nomor WhatsApp terlebih dahulu');
      return;
    }

    setState(() {
      _isPairingLoading = true;
      _pairingError = null;
    });

    final res = await ApiService().requestPairingCode(widget.device.id, phone);
    if (!mounted) return;

    if (res['ok'] == true) {
      final initialCode = res['code'];
      if (initialCode != null && initialCode.toString().isNotEmpty) {
        setState(() {
          _pairingCode = initialCode.toString();
          _isPairingLoading = false;
        });
      } else {
        // Polling kode pairing dari backend selama beberapa detik
        int attempts = 0;
        _pairingPollTimer?.cancel();
        _pairingPollTimer = Timer.periodic(const Duration(seconds: 2), (timer) async {
          attempts++;
          final check = await ApiService().getPairingCode(widget.device.id);
          if (!mounted) {
            timer.cancel();
            return;
          }
          if (check['ok'] == true && check['data']?['code'] != null) {
            timer.cancel();
            setState(() {
              _pairingCode = check['data']['code'].toString();
              _isPairingLoading = false;
            });
          } else if (check['ok'] == true &&
              check['data']?['error'] != null &&
              check['data']['error'].toString().trim().isNotEmpty) {
            timer.cancel();
            setState(() {
              _isPairingLoading = false;
              _pairingError = check['data']['error'].toString();
            });
          } else if (attempts >= 20) {
            timer.cancel();
            final note = check['data']?['note']?.toString();
            setState(() {
              _isPairingLoading = false;
              _pairingError = (note != null && note.isNotEmpty)
                  ? '${'devices.pairing_timeout'.tr()}\n($note)'
                  : 'devices.pairing_timeout'.tr();
            });
          }
        });
      }
    } else {
      setState(() {
        _pairingError = res['error'] ?? 'Gagal membuat kode pairing';
        _isPairingLoading = false;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final isDark = Theme.of(context).brightness == Brightness.dark;

    return Container(
      height: MediaQuery.of(context).size.height * 0.88,
      decoration: BoxDecoration(
        color: isDark ? const Color(0xFF1E293B) : Colors.white,
        borderRadius: const BorderRadius.vertical(top: Radius.circular(20)),
      ),
      child: Column(
        children: [
          // Drag Handle
          const SizedBox(height: 10),
          Container(
            width: 40,
            height: 4,
            decoration: BoxDecoration(
              color: Colors.grey.shade400,
              borderRadius: BorderRadius.circular(2),
            ),
          ),
          const SizedBox(height: 12),

          // Title & Device Info
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 20),
            child: Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      'Tautkan ${widget.device.name}',
                      style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 17),
                    ),
                    Text(
                      '#${widget.device.id} · ${widget.device.deviceCode}',
                      style: TextStyle(fontSize: 12, color: Colors.grey.shade500),
                    ),
                  ],
                ),
                IconButton(
                  icon: const Icon(Icons.close),
                  onPressed: () => Navigator.pop(context),
                ),
              ],
            ),
          ),
          const SizedBox(height: 8),

          // TAB BAR: KODE PAIRING 8 DIGIT (UTAMA DI HP - CUKUP 1 HP) & SCAN QR (2 HP / LAPTOP)
          Container(
            margin: const EdgeInsets.symmetric(horizontal: 20),
            decoration: BoxDecoration(
              color: isDark ? const Color(0xFF0F172A) : const Color(0xFFF1F5F9),
              borderRadius: BorderRadius.circular(10),
            ),
            child: TabBar(
              controller: _tabController,
              indicatorSize: TabBarIndicatorSize.tab,
              indicator: BoxDecoration(
                color: const Color(0xFF15803D),
                borderRadius: BorderRadius.circular(10),
              ),
              labelColor: Colors.white,
              unselectedLabelColor: isDark ? Colors.grey.shade400 : Colors.grey.shade600,
              labelStyle: const TextStyle(fontWeight: FontWeight.bold, fontSize: 13),
              tabs: [
                Tab(
                  icon: const Icon(Icons.pin, size: 18),
                  text: 'devices.link_number_tab'.tr(),
                ),
                Tab(
                  icon: const Icon(Icons.qr_code, size: 18),
                  text: 'devices.scan_qr_tab'.tr(),
                ),
              ],
            ),
          ),
          const SizedBox(height: 12),

          // TAB CONTENT (Default Tab 0 = Pairing Code 1 HP, Tab 1 = Scan QR)
          Expanded(
            child: TabBarView(
              controller: _tabController,
              children: [
                _buildPairingCodeTab(isDark),
                _buildQrTab(isDark),
              ],
            ),
          ),
        ],
      ),
    );
  }

  // --- TAB 1: SCAN QR (UTAMA) ---
  Widget _buildQrTab(bool isDark) {
    if (_isQrLoading) {
      return Center(
        child: Column(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            const CircularProgressIndicator(),
            const SizedBox(height: 14),
            Text('devices.loading_qr'.tr()),
          ],
        ),
      );
    }

    if (_qrError != null) {
      return Center(
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: Column(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              const Icon(Icons.error_outline, size: 48, color: Colors.amber),
              const SizedBox(height: 12),
              Text(
                _qrError!,
                textAlign: TextAlign.center,
                style: const TextStyle(fontWeight: FontWeight.bold),
              ),
              const SizedBox(height: 16),
              ElevatedButton.icon(
                onPressed: () => _loadQr(),
                icon: const Icon(Icons.refresh),
                label: Text('devices.retry'.tr()),
              ),
            ],
          ),
        ),
      );
    }

    if (_qrStatus == 'connected') {
      return Center(
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: Column(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              ScaleTransition(
                scale: _successScaleAnimation,
                child: Container(
                  padding: const EdgeInsets.all(20),
                  decoration: BoxDecoration(
                    color: const Color(0xFF10B981).withValues(alpha: 0.15),
                    shape: BoxShape.circle,
                  ),
                  child: const Icon(Icons.check_circle, size: 72, color: Color(0xFF10B981)),
                ),
              ),
              const SizedBox(height: 18),
              Text(
                'devices.connected_title'.tr(),
                style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 19),
              ),
              const SizedBox(height: 8),
              Text(
                'devices.connected_desc'.tr(),
                textAlign: TextAlign.center,
                style: const TextStyle(color: Colors.grey, fontSize: 13),
              ),
              const SizedBox(height: 24),
              ElevatedButton.icon(
                onPressed: () => Navigator.pop(context),
                icon: const Icon(Icons.done),
                label: Text('devices.done_close'.tr()),
                style: ElevatedButton.styleFrom(
                  backgroundColor: const Color(0xFF10B981),
                  foregroundColor: Colors.white,
                  padding: const EdgeInsets.symmetric(horizontal: 24, vertical: 12),
                  shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                ),
              ),
            ],
          ),
        ),
      );
    }

    return SingleChildScrollView(
      padding: const EdgeInsets.symmetric(horizontal: 24, vertical: 12),
      child: Column(
        children: [
          // Kotak QR Image
          Container(
            padding: const EdgeInsets.all(16),
            decoration: BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.circular(16),
              boxShadow: [
                BoxShadow(
                  color: Colors.black.withValues(alpha: 0.08),
                  blurRadius: 16,
                  offset: const Offset(0, 4),
                ),
              ],
            ),
            child: _qrImageBase64 != null
                ? Image.memory(
                    base64Decode(_qrImageBase64!.split(',').last),
                    width: 220,
                    height: 220,
                    fit: BoxFit.contain,
                  )
                : Container(
                    width: 220,
                    height: 220,
                    color: Colors.grey.shade100,
                    child: Center(
                      child: Column(
                        mainAxisAlignment: MainAxisAlignment.center,
                        children: [
                          const CircularProgressIndicator(strokeWidth: 2),
                          const SizedBox(height: 10),
                          Text('devices.waiting_qr'.tr(), style: const TextStyle(fontSize: 12, color: Colors.black87)),
                        ],
                      ),
                    ),
                  ),
          ),
          const SizedBox(height: 16),

          // Status & Auto Refresh Indicator
          Row(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              Container(
                width: 8,
                height: 8,
                decoration: const BoxDecoration(shape: BoxShape.circle, color: Color(0xFFF59E0B)),
              ),
              const SizedBox(width: 6),
              Text(
                'devices.qr_status_text'.tr(args: [_qrStatus ?? 'devices.waiting_scan'.tr()]),
                style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600),
              ),
            ],
          ),
          if (_qrNote != null && _qrNote!.isNotEmpty) ...[
            const SizedBox(height: 6),
            Text(
              _qrNote!,
              textAlign: TextAlign.center,
              style: TextStyle(fontSize: 11.5, color: Colors.amber.shade700, fontWeight: FontWeight.w600),
            ),
          ],
          const SizedBox(height: 16),

          // Panduan Scan di HP
          Container(
            padding: const EdgeInsets.all(12),
            decoration: BoxDecoration(
              color: isDark ? const Color(0xFF0F172A) : const Color(0xFFF8FAFC),
              borderRadius: BorderRadius.circular(10),
              border: Border.all(color: Colors.grey.withValues(alpha: 0.2)),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  children: [
                    const Icon(Icons.info_outline, size: 16, color: Color(0xFF2563EB)),
                    const SizedBox(width: 6),
                    Text('devices.scan_guide_title'.tr(), style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 13)),
                  ],
                ),
                const SizedBox(height: 6),
                Text(
                  'devices.scan_guide_steps'.tr(),
                  style: const TextStyle(fontSize: 12, height: 1.4),
                ),
              ],
            ),
          ),
          const SizedBox(height: 14),

          // Switch Hint
          TextButton.icon(
            onPressed: () {
              _tabController.animateTo(0);
            },
            icon: const Icon(Icons.phone_android, size: 16),
            label: Text('devices.same_phone_hint'.tr()),
          ),
        ],
      ),
    );
  }

  // --- TAB 2: LINK WITH NUMBER INSTEAD (PAIRING CODE 8 DIGIT) ---
  Widget _buildPairingCodeTab(bool isDark) {
    return SingleChildScrollView(
      padding: const EdgeInsets.symmetric(horizontal: 24, vertical: 12),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          // INFO BOX KELAYAKAN 1 HP & 1 NOMOR
          Container(
            padding: const EdgeInsets.all(12),
            decoration: BoxDecoration(
              color: const Color(0xFF0284C7).withValues(alpha: 0.1),
              borderRadius: BorderRadius.circular(10),
              border: Border.all(color: const Color(0xFF0284C7).withValues(alpha: 0.3)),
            ),
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Icon(Icons.tips_and_updates, color: Color(0xFF0284C7), size: 20),
                const SizedBox(width: 10),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        'devices.single_phone_fit'.tr(),
                        style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 13, color: Color(0xFF0284C7)),
                      ),
                      const SizedBox(height: 4),
                      Text(
                        'devices.single_phone_desc'.tr(),
                        style: const TextStyle(fontSize: 12, height: 1.35),
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
          const SizedBox(height: 16),

          // Input Nomor WhatsApp
          Text(
            'devices.phone_account_label'.tr(),
            style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 13),
          ),
          const SizedBox(height: 6),
          TextField(
            controller: _phoneCtrl,
            enabled: !_isPairingLoading,
            keyboardType: TextInputType.phone,
            decoration: InputDecoration(
              hintText: 'devices.phone_account_hint'.tr(),
              prefixIcon: const Icon(Icons.phone, size: 20),
              border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
              isDense: true,
            ),
          ),
          const SizedBox(height: 12),

          ElevatedButton.icon(
            onPressed: (_isPairingLoading || _pairingCode != null) ? null : _requestPairingCode,
            icon: _isPairingLoading
                ? const SizedBox(
                    width: 16,
                    height: 16,
                    child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
                  )
                : Icon(_pairingCode != null ? Icons.check_circle : Icons.key, size: 18),
            label: Text(
              _isPairingLoading
                  ? 'devices.connecting_wa'.tr()
                  : (_pairingCode != null ? 'devices.code_retrieved'.tr() : 'devices.get_pairing_code'.tr()),
            ),
            style: ElevatedButton.styleFrom(
              backgroundColor: _pairingCode != null ? Colors.grey.shade600 : const Color(0xFF10B981),
              foregroundColor: Colors.white,
              disabledBackgroundColor: _isPairingLoading ? const Color(0xFF10B981).withValues(alpha: 0.6) : Colors.grey.shade400,
              disabledForegroundColor: Colors.white,
              padding: const EdgeInsets.symmetric(vertical: 12),
              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
            ),
          ),

          if (_isPairingLoading && _qrNote != null && _qrNote!.isNotEmpty) ...[
            const SizedBox(height: 8),
            Text(
              _qrNote!,
              textAlign: TextAlign.center,
              style: TextStyle(fontSize: 11.5, color: Colors.amber.shade700, fontWeight: FontWeight.w600),
            ),
          ],

          if (_pairingCode != null) ...[
            const SizedBox(height: 8),
            Center(
              child: TextButton.icon(
                onPressed: _isPairingLoading
                    ? null
                    : () {
                        setState(() {
                          _pairingCode = null;
                          _pairingError = null;
                        });
                      },
                icon: const Icon(Icons.refresh, size: 14),
                label: Text('devices.request_code_again'.tr(), style: const TextStyle(fontSize: 12)),
              ),
            ),
          ],

          if (_pairingError != null) ...[
            const SizedBox(height: 12),
            Container(
              padding: const EdgeInsets.all(10),
              decoration: BoxDecoration(
                color: Colors.red.withValues(alpha: 0.1),
                borderRadius: BorderRadius.circular(8),
              ),
              child: Text(
                _pairingError!,
                style: const TextStyle(color: Colors.red, fontSize: 12),
              ),
            ),
          ],

          // DISPLAY PAIRING CODE BOX
          if (_pairingCode != null) ...[
            const SizedBox(height: 16),
            ScaleTransition(
              scale: _pulseScaleAnimation,
              child: AnimatedContainer(
                duration: const Duration(milliseconds: 300),
                curve: Curves.easeOutCubic,
                padding: const EdgeInsets.all(16),
                decoration: BoxDecoration(
                  color: isDark ? const Color(0xFF0F172A) : const Color(0xFFF0FDF4),
                  borderRadius: BorderRadius.circular(14),
                  border: Border.all(color: const Color(0xFF10B981), width: 1.5),
                  boxShadow: [
                    BoxShadow(
                      color: const Color(0xFF10B981).withValues(alpha: 0.25),
                      blurRadius: 16,
                      offset: const Offset(0, 4),
                    ),
                  ],
                ),
                child: Column(
                  children: [
                    Row(
                      mainAxisAlignment: MainAxisAlignment.center,
                      children: [
                        Container(
                          width: 8,
                          height: 8,
                          decoration: const BoxDecoration(
                            shape: BoxShape.circle,
                            color: Color(0xFF10B981),
                          ),
                        ),
                        const SizedBox(width: 6),
                        Text(
                          'devices.pairing_code_active'.tr(),
                          style: const TextStyle(
                            fontSize: 11,
                            fontWeight: FontWeight.bold,
                            letterSpacing: 1,
                            color: Color(0xFF10B981),
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 10),
                    SelectableText(
                      _pairingCode!,
                      style: const TextStyle(
                        fontSize: 32,
                        fontWeight: FontWeight.w900,
                        letterSpacing: 6,
                        fontFamily: 'monospace',
                        color: Color(0xFF10B981),
                      ),
                    ),
                    const SizedBox(height: 12),
                    ElevatedButton.icon(
                      onPressed: () {
                        Clipboard.setData(ClipboardData(text: _pairingCode!));
                        ScaffoldMessenger.of(context).showSnackBar(
                          SnackBar(content: Text('devices.copy_code_success'.tr())),
                        );
                      },
                      icon: const Icon(Icons.copy, size: 16),
                      label: Text('devices.copy_code'.tr()),
                      style: ElevatedButton.styleFrom(
                        backgroundColor: isDark ? const Color(0xFF334155) : Colors.white,
                        foregroundColor: isDark ? Colors.white : Colors.black87,
                        elevation: 1,
                        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(8)),
                      ),
                    ),
                  ],
                ),
              ),
            ),
            const SizedBox(height: 16),

            // Panduan Memasukkan Kode di WA
            Container(
              padding: const EdgeInsets.all(12),
              decoration: BoxDecoration(
                color: isDark ? const Color(0xFF0F172A) : const Color(0xFFF8FAFC),
                borderRadius: BorderRadius.circular(10),
                border: Border.all(color: Colors.grey.withValues(alpha: 0.2)),
              ),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    children: [
                      const Icon(Icons.checklist, size: 16, color: Color(0xFF10B981)),
                      const SizedBox(width: 6),
                      Text('devices.code_guide_title'.tr(), style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 13)),
                    ],
                  ),
                  const SizedBox(height: 6),
                  Text(
                    'devices.code_guide_steps'.tr(),
                    style: const TextStyle(fontSize: 12, height: 1.4),
                  ),
                ],
              ),
            ),
          ],
        ],
      ),
    );
  }
}
