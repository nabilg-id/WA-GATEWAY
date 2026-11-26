import 'dart:io';
import 'dart:typed_data';
import 'package:flutter/material.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:path_provider/path_provider.dart';
import 'package:pdf/pdf.dart';
import 'package:pdf/widgets.dart' as pw;
import 'package:printing/printing.dart';
import 'package:share_plus/share_plus.dart';
import 'package:go_router/go_router.dart';
import '../models/models.dart';
import '../services/api_service.dart';
import '../core/constants/roles.dart';
import '../core/widgets/app_notification.dart';
import '../core/widgets/app_shimmer.dart';
import '../core/widgets/home_overview_card.dart';

/// Laporan: preview tabel dengan pagination client-side + filter bottom sheet premium + export CSV, Excel, dan Cetak/PDF aman tanpa red screen.
class ReportsScreen extends StatefulWidget {
  const ReportsScreen({super.key});

  @override
  State<ReportsScreen> createState() => _ReportsScreenState();
}

class _ReportsScreenState extends State<ReportsScreen> {
  String _moduleName(String mod) {
    switch (mod) {
      case 'contacts':
        return 'reports.module_contacts'.tr();
      case 'messages':
        return 'reports.module_messages'.tr();
      case 'schedules':
        return 'reports.module_schedules'.tr();
      case 'blast':
        return 'reports.module_blast'.tr();
      case 'devices':
        return 'reports.module_devices'.tr();
      case 'replies':
        return 'reports.module_replies'.tr();
      default:
        return mod;
    }
  }

  String _module = 'messages';
  final _q = TextEditingController();
  DateTime? _from;
  DateTime? _to;
  bool _loading = false;
  bool _busy = false;
  Map<String, dynamic>? _data;

  // Pagination state
  int _page = 0;
  static const int _pageSize = 15;

  HomeOverview? _overview;
  int _overviewPage = 0;
  final PageController _pc = PageController(viewportFraction: 0.92);

  @override
  void initState() {
    super.initState();
    _load();
    _loadOverview();
  }

  @override
  void dispose() {
    _pc.dispose();
    _q.dispose();
    super.dispose();
  }

  Future<void> _loadOverview() async {
    final overview = await ApiService().getHomeOverview();
    if (mounted) {
      setState(() => _overview = overview);
    }
  }

  Map<String, String> get _filter => {
        if (_q.text.trim().isNotEmpty) 'q': _q.text.trim(),
        if (_from != null) 'date_from': _fmt(_from!),
        if (_to != null) 'date_to': _fmt(_to!),
      };

  int get _filterCount {
    int c = 0;
    if (_from != null) c++;
    if (_to != null) c++;
    return c;
  }

  static String _fmt(DateTime d) =>
      '${d.year}-${d.month.toString().padLeft(2, '0')}-${d.day.toString().padLeft(2, '0')}';

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _page = 0; // reset pagination ke halaman pertama tiap load data baru
    });
    final data = await ApiService().getReportData(_module, filter: _filter);
    if (mounted) {
      setState(() {
        _data = data;
        _loading = false;
      });
    }
  }

  void _resetFilters() {
    _q.clear();
    setState(() {
      _from = null;
      _to = null;
    });
    _load();
  }

  Future<void> _openFilterSheet() async {
    String tempModule = _module;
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
                            Text(
                              'reports.filter_title'.tr(),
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

                    // Modul Laporan
                    Text('reports.select_module'.tr(),
                        style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600, color: Colors.grey)),
                    const SizedBox(height: 8),
                    DropdownButtonFormField<String>(
                      initialValue: tempModule,
                      isDense: true,
                      decoration: InputDecoration(
                        border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                        contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                      ),
                      items: [
                        for (final mod in ['contacts', 'messages', 'schedules', 'blast', 'devices', 'replies'])
                          DropdownMenuItem(value: mod, child: Text(_moduleName(mod))),
                      ],
                      onChanged: (v) {
                        if (v != null) setSheetState(() => tempModule = v);
                      },
                    ),
                    const SizedBox(height: 16),

                    // Rentang Tanggal
                    Text('reports.date_range'.tr(),
                        style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600, color: Colors.grey)),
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
                              final picked = await showDatePicker(
                                context: context,
                                initialDate: tempFrom ?? DateTime.now(),
                                firstDate: DateTime(2020),
                                lastDate: DateTime(2100),
                              );
                              if (picked != null) {
                                setSheetState(() => tempFrom = picked);
                              }
                            },
                            icon: const Icon(Icons.calendar_today, size: 16),
                            label: Text(tempFrom == null ? 'common.from'.tr() : _fmt(tempFrom!)),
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
                              final picked = await showDatePicker(
                                context: context,
                                initialDate: tempTo ?? DateTime.now(),
                                firstDate: DateTime(2020),
                                lastDate: DateTime(2100),
                              );
                              if (picked != null) {
                                setSheetState(() => tempTo = picked);
                              }
                            },
                            icon: const Icon(Icons.calendar_today, size: 16),
                            label: Text(tempTo == null ? 'common.to'.tr() : _fmt(tempTo!)),
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 24),

                    // Tombol Aksi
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
                                tempFrom = null;
                                tempTo = null;
                              });
                            },
                            child: const Text('Reset Tanggal'),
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
                              setState(() {
                                _module = tempModule;
                                _from = tempFrom;
                                _to = tempTo;
                              });
                              Navigator.pop(ctx, true);
                            },
                            child: const Text('Terapkan Filter'),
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

  Future<void> _export(String format) async {
    setState(() => _busy = true);
    try {
      final bytes = await ApiService().downloadReport(_module, format, filter: _filter);
      if (bytes == null) {
        _toast('reports.err_download_report'.tr());
        return;
      }
      final dir = await getTemporaryDirectory();
      final name = 'laporan_${_module}_${DateTime.now().millisecondsSinceEpoch}.$format';
      final file = File('${dir.path}/$name');
      await file.writeAsBytes(bytes);
      await SharePlus.instance.share(ShareParams(files: [XFile(file.path)], subject: name));
    } catch (e) {
      _toast('reports.err_export_report'.tr(args: ['$e']));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  /// Sanitasi string agar aman dari karakter khusus, emoji, atau newlines panjang di sel PDF
  String _safeCell(dynamic val, {int maxLen = 120}) {
    if (val == null) return '-';
    var s = val.toString();
    // Hilangkan karakter kontrol dan batasi newlines
    s = s.replaceAll(RegExp(r'[\u0000-\u0008\u000B\u000C\u000E-\u001F]'), '');
    s = s.replaceAll('\r', '').replaceAll('\n', ' ');
    if (s.length > maxLen) {
      s = '${s.substring(0, maxLen)}...';
    }
    return s.trim().isEmpty ? '-' : s.trim();
  }

  Future<Uint8List> _buildPdf() async {
    if (_data == null) {
      throw Exception('Data laporan kosong');
    }
    final d = _data!;
    final rawHeaders = (d['headers'] as List?) ?? [];
    final headers = rawHeaders.map((e) => _safeCell(e, maxLen: 30)).toList();
    final rawRows = (d['rows'] as List?) ?? [];

    // Batasi data cetak maksimum 200 baris agar dokumen cepat dan ringan di mobile
    const maxPrintRows = 200;
    const rowsPerPage = 20;

    final safeRows = rawRows.take(maxPrintRows).map((r) {
      if (r is List) {
        return r.map((c) => _safeCell(c, maxLen: 80)).toList();
      }
      return [_safeCell(r, maxLen: 80)];
    }).toList();

    final doc = pw.Document();
    final title = _safeCell(d['title'] ?? _moduleName(_module), maxLen: 60);

    // Dapatkan font standar yang aman offline (fallback aman)
    pw.Font baseFont;
    pw.Font boldFont;
    try {
      baseFont = await PdfGoogleFonts.openSansRegular();
      boldFont = await PdfGoogleFonts.openSansBold();
    } catch (_) {
      baseFont = pw.Font.helvetica();
      boldFont = pw.Font.helveticaBold();
    }

    final totalPages = (safeRows.isEmpty ? 1 : (safeRows.length / rowsPerPage).ceil());

    if (safeRows.isEmpty) {
      doc.addPage(pw.Page(
        pageFormat: PdfPageFormat.a4.landscape,
        margin: const pw.EdgeInsets.all(24),
        build: (context) => pw.Column(
          crossAxisAlignment: pw.CrossAxisAlignment.start,
          children: [
            pw.Text(title, style: pw.TextStyle(font: boldFont, fontSize: 16, fontWeight: pw.FontWeight.bold)),
            pw.SizedBox(height: 16),
            pw.Text('reports.no_report_data_pdf'.tr(), style: pw.TextStyle(font: baseFont, fontSize: 10)),
          ],
        ),
      ));
    } else {
      for (var pageIdx = 0; pageIdx < totalPages; pageIdx++) {
        final chunk = safeRows.skip(pageIdx * rowsPerPage).take(rowsPerPage).toList();
        final pageNum = pageIdx + 1;

        doc.addPage(pw.Page(
          pageFormat: PdfPageFormat.a4.landscape,
          margin: const pw.EdgeInsets.symmetric(horizontal: 24, vertical: 20),
          build: (context) => pw.Column(
            crossAxisAlignment: pw.CrossAxisAlignment.start,
            children: [
              // Header Tiap Halaman
              pw.Row(
                mainAxisAlignment: pw.MainAxisAlignment.spaceBetween,
                children: [
                  pw.Text(
                    title,
                    style: pw.TextStyle(font: boldFont, fontSize: 14, fontWeight: pw.FontWeight.bold),
                  ),
                  pw.Text(
                    'reports.pdf_page'.tr(args: ['$pageNum', '$totalPages']),
                    style: pw.TextStyle(font: baseFont, fontSize: 8, color: PdfColors.grey700),
                  ),
                ],
              ),
              pw.SizedBox(height: 4),
              pw.Row(
                mainAxisAlignment: pw.MainAxisAlignment.spaceBetween,
                children: [
                  pw.Text(
                    'Total: ${rawRows.length} data ${rawRows.length > maxPrintRows ? "reports.pdf_truncated".tr(args: ["$maxPrintRows"]) : ""} | Modul: ${_moduleName(_module)}',
                    style: pw.TextStyle(font: baseFont, fontSize: 8, color: PdfColors.grey600),
                  ),
                  pw.Text(
                    'reports.pdf_printed_at'.tr(args: [_fmt(DateTime.now())]),
                    style: pw.TextStyle(font: baseFont, fontSize: 8, color: PdfColors.grey600),
                  ),
                ],
              ),
              pw.Divider(thickness: 0.5, color: PdfColors.grey400),
              pw.SizedBox(height: 6),

              // Tabel Per Halaman (Pasti Pas dan Anti-Overflow)
              if (headers.isNotEmpty)
                pw.TableHelper.fromTextArray(
                  headers: headers,
                  data: chunk,
                  headerStyle: pw.TextStyle(
                    font: boldFont,
                    fontSize: 7.5,
                    fontWeight: pw.FontWeight.bold,
                    color: PdfColors.white,
                  ),
                  headerDecoration: const pw.BoxDecoration(color: PdfColors.blueGrey800),
                  cellStyle: pw.TextStyle(font: baseFont, fontSize: 7),
                  cellPadding: const pw.EdgeInsets.symmetric(horizontal: 4, vertical: 3),
                  cellAlignment: pw.Alignment.centerLeft,
                ),
            ],
          ),
        ));
      }
    }

    return doc.save();
  }

  /// Preview cetak di dalam aplikasi dengan penanganan error agar tidak ada Red Screen.
  void _preview() {
    if (_data == null) {
      _toast('reports.no_report_data_available'.tr());
      return;
    }
    final rows = (_data?['rows'] as List?) ?? [];
    if (rows.isEmpty) {
      _toast('reports.no_printable_data'.tr());
      return;
    }

    Navigator.of(context).push(MaterialPageRoute(
      builder: (_) => Scaffold(
        appBar: AppBar(
          leading: IconButton(
            icon: const Icon(Icons.arrow_back),
            tooltip: 'common.back'.tr(),
            onPressed: () => Navigator.pop(context),
          ),
          title: Text('reports.print_preview'.tr()),
        ),
        body: PdfPreview(
          build: (_) => _buildPdf(),
          allowSharing: true,
          canChangeOrientation: false,
          canChangePageFormat: false,
          loadingWidget: Center(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                const CircularProgressIndicator(),
                const SizedBox(height: 12),
                Text('reports.preparing_pdf'.tr()),
              ],
            ),
          ),
          onError: (context, error) {
            return Center(
              child: Padding(
                padding: const EdgeInsets.all(24),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    const Icon(Icons.error_outline, size: 48, color: Colors.red),
                    const SizedBox(height: 12),
                    Text(
                      'reports.pdf_error'.tr(),
                      style: const TextStyle(fontSize: 16, fontWeight: FontWeight.bold),
                    ),
                    const SizedBox(height: 8),
                    Text(
                      '$error',
                      textAlign: TextAlign.center,
                      style: const TextStyle(fontSize: 12, color: Colors.grey),
                    ),
                    const SizedBox(height: 16),
                    FilledButton.icon(
                      onPressed: () => Navigator.of(context).pop(),
                      icon: const Icon(Icons.arrow_back),
                      label: Text('common.back'.tr()),
                    ),
                  ],
                ),
              ),
            );
          },
        ),
      ),
    ));
  }

  void _toast(String msg, {bool isError = false}) {
    if (!mounted) return;
    if (isError) {
      AppNotification.showError(context, msg);
    } else {
      AppNotification.showInfo(context, msg);
    }
  }

  Widget _pager(int from, int to, int total, int page, void Function(int) onPageChange) {
    final maxPage = (total / _pageSize).ceil();
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
      decoration: BoxDecoration(
        color: Theme.of(context).colorScheme.surfaceContainerHighest.withValues(alpha: 0.3),
        borderRadius: BorderRadius.circular(10),
      ),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          Text(
            'reports.page_info'.tr(args: ['$from', '$to', '$total']),
            style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w500, color: Colors.grey),
          ),
          Row(
            children: [
              IconButton(
                icon: const Icon(Icons.first_page, size: 20),
                tooltip: 'reports.tooltip_first_page'.tr(),
                onPressed: page == 0 ? null : () => onPageChange(0),
              ),
              IconButton(
                icon: const Icon(Icons.chevron_left, size: 20),
                tooltip: 'reports.tooltip_prev_page'.tr(),
                onPressed: page == 0 ? null : () => onPageChange(page - 1),
              ),
              Padding(
                padding: const EdgeInsets.symmetric(horizontal: 4),
                child: Text(
                  '${page + 1} / ${maxPage > 0 ? maxPage : 1}',
                  style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600),
                ),
              ),
              IconButton(
                icon: const Icon(Icons.chevron_right, size: 20),
                tooltip: 'reports.tooltip_next_page'.tr(),
                onPressed: (page + 1) >= maxPage ? null : () => onPageChange(page + 1),
              ),
              IconButton(
                icon: const Icon(Icons.last_page, size: 20),
                tooltip: 'reports.tooltip_last_page'.tr(),
                onPressed: (page + 1) >= maxPage ? null : () => onPageChange(maxPage - 1),
              ),
            ],
          ),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final count = _filterCount;
    final headers = (_data?['headers'] as List?)?.map((e) => e.toString()).toList() ?? const <String>[];
    final allRows = (_data?['rows'] as List?) ?? const [];
    final totalRows = allRows.length;

    // Slice baris data berdasarkan halaman pagination saat ini
    final startIndex = _page * _pageSize;
    final displayedRows = (startIndex < totalRows)
        ? allRows.skip(startIndex).take(_pageSize).toList()
        : const [];
    final from = totalRows == 0 ? 0 : startIndex + 1;
    final to = (startIndex + displayedRows.length).clamp(0, totalRows);

    final user = ApiService().currentUser;
    final role = user?.role;
    final isAdmin = role != null && AppRole.isAdminOrAbove(role);
    final primary = theme.colorScheme.primary;

    final overview = _overview;
    final overviewCards = overview == null
        ? <Widget>[]
        : [
            HomeOverviewCard(
              title: 'Devices',
              hasAttention: overview.devices.attention,
              stats: [
                MapEntry('overview.total'.tr(), overview.devices.total.toString()),
                MapEntry('overview.online'.tr(), overview.devices.online.toString()),
                MapEntry('overview.offline'.tr(), overview.devices.offline.toString()),
                MapEntry('overview.deleted'.tr(), overview.devices.deleted.toString()),
              ],
              onOpen: () => context.go('/dashboard/devices'),
            ),
            HomeOverviewCard(
              title: 'WA Sender',
              hasAttention: overview.sender.attention,
              stats: [
                MapEntry('overview.sent_today'.tr(), overview.sender.sentToday.toString()),
                MapEntry('overview.queued'.tr(), overview.sender.queued.toString()),
                MapEntry('overview.failed_today'.tr(), overview.sender.failedToday.toString()),
              ],
              onOpen: () => context.go('/dashboard/kirim'),
            ),
            HomeOverviewCard(
              title: 'Blast & Schedule',
              hasAttention: overview.blast.attention,
              stats: [
                MapEntry('overview.running'.tr(), overview.blast.running.toString()),
                MapEntry('overview.pending'.tr(), overview.blast.pending.toString()),
                MapEntry('overview.next_at'.tr(), overview.blast.nextAt ?? '-'),
                MapEntry('overview.sent'.tr(), overview.blast.sent.toString()),
                MapEntry('overview.failed'.tr(), overview.blast.failed.toString()),
              ],
              onOpen: () => context.go('/dashboard/blast'),
            ),
            if (isAdmin)
              HomeOverviewCard(
                title: 'Queue',
                hasAttention: overview.antrean.attention,
                stats: [
                  MapEntry('overview.waiting'.tr(), overview.antrean.pending.toString()),
                  MapEntry('overview.failed'.tr(), overview.antrean.failed.toString()),
                  MapEntry('overview.sent_today'.tr(), overview.antrean.sentToday.toString()),
                ],
                onOpen: () => context.go('/dashboard/antrean'),
              ),
            HomeOverviewCard(
              title: 'Bot Auto Reply',
              hasAttention: overview.bot.attention,
              stats: [
                MapEntry('overview.active_rules'.tr(), overview.bot.rulesActive.toString()),
                MapEntry('overview.replies_today'.tr(), overview.bot.repliesToday.toString()),
              ],
              onOpen: () => context.go('/dashboard/bot'),
            ),
            if (isAdmin)
              HomeOverviewCard(
                title: 'Template',
                hasAttention: overview.template.attention,
                stats: [
                  MapEntry('overview.total'.tr(), overview.template.total.toString()),
                  MapEntry('overview.active'.tr(), overview.template.active.toString()),
                ],
                onOpen: () => context.go('/dashboard/template'),
              ),
          ];

    return ListView(
      padding: const EdgeInsets.all(16),
      children: [
        // Baris Header Filter & Search ala Mobile App Premium
        Row(
          children: [
            Expanded(
              child: TextField(
                controller: _q,
                decoration: InputDecoration(
                  hintText: 'reports.search_in_module'.tr(args: [_moduleName(_module)]),
                  prefixIcon: const Icon(Icons.search, size: 20),
                  border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                  isDense: true,
                  contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                  suffixIcon: IconButton(
                    icon: const Icon(Icons.arrow_forward, size: 18),
                    onPressed: _load,
                  ),
                ),
                onSubmitted: (_) => _load(),
              ),
            ),
            const SizedBox(width: 8),
            // Tombol Ikon Filter Premium dengan Badge Count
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
                    foregroundColor: count > 0 ? theme.colorScheme.primary : null,
                  ),
                  tooltip: 'common.filter_reports'.tr(),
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

        // Chips Filter Aktif
        Padding(
          padding: const EdgeInsets.only(top: 8),
          child: Row(
            children: [
              Expanded(
                child: Wrap(
                  spacing: 6,
                  runSpacing: 4,
                  children: [
                    // Chip Modul Aktif
                    ActionChip(
                      avatar: const Icon(Icons.folder_outlined, size: 14),
                      visualDensity: VisualDensity.compact,
                      label: Text(_moduleName(_module), style: const TextStyle(fontSize: 11)),
                      onPressed: _openFilterSheet,
                    ),
                    if (_from != null || _to != null)
                      Chip(
                        visualDensity: VisualDensity.compact,
                        label: Text(
                          '${_from != null ? _fmt(_from!) : ''} s/d ${_to != null ? _fmt(_to!) : ''}',
                          style: const TextStyle(fontSize: 11),
                        ),
                        onDeleted: () {
                          setState(() {
                            _from = null;
                            _to = null;
                          });
                          _load();
                        },
                      ),
                  ],
                ),
              ),
              if (count > 0 || _q.text.isNotEmpty)
                TextButton(
                  onPressed: _resetFilters,
                  style: TextButton.styleFrom(visualDensity: VisualDensity.compact),
                  child: Text('common.reset'.tr(), style: const TextStyle(fontSize: 12)),
                ),
            ],
          ),
        ),

        const SizedBox(height: 12),

        // Tombol Export & Cetak (Ditaruh di bagian atas sesuai permintaan)
        Wrap(
          spacing: 8,
          runSpacing: 8,
          children: [
            FilledButton.icon(
              onPressed: _busy || _data == null || allRows.isEmpty ? null : _preview,
              icon: const Icon(Icons.print, size: 18),
              label: Text('reports.print_pdf'.tr()),
            ),
            OutlinedButton.icon(
              onPressed: _busy || allRows.isEmpty ? null : () => _export('xlsx'),
              icon: const Icon(Icons.table_chart, size: 18),
              label: Text('reports.export_excel'.tr()),
            ),
            OutlinedButton.icon(
              onPressed: _busy || allRows.isEmpty ? null : () => _export('csv'),
              icon: const Icon(Icons.description, size: 18),
              label: Text('reports.export_csv'.tr()),
            ),
          ],
        ),

        const SizedBox(height: 14),

        // Area Tabel Data + Pagination
        if (_loading)
          Column(
            children: [
              AppShimmer.cardPlaceholder(context: context, height: 120),
              AppShimmer.cardPlaceholder(context: context, height: 120),
            ],
          )
        else if (_data == null)
          Center(
            child: Padding(
              padding: const EdgeInsets.all(24),
              child: Text('reports.empty_reports'.tr()),
            ),
          )
        else if (allRows.isEmpty)
          Center(
            child: Padding(
              padding: const EdgeInsets.all(32),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Icon(Icons.inbox_outlined, size: 48, color: Colors.grey.withValues(alpha: 0.5)),
                  const SizedBox(height: 8),
                  Text('reports.empty_reports'.tr(), style: const TextStyle(color: Colors.grey)),
                ],
              ),
            ),
          )
        else ...[
          // Tabel Data (hanya menampilkan row halaman aktif)
          Card(
            clipBehavior: Clip.antiAlias,
            elevation: 0,
            shape: RoundedRectangleBorder(
              borderRadius: BorderRadius.circular(12),
              side: BorderSide(color: theme.colorScheme.outlineVariant),
            ),
            child: SingleChildScrollView(
              scrollDirection: Axis.horizontal,
              child: DataTable(
                headingRowColor: WidgetStateProperty.all(
                  theme.colorScheme.surfaceContainerHighest.withValues(alpha: 0.4),
                ),
                headingTextStyle: TextStyle(fontWeight: FontWeight.bold, color: theme.colorScheme.onSurface),
                columns: [
                  for (final h in headers) DataColumn(label: Text(h)),
                ],
                rows: [
                  for (final r in displayedRows)
                    DataRow(cells: [
                      for (final c in (r is List ? r : [r]))
                        DataCell(Text((c ?? '-').toString())),
                    ]),
                ],
              ),
            ),
          ),
          const SizedBox(height: 10),
          // Pagination Control
          _pager(from, to, totalRows, _page, (p) {
            setState(() => _page = p);
          }),
        ],

        // Ringkasan Overview Module Cards (Ditaruh di bagian bawah sesuai permintaan)
        if (overviewCards.isNotEmpty) ...[
          const SizedBox(height: 24),
          const Divider(),
          const SizedBox(height: 16),
          Padding(
            padding: const EdgeInsets.only(left: 4, bottom: 8),
            child: Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                Text(
                  'reports.summary_metrics'.tr(),
                  style: const TextStyle(
                    fontSize: 12,
                    fontWeight: FontWeight.w800,
                    letterSpacing: 0.8,
                    color: Color(0xFF0F766E),
                  ),
                ),
                Text(
                  '${_overviewPage + 1} / ${overviewCards.length}',
                  style: const TextStyle(fontSize: 11, fontWeight: FontWeight.bold, color: Colors.grey),
                ),
              ],
            ),
          ),
          SizedBox(
            height: 330,
            child: PageView(
              controller: _pc,
              onPageChanged: (i) => setState(() => _overviewPage = i),
              children: overviewCards,
            ),
          ),
          const SizedBox(height: 6),
          Row(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              for (var i = 0; i < overviewCards.length; i++)
                AnimatedContainer(
                  duration: const Duration(milliseconds: 200),
                  margin: const EdgeInsets.symmetric(horizontal: 3),
                  width: i == _overviewPage ? 16 : 6,
                  height: 6,
                  decoration: BoxDecoration(
                    color: i == _overviewPage ? primary : primary.withValues(alpha: 0.25),
                    borderRadius: BorderRadius.circular(3),
                  ),
                ),
            ],
          ),
          const SizedBox(height: 16),
        ],
      ],
    );
  }
}
