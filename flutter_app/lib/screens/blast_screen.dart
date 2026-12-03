import 'dart:async';
import 'dart:convert';
import 'package:easy_localization/easy_localization.dart';
import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../providers/blast_provider.dart';
import '../providers/device_provider.dart';
import 'helpers/campaign_form_orchestrator.dart';
import '../models/models.dart';
import '../services/api_service.dart';
import '../core/theme/app_haptics.dart';
import '../core/widgets/app_notification.dart';
import '../core/widgets/app_shimmer.dart';
import '../core/widgets/auto_refresh_pill.dart';
import '../core/widgets/no_device_required_screen.dart';

/// Blast & Schedule: satu layar seperti blast.js + jadwal.js.
/// Statistik, filter, daftar kampanye, detail (nomor + owner), buat blast (manual / import /
/// kontak, template, pengulangan, jadwal, delay), dan daftar jadwal.
class BlastScreen extends StatefulWidget {
  const BlastScreen({super.key});

  @override
  State<BlastScreen> createState() => _BlastScreenState();
}

const _blastMonths = [
  'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
  'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
];

String _ymd(DateTime d) => '${d.year}-${d.month.toString().padLeft(2, '0')}-${d.day.toString().padLeft(2, '0')}';

String _shortDate(String? s) {
  if (s == null || s.isEmpty) return '-';
  final d = DateTime.tryParse(s.replaceFirst(' ', 'T'));
  if (d == null) return s;
  String p(int x) => x.toString().padLeft(2, '0');
  return '${p(d.day)}/${p(d.month)} ${p(d.hour)}:${p(d.minute)}';
}

class _BlastScreenState extends State<BlastScreen> {
  // Filter query pencarian
  final _q = TextEditingController();

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      final blast = context.read<BlastProvider>();
      final deviceProv = context.read<DeviceProvider>();
      if (blast.items.isEmpty) {
        blast.load();
      }
      if (deviceProv.rawDevices.isEmpty && !deviceProv.isLoading) {
        deviceProv.loadDevices();
      }
      blast.startAutoRefresh();
    });
  }

  @override
  void dispose() {
    _q.dispose();
    super.dispose();
  }

  Future<void> _openFilterSheet() async {
    final blast = context.read<BlastProvider>();
    String tempState = blast.stateFilter;
    int? tempMonth = blast.monthFilter;
    int? tempYear = blast.yearFilter;
    DateTime? tempFrom = blast.fromFilter;
    DateTime? tempTo = blast.toFilter;

    await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (ctx) {
        return StatefulBuilder(
          builder: (context, setSheetState) {
            final theme = Theme.of(context);
            final thisYear = DateTime.now().year;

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
                    // Handle Bar ala iOS/Modern sheet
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
                            Text('blast.filter_sheet_title'.tr(), style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.bold)),
                          ],
                        ),
                        IconButton(
                          icon: const Icon(Icons.close),
                          onPressed: () => Navigator.pop(ctx, false),
                        ),
                      ],
                    ),
                    const Divider(height: 24),

                    // Status
                    Text('blast.delivery_status'.tr(), style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600, color: Colors.grey)),
                    const SizedBox(height: 8),
                    DropdownButtonFormField<String>(
                      initialValue: tempState,
                      isDense: true,
                      decoration: InputDecoration(
                        border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                        contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                      ),
                      items: [
                        DropdownMenuItem(value: '', child: Text('blast.all_states'.tr())),
                        DropdownMenuItem(value: 'berjalan', child: Text('blast.state_running'.tr())),
                        DropdownMenuItem(value: 'terjadwal', child: Text('blast.state_scheduled'.tr())),
                        DropdownMenuItem(value: 'selesai', child: Text('blast.state_completed'.tr())),
                        DropdownMenuItem(value: 'dihentikan', child: Text('blast.state_stopped'.tr())),
                      ],
                      onChanged: (v) => setSheetState(() => tempState = v ?? ''),
                    ),
                    const SizedBox(height: 16),

                    // Bulan & Tahun
                    Text('blast.month_and_year'.tr(), style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600, color: Colors.grey)),
                    const SizedBox(height: 8),
                    Row(
                      children: [
                        Expanded(
                          child: DropdownButtonFormField<int?>(
                            initialValue: tempMonth,
                            isDense: true,
                            decoration: InputDecoration(
                              border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                              contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                            ),
                            items: [
                              DropdownMenuItem(value: null, child: Text('blast.all_months'.tr())),
                              for (var i = 0; i < 12; i++) DropdownMenuItem(value: i + 1, child: Text(_blastMonths[i])),
                            ],
                            onChanged: (v) {
                              setSheetState(() {
                                tempMonth = v;
                                tempFrom = null;
                                tempTo = null;
                              });
                            },
                          ),
                        ),
                        const SizedBox(width: 10),
                        Expanded(
                          child: DropdownButtonFormField<int?>(
                            initialValue: tempYear,
                            isDense: true,
                            decoration: InputDecoration(
                              border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                              contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                            ),
                            items: [
                              DropdownMenuItem(value: null, child: Text('blast.all_years'.tr())),
                              for (var y = 2026; y <= thisYear + 10; y++) DropdownMenuItem(value: y, child: Text('$y')),
                            ],
                            onChanged: (v) {
                              setSheetState(() {
                                tempYear = v;
                                tempFrom = null;
                                tempTo = null;
                              });
                            },
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 16),

                    // Rentang Tanggal Spesifik
                    Text('blast.specific_date_range'.tr(), style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600, color: Colors.grey)),
                    const SizedBox(height: 8),
                    Row(
                      children: [
                        Expanded(
                          child: OutlinedButton.icon(
                            style: OutlinedButton.styleFrom(
                              padding: const EdgeInsets.symmetric(vertical: 12),
                              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                            ),
                            onPressed: () async {
                              final d = await showDatePicker(
                                context: context,
                                initialDate: tempFrom ?? DateTime.now(),
                                firstDate: DateTime(2020),
                                lastDate: DateTime(2100),
                              );
                              if (d != null) {
                                setSheetState(() {
                                  tempFrom = d;
                                  tempMonth = null;
                                  tempYear = null;
                                });
                              }
                            },
                            icon: const Icon(Icons.calendar_today, size: 16),
                            label: Text(tempFrom == null ? 'blast.date_from'.tr() : _ymd(tempFrom!)),
                          ),
                        ),
                        const SizedBox(width: 10),
                        Expanded(
                          child: OutlinedButton.icon(
                            style: OutlinedButton.styleFrom(
                              padding: const EdgeInsets.symmetric(vertical: 12),
                              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                            ),
                            onPressed: () async {
                              final d = await showDatePicker(
                                context: context,
                                initialDate: tempTo ?? DateTime.now(),
                                firstDate: DateTime(2020),
                                lastDate: DateTime(2100),
                              );
                              if (d != null) {
                                setSheetState(() {
                                  tempTo = d;
                                  tempMonth = null;
                                  tempYear = null;
                                });
                              }
                            },
                            icon: const Icon(Icons.calendar_today, size: 16),
                            label: Text(tempTo == null ? 'blast.date_to'.tr() : _ymd(tempTo!)),
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 24),

                    // Actions
                    Row(
                      children: [
                        Expanded(
                          child: OutlinedButton(
                            style: OutlinedButton.styleFrom(
                              padding: const EdgeInsets.symmetric(vertical: 12),
                              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                            ),
                            onPressed: () {
                              setSheetState(() {
                                tempState = '';
                                tempMonth = null;
                                tempYear = null;
                                tempFrom = null;
                                tempTo = null;
                              });
                            },
                            child: Text('common.reset'.tr()),
                          ),
                        ),
                        const SizedBox(width: 12),
                        Expanded(
                          flex: 2,
                          child: FilledButton(
                            style: FilledButton.styleFrom(
                              padding: const EdgeInsets.symmetric(vertical: 12),
                              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                            ),
                            onPressed: () {
                              blast.setFilters(
                                state: tempState,
                                month: tempMonth,
                                year: tempYear,
                                from: tempFrom,
                                to: tempTo,
                              );
                              Navigator.pop(ctx, true);
                            },
                            child: Text('blast.apply_filter'.tr()),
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
  }

  void _toast(String msg, {bool ok = true}) {
    if (!mounted) return;
    if (ok) {
      AppNotification.showSuccess(context, msg);
    } else {
      AppNotification.showError(context, msg);
    }
  }

  void _resetFilters() {
    _q.clear();
    context.read<BlastProvider>().resetFilters();
  }

  Future<void> _cancel(BlastCampaignModel c) async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text('blast.stop_campaign_confirm_title'.tr(args: [c.name])),
        content: Text('blast.stop_campaign_confirm_desc'.tr(args: ['${c.pendingCount}'])),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: Text('common.cancel'.tr())),
          FilledButton(onPressed: () => Navigator.pop(ctx, true), child: Text('blast.stop_blast_btn'.tr())),
        ],
      ),
    );
    if (ok != true || !mounted) return;
    final res = await context.read<BlastProvider>().cancelCampaign(c.id);
    _toast(res.ok ? 'blast.blast_stopped_toast'.tr() : (res.error ?? 'blast.err_stop_blast'.tr()), ok: res.ok);
  }

  Future<void> _openForm() async {
    final saved = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      builder: (_) => const _BlastForm(),
    );
    if (saved == true && mounted) {
      await context.read<BlastProvider>().load();
    }
  }

  Future<void> _openDetail(BlastCampaignModel c) async {
    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      builder: (_) => _DetailSheet(campaign: c),
    );
    if (mounted) {
      final blast = context.read<BlastProvider>();
      await blast.load(offset: blast.offset, silent: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final blast = context.watch<BlastProvider>();
    final deviceProv = context.watch<DeviceProvider>();
    final hasDevices = blast.hasDevices || deviceProv.rawDevices.isNotEmpty;

    // Jika DeviceProvider sudah punya device tapi BlastProvider belum tahu,
    // trigger blast.load() agar sinkron otomatis
    if (hasDevices && !blast.hasDevices && !blast.loading) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (mounted) {
          blast.load();
        }
      });
    }

    final muted = const TextStyle(fontSize: 12, color: Colors.grey);
    final from = blast.fromItem;
    final to = blast.toItem;

    return Scaffold(
      floatingActionButton: !hasDevices
          ? null
          : Padding(
              padding: const EdgeInsets.only(bottom: 72),
              child: FloatingActionButton.extended(
                onPressed: _openForm,
                icon: const Icon(Icons.add),
                label: Text('blast.create_blast_btn'.tr()),
              ),
            ),
      body: !hasDevices && !blast.loading
          ? NoDeviceRequiredScreen(
              title: 'no_device.title'.tr(),
              description: 'no_device.blast_desc'.tr(),
              onRefresh: () async {
                AppHaptics.lightImpact();
                await Future.wait([
                  blast.load(offset: blast.offset),
                  context.read<DeviceProvider>().loadDevices(),
                ]);
              },
            )
          : RefreshIndicator(
        onRefresh: () async {
          AppHaptics.lightImpact();
          await Future.wait([
            blast.load(offset: blast.offset),
            context.read<DeviceProvider>().loadDevices(),
          ]);
        },
        child: ListView(
          padding: const EdgeInsets.fromLTRB(16, 16, 16, 96),
          children: [
            // Statistik: blastStatsGrid() di blast.js.
            Row(children: [
              _Stat('blast.sent_messages'.tr(), blast.stats['sent'] ?? 0, Colors.green),
              _Stat('blast.failed_messages'.tr(), blast.stats['failed'] ?? 0, Colors.red),
              _Stat('blast.total_messages'.tr(), blast.stats['total'] ?? 0, Colors.blueGrey),
            ]),
            const SizedBox(height: 4),
            Text('blast.waiting_schedule'.tr(args: ['${blast.stats['pending'] ?? 0}']), style: muted),
            const SizedBox(height: 16),

            ..._blastSection(blast, muted, from, to),
          ],
        ),
      ),
    );
  }

  List<Widget> _blastSection(BlastProvider blast, TextStyle muted, int from, int to) {
    final theme = Theme.of(context);
    final count = blast.filterCount;

    return [
      Row(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          Row(
            children: [
              Container(
                width: 7,
                height: 7,
                decoration: BoxDecoration(
                  shape: BoxShape.circle,
                  color: const Color(0xFF10B981),
                  boxShadow: [
                    BoxShadow(
                      color: const Color(0xFF10B981).withValues(alpha: 0.8),
                      blurRadius: 6,
                      spreadRadius: 2,
                    ),
                  ],
                ),
              ),
              const SizedBox(width: 8),
              const Text(
                'Live Campaign Status',
                style: TextStyle(fontSize: 12, fontWeight: FontWeight.bold, letterSpacing: 0.2),
              ),
            ],
          ),
          AutoRefreshPill(
            isRefreshing: blast.isAutoRefreshing || blast.loading,
            lastUpdated: blast.lastUpdated,
            onManualRefresh: () {
              AppHaptics.selectionClick();
              blast.silentRefresh();
            },
            compact: true,
          ),
        ],
      ),
      const SizedBox(height: 12),
      Row(
        children: [
          Expanded(
            child: TextField(
              controller: _q,
              decoration: InputDecoration(
                hintText: 'blast.search_hint'.tr(),
                prefixIcon: const Icon(Icons.search, size: 20),
                border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                isDense: true,
                contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                suffixIcon: IconButton(
                  icon: const Icon(Icons.arrow_forward, size: 18),
                  onPressed: () => blast.setSearchQuery(_q.text),
                ),
              ),
              onSubmitted: (v) => blast.setSearchQuery(v),
            ),
          ),
          const SizedBox(width: 8),
          // Tombol IKON FILTER saja (Mobile App Premium)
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
                tooltip: 'blast.filter_title'.tr(),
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
      if (count > 0 || _q.text.isNotEmpty)
        Padding(
          padding: const EdgeInsets.only(top: 8),
          child: Row(
            children: [
              Expanded(
                child: Wrap(
                  spacing: 6,
                  runSpacing: 4,
                  children: [
                    if (blast.stateFilter.isNotEmpty)
                      Chip(
                        visualDensity: VisualDensity.compact,
                        label: Text('blast.chip_status'.tr(args: [blast.stateFilter]), style: const TextStyle(fontSize: 11)),
                        onDeleted: () => blast.setFilters(state: ''),
                      ),
                    if (blast.monthFilter != null)
                      Chip(
                        visualDensity: VisualDensity.compact,
                        label: Text('blast.chip_month'.tr(args: [_blastMonths[blast.monthFilter! - 1]]), style: const TextStyle(fontSize: 11)),
                        onDeleted: () => blast.setFilters(month: null),
                      ),
                    if (blast.yearFilter != null)
                      Chip(
                        visualDensity: VisualDensity.compact,
                        label: Text('blast.chip_year'.tr(args: ['${blast.yearFilter}']), style: const TextStyle(fontSize: 11)),
                        onDeleted: () => blast.setFilters(year: null),
                      ),
                    if (blast.fromFilter != null || blast.toFilter != null)
                      Chip(
                        visualDensity: VisualDensity.compact,
                        label: Text('${blast.fromFilter != null ? _ymd(blast.fromFilter!) : ''} s/d ${blast.toFilter != null ? _ymd(blast.toFilter!) : ''}', style: const TextStyle(fontSize: 11)),
                        onDeleted: () => blast.setFilters(from: null, to: null),
                      ),
                  ],
                ),
              ),
              TextButton(
                onPressed: _resetFilters,
                style: TextButton.styleFrom(visualDensity: VisualDensity.compact),
                child: const Text('Reset', style: TextStyle(fontSize: 12)),
              ),
            ],
          ),
        ),
      const SizedBox(height: 10),
      Row(children: [
        Expanded(
          child: Text(
            blast.isFiltered
                ? 'blast.filtered_count'.tr(args: ['${blast.total}'])
                : 'blast.count_label'.tr(args: ['${blast.total}']),
            style: muted,
          ),
        ),
        IconButton(
          tooltip: 'common.refresh'.tr(),
          icon: const Icon(Icons.refresh),
          onPressed: () => blast.load(offset: blast.offset),
        ),
      ]),
      if (blast.loading && blast.items.isEmpty)
        Column(
          children: [
            AppShimmer.cardPlaceholder(context: context, height: 130),
            AppShimmer.cardPlaceholder(context: context, height: 130),
            AppShimmer.cardPlaceholder(context: context, height: 130),
          ],
        )
      else if (blast.items.isEmpty)
        Center(
          child: Padding(
            padding: const EdgeInsets.all(24),
            child: Text(
              blast.isFiltered ? 'Tidak ada blast yang cocok dengan filter' : 'Belum ada blast & schedule',
              textAlign: TextAlign.center,
            ),
          ),
        )
      else ...[
        for (final c in blast.items)
          _CampaignCard(
            campaign: c,
            onDetail: () => _openDetail(c),
            onStop: c.status == 'cancelled' || c.pendingCount == 0 ? null : () => _cancel(c),
          ),
        const SizedBox(height: 8),
        _pager(from, to, blast.total, blast.offset, (o) => blast.load(offset: o)),
      ],
    ];
  }

  Widget _pager(int from, int to, int total, int offset, void Function(int) go) {
    return Row(
      mainAxisAlignment: MainAxisAlignment.spaceBetween,
      children: [
        Text('$from–$to / $total', style: const TextStyle(fontSize: 12, color: Colors.grey)),
        Row(children: [
          IconButton(
            icon: const Icon(Icons.chevron_left),
            onPressed: offset == 0 ? null : () => go((offset - BlastProvider.pageSize).clamp(0, total)),
          ),
          IconButton(
            icon: const Icon(Icons.chevron_right),
            onPressed: to >= total ? null : () => go(offset + BlastProvider.pageSize),
          ),
        ]),
      ],
    );
  }
}

class _Stat extends StatelessWidget {
  final String label;
  final dynamic value;
  final Color color;
  const _Stat(this.label, this.value, this.color);

  @override
  Widget build(BuildContext context) {
    return Expanded(
      child: Card(
        margin: const EdgeInsets.symmetric(horizontal: 3),
        child: Padding(
          padding: const EdgeInsets.symmetric(vertical: 10),
          child: Column(children: [
            Text('$value', style: TextStyle(fontSize: 18, fontWeight: FontWeight.bold, color: color)),
            Text(label, style: const TextStyle(fontSize: 11, color: Colors.grey)),
          ]),
        ),
      ),
    );
  }
}

class _CampaignCard extends StatelessWidget {
  final BlastCampaignModel campaign;
  final VoidCallback onDetail;
  final VoidCallback? onStop;
  const _CampaignCard({required this.campaign, required this.onDetail, this.onStop});

  @override
  Widget build(BuildContext context) {
    final c = campaign;
    final color = switch (c.stateLabel) {
      'Dihentikan' => Colors.red,
      'Selesai' => Colors.grey,
      'Terjadwal' => Colors.blue,
      _ => Colors.green,
    };
    final rec = switch (c.recurrenceType) {
      'daily' => 'Harian',
      'weekly' => 'Perminggu',
      'monthly' => 'Bulanan',
      _ => null,
    };
    return Card(
      margin: const EdgeInsets.only(bottom: 12),
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(children: [
              Expanded(child: Text(c.name, style: const TextStyle(fontWeight: FontWeight.bold), overflow: TextOverflow.ellipsis)),
              if (rec != null)
                Padding(
                  padding: const EdgeInsets.only(left: 6),
                  child: Container(
                    padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 1),
                    decoration: BoxDecoration(color: Colors.blue.withValues(alpha: 0.12), borderRadius: BorderRadius.circular(6)),
                    child: Text(rec, style: const TextStyle(fontSize: 10, color: Colors.blue)),
                  ),
                ),
            ]),
            Text(c.deviceCode, style: const TextStyle(fontSize: 11, color: Colors.grey, fontFamily: 'monospace')),
            const SizedBox(height: 6),
            Row(children: [
              Expanded(child: Text(c.createdBy ?? '-', style: const TextStyle(fontSize: 12))),
              Text(_shortDate(c.startAt), style: const TextStyle(fontSize: 12, color: Colors.grey)),
            ]),
            const SizedBox(height: 4),
            Text(
              '${'blast.summary_item_numbers'.tr(args: ['${c.totalContacts}'])} · ${'blast.summary_item_sent'.tr(args: ['${c.sentCount}'])}'
              '${c.failedCount > 0 ? ' · ${'blast.summary_item_failed'.tr(args: ['${c.failedCount}'])}' : ''}',
              style: const TextStyle(fontSize: 12),
            ),
            const SizedBox(height: 6),
            Row(children: [
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
                decoration: BoxDecoration(color: color.withValues(alpha: 0.12), borderRadius: BorderRadius.circular(10)),
                child: Text(
                  switch (c.stateLabel) {
                    'Dihentikan' => 'blast.state_stopped'.tr(),
                    'Selesai' => 'blast.state_completed'.tr(),
                    'Terjadwal' => 'blast.state_scheduled'.tr(),
                    _ => 'blast.state_running'.tr(),
                  },
                  style: TextStyle(fontSize: 11, color: color, fontWeight: FontWeight.w600),
                ),
              ),
              const Spacer(),
              TextButton(onPressed: onDetail, child: Text('common.detail'.tr())),
              if (onStop != null)
                TextButton(
                  onPressed: onStop,
                  style: TextButton.styleFrom(foregroundColor: Theme.of(context).colorScheme.error),
                  child: Text('blast.stop_btn'.tr()),
                ),
            ]),
          ],
        ),
      ),
    );
  }
}

/// Detail kampanye: ringkasan, daftar nomor dengan pagination, owner, dan Hentikan.
class _DetailSheet extends StatefulWidget {
  final BlastCampaignModel campaign;
  const _DetailSheet({required this.campaign});

  @override
  State<_DetailSheet> createState() => _DetailSheetState();
}

class _DetailSheetState extends State<_DetailSheet> {
  static const _pageSize = 20;
  List<Map<String, dynamic>> _rows = [];
  int _total = 0;
  int _offset = 0;
  bool _loading = true;
  List<String> _owners = [];
  String _owner = '';
  final _newOwner = TextEditingController();

  @override
  void initState() {
    super.initState();
    _load();
    _loadOwners();
  }

  @override
  void dispose() {
    _newOwner.dispose();
    super.dispose();
  }

  Future<void> _load({int offset = 0}) async {
    setState(() => _loading = true);
    final page = await ApiService().getBlastRecipients(widget.campaign.id, limit: _pageSize, offset: offset);
    if (!mounted) return;
    setState(() {
      _rows = page.items;
      _total = page.total;
      _offset = offset;
      _loading = false;
    });
  }

  Future<void> _loadOwners() async {
    final r = await ApiService().getBlastOwners();
    if (!mounted) return;
    setState(() {
      _owners = r.items;
      _owner = r.selected;
    });
  }

  Future<void> _addOwner() async {
    final n = _newOwner.text.replaceAll(RegExp(r'\D'), '');
    final norm = n.startsWith('0') ? '62${n.substring(1)}' : n;
    if (norm.length < 9 || norm.length > 16) {
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Isi nomor WA pemilik yang valid (min. 9 angka).')));
      return;
    }
    final res = await ApiService().addBlastOwner(norm);
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(
      content: Text(res.ok ? 'Nomor +$norm ditambahkan dan dipilih.' : (res.error ?? 'Gagal')),
    ));
    if (res.ok) {
      _newOwner.clear();
      await _loadOwners();
    }
  }

  Future<void> _selectOwner(String number) async {
    setState(() => _owner = number);
    final res = await ApiService().selectBlastOwner(number);
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(
      content: Text(res.ok ? 'Nomor pemilik dipilih: +$number.' : (res.error ?? 'Gagal')),
    ));
  }

  Future<void> _forward(Map<String, dynamic> r) async {
    final res = await ApiService().forwardBlastFeedback(int.tryParse('${r['id']}') ?? 0);
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(
      content: Text(res.ok ? 'Balasan diteruskan ke WA pemilik.' : (res.error ?? 'Gagal')),
    ));
    if (res.ok) await _load(offset: _offset);
  }

  @override
  Widget build(BuildContext context) {
    final c = widget.campaign;
    final from = _total == 0 ? 0 : _offset + 1;
    final to = _offset + _rows.length;
    final hasPendingUpgrade = _rows.any((r) => '${r['send_status']}' == 'pending_upgrade');
    final hasPro = ApiService().currentUser?.hasProAccess == true;
    return DraggableScrollableSheet(
      expand: false,
      initialChildSize: 0.9,
      builder: (ctx, scroll) => ListView(
        controller: scroll,
        padding: const EdgeInsets.all(16),
        children: [
          Text(c.name, style: Theme.of(context).textTheme.titleLarge),
          const SizedBox(height: 8),
          Wrap(spacing: 6, runSpacing: 6, children: [
            _badge('blast.badge_numbers'.tr(args: ['${c.totalContacts}']), Colors.blue),
            _badge('blast.badge_sent'.tr(args: ['${c.sentCount}']), Colors.green),
            _badge('blast.badge_failed'.tr(args: ['${c.failedCount}']), Colors.red),
            _badge('blast.badge_waiting'.tr(args: ['${c.pendingCount}']), Colors.grey),
            if (c.status != 'cancelled' && c.pendingCount > 0)
              TextButton(
                onPressed: () async {
                  final res = await ApiService().cancelBlast(c.id);
                  if (!context.mounted) return;
                  ScaffoldMessenger.of(context).showSnackBar(SnackBar(
                    content: Text(res.ok ? 'Blast dihentikan.' : (res.error ?? 'Gagal')),
                  ));
                  if (res.ok) Navigator.pop(context);
                },
                style: TextButton.styleFrom(foregroundColor: Theme.of(context).colorScheme.error),
                child: const Text('Hentikan'),
              ),
            if (hasPendingUpgrade && hasPro)
              FilledButton(
                onPressed: () async {
                  final res = await ApiService().releasePendingBlast(c.id);
                  if (!context.mounted) return;
                  ScaffoldMessenger.of(context).showSnackBar(SnackBar(
                    content: Text(res.ok ? 'Pesan tertunda dijadwalkan untuk dikirim.' : (res.error ?? 'Gagal')),
                  ));
                  if (res.ok) await _load(offset: _offset);
                },
                child: const Text('Kirim Sekarang / Jadwalkan Ulang'),
              ),
          ]),
          const SizedBox(height: 12),
          Container(
            padding: const EdgeInsets.all(12),
            decoration: BoxDecoration(
              color: Theme.of(context).colorScheme.surfaceContainerHighest,
              borderRadius: BorderRadius.circular(10),
            ),
            child: Text(c.message, style: const TextStyle(fontSize: 13)),
          ),
          const SizedBox(height: 16),
          Text('blast.owner_wa_label'.tr(), style: const TextStyle(fontSize: 12, color: Colors.grey)),
          const SizedBox(height: 6),
          if (_owners.isNotEmpty)
            DropdownButtonFormField<String>(
              initialValue: _owners.contains(_owner) ? _owner : null,
              decoration: const InputDecoration(border: OutlineInputBorder(), isDense: true),
              items: [
                for (final n in _owners) DropdownMenuItem(value: n, child: Text('+$n')),
                DropdownMenuItem(value: '__new__', child: Text('blast.add_new_number_item'.tr())),
              ],
              onChanged: (v) {
                if (v == null || v == '__new__') return;
                _selectOwner(v);
              },
            ),
          if (_owners.isEmpty || _owner.isEmpty)
            Row(children: [
              Expanded(
                child: TextField(
                  controller: _newOwner,
                  keyboardType: TextInputType.phone,
                  decoration: const InputDecoration(hintText: '0812xxxxxxx', border: OutlineInputBorder(), isDense: true),
                ),
              ),
              const SizedBox(width: 8),
              FilledButton(onPressed: _addOwner, child: Text('blast.add_and_select_btn'.tr())),
            ]),
          const SizedBox(height: 16),
          if (_loading)
            const Center(child: Padding(padding: EdgeInsets.all(16), child: CircularProgressIndicator()))
          else if (_rows.isEmpty)
            Center(child: Padding(padding: const EdgeInsets.all(16), child: Text('blast.recipient_list_empty'.tr())))
          else ...[
            for (final r in _rows) _recipientRow(r),
            const SizedBox(height: 8),
            Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                Text('$from–$to / $_total', style: const TextStyle(fontSize: 12, color: Colors.grey)),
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
          ],
        ],
      ),
    );
  }

  Widget _badge(String text, Color color) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
      decoration: BoxDecoration(color: color.withValues(alpha: 0.12), borderRadius: BorderRadius.circular(10)),
      child: Text(text, style: TextStyle(fontSize: 11, color: color, fontWeight: FontWeight.w600)),
    );
  }

  Widget _recipientRow(Map<String, dynamic> r) {
    final replied = r['replied'] == true || '${r['has_replied']}' == '1';
    final replyText = (r['reply_text'] ?? r['last_reply_text'] ?? '').toString();
    final forwarded = '${r['forwarded_to_owner']}' == '1';
    return Card(
      margin: const EdgeInsets.only(bottom: 8),
      child: Padding(
        padding: const EdgeInsets.all(10),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(children: [
              Expanded(child: Text('${r['phone'] ?? '-'}', style: const TextStyle(fontFamily: 'monospace', fontWeight: FontWeight.w600))),
              Text(_shortDate(r['send_at']?.toString()), style: const TextStyle(fontSize: 11, color: Colors.grey)),
            ]),
            if ((r['name'] ?? '').toString().isNotEmpty) Text('${r['name']}', style: const TextStyle(fontSize: 12, color: Colors.grey)),
            Text((r['send_status'] ?? 'pending').toString(), style: const TextStyle(fontSize: 12)),
            if ((r['send_error'] ?? '').toString().isNotEmpty)
              Text('${r['send_error']}', style: const TextStyle(fontSize: 11, color: Colors.red)),
            const SizedBox(height: 4),
            if (replied) ...[
              Text('Membalas: $replyText',
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(fontSize: 12, color: Colors.green, fontWeight: FontWeight.w500)),
              Align(
                alignment: Alignment.centerRight,
                child: TextButton(
                  onPressed: forwarded ? null : () => _forward(r),
                  child: Text(forwarded ? 'Diteruskan' : 'Teruskan'),
                ),
              ),
            ] else
              const Text('Belum membalas', style: TextStyle(fontSize: 12, color: Colors.grey)),
          ],
        ),
      ),
    );
  }
}

/// Form buat blast & schedule. Field, aturan, dan payload sama dengan modal blast di blast.js.
class _BlastForm extends StatefulWidget {
  const _BlastForm();

  @override
  State<_BlastForm> createState() => _BlastFormState();
}

class _BlastFormState extends State<_BlastForm> {
  final _name = TextEditingController();
  final _numbers = TextEditingController();
  final _message = TextEditingController();
  final _delayH = TextEditingController(text: '0');
  final _delayM = TextEditingController(text: '0');
  final _delayS = TextEditingController(text: '10');

  List<DeviceModel> _devices = [];
  String? _deviceCode;

  // Mode penerima: manual | import | kontak.
  String _mode = 'manual';
  List<Map<String, String>> _imported = [];
  String _importInfo = '';

  // Kontak (picker dengan draft).
  List<Map<String, dynamic>> _allContacts = [];
  final Map<String, Map<String, String>> _picked = {}; // phone -> recipient
  bool _contactsLoaded = false;

  // Template: 1 = isi pesan, 2+ = diacak per nomor.

  final List<Map<String, dynamic>> _tplPicked = [];

  String _recurrence = 'once';
  final Set<String> _days = {};
  DateTime? _startDate;
  int? _hour;
  int? _minute;

  String _delayPreset = '1'; // '1' | '2' | '3' | 'custom'
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    _init();
  }

  @override
  void dispose() {
    for (final c in [_name, _numbers, _message, _delayH, _delayM, _delayS]) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> _init() async {
    final devices = await ApiService().getDevices();
    if (!mounted) return;
    setState(() {
      _devices = devices;
      final connected = devices.where((d) => d.status == 'connected');
      _deviceCode = connected.isNotEmpty ? connected.first.deviceCode : null;
    });
  }

  void _fail(String msg) {
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(msg)));
  }

  // ---------- Kontak ----------

  Future<void> _loadAllContacts() async {
    final api = ApiService();
    final rows = <Map<String, dynamic>>[];
    var offset = 0;
    while (true) {
      final page = await api.getPersonalContacts(limit: 500, offset: offset);
      rows.addAll(page.items);
      if (page.items.length < 500 || rows.length >= page.total) break;
      offset += 500;
    }
    if (!mounted) return;
    setState(() {
      _allContacts = rows;
      _contactsLoaded = true;
    });
  }

  /// Kontak -> penerima. Nama fallback (nomor sebagai nama) TIDAK dikirim sebagai nama.
  Map<String, String> _recipientOf(Map<String, dynamic> c) {
    return CampaignFormOrchestrator.recipientFromContact(c);
  }

  Future<void> _openContactPicker() async {
    if (!_contactsLoaded) await _loadAllContacts();
    if (!mounted) return;
    final draft = Map<String, Map<String, String>>.from(_picked);
    final result = await showModalBottomSheet<Map<String, Map<String, String>>>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      builder: (_) => _ContactPickerSheet(contacts: _allContacts, initial: draft, recipientOf: _recipientOf),
    );
    if (result != null) {
      setState(() {
        _picked
          ..clear()
          ..addAll(result);
      });
    }
  }

  // ---------- Impor file ----------

  Future<void> _importPicked(String text, {required bool isXlsx}) async {
    // Impor lewat server (previewScheduleImport). Tidak menulis data.
    final body = <String, dynamic>{
      'device_code': _deviceCode ?? '',
      'message': 'x',
      'start_at': '2099-01-01 08:00',
      'delay_min_sec': 60,
      'delay_max_sec': 60,
    };
    if (isXlsx) {
      body['file_base64'] = text;
    } else {
      body['csv'] = text.split('\n').first.contains(RegExp(r'[a-zA-Z]')) ? text : 'nomor\n$text';
    }
    final res = await ApiService().previewScheduleImport(body);
    if (!mounted) return;
    if (!res.ok) {
      setState(() => _importInfo = res.error ?? 'Gagal membaca file');
      return;
    }
    final data = res.data as Map<String, dynamic>;
    final items = (data['items'] as List? ?? []).cast<Map<String, dynamic>>();
    final rejected = (data['rejected'] as List? ?? []).cast<Map<String, dynamic>>();
    setState(() {
      _imported = [for (final i in items) {'phone': (i['phone'] ?? '').toString(), 'name': ''}];
      _importInfo = '${_imported.length} nomor terbaca'
          '${rejected.isNotEmpty ? ' · ${rejected.length} baris dilewati' : ''}';
    });
  }

  // ---------- Template ----------

  Future<void> _openTemplates() async {
    final list = await ApiService().getTemplatePicker();
    if (!mounted) return;
    final picked = await showModalBottomSheet<List<Map<String, dynamic>>>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      builder: (_) => _TemplateSheet(list: list, initialIds: _tplPicked.map((t) => int.tryParse(t['id']?.toString() ?? '') ?? 0).toList()),
    );
    if (picked == null) return;
    setState(() {
      _tplPicked
        ..clear()
        ..addAll(picked);
      if (picked.length == 1) {
        _message.text = (picked.first['body'] ?? '').toString();
      }
    });
  }

  // ---------- Simpan ----------

  List<Map<String, String>> _recipients() {
    switch (_mode) {
      case 'kontak':
        return _picked.values.toList();
      case 'import':
        return _imported;
      default:
        return CampaignFormOrchestrator.parseManualNumbers(_numbers.text);
    }
  }

  /// Delay sama dengan blastDelay() di blast.js.
  ({int min, int max})? _delay() {
    return CampaignFormOrchestrator.calculateDelay(
      preset: _delayPreset,
      customH: _delayH.text,
      customM: _delayM.text,
      customS: _delayS.text,
    );
  }

  String _startAt() {
    return CampaignFormOrchestrator.formatStartAt(_startDate, _hour, _minute);
  }

  Future<void> _save() async {
    final recipients = _recipients();
    final bodies = _tplPicked.map((t) => (t['body'] ?? '').toString()).toList();
    final delay = _delay();

    final validationError = CampaignFormOrchestrator.validateForm(
      deviceCode: _deviceCode,
      recipients: recipients,
      message: _message.text,
      templateBodies: bodies,
      startDate: _startDate,
      hour: _hour,
      delay: delay,
      recurrence: _recurrence,
      weeklyDays: _days,
    );

    if (validationError != null) {
      return _fail(validationError);
    }

    final message = bodies.length >= 2 ? bodies.first : _message.text;

    // Kalau 2+ template, tiap nomor dapat salah satu secara acak (assignTemplates).
    final rnd = <Map<String, String>>[];
    if (bodies.length >= 2) {
      final r = DateTime.now().millisecondsSinceEpoch;
      for (var i = 0; i < recipients.length; i++) {
        final k = (r + i * 7919) % bodies.length;
        rnd.add({...recipients[i], 'message': bodies[k]});
      }
    }

    setState(() => _busy = true);
    final res = await ApiService().createBlast(
      deviceCode: _deviceCode!,
      message: message,
      recipients: bodies.length >= 2 ? rnd : recipients,
      delayMinSec: delay!.min,
      delayMaxSec: delay.max,
      name: _name.text.trim(),
      startAt: _startAt(),
      recurrenceType: _recurrence,
      recurrenceDays: _recurrence == 'weekly' ? (_days.toList()..sort()).join(',') : '',
    );
    if (!mounted) return;
    setState(() => _busy = false);
    if (res.ok) {
      final d = res.data as Map<String, dynamic>? ?? {};
      final skipped = int.tryParse('${d['skipped'] ?? 0}') ?? 0;
      final pendingUpgrade = int.tryParse('${d['pending_upgrade_count'] ?? 0}') ?? 0;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(
        content: Text('"${d['name'] ?? ''}" dijadwalkan untuk ${d['total_contacts'] ?? recipients.length} nomor'
            '${skipped > 0 ? ', $skipped nomor dilewati (tidak valid, dobel, atau blacklist)' : ''}.'),
      ));
      if (pendingUpgrade > 0) {
        await showDialog<void>(
          context: context,
          builder: (ctx) => AlertDialog(
            title: const Text('Peringatan'),
            content: const Text(
              'Sebagian pesan tertunda (pending) karena limit paket Free. Upgrade ke PRO untuk mengirim sisanya.',
            ),
            actions: [
              TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('OK')),
            ],
          ),
        );
      }
      if (!mounted) return;
      Navigator.pop(context, true);
    } else {
      _fail(res.error ?? 'Gagal membuat blast');
    }
  }

  @override
  Widget build(BuildContext context) {
    final connected = _devices.where((d) => d.status == 'connected').toList();
    final muted = const TextStyle(fontSize: 12, color: Colors.grey);
    return DraggableScrollableSheet(
      expand: false,
      initialChildSize: 0.95,
      builder: (ctx, scroll) => ListView(
        controller: scroll,
        padding: EdgeInsets.fromLTRB(16, 16, 16, MediaQuery.viewInsetsOf(context).bottom + 16),
        children: [
          Text('Buat Blast & Schedule', style: Theme.of(context).textTheme.titleLarge),
          const SizedBox(height: 12),
          DropdownButtonFormField<String>(
            initialValue: _deviceCode,
            decoration: InputDecoration(labelText: '${'devices.title'.tr().toUpperCase()} *', border: const OutlineInputBorder()),
            items: [for (final d in connected) DropdownMenuItem(value: d.deviceCode, child: Text('${d.name} (${d.deviceCode})'))],
            onChanged: (v) => setState(() => _deviceCode = v),
          ),
          if (connected.isEmpty) Text('blast.pair_device_hint'.tr(), style: muted),
          const SizedBox(height: 10),
          TextField(
            controller: _name,
            maxLength: 191,
            decoration: InputDecoration(labelText: 'blast.blast_name_label'.tr(), hintText: 'blast.blast_name_hint'.tr(), border: const OutlineInputBorder()),
          ),
          const SizedBox(height: 10),
          Text('blast.target_numbers_label'.tr()),
          const SizedBox(height: 6),
          SegmentedButton<String>(
            segments: [
              ButtonSegment(value: 'manual', label: Text('blast.mode_manual'.tr())),
              ButtonSegment(value: 'import', label: Text('blast.mode_import'.tr())),
              ButtonSegment(value: 'kontak', label: Text('blast.mode_contacts'.tr())),
            ],
            selected: {_mode},
            onSelectionChanged: (s) => setState(() => _mode = s.first),
          ),
          const SizedBox(height: 8),
          if (_mode == 'manual')
            TextField(
              controller: _numbers,
              minLines: 3,
              maxLines: 6,
              decoration: InputDecoration(
                hintText: 'blast.manual_numbers_hint'.tr(),
                helperText: 'blast.manual_numbers_helper'.tr(),
                border: const OutlineInputBorder(),
              ),
            ),
          if (_mode == 'import') ...[
            Text('blast.import_helper'.tr(), style: muted),
            const SizedBox(height: 6),
            OutlinedButton.icon(
              onPressed: _pickImportFile,
              icon: const Icon(Icons.upload_file),
              label: Text('blast.pick_file_btn'.tr()),
            ),
            if (_importInfo.isNotEmpty) Padding(padding: const EdgeInsets.only(top: 6), child: Text(_importInfo, style: muted)),
          ],
          if (_mode == 'kontak') ...[
            Row(children: [
              Chip(label: Text('blast.contacts_selected_count'.tr(args: ['${_picked.length}']))),
              const SizedBox(width: 8),
              OutlinedButton(
                onPressed: _openContactPicker,
                child: Text(_picked.isEmpty ? 'blast.pick_from_contacts_btn'.tr() : 'blast.change_selection_btn'.tr()),
              ),
            ]),
          ],
          const SizedBox(height: 10),
          Row(children: [
            Expanded(child: Text('blast.message_header'.tr(), style: const TextStyle(fontWeight: FontWeight.w600))),
            TextButton(onPressed: _openTemplates, child: Text('blast.pick_template_btn'.tr())),
          ]),
          TextField(
            controller: _message,
            minLines: 3,
            maxLines: 6,
            enabled: _tplPicked.length < 2,
            decoration: InputDecoration(
              hintText: 'blast.message_input_hint'.tr(),
              border: const OutlineInputBorder(),
            ),
          ),
          if (_tplPicked.length >= 2)
            Container(
              margin: const EdgeInsets.only(top: 8),
              padding: const EdgeInsets.all(12),
              decoration: BoxDecoration(
                color: Colors.blue.withValues(alpha: 0.08),
                borderRadius: BorderRadius.circular(10),
              ),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text('blast.multi_templates_note'.tr(args: ['${_tplPicked.length}'])),
                  const SizedBox(height: 6),
                  Wrap(spacing: 6, runSpacing: 6, children: [
                    for (final t in _tplPicked)
                      Chip(label: Text('${t['name']}'), visualDensity: VisualDensity.compact),
                  ]),
                  const SizedBox(height: 6),
                  TextButton(
                    onPressed: () => setState(() {
                      _tplPicked.clear();
                    }),
                    child: Text('blast.cancel_selection_btn'.tr()),
                  ),
                ],
              ),
            ),
          const SizedBox(height: 10),
          DropdownButtonFormField<String>(
            initialValue: _recurrence,
            decoration: InputDecoration(labelText: 'blast.schedule_type_label'.tr(), border: const OutlineInputBorder()),
            items: [
              DropdownMenuItem(value: 'once', child: Text('blast.recurrence_once'.tr())),
              DropdownMenuItem(value: 'daily', child: Text('blast.recurrence_daily'.tr())),
              DropdownMenuItem(value: 'weekly', child: Text('blast.recurrence_weekly'.tr())),
              DropdownMenuItem(value: 'monthly', child: Text('blast.recurrence_monthly'.tr())),
            ],
            onChanged: (v) => setState(() => _recurrence = v ?? 'once'),
          ),
          Text('blast.recurrence_helper'.tr(), style: muted),
          if (_recurrence == 'weekly') ...[
            const SizedBox(height: 8),
            Wrap(spacing: 6, children: [
              for (final e in const [('1', 'Sen'), ('2', 'Sel'), ('3', 'Rab'), ('4', 'Kam'), ('5', 'Jum'), ('6', 'Sab'), ('0', 'Min')])
                FilterChip(
                  label: Text(e.$2),
                  selected: _days.contains(e.$1),
                  onSelected: (on) => setState(() {
                    if (on) {
                      _days.add(e.$1);
                    } else {
                      _days.remove(e.$1);
                    }
                  }),
                ),
            ]),
          ],
          const SizedBox(height: 10),
          Row(children: [
            Expanded(
              child: OutlinedButton.icon(
                onPressed: () async {
                  final d = await showDatePicker(
                    context: context,
                    initialDate: DateTime.now(),
                    firstDate: DateTime(2020),
                    lastDate: DateTime(2100),
                  );
                  if (d != null) setState(() => _startDate = d);
                },
                icon: const Icon(Icons.calendar_today, size: 16),
                label: Text(_startDate == null ? 'blast.start_date_btn'.tr() : _ymd(_startDate!)),
              ),
            ),
            const SizedBox(width: 8),
            _numDrop(label: 'blast.hour_label'.tr(), value: _hour, max: 23, onChanged: (v) => setState(() => _hour = v)),
            const SizedBox(width: 6),
            const Text(':'),
            const SizedBox(width: 6),
            _numDrop(label: 'blast.minute_label'.tr(), value: _minute, max: 59, onChanged: (v) => setState(() => _minute = v)),
          ]),
          Text('blast.start_now_helper'.tr(), style: muted),
          const SizedBox(height: 10),
          DropdownButtonFormField<String>(
            initialValue: _delayPreset,
            decoration: InputDecoration(labelText: 'blast.delay_label'.tr(), border: const OutlineInputBorder()),
            items: [
              DropdownMenuItem(value: '1', child: Text('blast.delay_1m'.tr())),
              DropdownMenuItem(value: '2', child: Text('blast.delay_2m'.tr())),
              DropdownMenuItem(value: '3', child: Text('blast.delay_3m'.tr())),
              DropdownMenuItem(value: 'custom', child: Text('blast.delay_custom'.tr())),
            ],
            onChanged: (v) => setState(() => _delayPreset = v ?? '1'),
          ),
          if (_delayPreset == 'custom') ...[
            const SizedBox(height: 8),
            Row(children: [
              Expanded(child: TextField(controller: _delayH, keyboardType: TextInputType.number, decoration: InputDecoration(labelText: 'blast.hours_unit'.tr(), border: const OutlineInputBorder()))),
              const SizedBox(width: 6),
              Expanded(child: TextField(controller: _delayM, keyboardType: TextInputType.number, decoration: InputDecoration(labelText: 'blast.minutes_unit'.tr(), border: const OutlineInputBorder()))),
              const SizedBox(width: 6),
              Expanded(child: TextField(controller: _delayS, keyboardType: TextInputType.number, decoration: InputDecoration(labelText: 'blast.seconds_unit'.tr(), border: const OutlineInputBorder()))),
            ]),
            Text('blast.custom_delay_helper'.tr(), style: muted),
          ],
          const SizedBox(height: 16),
          FilledButton(
            onPressed: _busy ? null : _save,
            child: Text(_busy ? 'blast.saving'.tr() : 'common.save'.tr()),
          ),
        ],
      ),
    );
  }

  Widget _numDrop({required String label, required int? value, required int max, required ValueChanged<int?> onChanged}) {
    return SizedBox(
      width: 80,
      child: DropdownButtonFormField<int>(
        initialValue: value,
        isDense: true,
        decoration: InputDecoration(labelText: label, border: const OutlineInputBorder(), isDense: true),
        items: [for (var i = 0; i <= max; i++) DropdownMenuItem(value: i, child: Text(i.toString().padLeft(2, '0')))],
        onChanged: onChanged,
      ),
    );
  }

  Future<void> _pickImportFile() async {
    final files = await FilePicker.pickFiles(
      type: FileType.custom,
      allowedExtensions: const ['xlsx', 'csv', 'tsv', 'txt'],
    );
    if (files.isEmpty) return;
    final f = files.first;
    final bytes = await f.readAsBytes();
    final isXlsx = (f.extension ?? '').toLowerCase() == 'xlsx';
    if (isXlsx) {
      await _importPicked(base64Encode(bytes), isXlsx: true);
    } else {
      await _importPicked(utf8.decode(bytes, allowMalformed: true), isXlsx: false);
    }
  }
}

class _ContactPickerSheet extends StatefulWidget {
  final List<Map<String, dynamic>> contacts;
  final Map<String, Map<String, String>> initial;
  final Map<String, String> Function(Map<String, dynamic>) recipientOf;
  const _ContactPickerSheet({required this.contacts, required this.initial, required this.recipientOf});

  @override
  State<_ContactPickerSheet> createState() => _ContactPickerSheetState();
}

class _ContactPickerSheetState extends State<_ContactPickerSheet> {
  final _q = TextEditingController();
  late final Map<String, Map<String, String>> _draft = Map.of(widget.initial);

  @override
  void dispose() {
    _q.dispose();
    super.dispose();
  }

  List<Map<String, dynamic>> get _filtered {
    final q = _q.text.trim().toLowerCase();
    return widget.contacts.where((c) {
      if (q.isEmpty) return true;
      final phone = (c['phone_number'] ?? '').toString();
      final name = (c['display_name'] ?? '').toString().toLowerCase();
      return phone.contains(q) || name.contains(q);
    }).toList();
  }

  @override
  Widget build(BuildContext context) {
    final rows = _filtered;
    return DraggableScrollableSheet(
      expand: false,
      initialChildSize: 0.9,
      builder: (ctx, scroll) => Column(
        children: [
          Padding(
            padding: const EdgeInsets.all(12),
            child: TextField(
              controller: _q,
              onChanged: (_) => setState(() {}),
              decoration: InputDecoration(hintText: 'blast.search_contacts_hint'.tr(), prefixIcon: const Icon(Icons.search), border: const OutlineInputBorder()),
            ),
          ),
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 12),
            child: Row(children: [
              Text('blast.contacts_selected_total'.tr(args: ['${_draft.length}', '${widget.contacts.length}']), style: const TextStyle(fontSize: 12)),
              const Spacer(),
              TextButton(
                onPressed: () => setState(() {
                  for (final c in rows) {
                    final r = widget.recipientOf(c);
                    _draft[r['phone']!] = r;
                  }
                }),
                child: Text('blast.select_all_btn'.tr()),
              ),
              TextButton(
                onPressed: () => setState(() {
                  for (final c in rows) {
                    _draft.remove((c['phone_number'] ?? '').toString());
                  }
                }),
                child: Text('blast.deselect_all_btn'.tr()),
              ),
            ]),
          ),
          Expanded(
            child: ListView.builder(
              controller: scroll,
              itemCount: rows.length,
              itemBuilder: (_, i) {
                final c = rows[i];
                final phone = (c['phone_number'] ?? '').toString();
                final checked = _draft.containsKey(phone);
                final fallback = c['name_is_fallback'] == true;
                return CheckboxListTile(
                  dense: true,
                  value: checked,
                  title: Text(fallback ? 'contacts.without_name'.tr() : (c['display_name'] ?? '').toString()),
                  subtitle: Text(phone),
                  onChanged: (v) => setState(() {
                    if (v == true) {
                      _draft[phone] = widget.recipientOf(c);
                    } else {
                      _draft.remove(phone);
                    }
                  }),
                );
              },
            ),
          ),
          Padding(
            padding: const EdgeInsets.all(12),
            child: Row(children: [
              Expanded(child: OutlinedButton(onPressed: () => Navigator.pop(context), child: Text('common.cancel'.tr()))),
              const SizedBox(width: 8),
              Expanded(child: FilledButton(onPressed: () => Navigator.pop(context, _draft), child: Text('common.save'.tr()))),
            ]),
          ),
        ],
      ),
    );
  }
}

class _TemplateSheet extends StatefulWidget {
  final List<Map<String, dynamic>> list;
  final List<int> initialIds;
  const _TemplateSheet({required this.list, required this.initialIds});

  @override
  State<_TemplateSheet> createState() => _TemplateSheetState();
}

class _TemplateSheetState extends State<_TemplateSheet> {
  final _q = TextEditingController();
  late final Set<int> _ids = widget.initialIds.toSet();
  final Map<int, String> _bodies = {};

  @override
  void dispose() {
    _q.dispose();
    super.dispose();
  }

  Future<void> _preview(int id) async {
    if (_bodies.containsKey(id)) {
      setState(() => _bodies.remove(id));
      return;
    }
    final t = await ApiService().getTemplate(id);
    if (!mounted) return;
    setState(() => _bodies[id] = (t?['body'] ?? '(kosong)').toString());
  }

  @override
  Widget build(BuildContext context) {
    final q = _q.text.trim().toLowerCase();
    final rows = widget.list.where((t) => q.isEmpty || (t['name'] ?? '').toString().toLowerCase().contains(q)).toList();
    return DraggableScrollableSheet(
      expand: false,
      initialChildSize: 0.8,
      builder: (ctx, scroll) => Column(
        children: [
          Padding(
            padding: const EdgeInsets.all(12),
            child: TextField(
              controller: _q,
              onChanged: (_) => setState(() {}),
              decoration: InputDecoration(hintText: 'blast.search_templates_hint'.tr(), prefixIcon: const Icon(Icons.search), border: const OutlineInputBorder()),
            ),
          ),
          Expanded(
            child: rows.isEmpty
                ? Center(child: Text('blast.no_templates_yet'.tr()))
                : ListView.builder(
                    controller: scroll,
                    itemCount: rows.length,
                    itemBuilder: (_, i) {
                      final t = rows[i];
                      final id = int.tryParse('${t['id']}') ?? 0;
                      return CheckboxListTile(
                        value: _ids.contains(id),
                        title: InkWell(
                          onTap: () => _preview(id),
                          child: Text('${t['name']}', style: const TextStyle(decoration: TextDecoration.underline)),
                        ),
                        subtitle: _bodies.containsKey(id) ? Text(_bodies[id]!) : null,
                        onChanged: (v) => setState(() {
                          if (v == true) {
                            _ids.add(id);
                          } else {
                            _ids.remove(id);
                          }
                        }),
                      );
                    },
                  ),
          ),
          Padding(
            padding: const EdgeInsets.all(12),
            child: FilledButton(
              onPressed: () async {
                final picked = <Map<String, dynamic>>[];
                for (final id in _ids) {
                  final t = await ApiService().getTemplate(id);
                  if (t != null) picked.add({'id': id, 'name': t['name'], 'body': t['body'] ?? ''});
                }
                if (!context.mounted) return;
                Navigator.pop(context, picked);
              },
              child: const Text('Pakai Template'),
            ),
          ),
        ],
      ),
    );
  }
}
