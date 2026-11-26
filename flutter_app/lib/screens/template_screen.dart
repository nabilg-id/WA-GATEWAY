import 'package:flutter/material.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:provider/provider.dart';
import '../core/widgets/no_device_required_screen.dart';
import '../models/models.dart';
import '../providers/device_provider.dart';
import '../services/api_service.dart';

/// Template Pesan: sama dengan template.js. Daftar + total, cari, rentang tanggal, pagination,
/// buat/ubah dengan pratinjau dari server, dan hapus dengan konfirmasi.
class TemplateScreen extends StatefulWidget {
  const TemplateScreen({super.key});

  @override
  State<TemplateScreen> createState() => _TemplateScreenState();
}

class _TemplateScreenState extends State<TemplateScreen> {
  static const _pageSize = 20;

  final _q = TextEditingController();
  DateTime? _from;
  DateTime? _to;
  List<Map<String, dynamic>> _items = [];
  List<DeviceModel> _devices = [];
  int _total = 0; // total hasil (ikut filter)
  int _allTotal = 0; // total semua template (kartu Total Template)
  int _offset = 0;
  bool _loading = true;
  final Set<int> _expanded = {};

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

  static String _ymd(DateTime d) => '${d.year}-${d.month.toString().padLeft(2, '0')}-${d.day.toString().padLeft(2, '0')}';

  Map<String, String> get _filter {
    final f = <String, String>{};
    if (_q.text.trim().isNotEmpty) f['q'] = _q.text.trim();
    if (_from != null) f['date_from'] = _ymd(_from!);
    if (_to != null) f['date_to'] = _ymd(_to!);
    return f;
  }

  bool get _filtered => _filter.isNotEmpty;

  int get _filterCount {
    var c = 0;
    if (_from != null || _to != null) c++;
    return c;
  }

  Future<void> _openFilterSheet() async {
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
                              'template.filter_title'.tr(),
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

                    // Date Range
                    Text('template.filter_date_range'.tr(), style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600, color: Colors.grey)),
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
                            label: Text(tempFrom == null ? 'common.from'.tr() : _ymd(tempFrom!)),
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
                            label: Text(tempTo == null ? 'common.to'.tr() : _ymd(tempTo!)),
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
                                tempFrom = null;
                                tempTo = null;
                              });
                            },
                            child: Text('template.reset_filter'.tr()),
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
                                _from = tempFrom;
                                _to = tempTo;
                              });
                              Navigator.pop(ctx, true);
                            },
                            child: Text('template.apply_filter'.tr()),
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
    final devices = await api.getDevices();
    final page = await api.getTemplates(limit: _pageSize, offset: offset, filter: _filter);
    var all = page.total;
    if (_filtered) {
      all = (await api.getTemplates(limit: 1)).total;
    }
    if (!mounted) return;
    setState(() {
      _devices = devices;
      _items = page.items;
      _total = page.total;
      _allTotal = all;
      _offset = offset;
      _loading = false;
    });
  }

  void _toast(String msg, {bool ok = true}) {
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(
      content: Text(msg),
      backgroundColor: ok ? null : Theme.of(context).colorScheme.error,
    ));
  }

  Future<void> _openEditor({Map<String, dynamic>? edit}) async {
    final saved = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      builder: (_) => _TemplateEditor(edit: edit),
    );
    if (saved == true) await _load(offset: _offset);
  }

  Future<void> _delete(Map<String, dynamic> t) async {
    final name = (t['name'] ?? '').toString();
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text('template.delete_confirm_title'.tr(args: [name])),
        content: Text('template.delete_confirm_desc'.tr()),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: Text('common.cancel'.tr())),
          FilledButton(onPressed: () => Navigator.pop(ctx, true), child: Text('template.delete_btn'.tr())),
        ],
      ),
    );
    if (ok != true) return;
    final res = await ApiService().deleteTemplate(int.tryParse('${t['id']}') ?? 0);
    _toast(res.ok ? 'template.deleted_success'.tr() : (res.error ?? 'template.delete_failed'.tr()), ok: res.ok);
    if (res.ok) await _load(offset: _offset);
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final count = _filterCount;
    final from = _total == 0 ? 0 : _offset + 1;
    final to = _offset + _items.length;
    final muted = const TextStyle(fontSize: 12, color: Colors.grey);
    final deviceProv = context.watch<DeviceProvider>();
    final hasDevices = _devices.isNotEmpty || deviceProv.rawDevices.isNotEmpty;

    if (hasDevices && _devices.isEmpty && !_loading) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (mounted) _load(offset: _offset);
      });
    }

    return Scaffold(
      floatingActionButton: !_loading && !hasDevices
          ? null
          : FloatingActionButton.extended(
              onPressed: () => _openEditor(),
              icon: const Icon(Icons.add),
              label: Text('template.create_button'.tr()),
            ),
      body: !_loading && !hasDevices
          ? NoDeviceRequiredScreen(
              title: 'no_device.title'.tr(),
              description: 'no_device.template_desc'.tr(),
              onRefresh: () async {
                await Future.wait([
                  _load(offset: _offset),
                  context.read<DeviceProvider>().loadDevices(),
                ]);
              },
            )
          : RefreshIndicator(
        onRefresh: () async {
          await Future.wait([
            _load(offset: _offset),
            context.read<DeviceProvider>().loadDevices(),
          ]);
        },
        child: ListView(
          padding: const EdgeInsets.fromLTRB(16, 16, 16, 96),
          children: [
            // Kartu Total Template
            Card(
              child: Padding(
                padding: const EdgeInsets.all(14),
                child: Column(children: [
                  Text('$_allTotal', style: const TextStyle(fontSize: 22, fontWeight: FontWeight.bold)),
                  Text('template.total_title'.tr(), style: const TextStyle(fontSize: 12, color: Colors.grey)),
                  Text('template.total_subtitle'.tr(), style: const TextStyle(fontSize: 11, color: Colors.grey)),
                ]),
              ),
            ),
            const SizedBox(height: 16),
            Text('template.list_title'.tr(), style: Theme.of(context).textTheme.titleMedium),
            const SizedBox(height: 8),
            Row(
              children: [
                Expanded(
                  child: TextField(
                    controller: _q,
                    decoration: InputDecoration(
                      hintText: 'template.search_hint'.tr(),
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
                      tooltip: 'template.filter_title'.tr(),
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
            if (_loading)
              const Center(child: Padding(padding: EdgeInsets.all(24), child: CircularProgressIndicator()))
            else if (_items.isEmpty)
              Center(
                child: Padding(
                  padding: const EdgeInsets.all(24),
                  child: Text(
                    _filtered
                        ? 'template.empty_search'.tr()
                        : 'template.empty_desc'.tr(),
                    textAlign: TextAlign.center,
                  ),
                ),
              )
            else ...[
              for (final t in _items)
                _TemplateCard(
                  template: t,
                  expanded: _expanded.contains(int.tryParse('${t['id']}') ?? 0),
                  onToggle: () {
                    final id = int.tryParse('${t['id']}') ?? 0;
                    setState(() {
                      if (!_expanded.add(id)) _expanded.remove(id);
                    });
                  },
                  onEdit: () => _openEditor(edit: t),
                  onDelete: () => _delete(t),
                ),
              const SizedBox(height: 8),
              Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  Text('$from–$to / $_total', style: muted),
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
      ),
    );
  }
}

class _TemplateCard extends StatelessWidget {
  final Map<String, dynamic> template;
  final bool expanded;
  final VoidCallback onToggle, onEdit, onDelete;

  const _TemplateCard({
    required this.template,
    required this.expanded,
    required this.onToggle,
    required this.onEdit,
    required this.onDelete,
  });

  @override
  Widget build(BuildContext context) {
    final t = template;
    final usage = int.tryParse('${t['usage_count'] ?? 0}') ?? 0;
    final creator = (t['dibuat_oleh'] ?? '-').toString();
    return Card(
      margin: const EdgeInsets.only(bottom: 12),
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            InkWell(
              onTap: onToggle,
              child: Text(
                (t['name'] ?? '').toString(),
                style: const TextStyle(fontWeight: FontWeight.bold, decoration: TextDecoration.underline),
              ),
            ),
            if (expanded)
              Padding(
                padding: const EdgeInsets.only(top: 6),
                child: Text((t['body'] ?? 'common.empty'.tr()).toString(), style: const TextStyle(fontSize: 13)),
              ),
            const SizedBox(height: 6),
            Text(
              'template.used_times'.tr(args: ['$usage', creator]),
              style: const TextStyle(fontSize: 12, color: Colors.grey),
            ),
            Row(children: [
              const Spacer(),
              TextButton(onPressed: onEdit, child: Text('common.edit'.tr())),
              TextButton(
                onPressed: onDelete,
                style: TextButton.styleFrom(foregroundColor: Theme.of(context).colorScheme.error),
                child: Text('common.delete'.tr()),
              ),
            ]),
          ],
        ),
      ),
    );
  }
}

/// Modal buat/ubah template. Pratinjau dari server, dengan peringatan placeholder selain nama/nomor.
class _TemplateEditor extends StatefulWidget {
  final Map<String, dynamic>? edit;
  const _TemplateEditor({this.edit});

  @override
  State<_TemplateEditor> createState() => _TemplateEditorState();
}

class _TemplateEditorState extends State<_TemplateEditor> {
  late final _name = TextEditingController(text: widget.edit?['name']?.toString() ?? '');
  late final _body = TextEditingController(text: widget.edit?['body']?.toString() ?? '');
  String _preview = '';
  String _warn = '';
  bool _busy = false;

  @override
  void dispose() {
    _name.dispose();
    _body.dispose();
    super.dispose();
  }

  void _toast(String msg) {
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(msg)));
  }

  Future<void> _doPreview() async {
    if (_body.text.trim().isEmpty) return _toast('template.body_required'.tr());
    final res = await ApiService().previewTemplate(_body.text);
    if (!mounted) return;
    if (!res.ok) {
      setState(() => _preview = '');
      return _toast(res.error ?? 'common.error'.tr());
    }
    final data = res.data as Map<String, dynamic>;
    final unknown = (data['unknown'] as List? ?? []).map((e) => e.toString()).toList();
    setState(() {
      _preview = (data['rendered'] ?? 'common.empty'.tr()).toString();
      _warn = unknown.isEmpty
          ? ''
          : 'template.preview_warn'.tr(namedArgs: {'unknown': '{${unknown.join('}, {')}}'});
    });
  }

  Future<void> _save() async {
    if (_name.text.trim().isEmpty) return _toast('template.name_required'.tr());
    if (_body.text.trim().isEmpty) return _toast('template.body_required'.tr());
    setState(() => _busy = true);
    final api = ApiService();
    final id = int.tryParse('${widget.edit?['id'] ?? 0}') ?? 0;
    final res = id > 0
        ? await api.updateTemplate(id, _name.text.trim(), _body.text)
        : await api.createTemplate(_name.text.trim(), _body.text);
    if (!mounted) return;
    setState(() => _busy = false);
    if (res.ok) {
      _toast(id > 0 ? 'template.updated'.tr() : 'template.saved'.tr());
      Navigator.pop(context, true);
    } else {
      _toast(res.error ?? 'common.error'.tr());
    }
  }

  @override
  Widget build(BuildContext context) {
    final editing = widget.edit != null;
    final editTitle = editing ? 'template.edit_title'.tr(args: [widget.edit!['name']?.toString() ?? '']) : 'template.create_title'.tr();
    return Padding(
      padding: EdgeInsets.fromLTRB(16, 16, 16, MediaQuery.viewInsetsOf(context).bottom + 16),
      child: SingleChildScrollView(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Text(editTitle, style: Theme.of(context).textTheme.titleLarge),
            const SizedBox(height: 12),
            TextField(
              controller: _name,
              maxLength: 191,
              decoration: InputDecoration(labelText: 'template.name_label'.tr(), border: const OutlineInputBorder()),
            ),
            const SizedBox(height: 10),
            TextField(
              controller: _body,
              minLines: 4,
              maxLines: 8,
              decoration: InputDecoration(
                labelText: 'template.body_label'.tr(),
                helperText: 'template.body_helper'.tr(),
                alignLabelWithHint: true,
                border: const OutlineInputBorder(),
              ),
            ),
            const SizedBox(height: 8),
            Row(children: [
              OutlinedButton(onPressed: _doPreview, child: Text('template.preview_btn'.tr())),
              const SizedBox(width: 8),
              TextButton(
                onPressed: () => setState(() {
                  _name.clear();
                  _body.clear();
                  _preview = '';
                  _warn = '';
                }),
                child: Text('template.reset_btn'.tr()),
              ),
            ]),
            if (_preview.isNotEmpty) ...[
              const SizedBox(height: 8),
              Text('template.preview_sample'.tr(), style: const TextStyle(fontSize: 12, color: Colors.grey)),
              Container(
                padding: const EdgeInsets.all(10),
                decoration: BoxDecoration(
                  color: Theme.of(context).colorScheme.surfaceContainerHighest,
                  borderRadius: BorderRadius.circular(8),
                ),
                child: Text(_preview),
              ),
            ],
            if (_warn.isNotEmpty) ...[
              const SizedBox(height: 8),
              Text(_warn, style: const TextStyle(fontSize: 12, color: Colors.orange)),
            ],
            const SizedBox(height: 12),
            FilledButton(
              onPressed: _busy ? null : _save,
              child: Text(_busy ? 'template.saving'.tr() : 'common.save'.tr()),
            ),
          ],
        ),
      ),
    );
  }
}
