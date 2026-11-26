import 'dart:async';
import 'package:flutter/material.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:provider/provider.dart';
import '../core/router/shell_back.dart';
import '../core/theme/app_haptics.dart';
import '../core/widgets/app_notification.dart';
import '../core/widgets/folk_button.dart';
import '../core/widgets/no_device_required_screen.dart';
import '../models/models.dart';
import '../providers/device_provider.dart';
import '../services/api_service.dart';

/// WA Sender Screen
/// Mengadopsi Wireframe Desain Baru:
/// - Header: Back panah kiri, Tengah: Device pill selector dengan indikator status (Hijau=Connected, Merah=Disconnected), Kanan: Ikon Riwayat Pesan
/// - Body:
///   - Squircle Logo WA-Blast di tengah
///   - Salam Waktu ("Good Morning/Afternoon/Evening...") + Display Name pengguna
///   - Pill Tombol "Masukan Nomor" di tengah (Tap -> Dialog Squircle Input Nomor)
/// - Bottom Bar Chat:
///   - Kiri: Tombol Bulat Kontak (Tap -> Bottom Sheet Kontak tersimpan + Tambah Kontak Baru)
///   - Tengah: Input Teks Pesan (Ketik pesan yang ingin dikirim)
///   - Kanan: Tombol Bulat Kirim panah kanan (Kirim pesan via device yang aktif)
/// - Fitur Premium: Auto-refresh status device & kontak setiap 15 detik secara silent.
class SendMessageScreen extends StatefulWidget {
  const SendMessageScreen({super.key});

  @override
  State<SendMessageScreen> createState() => _SendMessageScreenState();
}

class _SendMessageScreenState extends State<SendMessageScreen> {
  final _toCtrl = TextEditingController();
  final _msgCtrl = TextEditingController();

  List<DeviceModel> _devices = [];
  List<ContactModel> _contacts = [];
  int? _deviceId;
  bool _sending = false;
  bool _loading = true;
  Timer? _autoRefreshTimer;

  @override
  void initState() {
    super.initState();
    _loadInitial();
    _startAutoRefresh();
  }

  @override
  void dispose() {
    _autoRefreshTimer?.cancel();
    _toCtrl.dispose();
    _msgCtrl.dispose();
    super.dispose();
  }

  void _startAutoRefresh() {
    _autoRefreshTimer?.cancel();
    _autoRefreshTimer = Timer.periodic(const Duration(seconds: 15), (_) {
      if (mounted) {
        _silentRefresh();
      }
    });
  }

  Future<void> _silentRefresh() async {
    try {
      final api = ApiService();
      final devices = await api.getDevices();
      final contacts = await api.getContacts();
      if (!mounted) return;
      setState(() {
        _devices = devices;
        _contacts = contacts;
        // Jika device yang dipilih sebelumnya terputus atau belum ada, pilih connected pertama
        if (_deviceId != null) {
          final cur = devices.where((d) => d.id == _deviceId).firstOrNull;
          if (cur == null || cur.status != 'connected') {
            final connected = devices.where((d) => d.status == 'connected');
            if (connected.isNotEmpty) {
              _deviceId = connected.first.id;
            }
          }
        } else {
          final connected = devices.where((d) => d.status == 'connected');
          if (connected.isNotEmpty) {
            _deviceId = connected.first.id;
          }
        }
      });
    } catch (_) {}
  }

  Future<void> _loadInitial() async {
    final api = ApiService();
    final devices = await api.getDevices();
    final contacts = await api.getContacts();
    if (!mounted) return;
    setState(() {
      _devices = devices;
      _contacts = contacts;
      _loading = false;
      final connected = devices.where((d) => d.status == 'connected');
      _deviceId = connected.isNotEmpty ? connected.first.id : (devices.isNotEmpty ? devices.first.id : null);
    });
  }

  DeviceModel? get _device => _devices.where((d) => d.id == _deviceId).firstOrNull;

  String get _greeting {
    final h = DateTime.now().hour;
    if (h < 11) return 'send.greet_morning'.tr();
    if (h < 15) return 'send.greet_noon'.tr();
    if (h < 18) return 'send.greet_afternoon'.tr();
    return 'send.greet_night'.tr();
  }

  void _toast(String msg, {bool isError = false}) {
    if (!mounted) return;
    if (isError) {
      AppNotification.showError(context, msg);
    } else {
      AppNotification.showInfo(context, msg);
    }
  }

  Future<void> _send() async {
    final to = _toCtrl.text.trim();
    final text = _msgCtrl.text.trim();
    final dev = _device;

    if (dev == null) {
      return _toast('send.select_device_first'.tr(), isError: true);
    }
    if (dev.status != 'connected') {
      return _toast('send.device_disconnected'.tr(), isError: true);
    }
    if (to.isEmpty) {
      return _toast('send.need_number'.tr(), isError: true);
    }
    if (text.isEmpty) {
      return _toast('send.need_message'.tr(), isError: true);
    }

    AppHaptics.mediumImpact();
    setState(() => _sending = true);

    final res = await ApiService().sendMessage(
      deviceCode: dev.deviceCode,
      to: to,
      text: text,
    );

    if (!mounted) return;
    setState(() => _sending = false);

    if (res['ok'] == true) {
      _msgCtrl.clear();
      AppNotification.showSuccess(context, 'send.sent'.tr());
    } else {
      _toast(res['error']?.toString() ?? 'send.failed'.tr(), isError: true);
    }
  }

  /// Dialog Gambar 3: Masukan Nomor
  Future<void> _openNumberInputDialog() async {
    AppHaptics.lightImpact();
    final tempCtrl = TextEditingController(text: _toCtrl.text);

    final result = await showDialog<String>(
      context: context,
      builder: (ctx) {
        final isDark = Theme.of(ctx).brightness == Brightness.dark;
        final primary = Theme.of(ctx).colorScheme.primary;

        return Center(
          child: Material(
            color: Colors.transparent,
            child: Container(
              width: MediaQuery.of(ctx).size.width * 0.88,
              padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 18),
              decoration: BoxDecoration(
                color: isDark ? const Color(0xFF1E293B) : Colors.white,
                borderRadius: BorderRadius.circular(24),
                border: Border.all(
                  color: isDark ? const Color(0xFF334155) : const Color(0xFFE2E8F0),
                  width: 1.5,
                ),
                boxShadow: [
                  BoxShadow(
                    color: Colors.black.withValues(alpha: 0.12),
                    blurRadius: 24,
                    offset: const Offset(0, 8),
                  ),
                ],
              ),
              child: Row(
                children: [
                  Expanded(
                    child: TextField(
                      controller: tempCtrl,
                      keyboardType: TextInputType.phone,
                      autofocus: true,
                      style: const TextStyle(
                        fontSize: 15,
                        fontWeight: FontWeight.w600,
                        letterSpacing: 0.5,
                      ),
                      decoration: InputDecoration(
                        filled: true,
                        fillColor: isDark ? const Color(0xFF0F172A) : const Color(0xFFF1F5F9),
                        hintText: 'send.input_number_hint'.tr(),
                        hintStyle: TextStyle(
                          fontSize: 13,
                          color: isDark ? Colors.grey.shade500 : Colors.grey.shade400,
                        ),
                        contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
                        isDense: true,
                        border: OutlineInputBorder(
                          borderRadius: BorderRadius.circular(16),
                          borderSide: BorderSide(
                            color: isDark ? const Color(0xFF334155) : const Color(0xFFCBD5E1),
                            width: 1.2,
                          ),
                        ),
                        enabledBorder: OutlineInputBorder(
                          borderRadius: BorderRadius.circular(16),
                          borderSide: BorderSide(
                            color: isDark ? const Color(0xFF334155) : const Color(0xFFCBD5E1),
                            width: 1.2,
                          ),
                        ),
                        focusedBorder: OutlineInputBorder(
                          borderRadius: BorderRadius.circular(16),
                          borderSide: BorderSide(
                            color: primary,
                            width: 1.8,
                          ),
                        ),
                      ),
                    ),
                  ),
                  const SizedBox(width: 12),
                  FolkButton(
                    onPressed: () {
                      AppHaptics.selectionClick();
                      Navigator.pop(ctx, tempCtrl.text.trim());
                    },
                    child: Container(
                      width: 48,
                      height: 48,
                      decoration: BoxDecoration(
                        color: primary,
                        shape: BoxShape.circle,
                        boxShadow: [
                          BoxShadow(
                            color: primary.withValues(alpha: 0.35),
                            blurRadius: 10,
                            offset: const Offset(0, 4),
                          ),
                        ],
                      ),
                      child: const Icon(
                        Icons.check_rounded,
                        color: Colors.white,
                        size: 24,
                      ),
                    ),
                  ),
                ],
              ),
            ),
          ),
        );
      },
    );

    if (result != null) {
      setState(() {
        _toCtrl.text = result;
      });
    }
  }

  /// Bottom Sheet Gambar 2: Kontak Tersimpan + Tambah Kontak
  Future<void> _openContactBottomSheet() async {
    AppHaptics.lightImpact();
    final picked = await showModalBottomSheet<ContactModel>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (_) => _ContactSheet(
        contacts: _contacts,
        onContactCreated: (newContact) {
          setState(() {
            _contacts.insert(0, newContact);
            _toCtrl.text = newContact.phoneNumber;
          });
        },
      ),
    );

    if (picked != null) {
      setState(() => _toCtrl.text = picked.phoneNumber);
    }
  }

  /// Modal Pilih Perangkat (Devices)
  Future<void> _pickDevice() async {
    AppHaptics.selectionClick();
    if (_devices.isEmpty) {
      return _toast('send.no_devices_registered'.tr(), isError: true);
    }

    final id = await showModalBottomSheet<int>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (ctx) {
        final isDark = Theme.of(ctx).brightness == Brightness.dark;
        return Container(
          constraints: BoxConstraints(
            maxHeight: MediaQuery.sizeOf(ctx).height * 0.75,
          ),
          padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 16),
          decoration: BoxDecoration(
            color: isDark ? const Color(0xFF1E293B) : Colors.white,
            borderRadius: const BorderRadius.vertical(top: Radius.circular(24)),
          ),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Center(
                child: Container(
                  width: 40,
                  height: 4,
                  decoration: BoxDecoration(
                    color: Colors.grey.shade400,
                    borderRadius: BorderRadius.circular(2),
                  ),
                ),
              ),
              const SizedBox(height: 16),
              Text(
                'send.pick_sender_device'.tr(),
                style: const TextStyle(fontSize: 17, fontWeight: FontWeight.bold),
              ),
              const SizedBox(height: 4),
              Text(
                'send.connected_device_hint'.tr(),
                style: TextStyle(fontSize: 12, color: Colors.grey.shade500),
              ),
              const SizedBox(height: 14),
              Flexible(
                child: ListView.builder(
                  shrinkWrap: true,
                  itemCount: _devices.length,
                  itemBuilder: (_, i) {
                  final d = _devices[i];
                  final isConn = d.status == 'connected';
                  final isSelected = d.id == _deviceId;

                  return Container(
                    margin: const EdgeInsets.only(bottom: 8),
                    decoration: BoxDecoration(
                      color: isDark ? const Color(0xFF0F172A) : const Color(0xFFF8FAFC),
                      borderRadius: BorderRadius.circular(14),
                      border: Border.all(
                        color: isSelected
                            ? Theme.of(ctx).colorScheme.primary
                            : (isDark ? const Color(0xFF334155) : const Color(0xFFE2E8F0)),
                        width: isSelected ? 1.5 : 1.0,
                      ),
                    ),
                    child: ListTile(
                      enabled: isConn,
                      leading: Icon(
                        Icons.circle,
                        size: 14,
                        color: isConn ? const Color(0xFF10B981) : const Color(0xFFEF4444),
                      ),
                      title: Text(
                        d.name,
                        style: TextStyle(
                          fontWeight: FontWeight.w700,
                          color: isConn ? null : Colors.grey,
                        ),
                      ),
                      subtitle: Text(
                        '${d.deviceCode} · ${isConn ? 'Connected' : 'Disconnected'}',
                        style: TextStyle(fontSize: 12, color: isConn ? const Color(0xFF10B981) : Colors.grey),
                      ),
                      trailing: isSelected
                          ? Icon(Icons.check_circle_rounded, color: Theme.of(ctx).colorScheme.primary)
                          : null,
                      onTap: isConn ? () => Navigator.pop(ctx, d.id) : null,
                    ),
                  );
                },
              ),
              ),
              const SizedBox(height: 8),
            ],
          ),
        );
      },
    );

    if (id != null) {
      setState(() => _deviceId = id);
    }
  }

  Future<void> _openHistory() async {
    AppHaptics.lightImpact();
    await showDialog<void>(context: context, builder: (_) => const _HistoryDialog());
  }

  @override
  Widget build(BuildContext context) {
    final primary = Theme.of(context).colorScheme.primary;
    final isDark = Theme.of(context).brightness == Brightness.dark;
    final deviceProv = context.watch<DeviceProvider>();
    final hasDevices = _devices.isNotEmpty || deviceProv.rawDevices.isNotEmpty;

    if (hasDevices && _devices.isEmpty && !_loading) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (mounted) _loadInitial();
      });
    }

    final dev = _device;
    final isDevConnected = dev?.status == 'connected';
    final user = ApiService().currentUser;
    final userName = user != null && user.fullName.isNotEmpty ? user.fullName : (user?.username ?? 'Partner');

    return Scaffold(
      backgroundColor: isDark ? const Color(0xFF0B132B) : const Color(0xFFFAFCFF),
      appBar: AppBar(
        backgroundColor: Colors.transparent,
        elevation: 0,
        automaticallyImplyLeading: false,
        leading: IconButton(
          icon: const Icon(Icons.arrow_back),
          tooltip: 'common.back'.tr(),
          onPressed: () => shellBack(context),
        ),
        actions: [
          Padding(
            padding: const EdgeInsets.only(right: 8),
            child: InkWell(
              borderRadius: BorderRadius.circular(8),
              onTap: _openHistory,
              child: Padding(
                padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 4),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  mainAxisAlignment: MainAxisAlignment.center,
                  children: [
                    const Icon(Icons.history_rounded, size: 22),
                    const SizedBox(height: 1),
                    Text(
                      'send.history'.tr(),
                      style: TextStyle(
                        fontSize: 10,
                        fontWeight: FontWeight.w600,
                        color: isDark ? const Color(0xFF94A3B8) : const Color(0xFF64748B),
                        height: 1.1,
                      ),
                    ),
                  ],
                ),
              ),
            ),
          ),
        ],
        centerTitle: true,
        title: FolkButton(
          onPressed: _pickDevice,
          child: Container(
            padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 6),
            decoration: BoxDecoration(
              color: isDark ? const Color(0xFF1E293B) : Colors.white,
              borderRadius: BorderRadius.circular(20),
              border: Border.all(
                color: isDark ? const Color(0xFF334155) : const Color(0xFFE2E8F0),
              ),
              boxShadow: [
                BoxShadow(
                  color: Colors.black.withValues(alpha: 0.04),
                  blurRadius: 8,
                  offset: const Offset(0, 2),
                ),
              ],
            ),
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                Icon(
                  Icons.circle,
                  size: 10,
                  color: isDevConnected ? const Color(0xFF10B981) : const Color(0xFFEF4444),
                ),
                const SizedBox(width: 8),
                Flexible(
                  child: Text(
                    dev?.name ?? 'send.pick_device'.tr(),
                    overflow: TextOverflow.ellipsis,
                    style: const TextStyle(
                      fontSize: 14,
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                ),
                const SizedBox(width: 4),
                const Icon(Icons.keyboard_arrow_down_rounded, size: 18),
              ],
            ),
          ),
        ),
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : !hasDevices
              ? NoDeviceRequiredScreen(
                  title: 'no_device.title'.tr(),
                  description: 'no_device.sender_desc'.tr(),
                  onRefresh: () async {
                    AppHaptics.lightImpact();
                    await Future.wait([
                      _loadInitial(),
                      context.read<DeviceProvider>().loadDevices(),
                    ]);
                  },
                )
              : SafeArea(
              child: Column(
                children: [
                  // Center Area: Logo, Salam, Button Masukan Nomor
                  Expanded(
                    child: Center(
                      child: SingleChildScrollView(
                        padding: const EdgeInsets.symmetric(horizontal: 24),
                        child: Column(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            // 1. Logo Squircle ala Wireframe Gambar 1
                            Container(
                              width: 88,
                              height: 88,
                              decoration: BoxDecoration(
                                gradient: LinearGradient(
                                  colors: [
                                    const Color(0xFF10B981),
                                    const Color(0xFF059669),
                                  ],
                                  begin: Alignment.topLeft,
                                  end: Alignment.bottomRight,
                                ),
                                borderRadius: BorderRadius.circular(26),
                                boxShadow: [
                                  BoxShadow(
                                    color: const Color(0xFF10B981).withValues(alpha: 0.35),
                                    blurRadius: 20,
                                    offset: const Offset(0, 8),
                                  ),
                                ],
                              ),
                              child: Center(
                                child: Image.asset(
                                  'assets/logo.png',
                                  width: 52,
                                  height: 52,
                                  errorBuilder: (_, _, _) => const Icon(
                                    Icons.bolt_rounded,
                                    color: Colors.white,
                                    size: 52,
                                  ),
                                ),
                              ),
                            ),
                            const SizedBox(height: 20),

                            // 2. Teks "Good XXX" (Greeting)
                            Text(
                              '$_greeting, $userName',
                              textAlign: TextAlign.center,
                              style: Theme.of(context).textTheme.titleLarge?.copyWith(
                                    fontWeight: FontWeight.w800,
                                    letterSpacing: -0.3,
                                  ),
                            ),
                            const SizedBox(height: 6),
                            Text(
                              _toCtrl.text.isNotEmpty
                                  ? '${'send.target_label'.tr()}: ${_toCtrl.text}'
                                  : 'send.what_to_send'.tr(),
                              textAlign: TextAlign.center,
                              style: TextStyle(
                                fontSize: 13,
                                fontWeight: _toCtrl.text.isNotEmpty ? FontWeight.w600 : FontWeight.normal,
                                color: _toCtrl.text.isNotEmpty ? primary : Colors.grey.shade500,
                              ),
                            ),
                            const SizedBox(height: 22),

                            // 3. Tombol Pill "Masukan Nomor" (Wireframe Gambar 1)
                            FolkButton(
                              onPressed: _openNumberInputDialog,
                              child: Container(
                                constraints: const BoxConstraints(minWidth: 170),
                                padding: const EdgeInsets.symmetric(horizontal: 22, vertical: 12),
                                decoration: BoxDecoration(
                                  color: isDark ? const Color(0xFF1E293B) : Colors.white,
                                  borderRadius: BorderRadius.circular(16),
                                  border: Border.all(
                                    color: _toCtrl.text.isNotEmpty
                                        ? primary
                                        : (isDark ? const Color(0xFF334155) : const Color(0xFFCBD5E1)),
                                    width: 1.4,
                                  ),
                                  boxShadow: [
                                    BoxShadow(
                                      color: Colors.black.withValues(alpha: 0.04),
                                      blurRadius: 10,
                                      offset: const Offset(0, 3),
                                    ),
                                  ],
                                ),
                                child: Row(
                                  mainAxisSize: MainAxisSize.min,
                                  children: [
                                    Icon(
                                      Icons.phone_android_rounded,
                                      size: 18,
                                      color: _toCtrl.text.isNotEmpty ? primary : Colors.grey.shade600,
                                    ),
                                    const SizedBox(width: 8),
                                    Text(
                                      _toCtrl.text.isNotEmpty ? _toCtrl.text : 'send.input_number'.tr(),
                                      style: TextStyle(
                                        fontSize: 14,
                                        fontWeight: FontWeight.w700,
                                        color: _toCtrl.text.isNotEmpty ? primary : null,
                                      ),
                                    ),
                                    const SizedBox(width: 4),
                                    Icon(
                                      Icons.edit_rounded,
                                      size: 14,
                                      color: Colors.grey.shade400,
                                    ),
                                  ],
                                ),
                              ),
                            ),
                          ],
                        ),
                      ),
                    ),
                  ),

                  // Bottom Bar Chat (Wireframe Gambar 1)
                  // Kiri: Bulat Kontak | Tengah: Input Pesan | Kanan: Bulat Kirim
                  Padding(
                    padding: const EdgeInsets.fromLTRB(16, 8, 16, 14),
                    child: Row(
                      crossAxisAlignment: CrossAxisAlignment.center,
                      children: [
                        // Tombol Bulat Kiri: Kontak Tersimpan (Gambar 1 bawah kiri)
                        FolkButton(
                          onPressed: _openContactBottomSheet,
                          child: Container(
                            width: 50,
                            height: 50,
                            decoration: BoxDecoration(
                              color: isDark ? const Color(0xFF1E293B) : Colors.white,
                              shape: BoxShape.circle,
                              border: Border.all(
                                color: isDark ? const Color(0xFF334155) : const Color(0xFFCBD5E1),
                                width: 1.2,
                              ),
                              boxShadow: [
                                BoxShadow(
                                  color: Colors.black.withValues(alpha: 0.05),
                                  blurRadius: 8,
                                  offset: const Offset(0, 2),
                                ),
                              ],
                            ),
                            child: Center(
                              child: Icon(
                                Icons.contacts_rounded,
                                size: 22,
                                color: primary,
                              ),
                            ),
                          ),
                        ),
                        const SizedBox(width: 10),

                        // Input Teks Pesan di Tengah
                        Expanded(
                          child: TextField(
                            controller: _msgCtrl,
                            minLines: 1,
                            maxLines: 4,
                            style: const TextStyle(fontSize: 14),
                            decoration: InputDecoration(
                              filled: true,
                              fillColor: isDark ? const Color(0xFF1E293B) : Colors.white,
                              hintText: 'send.message_hint'.tr(),
                              hintStyle: TextStyle(
                                fontSize: 13,
                                color: isDark ? Colors.grey.shade500 : Colors.grey.shade400,
                              ),
                              contentPadding: const EdgeInsets.symmetric(horizontal: 18, vertical: 13),
                              isDense: true,
                              border: OutlineInputBorder(
                                borderRadius: BorderRadius.circular(24),
                                borderSide: BorderSide(
                                  color: isDark ? const Color(0xFF334155) : const Color(0xFFCBD5E1),
                                  width: 1.2,
                                ),
                              ),
                              enabledBorder: OutlineInputBorder(
                                borderRadius: BorderRadius.circular(24),
                                borderSide: BorderSide(
                                  color: isDark ? const Color(0xFF334155) : const Color(0xFFCBD5E1),
                                  width: 1.2,
                                ),
                              ),
                              focusedBorder: OutlineInputBorder(
                                borderRadius: BorderRadius.circular(24),
                                borderSide: BorderSide(
                                  color: primary,
                                  width: 1.8,
                                ),
                              ),
                            ),
                          ),
                        ),
                        const SizedBox(width: 10),

                        // Tombol Bulat Kanan: Kirim Panah (Gambar 1 bawah kanan)
                        FolkButton(
                          onPressed: _sending || !isDevConnected ? null : _send,
                          child: Container(
                            width: 50,
                            height: 50,
                            decoration: BoxDecoration(
                              color: isDevConnected ? primary : Colors.grey.shade400,
                              shape: BoxShape.circle,
                              boxShadow: isDevConnected
                                  ? [
                                      BoxShadow(
                                        color: primary.withValues(alpha: 0.4),
                                        blurRadius: 10,
                                        offset: const Offset(0, 4),
                                      ),
                                    ]
                                  : null,
                            ),
                            child: Center(
                              child: _sending
                                  ? const SizedBox(
                                      width: 20,
                                      height: 20,
                                      child: CircularProgressIndicator(
                                        strokeWidth: 2.2,
                                        color: Colors.white,
                                      ),
                                    )
                                  : const Icon(
                                      Icons.arrow_forward_rounded,
                                      color: Colors.white,
                                      size: 24,
                                    ),
                            ),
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
}

/// Bottom Sheet Kontak sesuai Wireframe Gambar 2:
/// - Kiri Atas: Bulatan (Ikon/Aksi)
/// - Kanan Atas: Kolom Pencarian / Search Bar
/// - List Kontak Tersimpan
/// - Kanan Bawah: Floating Action Button Bulat untuk Menambah Kontak Baru
class _ContactSheet extends StatefulWidget {
  final List<ContactModel> contacts;
  final ValueChanged<ContactModel> onContactCreated;

  const _ContactSheet({
    required this.contacts,
    required this.onContactCreated,
  });

  @override
  State<_ContactSheet> createState() => _ContactSheetState();
}

class _ContactSheetState extends State<_ContactSheet> {
  final _searchCtrl = TextEditingController();
  late List<ContactModel> _list;

  @override
  void initState() {
    super.initState();
    _list = List.from(widget.contacts);
  }

  @override
  void dispose() {
    _searchCtrl.dispose();
    super.dispose();
  }

  Future<void> _openAddContactDialog() async {
    AppHaptics.selectionClick();
    final phoneCtrl = TextEditingController();
    final nameCtrl = TextEditingController();

    final created = await showDialog<ContactModel>(
      context: context,
      builder: (ctx) {
        final isDark = Theme.of(ctx).brightness == Brightness.dark;

        return AlertDialog(
          backgroundColor: isDark ? const Color(0xFF1E293B) : Colors.white,
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(22)),
          title: Text('send.add_new_contact_title'.tr(), style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 17)),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              TextField(
                controller: nameCtrl,
                decoration: InputDecoration(
                  labelText: 'send.contact_name_label'.tr(),
                  hintText: 'send.contact_name_hint'.tr(),
                  prefixIcon: const Icon(Icons.person_outline),
                ),
              ),
              const SizedBox(height: 12),
              TextField(
                controller: phoneCtrl,
                keyboardType: TextInputType.phone,
                decoration: InputDecoration(
                  labelText: 'send.wa_number_label'.tr(),
                  hintText: 'send.wa_number_hint'.tr(),
                  prefixIcon: const Icon(Icons.phone_outlined),
                ),
              ),
            ],
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(ctx),
              child: Text('common.cancel'.tr()),
            ),
            FilledButton(
              onPressed: () async {
                final phone = phoneCtrl.text.trim();
                final name = nameCtrl.text.trim();
                if (phone.isEmpty || name.isEmpty) return;

                Navigator.pop(
                  ctx,
                  ContactModel(
                    id: DateTime.now().millisecondsSinceEpoch,
                    phoneNumber: phone,
                    displayName: name,
                    category: 'General',
                    isBlacklisted: false,
                    createdAt: DateTime.now().toIso8601String(),
                  ),
                );
                // Background async save to database
                ApiService().addContact(phone: phone, name: name).ignore();
              },
              child: Text('common.save'.tr()),
            ),
          ],
        );
      },
    );

    if (created != null && mounted) {
      widget.onContactCreated(created);
      Navigator.pop(context, created);
    }
  }

  @override
  Widget build(BuildContext context) {
    final isDark = Theme.of(context).brightness == Brightness.dark;
    final primary = Theme.of(context).colorScheme.primary;
    final query = _searchCtrl.text.trim().toLowerCase();

    final filtered = _list.where((c) {
      if (query.isEmpty) return true;
      return c.displayName.toLowerCase().contains(query) || c.phoneNumber.contains(query);
    }).toList();

    return Container(
      height: MediaQuery.of(context).size.height * 0.78,
      decoration: BoxDecoration(
        color: isDark ? const Color(0xFF0F172A) : Colors.white,
        borderRadius: const BorderRadius.vertical(top: Radius.circular(28)),
        boxShadow: [
          BoxShadow(
            color: Colors.black.withValues(alpha: 0.15),
            blurRadius: 20,
            offset: const Offset(0, -4),
          ),
        ],
      ),
      child: Stack(
        children: [
          Column(
            children: [
              const SizedBox(height: 12),
              Center(
                child: Container(
                  width: 44,
                  height: 4,
                  decoration: BoxDecoration(
                    color: Colors.grey.shade400,
                    borderRadius: BorderRadius.circular(2),
                  ),
                ),
              ),
              const SizedBox(height: 14),

              // Header Bar ala Wireframe Gambar 2:
              // Kiri: Bulat Ikon Kontak | Kanan: Input Search Bar
              Padding(
                padding: const EdgeInsets.symmetric(horizontal: 16),
                child: Row(
                  children: [
                    // Kiri atas: Bulat
                    Container(
                      width: 44,
                      height: 44,
                      decoration: BoxDecoration(
                        color: primary.withValues(alpha: 0.12),
                        shape: BoxShape.circle,
                      ),
                      child: Icon(Icons.people_alt_rounded, color: primary, size: 22),
                    ),
                    const SizedBox(width: 12),

                    // Kanan atas: Search Field
                    Expanded(
                      child: TextField(
                        controller: _searchCtrl,
                        onChanged: (_) => setState(() {}),
                        style: const TextStyle(fontSize: 13.5),
                        decoration: InputDecoration(
                          filled: true,
                          fillColor: isDark ? const Color(0xFF1E293B) : const Color(0xFFF1F5F9),
                          hintText: 'send.search_contact_input_hint'.tr(),
                          hintStyle: TextStyle(
                            fontSize: 13,
                            color: isDark ? Colors.grey.shade500 : Colors.grey.shade400,
                          ),
                          prefixIcon: const Icon(Icons.search, size: 20),
                          contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 11),
                          isDense: true,
                          border: OutlineInputBorder(
                            borderRadius: BorderRadius.circular(16),
                            borderSide: BorderSide(
                              color: isDark ? const Color(0xFF334155) : const Color(0xFFCBD5E1),
                              width: 1.2,
                            ),
                          ),
                          enabledBorder: OutlineInputBorder(
                            borderRadius: BorderRadius.circular(16),
                            borderSide: BorderSide(
                              color: isDark ? const Color(0xFF334155) : const Color(0xFFCBD5E1),
                              width: 1.2,
                            ),
                          ),
                          focusedBorder: OutlineInputBorder(
                            borderRadius: BorderRadius.circular(16),
                            borderSide: BorderSide(
                              color: primary,
                              width: 1.8,
                            ),
                          ),
                          suffixIcon: _searchCtrl.text.isNotEmpty
                              ? IconButton(
                                  icon: const Icon(Icons.clear, size: 18),
                                  onPressed: () {
                                    _searchCtrl.clear();
                                    setState(() {});
                                  },
                                )
                              : null,
                        ),
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 12),
              Divider(
                height: 1,
                thickness: 0.8,
                color: isDark ? const Color(0xFF1E293B) : const Color(0xFFE2E8F0),
              ),

              // List Kontak
              Expanded(
                child: filtered.isEmpty
                    ? Center(
                        child: Column(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            Icon(Icons.contact_phone_outlined, size: 48, color: Colors.grey.shade400),
                            const SizedBox(height: 8),
                            Text(
                              query.isNotEmpty ? 'send.contact_not_found'.tr() : 'send.no_saved_contacts'.tr(),
                              style: TextStyle(color: Colors.grey.shade500, fontSize: 13),
                            ),
                          ],
                        ),
                      )
                    : ListView.separated(
                        padding: const EdgeInsets.fromLTRB(16, 12, 16, 80),
                        itemCount: filtered.length,
                        separatorBuilder: (_, _) => const SizedBox(height: 8),
                        itemBuilder: (ctx, i) {
                          final c = filtered[i];
                          return Container(
                            decoration: BoxDecoration(
                              color: isDark ? const Color(0xFF1E293B) : const Color(0xFFF8FAFC),
                              borderRadius: BorderRadius.circular(14),
                              border: Border.all(
                                color: isDark ? const Color(0xFF334155) : const Color(0xFFE2E8F0),
                              ),
                            ),
                            child: ListTile(
                              leading: CircleAvatar(
                                backgroundColor: primary.withValues(alpha: 0.15),
                                child: Text(
                                  c.displayName.isNotEmpty ? c.displayName[0].toUpperCase() : '#',
                                  style: TextStyle(
                                    fontWeight: FontWeight.bold,
                                    color: primary,
                                  ),
                                ),
                              ),
                              title: Text(
                                c.displayName,
                                style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 14),
                              ),
                              subtitle: Text(
                                c.phoneNumber,
                                style: TextStyle(
                                  fontSize: 12,
                                  color: isDark ? Colors.grey.shade400 : Colors.grey.shade600,
                                ),
                              ),
                              trailing: Icon(
                                Icons.chevron_right_rounded,
                                color: Colors.grey.shade400,
                              ),
                              onTap: () {
                                AppHaptics.selectionClick();
                                Navigator.pop(context, c);
                              },
                            ),
                          );
                        },
                      ),
              ),
            ],
          ),

          // Kanan Bawah: Bulat Floating Button Tambah Kontak (Wireframe Gambar 2)
          Positioned(
            right: 20,
            bottom: 20,
            child: FolkButton(
              onPressed: _openAddContactDialog,
              child: Container(
                width: 56,
                height: 56,
                decoration: BoxDecoration(
                  gradient: LinearGradient(
                    colors: [primary, primary.withValues(alpha: 0.85)],
                    begin: Alignment.topLeft,
                    end: Alignment.bottomRight,
                  ),
                  shape: BoxShape.circle,
                  boxShadow: [
                    BoxShadow(
                      color: primary.withValues(alpha: 0.4),
                      blurRadius: 12,
                      offset: const Offset(0, 4),
                    ),
                  ],
                ),
                child: const Icon(
                  Icons.person_add_alt_1_rounded,
                  color: Colors.white,
                  size: 26,
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

/// Riwayat Pesan WA Sender
class _HistoryDialog extends StatefulWidget {
  const _HistoryDialog();

  @override
  State<_HistoryDialog> createState() => _HistoryDialogState();
}

class _HistoryDialogState extends State<_HistoryDialog> {
  static const _pageSize = 20;

  final _q = TextEditingController();
  List<Map<String, dynamic>> _items = [];
  int _total = 0;
  int _offset = 0;
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _q.dispose();
    super.dispose();
  }

  Future<void> _load({int offset = 0}) async {
    setState(() => _loading = true);
    final page = await ApiService().getSendHistory(
      q: _q.text.trim(),
      limit: _pageSize,
      offset: offset,
    );
    if (mounted) {
      setState(() {
        _items = page.items;
        _total = page.total;
        _offset = offset;
        _loading = false;
      });
    }
  }

  static String _short(String? s) {
    if (s == null || s.isEmpty) return '-';
    final d = DateTime.tryParse(s.replaceFirst(' ', 'T'));
    if (d == null) return s;
    String p(int x) => x.toString().padLeft(2, '0');
    return '${p(d.day)}/${p(d.month)} ${p(d.hour)}:${p(d.minute)}';
  }

  static ({String label, Color color}) _status(String? s) {
    switch (s) {
      case 'sent':
        return (label: 'send_message.status_sent'.tr(), color: Colors.green);
      case 'delivered':
        return (label: 'send_message.status_delivered'.tr(), color: Colors.green);
      case 'read':
        return (label: 'send_message.status_read'.tr(), color: Colors.green);
      case 'done':
        return (label: 'send_message.status_done'.tr(), color: Colors.green);
      case 'failed':
        return (label: 'send_message.status_failed'.tr(), color: Colors.red);
      case 'processing':
        return (label: 'send_message.status_processing'.tr(), color: Colors.blue);
      case 'pending':
        return (label: 'send_message.status_pending'.tr(), color: Colors.orange);
      case 'cancelled':
        return (label: 'send_message.status_cancelled'.tr(), color: Colors.grey);
      default:
        return (label: s ?? '-', color: Colors.grey);
    }
  }

  static String _truncate(String s, int n) => s.length > n ? '${s.substring(0, n - 1)}…' : s;

  @override
  Widget build(BuildContext context) {
    final from = _total == 0 ? 0 : _offset + 1;
    final to = _offset + _items.length;
    final muted = const TextStyle(fontSize: 12, color: Colors.grey);
    final isDark = Theme.of(context).brightness == Brightness.dark;

    return AlertDialog(
      backgroundColor: isDark ? const Color(0xFF1E293B) : Colors.white,
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(22)),
      title: Text('send_message.history_title'.tr(), style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 18)),
      contentPadding: const EdgeInsets.fromLTRB(16, 12, 16, 0),
      content: SizedBox(
        width: double.maxFinite,
        height: 480,
        child: Column(
          children: [
            TextField(
              controller: _q,
              style: const TextStyle(fontSize: 13),
              decoration: InputDecoration(
                filled: true,
                fillColor: isDark ? const Color(0xFF0F172A) : const Color(0xFFF1F5F9),
                hintText: 'send_message.search_history_hint'.tr(),
                hintStyle: TextStyle(
                  fontSize: 12.5,
                  color: isDark ? Colors.grey.shade500 : Colors.grey.shade400,
                ),
                prefixIcon: const Icon(Icons.search, size: 18),
                contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
                isDense: true,
                border: OutlineInputBorder(
                  borderRadius: BorderRadius.circular(12),
                  borderSide: BorderSide(
                    color: isDark ? const Color(0xFF334155) : const Color(0xFFCBD5E1),
                    width: 1.0,
                  ),
                ),
                enabledBorder: OutlineInputBorder(
                  borderRadius: BorderRadius.circular(12),
                  borderSide: BorderSide(
                    color: isDark ? const Color(0xFF334155) : const Color(0xFFCBD5E1),
                    width: 1.0,
                  ),
                ),
                focusedBorder: OutlineInputBorder(
                  borderRadius: BorderRadius.circular(12),
                  borderSide: BorderSide(
                    color: Theme.of(context).colorScheme.primary,
                    width: 1.6,
                  ),
                ),
              ),
              onSubmitted: (_) => _load(),
            ),
            const SizedBox(height: 10),
            Expanded(
              child: _loading
                  ? const Center(child: CircularProgressIndicator())
                  : _items.isEmpty
                      ? Center(child: Text('send_message.empty_history'.tr()))
                      : ListView.separated(
                          itemCount: _items.length,
                          separatorBuilder: (_, _) => Divider(
                            height: 1,
                            color: isDark ? const Color(0xFF334155) : const Color(0xFFE2E8F0),
                          ),
                          itemBuilder: (_, i) {
                            final m = _items[i];
                            final st = _status(m['status']?.toString());
                            return Padding(
                              padding: const EdgeInsets.symmetric(vertical: 8),
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Row(
                                    children: [
                                      Text(_short(m['created_at']?.toString()), style: muted),
                                      const Spacer(),
                                      Container(
                                        padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
                                        decoration: BoxDecoration(
                                          color: st.color.withValues(alpha: 0.12),
                                          borderRadius: BorderRadius.circular(10),
                                        ),
                                        child: Text(
                                          st.label,
                                          style: TextStyle(
                                            fontSize: 11,
                                            color: st.color,
                                            fontWeight: FontWeight.w600,
                                          ),
                                        ),
                                      ),
                                    ],
                                  ),
                                  const SizedBox(height: 4),
                                  Text(
                                    '${m['target_phone'] ?? '-'}  ·  ${m['device_code'] ?? '-'}',
                                    style: const TextStyle(
                                      fontSize: 13,
                                      fontWeight: FontWeight.w600,
                                      fontFamily: 'monospace',
                                    ),
                                  ),
                                  Text(
                                    _truncate((m['text'] ?? '').toString(), 80),
                                    style: const TextStyle(fontSize: 13),
                                  ),
                                  if ((m['error'] ?? '').toString().isNotEmpty)
                                    Text(
                                      _truncate(m['error'].toString(), 60),
                                      style: const TextStyle(fontSize: 11, color: Colors.red),
                                    ),
                                ],
                              ),
                            );
                          },
                        ),
            ),
            if (!_loading && _total > 0)
              Padding(
                padding: const EdgeInsets.symmetric(vertical: 6),
                child: Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    Text('$from–$to / $_total', style: muted),
                    Row(
                      children: [
                        IconButton(
                          icon: const Icon(Icons.chevron_left),
                          onPressed: _offset == 0 ? null : () => _load(offset: (_offset - _pageSize).clamp(0, _total)),
                        ),
                        IconButton(
                          icon: const Icon(Icons.chevron_right),
                          onPressed: to >= _total ? null : () => _load(offset: _offset + _pageSize),
                        ),
                      ],
                    ),
                  ],
                ),
              ),
          ],
        ),
      ),
      actions: [
        TextButton(
          onPressed: () => Navigator.pop(context),
          child: Text('common.close'.tr()),
        ),
      ],
    );
  }
}
