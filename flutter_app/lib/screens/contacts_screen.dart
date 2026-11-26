import 'package:flutter/material.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:go_router/go_router.dart';
import '../models/models.dart';
import '../services/api_service.dart';
import '../core/theme/app_haptics.dart';
import '../core/widgets/app_notification.dart';
import '../core/widgets/app_shimmer.dart';
import '../core/widgets/no_device_required_screen.dart';

/// Halaman Contact Management (100% Fitur & Tampilan Mirip Website PHP):
/// 1. Stat cards (Nomor Tanpa Nama, Nomor Dengan Nama, Total Nomor)
/// 2. Pencarian real-time (nomor/nama) + Filter Sumber + Filter Kategori + Filter Tanggal
/// 3. Tabel / Kartu Kontak responsif dengan Badge Blacklist & Sumber (Pesan Masuk, Blast, Manual)
/// 4. CRUD Kontak (Tambah, Ubah Nama/Kategori/Blacklist, Hapus dengan konfirmasi)
/// 5. Kelola Kategori Kontak (Tambah Kategori Baru, Hapus Kategori)
/// 6. Device Prerequisite Guard: Jika belum ada device yang terdaftar, contacts diblokir (100% mirip PHP).
class ContactsScreen extends StatefulWidget {
  const ContactsScreen({super.key});

  @override
  State<ContactsScreen> createState() => _ContactsScreenState();
}

class _ContactsScreenState extends State<ContactsScreen> {
  final TextEditingController _searchCtrl = TextEditingController();

  List<ContactModel> _contacts = [];
  List<DeviceModel> _devices = [];
  int _totalContacts = 0;
  Map<String, dynamic> _stats = {};
  List<Map<String, dynamic>> _categories = [];

  bool _isLoading = true;
  bool _isTableLoading = false;

  // Filter & Pagination
  int _offset = 0;
  final int _limit = 20;
  String _selectedSource = '';
  String _selectedCategory = '';
  DateTime? _dateFrom;
  DateTime? _dateTo;

  String _sourceLabel(String key) {
    switch (key) {
      case 'manual':
        return 'contacts.source_manual'.tr();
      case 'blast':
        return 'contacts.source_blast'.tr();
      case 'whatsapp':
        return 'contacts.source_whatsapp'.tr();
      default:
        return key;
    }
  }

  @override
  void initState() {
    super.initState();
    _loadAll();
  }

  @override
  void dispose() {
    _searchCtrl.dispose();
    super.dispose();
  }

  Future<void> _loadAll() async {
    setState(() => _isLoading = true);
    await Future.wait([
      _loadDevices(),
      _loadStats(),
      _loadCategories(),
      _loadContacts(resetOffset: true),
    ]);
    if (mounted) {
      setState(() => _isLoading = false);
    }
  }

  Future<void> _loadDevices() async {
    try {
      final devs = await ApiService().getDevices();
      if (mounted) setState(() => _devices = devs);
    } catch (_) {}
  }

  Future<void> _loadStats() async {
    final s = await ApiService().getContactStats();
    if (mounted) setState(() => _stats = s);
  }

  Future<void> _loadCategories() async {
    final cats = await ApiService().getContactCategories();
    if (mounted) setState(() => _categories = cats);
  }

  Future<void> _loadContacts({bool resetOffset = false}) async {
    if (resetOffset) _offset = 0;
    setState(() => _isTableLoading = true);

    String? fromStr = _dateFrom != null ? '${_dateFrom!.year}-${_dateFrom!.month.toString().padLeft(2, '0')}-${_dateFrom!.day.toString().padLeft(2, '0')}' : null;
    String? toStr = _dateTo != null ? '${_dateTo!.year}-${_dateTo!.month.toString().padLeft(2, '0')}-${_dateTo!.day.toString().padLeft(2, '0')}' : null;

    final res = await ApiService().getContactsPage(
      limit: _limit,
      offset: _offset,
      search: _searchCtrl.text.trim(),
      source: _selectedSource,
      category: _selectedCategory,
      dateFrom: fromStr,
      dateTo: toStr,
    );

    if (mounted) {
      setState(() {
        _contacts = res.items;
        _totalContacts = res.total;
        _isTableLoading = false;
      });
    }
  }

  // --- MODAL FILTER TANGGAL & KATEGORI (BOTTOM SHEET ALA FLUTTER & WEB) ---
  void _openFilterModal(bool isDark) {
    DateTime? tempFrom = _dateFrom;
    DateTime? tempTo = _dateTo;
    String tempSource = _selectedSource;
    String tempCategory = _selectedCategory;

    showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      backgroundColor: isDark ? const Color(0xFF1E293B) : Colors.white,
      shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(20))),
      builder: (ctx) => StatefulBuilder(
        builder: (modalCtx, setModalState) => SafeArea(
          child: SingleChildScrollView(
            padding: const EdgeInsets.fromLTRB(20, 12, 20, 20),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Center(
                  child: Container(
                    width: 40,
                    height: 4,
                    decoration: BoxDecoration(color: Colors.grey.shade400, borderRadius: BorderRadius.circular(2)),
                  ),
                ),
                const SizedBox(height: 14),
                Row(
                  children: [
                    const Icon(Icons.filter_list, size: 20, color: Color(0xFF2563EB)),
                    const SizedBox(width: 8),
                    Text('contacts.filter_contacts'.tr(), style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 17)),
                  ],
                ),
                const Divider(height: 24),

                // Sumber Kontak
                Text('contacts.contact_source'.tr(), style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 13)),
                const SizedBox(height: 6),
                DropdownButtonFormField<String>(
                  initialValue: tempSource,
                  isExpanded: true,
                  decoration: InputDecoration(
                    border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                    contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                    isDense: true,
                  ),
                  items: [
                    DropdownMenuItem(value: '', child: Text('common.all'.tr())),
                    DropdownMenuItem(value: 'manual', child: Text(_sourceLabel('manual'))),
                    DropdownMenuItem(value: 'blast', child: Text(_sourceLabel('blast'))),
                    DropdownMenuItem(value: 'whatsapp', child: Text(_sourceLabel('whatsapp'))),
                  ],
                  onChanged: (v) => setModalState(() => tempSource = v ?? ''),
                ),
                const SizedBox(height: 14),

                // Kategori Kontak
                Text('contacts.category'.tr(), style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 13)),
                const SizedBox(height: 6),
                DropdownButtonFormField<String>(
                  initialValue: tempCategory,
                  isExpanded: true,
                  decoration: InputDecoration(
                    border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                    contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                    isDense: true,
                  ),
                  items: [
                    DropdownMenuItem(value: '', child: Text('contacts.all_categories'.tr())),
                    ..._categories.map((c) => DropdownMenuItem(
                          value: c['value']?.toString() ?? '',
                          child: Text(c['label']?.toString() ?? c['value']?.toString() ?? ''),
                        )),
                  ],
                  onChanged: (v) => setModalState(() => tempCategory = v ?? ''),
                ),
                const SizedBox(height: 14),

                // Rentang Tanggal
                Text('contacts.date_range'.tr(), style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 13)),
                const SizedBox(height: 6),
                Row(
                  children: [
                    Expanded(
                      child: OutlinedButton.icon(
                        icon: const Icon(Icons.date_range, size: 16),
                        label: Text(
                          tempFrom == null ? 'common.from'.tr() : '${tempFrom!.day}/${tempFrom!.month}/${tempFrom!.year}',
                          style: const TextStyle(fontSize: 12),
                        ),
                        onPressed: () async {
                          final picked = await showDatePicker(
                            context: context,
                            initialDate: tempFrom ?? DateTime.now(),
                            firstDate: DateTime(2020),
                            lastDate: DateTime(2100),
                          );
                          if (picked != null) setModalState(() => tempFrom = picked);
                        },
                      ),
                    ),
                    const SizedBox(width: 8),
                    Expanded(
                      child: OutlinedButton.icon(
                        icon: const Icon(Icons.date_range, size: 16),
                        label: Text(
                          tempTo == null ? 'common.to'.tr() : '${tempTo!.day}/${tempTo!.month}/${tempTo!.year}',
                          style: const TextStyle(fontSize: 12),
                        ),
                        onPressed: () async {
                          final picked = await showDatePicker(
                            context: context,
                            initialDate: tempTo ?? DateTime.now(),
                            firstDate: DateTime(2020),
                            lastDate: DateTime(2100),
                          );
                          if (picked != null) setModalState(() => tempTo = picked);
                        },
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 20),

                // Action Buttons: Reset & Terapkan
                Row(
                  children: [
                    Expanded(
                      child: OutlinedButton(
                        onPressed: () {
                          setModalState(() {
                            tempFrom = null;
                            tempTo = null;
                            tempSource = '';
                            tempCategory = '';
                          });
                        },
                        child: Text('contacts.reset_filter'.tr()),
                      ),
                    ),
                    const SizedBox(width: 10),
                    Expanded(
                      child: ElevatedButton(
                        style: ElevatedButton.styleFrom(backgroundColor: const Color(0xFF2563EB), foregroundColor: Colors.white),
                        onPressed: () {
                          Navigator.pop(ctx);
                          setState(() {
                            _dateFrom = tempFrom;
                            _dateTo = tempTo;
                            _selectedSource = tempSource;
                            _selectedCategory = tempCategory;
                          });
                          _loadContacts(resetOffset: true);
                        },
                        child: Text('contacts.apply_filter'.tr()),
                      ),
                    ),
                  ],
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  // --- CRUD: TAMBAH ATAU EDIT KONTAK ---
  void _openContactDialog({ContactModel? contact}) {
    final isEdit = contact != null;
    if (!isEdit && _devices.isEmpty) {
      AppNotification.showWarning(context, 'no_device.contacts_desc'.tr());
      context.go('/dashboard/devices');
      return;
    }
    final phoneCtrl = TextEditingController(text: contact?.phoneNumber ?? '');
    final nameCtrl = TextEditingController(text: contact != null && contact.displayName != 'No Name' ? contact.displayName : '');
    String selectedCat = contact?.category ?? '';
    bool isBlacklisted = contact?.isBlacklisted ?? false;
    bool loading = false;
    String? errorText;

    showDialog(
      context: context,
      builder: (dialogCtx) => StatefulBuilder(
        builder: (ctx, setDialogState) => AlertDialog(
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
          title: Row(
            children: [
              Icon(isEdit ? Icons.edit : Icons.person_add, color: const Color(0xFF2563EB)),
              const SizedBox(width: 8),
              Text(isEdit ? 'contacts.edit_contact'.tr() : 'contacts.create_new_contact'.tr(), style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16)),
            ],
          ),
          content: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                if (errorText != null) ...[
                  Container(
                    padding: const EdgeInsets.all(8),
                    decoration: BoxDecoration(color: Colors.red.withValues(alpha: 0.1), borderRadius: BorderRadius.circular(6)),
                    child: Text(errorText!, style: const TextStyle(color: Colors.red, fontSize: 12)),
                  ),
                  const SizedBox(height: 10),
                ],
                Text('${'contacts.phone'.tr()} *', style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 12)),
                const SizedBox(height: 4),
                TextField(
                  controller: phoneCtrl,
                  enabled: !isEdit, // Nomor kontak lama tidak diubah agar JID konsisten
                  keyboardType: TextInputType.phone,
                  decoration: InputDecoration(
                    hintText: 'contacts.phone_hint'.tr(),
                    border: OutlineInputBorder(borderRadius: BorderRadius.circular(8)),
                    isDense: true,
                  ),
                ),
                const SizedBox(height: 12),
                Text('contacts.name'.tr(), style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 12)),
                const SizedBox(height: 4),
                TextField(
                  controller: nameCtrl,
                  decoration: InputDecoration(
                    hintText: 'contacts.name_hint'.tr(),
                    border: OutlineInputBorder(borderRadius: BorderRadius.circular(8)),
                    isDense: true,
                  ),
                ),
                const SizedBox(height: 12),
                Text('contacts.category'.tr(), style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 12)),
                const SizedBox(height: 4),
                DropdownButtonFormField<String>(
                  initialValue: selectedCat,
                  isExpanded: true,
                  decoration: InputDecoration(
                    border: OutlineInputBorder(borderRadius: BorderRadius.circular(8)),
                    isDense: true,
                  ),
                  items: [
                    DropdownMenuItem(value: '', child: Text('contacts.without_category'.tr())),
                    ..._categories.map((c) => DropdownMenuItem(
                          value: c['value']?.toString() ?? '',
                          child: Text(c['label']?.toString() ?? c['value']?.toString() ?? ''),
                        )),
                  ],
                  onChanged: (v) => setDialogState(() => selectedCat = v ?? ''),
                ),
                const SizedBox(height: 12),
                CheckboxListTile(
                  contentPadding: EdgeInsets.zero,
                  dense: true,
                  title: Text('contacts.blacklist_title'.tr()),
                  subtitle: Text('contacts.blacklist_subtitle'.tr(), style: const TextStyle(fontSize: 11)),
                  value: isBlacklisted,
                  onChanged: (val) => setDialogState(() => isBlacklisted = val ?? false),
                ),
              ],
            ),
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(dialogCtx), child: Text('common.cancel'.tr())),
            ElevatedButton(
              style: ElevatedButton.styleFrom(backgroundColor: const Color(0xFF2563EB), foregroundColor: Colors.white),
              onPressed: loading
                  ? null
                  : () async {
                      setDialogState(() {
                        loading = true;
                        errorText = null;
                      });

                      Map<String, dynamic> res;
                      if (isEdit) {
                        res = await ApiService().updateContact(
                          contact.id,
                          name: nameCtrl.text.trim(),
                          category: selectedCat,
                          isBlacklisted: isBlacklisted,
                        );
                      } else {
                        final phone = phoneCtrl.text.trim();
                        if (phone.isEmpty) {
                          setDialogState(() {
                            loading = false;
                            errorText = 'contacts.phone_required'.tr();
                          });
                          return;
                        }
                        res = await ApiService().addContact(
                          phone: phone,
                          name: nameCtrl.text.trim(),
                          category: selectedCat,
                          isBlacklisted: isBlacklisted,
                        );
                      }

                      if (!dialogCtx.mounted) return;
                      setDialogState(() => loading = false);

                      if (res['ok'] == true) {
                        Navigator.pop(dialogCtx);
                        if (mounted) {
                          ScaffoldMessenger.of(context).showSnackBar(
                            SnackBar(
                              content: Text(isEdit ? 'contacts.contact_updated'.tr() : 'contacts.contact_saved'.tr()),
                              backgroundColor: Colors.green,
                            ),
                          );
                        }
                        _loadContacts();
                        _loadStats();
                      } else {
                        setDialogState(() => errorText = res['error']?.toString() ?? 'contacts.save_failed'.tr());
                      }
                    },
              child: loading
                  ? const SizedBox(width: 16, height: 16, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                  : Text(isEdit ? 'common.save'.tr() : 'contacts.add_contact_btn'.tr()),
            ),
          ],
        ),
      ),
    );
  }

  // --- CRUD: HAPUS KONTAK DENGAN KONFIRMASI ---
  void _confirmDeleteContact(ContactModel c) {
    showDialog(
      context: context,
      builder: (dialogCtx) => AlertDialog(
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
        title: Text('contacts.delete_confirm'.tr(), style: const TextStyle(fontWeight: FontWeight.bold)),
        content: Text(
          'contacts.delete_desc'.tr(args: [c.prettyPhone ?? c.phoneNumber]),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(dialogCtx), child: Text('common.cancel'.tr())),
          ElevatedButton(
            style: ElevatedButton.styleFrom(backgroundColor: const Color(0xFFEF4444), foregroundColor: Colors.white),
            onPressed: () async {
              Navigator.pop(dialogCtx);
              final res = await ApiService().deleteContact(c.id);
              if (mounted) {
                if (res['ok'] == true) {
                  AppNotification.showSuccess(context, 'common.success'.tr());
                  _loadContacts();
                  _loadStats();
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

  // --- KELOLA KATEGORI MODAL ---
  void _openManageCategoriesModal(bool isDark) {
    showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      backgroundColor: isDark ? const Color(0xFF1E293B) : Colors.white,
      shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(20))),
      builder: (modalCtx) => StatefulBuilder(
        builder: (ctx, setCatState) => Container(
          height: MediaQuery.of(context).size.height * 0.7,
          padding: const EdgeInsets.all(20),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  Text('contacts.manage_categories'.tr(), style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16)),
                  ElevatedButton.icon(
                    style: ElevatedButton.styleFrom(
                      backgroundColor: const Color(0xFF2563EB),
                      foregroundColor: Colors.white,
                      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
                    ),
                    icon: const Icon(Icons.add, size: 14),
                    label: Text('contacts.add_category'.tr(), style: const TextStyle(fontSize: 12)),
                    onPressed: () => _openAddCategoryDialog(onAdded: () async {
                      await _loadCategories();
                      setCatState(() {});
                    }),
                  ),
                ],
              ),
              const Divider(height: 24),
              Expanded(
                child: _categories.isEmpty
                    ? Center(child: Text('contacts.no_categories_yet'.tr(), style: const TextStyle(color: Colors.grey)))
                    : ListView.separated(
                        itemCount: _categories.length,
                        separatorBuilder: (_, _) => const Divider(height: 1),
                        itemBuilder: (cCtx, i) {
                          final cat = _categories[i];
                          final val = cat['value']?.toString() ?? '';
                          final label = cat['label']?.toString() ?? val;
                          final usage = cat['usage'] ?? 0;
                          return ListTile(
                            contentPadding: EdgeInsets.zero,
                            title: Text(label, style: const TextStyle(fontWeight: FontWeight.w600)),
                            subtitle: Text('Nilai: $val · $usage ${'contacts.contacts_registered'.tr()}', style: const TextStyle(fontSize: 11)),
                            trailing: IconButton(
                              icon: const Icon(Icons.delete_outline, size: 20, color: Colors.red),
                              onPressed: () async {
                                final res = await ApiService().deleteContactCategory(val);
                                if (res['ok'] == true) {
                                  await _loadCategories();
                                  setCatState(() {});
                                  _loadContacts();
                                } else {
                                  if (mounted) {
                                    ScaffoldMessenger.of(context).showSnackBar(
                                      SnackBar(content: Text(res['error'] ?? 'contacts.delete_category_fail'.tr()), backgroundColor: Colors.red),
                                    );
                                  }
                                }
                              },
                            ),
                          );
                        },
                      ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  void _openAddCategoryDialog({required VoidCallback onAdded}) {
    final labelCtrl = TextEditingController();
    bool loading = false;
    String? err;

    showDialog(
      context: context,
      builder: (dialogCtx) => StatefulBuilder(
        builder: (ctx, setDialogState) => AlertDialog(
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
          title: Text('contacts.new_category_title'.tr(), style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16)),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              if (err != null) ...[
                Text(err!, style: const TextStyle(color: Colors.red, fontSize: 12)),
                const SizedBox(height: 6),
              ],
              TextField(
                controller: labelCtrl,
                decoration: InputDecoration(labelText: 'contacts.category_name_label'.tr()),
              ),
            ],
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(dialogCtx), child: Text('common.cancel'.tr())),
            ElevatedButton(
              style: ElevatedButton.styleFrom(backgroundColor: const Color(0xFF2563EB), foregroundColor: Colors.white),
              onPressed: loading
                  ? null
                  : () async {
                      final val = labelCtrl.text.trim();
                      if (val.isEmpty) {
                        setDialogState(() => err = 'contacts.category_name_required'.tr());
                        return;
                      }
                      setDialogState(() => loading = true);
                      final res = await ApiService().createContactCategory(val);
                      if (!dialogCtx.mounted) return;
                      setDialogState(() => loading = false);
                      if (res['ok'] == true) {
                        Navigator.pop(dialogCtx);
                        onAdded();
                      } else {
                        setDialogState(() => err = res['error'] ?? 'common.error'.tr());
                      }
                    },
              child: Text('contacts.save_category'.tr()),
            ),
          ],
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final isDark = Theme.of(context).brightness == Brightness.dark;
    final hasActiveFilter = _selectedSource.isNotEmpty || _selectedCategory.isNotEmpty || _dateFrom != null || _dateTo != null;

    if (_isLoading) {
      return Scaffold(
        backgroundColor: Colors.transparent,
        body: ListView(
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 80),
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
            AppShimmer.box(width: double.infinity, height: 110, borderRadius: 12, context: context),
            const SizedBox(height: 16),
            AppShimmer.cardPlaceholder(context: context, height: 110),
            AppShimmer.cardPlaceholder(context: context, height: 110),
            AppShimmer.cardPlaceholder(context: context, height: 110),
          ],
        ),
      );
    }

    if (!_isLoading && _devices.isEmpty) {
      return Scaffold(
        backgroundColor: Colors.transparent,
        body: RefreshIndicator(
          onRefresh: () async {
            AppHaptics.lightImpact();
            await _loadAll();
          },
          child: ListView(
            physics: const AlwaysScrollableScrollPhysics(),
            children: [
              SizedBox(
                height: MediaQuery.sizeOf(context).height * 0.75,
                child: NoDeviceRequiredScreen(
                  title: 'no_device.title'.tr(),
                  description: 'no_device.contacts_desc'.tr(),
                  onRefresh: _loadAll,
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
          await _loadAll();
        },
        child: SingleChildScrollView(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 80),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              // --- 1. STAT CARDS (Persis di Web PHP) ---
              Row(
                children: [
                  Expanded(
                    child: _buildStatCard(
                      title: 'contacts.without_name'.tr(),
                      count: _stats['no_name'] ?? 0,
                      subtitle: 'contacts.needs_info'.tr(),
                      color: const Color(0xFFF59E0B),
                      icon: Icons.person_off_outlined,
                      isDark: isDark,
                    ),
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: _buildStatCard(
                      title: 'contacts.with_name'.tr(),
                      count: _stats['with_name'] ?? 0,
                      subtitle: 'contacts.ready_name'.tr(),
                      color: const Color(0xFF10B981),
                      icon: Icons.person_outline,
                      isDark: isDark,
                    ),
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: _buildStatCard(
                      title: 'contacts.total_numbers'.tr(),
                      count: _stats['total'] ?? 0,
                      subtitle: 'contacts.registered'.tr(),
                      color: const Color(0xFF3B82F6),
                      icon: Icons.contacts,
                      isDark: isDark,
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 16),

              // --- 2. HEADER KARTU & SEARCH TOOLS ---
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
                decoration: BoxDecoration(
                  color: isDark ? const Color(0xFF1E293B) : Colors.white,
                  borderRadius: BorderRadius.circular(12),
                  boxShadow: [
                    BoxShadow(color: Colors.black.withValues(alpha: 0.04), blurRadius: 8, offset: const Offset(0, 2))
                  ],
                ),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Row(
                      mainAxisAlignment: MainAxisAlignment.spaceBetween,
                      children: [
                        Text('contacts.list_title'.tr(), style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16)),
                        Row(
                          children: [
                            OutlinedButton.icon(
                              style: OutlinedButton.styleFrom(
                                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                                textStyle: const TextStyle(fontSize: 11),
                              ),
                              icon: const Icon(Icons.category, size: 13),
                              label: Text('contacts.categories_btn'.tr()),
                              onPressed: () => _openManageCategoriesModal(isDark),
                            ),
                            const SizedBox(width: 6),
                            ElevatedButton.icon(
                              style: ElevatedButton.styleFrom(
                                backgroundColor: const Color(0xFF2563EB),
                                foregroundColor: Colors.white,
                                padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
                                textStyle: const TextStyle(fontSize: 11, fontWeight: FontWeight.bold),
                              ),
                              icon: const Icon(Icons.add, size: 14),
                              label: Text('contacts.add_contact_btn'.tr()),
                              onPressed: () => _openContactDialog(),
                            ),
                          ],
                        ),
                      ],
                    ),
                    const SizedBox(height: 12),

                    // Search Field + Ikon Filter Ala Mobile
                    Row(
                      children: [
                        Expanded(
                          child: TextField(
                            controller: _searchCtrl,
                            decoration: InputDecoration(
                              hintText: 'contacts.search_hint'.tr(),
                              hintStyle: const TextStyle(fontSize: 12),
                              prefixIcon: const Icon(Icons.search, size: 18),
                              suffixIcon: _searchCtrl.text.isNotEmpty
                                  ? IconButton(
                                      icon: const Icon(Icons.clear, size: 16),
                                      onPressed: () {
                                        _searchCtrl.clear();
                                        _loadContacts(resetOffset: true);
                                      },
                                    )
                                  : null,
                              contentPadding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
                              isDense: true,
                              border: OutlineInputBorder(borderRadius: BorderRadius.circular(8)),
                            ),
                            onSubmitted: (_) => _loadContacts(resetOffset: true),
                          ),
                        ),
                        const SizedBox(width: 8),
                        IconButton.filledTonal(
                          style: IconButton.styleFrom(
                            backgroundColor: hasActiveFilter
                                ? const Color(0xFF2563EB).withValues(alpha: 0.15)
                                : (isDark ? const Color(0xFF334155) : const Color(0xFFF1F5F9)),
                            foregroundColor: hasActiveFilter ? const Color(0xFF2563EB) : (isDark ? Colors.white : Colors.black87),
                          ),
                          icon: Badge(
                            isLabelVisible: hasActiveFilter,
                            child: const Icon(Icons.tune, size: 18),
                          ),
                          tooltip: 'contacts.filter_advanced'.tr(),
                          onPressed: () => _openFilterModal(isDark),
                        ),
                        const SizedBox(width: 4),
                        IconButton.filledTonal(
                          style: IconButton.styleFrom(
                            backgroundColor: isDark ? const Color(0xFF334155) : const Color(0xFFF1F5F9),
                            foregroundColor: isDark ? Colors.white : Colors.black87,
                          ),
                          icon: const Icon(Icons.refresh, size: 18),
                          tooltip: 'common.refresh'.tr(),
                          onPressed: () => _loadContacts(),
                        ),
                      ],
                    ),

                    if (hasActiveFilter) ...[
                      const SizedBox(height: 8),
                      Wrap(
                        spacing: 6,
                        runSpacing: 4,
                        children: [
                          if (_selectedSource.isNotEmpty)
                            Chip(
                              label: Text('${'contacts.contact_source'.tr()}: ${_sourceLabel(_selectedSource)}', style: const TextStyle(fontSize: 10)),
                              deleteIcon: const Icon(Icons.close, size: 12),
                              onDeleted: () {
                                setState(() => _selectedSource = '');
                                _loadContacts(resetOffset: true);
                              },
                            ),
                          if (_selectedCategory.isNotEmpty)
                            Chip(
                              label: Text('${'contacts.category'.tr()}: $_selectedCategory', style: const TextStyle(fontSize: 10)),
                              deleteIcon: const Icon(Icons.close, size: 12),
                              onDeleted: () {
                                setState(() => _selectedCategory = '');
                                _loadContacts(resetOffset: true);
                              },
                            ),
                          if (_dateFrom != null || _dateTo != null)
                            Chip(
                              label: Text(
                                'Tgl: ${_dateFrom?.day ?? '-'}/${_dateFrom?.month ?? '-'} s/d ${_dateTo?.day ?? '-'}/${_dateTo?.month ?? '-'}',
                                style: const TextStyle(fontSize: 10),
                              ),
                              deleteIcon: const Icon(Icons.close, size: 12),
                              onDeleted: () {
                                setState(() {
                                  _dateFrom = null;
                                  _dateTo = null;
                                });
                                _loadContacts(resetOffset: true);
                              },
                            ),
                        ],
                      ),
                    ],
                  ],
                ),
              ),
              const SizedBox(height: 14),

              // --- 3. DAFTAR KONTAK (LIST CARDS) ---
              if (_isTableLoading)
                const Padding(padding: EdgeInsets.all(40), child: Center(child: CircularProgressIndicator()))
              else if (_contacts.isEmpty)
                Center(
                  child: Padding(
                    padding: const EdgeInsets.symmetric(vertical: 40),
                    child: Column(
                      children: [
                        Icon(Icons.person_search_outlined, size: 56, color: Colors.grey.shade400),
                        const SizedBox(height: 10),
                        Text('contacts.empty_contacts'.tr(), style: const TextStyle(fontWeight: FontWeight.bold)),
                        const SizedBox(height: 4),
                        Text('contacts.empty_filter_hint'.tr(), style: const TextStyle(color: Colors.grey, fontSize: 12)),
                      ],
                    ),
                  ),
                )
              else
                ..._contacts.map((c) => _buildContactCard(c, isDark)),

              // --- 4. PAGINATION FOOTER ---
              if (_totalContacts > _limit) ...[
                const SizedBox(height: 12),
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    Text(
                      'contacts.showing_pagination'.tr(args: [
                        '${_offset + 1}',
                        '${(_offset + _limit) > _totalContacts ? _totalContacts : (_offset + _limit)}',
                        '$_totalContacts'
                      ]),
                      style: const TextStyle(fontSize: 12, color: Colors.grey),
                    ),
                    Row(
                      children: [
                        IconButton(
                          icon: const Icon(Icons.chevron_left),
                          onPressed: _offset > 0
                              ? () {
                                  setState(() => _offset -= _limit);
                                  _loadContacts();
                                }
                              : null,
                        ),
                        IconButton(
                          icon: const Icon(Icons.chevron_right),
                          onPressed: (_offset + _limit) < _totalContacts
                              ? () {
                                  setState(() => _offset += _limit);
                                  _loadContacts();
                                }
                              : null,
                        ),
                      ],
                    ),
                  ],
                ),
              ],
            ],
          ),
        ),
      ),
    );
  }

  // --- KARTU ITEM KONTAK (SAMA PERSIS LOGIKA WEB PHP) ---
  Widget _buildContactCard(ContactModel c, bool isDark) {
    final hasRealName = c.displayName != 'No Name';
    final sourceLabel = _sourceLabel(c.source ?? 'whatsapp');
    String note = '';
    if (c.deviceName != null && c.deviceName!.isNotEmpty) {
      if (c.source == 'whatsapp') note = 'ke ${c.deviceName}';
      if (c.source == 'blast') note = 'via ${c.deviceName}';
    }

    return Container(
      margin: const EdgeInsets.only(bottom: 10),
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: isDark ? const Color(0xFF1E293B) : Colors.white,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(
          color: c.isBlacklisted
              ? Colors.red.withValues(alpha: 0.3)
              : (isDark ? Colors.grey.shade800 : Colors.grey.shade200),
        ),
        boxShadow: [
          BoxShadow(color: Colors.black.withValues(alpha: 0.02), blurRadius: 4, offset: const Offset(0, 2)),
        ],
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              CircleAvatar(
                radius: 20,
                backgroundColor: c.isBlacklisted
                    ? Colors.red.withValues(alpha: 0.15)
                    : (hasRealName ? const Color(0xFF10B981).withValues(alpha: 0.15) : Colors.grey.withValues(alpha: 0.15)),
                child: Icon(
                  c.isBlacklisted ? Icons.block : (hasRealName ? Icons.person : Icons.help_outline),
                  size: 20,
                  color: c.isBlacklisted ? Colors.red : (hasRealName ? const Color(0xFF10B981) : Colors.grey),
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        Flexible(
                          child: Text(
                            hasRealName ? c.displayName : 'No Name',
                            overflow: TextOverflow.ellipsis,
                            style: TextStyle(
                              fontWeight: FontWeight.bold,
                              fontSize: 14,
                              color: hasRealName ? (isDark ? Colors.white : Colors.black87) : Colors.grey,
                            ),
                          ),
                        ),
                        if (c.isBlacklisted) ...[
                          const SizedBox(width: 6),
                          Container(
                            padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
                            decoration: BoxDecoration(color: Colors.red.withValues(alpha: 0.15), borderRadius: BorderRadius.circular(4)),
                            child: const Text('Blacklist', style: TextStyle(color: Colors.red, fontSize: 10, fontWeight: FontWeight.bold)),
                          ),
                        ],
                      ],
                    ),
                    const SizedBox(height: 2),
                    SelectableText(
                      c.prettyPhone ?? c.phoneNumber,
                      style: const TextStyle(fontFamily: 'monospace', fontSize: 12, fontWeight: FontWeight.w600),
                    ),
                  ],
                ),
              ),
              Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  IconButton(
                    icon: const Icon(Icons.edit_outlined, size: 18),
                    tooltip: 'contacts.tooltip_edit'.tr(),
                    onPressed: () => _openContactDialog(contact: c),
                  ),
                  IconButton(
                    icon: const Icon(Icons.delete_outline, size: 18, color: Colors.red),
                    tooltip: 'contacts.tooltip_delete'.tr(),
                    onPressed: () => _confirmDeleteContact(c),
                  ),
                ],
              ),
            ],
          ),
          const Divider(height: 14),

          // Meta Info Baris Bawah: Sumber, Note, Dibuat Oleh & Kategori
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              Row(
                children: [
                  Container(
                    padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
                    decoration: BoxDecoration(
                      color: const Color(0xFF0284C7).withValues(alpha: 0.1),
                      borderRadius: BorderRadius.circular(4),
                    ),
                    child: Text(
                      sourceLabel,
                      style: const TextStyle(fontSize: 10, color: Color(0xFF0284C7), fontWeight: FontWeight.bold),
                    ),
                  ),
                  if (note.isNotEmpty) ...[
                    const SizedBox(width: 6),
                    Text(note, style: const TextStyle(fontSize: 10, color: Colors.grey)),
                  ],
                ],
              ),
              if (c.category != null && c.category!.isNotEmpty)
                Container(
                  padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
                  decoration: BoxDecoration(
                    color: isDark ? const Color(0xFF334155) : const Color(0xFFF1F5F9),
                    borderRadius: BorderRadius.circular(4),
                  ),
                  child: Text(
                    c.category!,
                    style: const TextStyle(fontSize: 10, fontWeight: FontWeight.bold),
                  ),
                )
              else
                Text('contacts.without_category'.tr(), style: const TextStyle(fontSize: 10, color: Colors.grey)),
            ],
          ),
        ],
      ),
    );
  }

  // --- WIDGET STAT CARD MINI ---
  Widget _buildStatCard({
    required String title,
    required int count,
    required String subtitle,
    required Color color,
    required IconData icon,
    required bool isDark,
  }) {
    return Container(
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: isDark ? const Color(0xFF1E293B) : Colors.white,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: color.withValues(alpha: 0.2)),
        boxShadow: [
          BoxShadow(color: Colors.black.withValues(alpha: 0.03), blurRadius: 6, offset: const Offset(0, 2)),
        ],
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              Icon(icon, size: 16, color: color),
              Text(
                count.toString(),
                style: TextStyle(fontSize: 18, fontWeight: FontWeight.bold, color: color),
              ),
            ],
          ),
          const SizedBox(height: 4),
          Text(title, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 11)),
          Text(subtitle, maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(fontSize: 9, color: Colors.grey.shade500)),
        ],
      ),
    );
  }
}
