import 'package:flutter/material.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:provider/provider.dart';
import '../models/models.dart';
import '../providers/device_provider.dart';
import '../services/api_service.dart';
import '../core/theme/app_haptics.dart';
import '../core/widgets/app_shimmer.dart';
import '../core/widgets/no_device_required_screen.dart';

/// Antrean pesan: sama dengan antrean.js. Statistik, filter device/status/sumber,
/// cari, rentang tanggal, dan pagination.
class AntreanScreen extends StatefulWidget {
  const AntreanScreen({super.key});

  @override
  State<AntreanScreen> createState() => _AntreanScreenState();
}

class _AntreanScreenState extends State<AntreanScreen> {
  static const _pageSize = 20;

  final _q = TextEditingController();
  DateTime? _from;
  DateTime? _to;
  String _device = '';
  String _status = '';
  String _source = '';
  List<DeviceModel> _devices = [];
  Map<String, dynamic> _stats = {};
  List<Map<String, dynamic>> _items = [];
  int _total = 0;
  int _offset = 0;
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _loadDevices();
    _load();
  }

  @override
  void dispose() {
    _q.dispose();
    super.dispose();
  }

  static String _ymd(DateTime d) => '${d.year}-${d.month.toString().padLeft(2, '0')}-${d.day.toString().padLeft(2, '0')}';

  Future<void> _loadDevices() async {
    final list = await ApiService().getDevices();
    if (mounted) setState(() => _devices = list);
  }

  Map<String, String> get _filter {
    final f = <String, String>{};
    if (_device.isNotEmpty) f['device_code'] = _device;
    if (_status.isNotEmpty) f['status'] = _status;
    if (_source.isNotEmpty) f['source'] = _source;
    if (_q.text.trim().isNotEmpty) f['q'] = _q.text.trim();
    if (_from != null) f['date_from'] = _ymd(_from!);
    if (_to != null) f['date_to'] = _ymd(_to!);
    return f;
  }

  int get _filterCount {
    var c = 0;
    if (_device.isNotEmpty) c++;
    if (_status.isNotEmpty) c++;
    if (_source.isNotEmpty) c++;
    if (_from != null || _to != null) c++;
    return c;
  }

  Future<void> _openFilterSheet() async {
    String tempDevice = _device;
    String tempStatus = _status;
    String tempSource = _source;
    DateTime? tempFrom = _from;
    DateTime? tempTo = _to;

    final applied = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (ctx) {
        return StatefulBuilder(
          builder: (context, setSheetState) {
            final theme = Theme.of(context);

            Future<void> pickSheetDate(bool isFrom) async {
              final picked = await showDatePicker(
                context: context,
                initialDate: DateTime.now(),
                firstDate: DateTime(2020),
                lastDate: DateTime(2100),
              );
              if (picked != null) {
                setSheetState(() {
                  if (isFrom) {
                    tempFrom = picked;
                  } else {
                    tempTo = picked;
                  }
                });
              }
            }

            return Container(
              decoration: BoxDecoration(
                color: theme.scaffoldBackgroundColor,
                borderRadius: const BorderRadius.vertical(top: Radius.circular(20)),
                boxShadow: const [
                  BoxShadow(color: Colors.black26, blurRadius: 20, spreadRadius: 4),
                ],
              ),
              padding: EdgeInsets.only(
                left: 20,
                right: 20,
                top: 12,
                bottom: MediaQuery.of(context).viewInsets.bottom + 24,
              ),
              child: SingleChildScrollView(
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Center(
                      child: Container(
                        width: 40,
                        height: 4,
                        margin: const EdgeInsets.only(bottom: 16),
                        decoration: BoxDecoration(
                          color: Colors.grey.withValues(alpha: 0.3),
                          borderRadius: BorderRadius.circular(2),
                        ),
                      ),
                    ),
                    Row(
                      mainAxisAlignment: MainAxisAlignment.spaceBetween,
                      children: [
                        Row(
                          children: [
                            Container(
                              padding: const EdgeInsets.all(8),
                              decoration: BoxDecoration(
                                color: theme.colorScheme.primary.withValues(alpha: 0.12),
                                borderRadius: BorderRadius.circular(10),
                              ),
                              child: Icon(Icons.tune, color: theme.colorScheme.primary, size: 20),
                            ),
                            const SizedBox(width: 10),
                            Text(
                              'queue.filter_title'.tr(),
                              style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.bold),
                            ),
                          ],
                        ),
                        IconButton(
                          icon: const Icon(Icons.close),
                          onPressed: () => Navigator.pop(ctx, false),
                        ),
                      ],
                    ),
                    const Divider(height: 24),

                    // Device Filter
                    Text('queue.filter_device'.tr(), style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600, color: Colors.grey)),
                    const SizedBox(height: 8),
                    DropdownButtonFormField<String>(
                      initialValue: tempDevice,
                      isDense: true,
                      isExpanded: true,
                      decoration: InputDecoration(
                        border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                        contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                      ),
                      items: [
                        DropdownMenuItem(value: '', child: Text('queue.all_devices'.tr())),
                        for (final d in _devices) DropdownMenuItem(value: d.deviceCode, child: Text(d.name)),
                      ],
                      onChanged: (v) => setSheetState(() => tempDevice = v ?? ''),
                    ),
                    const SizedBox(height: 16),

                    // Status Filter
                    Text('queue.filter_status'.tr(), style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600, color: Colors.grey)),
                    const SizedBox(height: 8),
                    DropdownButtonFormField<String>(
                      initialValue: tempStatus,
                      isDense: true,
                      isExpanded: true,
                      decoration: InputDecoration(
                        border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                        contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                      ),
                      items: [
                        DropdownMenuItem(value: '', child: Text('queue.all_status'.tr())),
                        DropdownMenuItem(value: 'pending', child: Text('queue.pending'.tr())),
                        DropdownMenuItem(value: 'processing', child: Text('queue.processing'.tr())),
                        DropdownMenuItem(value: 'sent', child: Text('queue.sent'.tr())),
                        DropdownMenuItem(value: 'failed', child: Text('queue.failed'.tr())),
                        DropdownMenuItem(value: 'cancelled', child: Text('queue.cancelled'.tr())),
                      ],
                      onChanged: (v) => setSheetState(() => tempStatus = v ?? ''),
                    ),
                    const SizedBox(height: 16),

                    // Source Filter
                    Text('queue.filter_source'.tr(), style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600, color: Colors.grey)),
                    const SizedBox(height: 8),
                    DropdownButtonFormField<String>(
                      initialValue: tempSource,
                      isDense: true,
                      isExpanded: true,
                      decoration: InputDecoration(
                        border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                        contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                      ),
                      items: [
                        DropdownMenuItem(value: '', child: Text('queue.all_sources'.tr())),
                        DropdownMenuItem(value: 'manual', child: Text('queue.source_manual'.tr())),
                        DropdownMenuItem(value: 'broadcast', child: Text('queue.source_broadcast'.tr())),
                        DropdownMenuItem(value: 'api', child: Text('queue.source_api'.tr())),
                        DropdownMenuItem(value: 'schedule', child: Text('queue.source_schedule'.tr())),
                        DropdownMenuItem(value: 'bot', child: Text('queue.source_bot'.tr())),
                      ],
                      onChanged: (v) => setSheetState(() => tempSource = v ?? ''),
                    ),
                    const SizedBox(height: 16),

                    // Date Range
                    Text('queue.filter_date_range'.tr(), style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600, color: Colors.grey)),
                    const SizedBox(height: 8),
                    Row(
                      children: [
                        Expanded(
                          child: OutlinedButton.icon(
                            style: OutlinedButton.styleFrom(
                              padding: const EdgeInsets.symmetric(vertical: 12, horizontal: 8),
                              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                            ),
                            onPressed: () => pickSheetDate(true),
                            icon: const Icon(Icons.calendar_today, size: 16),
                            label: Text(tempFrom == null ? 'queue.from_date'.tr() : _ymd(tempFrom!)),
                          ),
                        ),
                        const SizedBox(width: 8),
                        Expanded(
                          child: OutlinedButton.icon(
                            style: OutlinedButton.styleFrom(
                              padding: const EdgeInsets.symmetric(vertical: 12, horizontal: 8),
                              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                            ),
                            onPressed: () => pickSheetDate(false),
                            icon: const Icon(Icons.calendar_today, size: 16),
                            label: Text(tempTo == null ? 'queue.to_date'.tr() : _ymd(tempTo!)),
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 24),

                    // Action buttons
                    Row(
                      children: [
                        Expanded(
                          child: OutlinedButton(
                            style: OutlinedButton.styleFrom(
                              padding: const EdgeInsets.symmetric(vertical: 14),
                              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                            ),
                            onPressed: () {
                              setSheetState(() {
                                tempDevice = '';
                                tempStatus = '';
                                tempSource = '';
                                tempFrom = null;
                                tempTo = null;
                              });
                            },
                            child: Text('queue.reset_filter'.tr()),
                          ),
                        ),
                        const SizedBox(width: 12),
                        Expanded(
                          child: FilledButton(
                            style: FilledButton.styleFrom(
                              padding: const EdgeInsets.symmetric(vertical: 14),
                              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                            ),
                            onPressed: () {
                              setState(() {
                                _device = tempDevice;
                                _status = tempStatus;
                                _source = tempSource;
                                _from = tempFrom;
                                _to = tempTo;
                              });
                              Navigator.pop(ctx, true);
                            },
                            child: Text('queue.apply_filter'.tr()),
                          ),
                        ),
                      ],
                    ),
                  ],
                ),
              ),
            );
          },
        );
      },
    );

    if (applied == true) {
      _load();
    }
  }

  Future<void> _load({int offset = 0}) async {
    setState(() => _loading = true);
    final api = ApiService();
    final stats = await api.getQueueStats();
    final page = await api.getQueue(limit: _pageSize, offset: offset, filter: _filter);
    if (!mounted) return;
    setState(() {
      _stats = stats;
      _items = page.items;
      _total = page.total;
      _offset = offset;
      _loading = false;
    });
  }

  ({String label, Color color}) _statusOf(String? s) {
    switch (s) {
      case 'pending':
        return (label: 'queue.pending'.tr(), color: Colors.orange);
      case 'processing':
        return (label: 'queue.processing'.tr(), color: Colors.blue);
      case 'sent':
        return (label: 'queue.sent'.tr(), color: Colors.green);
      case 'delivered':
        return (label: 'queue.delivered'.tr(), color: Colors.green);
      case 'read':
        return (label: 'queue.read'.tr(), color: Colors.green);
      case 'failed':
        return (label: 'queue.failed'.tr(), color: Colors.red);
      case 'cancelled':
        return (label: 'queue.cancelled'.tr(), color: Colors.grey);
      default:
        return (label: s ?? '-', color: Colors.grey);
    }
  }

  ({String label, Color color}) _sourceOf(String? s) {
    switch (s) {
      case 'manual':
        return (label: 'queue.source_manual'.tr(), color: Colors.blue);
      case 'api':
        return (label: 'queue.source_api'.tr(), color: Colors.blue);
      case 'broadcast':
        return (label: 'queue.source_broadcast'.tr(), color: Colors.blue);
      case 'schedule':
        return (label: 'queue.source_schedule'.tr(), color: Colors.green);
      case 'bot':
        return (label: 'queue.source_bot'.tr(), color: Colors.orange);
      case 'ai':
        return (label: 'queue.source_ai'.tr(), color: Colors.orange);
      case 'system':
        return (label: 'queue.source_system'.tr(), color: Colors.grey);
      default:
        return (label: s ?? '-', color: Colors.grey);
    }
  }

  static String _shortDate(String? s) {
    if (s == null || s.isEmpty) return '-';
    final d = DateTime.tryParse(s.replaceFirst(' ', 'T'));
    if (d == null) return s;
    String p(int x) => x.toString().padLeft(2, '0');
    return '${p(d.day)}/${p(d.month)} ${p(d.hour)}:${p(d.minute)}';
  }

  Widget _stat(String label, dynamic value, {Color? color}) {
    return Expanded(
      child: Card(
        margin: const EdgeInsets.symmetric(horizontal: 2),
        child: Padding(
          padding: const EdgeInsets.symmetric(vertical: 8),
          child: Column(children: [
            Text('${value ?? 0}', style: TextStyle(fontSize: 16, fontWeight: FontWeight.bold, color: color)),
            Text(label, style: const TextStyle(fontSize: 10, color: Colors.grey), maxLines: 1, overflow: TextOverflow.ellipsis),
          ]),
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final count = _filterCount;
    final from = _total == 0 ? 0 : _offset + 1;
    final to = _offset + _items.length;
    final pages = (_total / _pageSize).ceil().clamp(1, 1 << 30);
    final page = (_offset ~/ _pageSize) + 1;
    final muted = const TextStyle(fontSize: 12, color: Colors.grey);
    final deviceProv = context.watch<DeviceProvider>();
    final hasDevices = _devices.isNotEmpty || deviceProv.rawDevices.isNotEmpty;

    if (hasDevices && _devices.isEmpty && !_loading) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (mounted) _load(offset: _offset);
      });
    }

    return Scaffold(
      body: !_loading && !hasDevices
          ? NoDeviceRequiredScreen(
              title: 'no_device.title'.tr(),
              description: 'no_device.queue_desc'.tr(),
              onRefresh: () async {
                AppHaptics.lightImpact();
                await Future.wait([
                  _load(offset: _offset),
                  context.read<DeviceProvider>().loadDevices(),
                ]);
              },
            )
          : RefreshIndicator(
        onRefresh: () async {
          AppHaptics.lightImpact();
          await Future.wait([
            _load(offset: _offset),
            context.read<DeviceProvider>().loadDevices(),
          ]);
        },
        child: ListView(
          padding: const EdgeInsets.fromLTRB(16, 16, 16, 24),
          children: [
            // Lima kotak statistik
            Row(children: [
              _stat('queue.pending'.tr(), _stats['pending']),
              _stat('queue.processing'.tr(), _stats['processing']),
              _stat('queue.sent'.tr(), _stats['sent'], color: Colors.green),
              _stat('queue.failed'.tr(), _stats['failed'], color: (_stats['failed'] ?? 0) > 0 ? Colors.red : null),
              _stat('queue.cancelled'.tr(), _stats['cancelled']),
            ]),
            const SizedBox(height: 16),
            Text('queue.title'.tr(), style: Theme.of(context).textTheme.titleMedium),
            const SizedBox(height: 8),
            Row(
              children: [
                Expanded(
                  child: TextField(
                    controller: _q,
                    decoration: InputDecoration(
                      hintText: 'queue.search_hint'.tr(),
                      prefixIcon: const Icon(Icons.search, size: 20),
                      border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                      isDense: true,
                      contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                      suffixIcon: IconButton(icon: const Icon(Icons.arrow_forward, size: 18), onPressed: () => _load()),
                    ),
                    onSubmitted: (_) => _load(),
                  ),
                ),
                const SizedBox(width: 8),
                // Tombol IKON FILTER saja (Mobile App Premium ala Blast & Schedule)
                Stack(
                  clipBehavior: Clip.none,
                  children: [
                    IconButton.filledTonal(
                      onPressed: _openFilterSheet,
                      style: IconButton.styleFrom(
                        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                        backgroundColor: count > 0
                            ? theme.colorScheme.primary.withValues(alpha: 0.18)
                            : null,
                        foregroundColor: count > 0
                            ? theme.colorScheme.primary
                            : null,
                      ),
                      tooltip: 'queue.filter_title'.tr(),
                      icon: const Icon(Icons.tune),
                    ),
                    if (count > 0)
                      Positioned(
                        top: -2,
                        right: -2,
                        child: Container(
                          padding: const EdgeInsets.symmetric(horizontal: 5, vertical: 1),
                          decoration: BoxDecoration(
                            color: Colors.red,
                            borderRadius: BorderRadius.circular(10),
                            border: Border.all(color: theme.scaffoldBackgroundColor, width: 1.5),
                          ),
                          constraints: const BoxConstraints(minWidth: 16, minHeight: 16),
                          child: Text(
                            '$count',
                            style: const TextStyle(color: Colors.white, fontSize: 10, fontWeight: FontWeight.bold),
                            textAlign: TextAlign.center,
                          ),
                        ),
                      ),
                  ],
                ),
              ],
            ),
            const SizedBox(height: 12),
            if (_loading && _items.isEmpty)
              Column(
                children: [
                  AppShimmer.cardPlaceholder(context: context, height: 110),
                  AppShimmer.cardPlaceholder(context: context, height: 110),
                  AppShimmer.cardPlaceholder(context: context, height: 110),
                ],
              )
            else if (_items.isEmpty)
              Center(
                child: Padding(
                  padding: const EdgeInsets.all(24),
                  child: Text(
                    'queue.empty_desc'.tr(),
                    textAlign: TextAlign.center,
                  ),
                ),
              )
            else ...[
              for (final q in _items) _row(q),
              const SizedBox(height: 8),
              Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  Text('queue.page_info'.tr(args: ['$page', '$pages', '$_total']), style: muted),
                  Row(children: [
                    IconButton(
                      icon: const Icon(Icons.chevron_left),
                      onPressed: _offset == 0 ? null : () => _load(offset: (_offset - _pageSize).clamp(0, _total)),
                    ),
                    IconButton(
                      icon: const Icon(Icons.chevron_right),
                      onPressed: to >= _total ? null : () => _load(offset: _offset + _pageSize),
                    ),
                  ]),
                ],
              ),
              Text('$from–$to / $_total', style: muted),
            ],
          ],
        ),
      ),
    );
  }

  Widget _row(Map<String, dynamic> q) {
    final st = _statusOf(q['status']?.toString());
    final src = _sourceOf(q['source']?.toString());
    final text = (q['text'] ?? 'common.empty'.tr()).toString();
    final error = (q['error'] ?? '').toString();
    final target = (q['target_phone'] ?? q['target_jid'] ?? '-').toString();
    return Card(
      margin: const EdgeInsets.only(bottom: 10),
      child: Padding(
        padding: const EdgeInsets.all(12),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(children: [
              Text(_shortDate(q['created_at']?.toString()), style: const TextStyle(fontSize: 12, color: Colors.grey)),
              const Spacer(),
              _chip(st.label, st.color),
              const SizedBox(width: 4),
              _chip(src.label, src.color),
            ]),
            const SizedBox(height: 4),
            Text(target, style: const TextStyle(fontFamily: 'monospace', fontWeight: FontWeight.w600)),
            Text((q['device_code'] ?? '-').toString(), style: const TextStyle(fontSize: 11, color: Colors.grey)),
            const SizedBox(height: 4),
            Text(text, maxLines: 3, overflow: TextOverflow.ellipsis, style: const TextStyle(fontSize: 13)),
            if (error.isNotEmpty)
              Text(error.length > 70 ? '${error.substring(0, 69)}…' : error,
                  style: const TextStyle(fontSize: 11, color: Colors.red)),
          ],
        ),
      ),
    );
  }

  Widget _chip(String text, Color color) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
      decoration: BoxDecoration(color: color.withValues(alpha: 0.12), borderRadius: BorderRadius.circular(10)),
      child: Text(text, style: TextStyle(fontSize: 11, color: color, fontWeight: FontWeight.w600)),
    );
  }
}
