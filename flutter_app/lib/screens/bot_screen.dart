import 'package:flutter/material.dart';
import 'package:easy_localization/easy_localization.dart';
import '../models/models.dart';
import '../services/api_service.dart';
import '../core/theme/app_haptics.dart';
import '../core/widgets/app_bouncing_button.dart';
import '../core/widgets/app_notification.dart';
import '../core/widgets/app_shimmer.dart';

/// Bot Auto Reply: sama seperti bot.js. Pilih device, kelola rule (manual + AI),
/// pasang Menu Flow, cari, dan pagination.
class BotScreen extends StatefulWidget {
  const BotScreen({super.key});

  @override
  State<BotScreen> createState() => _BotScreenState();
}

class _BotScreenState extends State<BotScreen> {
  static const _pageSize = 20;

  final _q = TextEditingController();
  List<DeviceModel> _devices = [];
  int? _deviceId;
  List<BotRuleModel> _rules = [];
  int _total = 0;
  int _offset = 0;
  bool _loading = false;

  @override
  void initState() {
    super.initState();
    _init();
  }

  @override
  void dispose() {
    _q.dispose();
    super.dispose();
  }

  Future<void> _init() async {
    _devices = await ApiService().getDevices();
    if (_devices.isNotEmpty) _deviceId = _devices.first.id;
    await _load();
  }

  Future<void> _load({int offset = 0}) async {
    setState(() => _loading = true);
    final page = await ApiService().getBotRulesPage(limit: _pageSize, offset: offset, q: _q.text.trim());
    if (mounted) {
      setState(() {
        _rules = page.items;
        _total = page.total;
        _offset = offset;
        _loading = false;
      });
    }
  }

  void _toast(String msg, {bool ok = true}) {
    if (!mounted) return;
    if (ok) {
      AppNotification.showSuccess(context, msg);
    } else {
      AppNotification.showError(context, msg);
    }
  }

  Future<void> _run(Future<({bool ok, String? error, dynamic data})> Function() action, String sukses) async {
    final res = await action();
    _toast(res.ok ? sukses : (res.error ?? 'common.error'.tr()), ok: res.ok);
    if (res.ok) await _load(offset: _offset);
  }

  Future<void> _openForm({BotRuleModel? edit}) async {
    final saved = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      builder: (_) => _RuleForm(deviceId: _deviceId, edit: edit),
    );
    if (saved == true) await _load(offset: _offset);
  }

  Future<void> _confirmDelete(BotRuleModel r) async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text('bot.delete_rule_title'.tr()),
        content: Text(r.kind == 'ai' ? 'bot.delete_rule_ai_desc'.tr() : 'bot.delete_rule_kw_desc'.tr(args: [r.keyword])),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: Text('common.cancel'.tr())),
          FilledButton(onPressed: () => Navigator.pop(ctx, true), child: Text('common.delete'.tr())),
        ],
      ),
    );
    if (ok != true) return;
    final api = ApiService();
    await _run(() => r.kind == 'ai' ? api.deleteAiRule(r.id) : api.deleteReply(r.id), 'bot.rule_deleted'.tr());
  }

  Future<void> _toggle(BotRuleModel r) async {
    final api = ApiService();
    await _run(() => r.kind == 'ai' ? api.toggleAiRule(r.id) : api.toggleReply(r.id), r.isActive ? 'bot.rule_disabled'.tr() : 'bot.rule_enabled'.tr());
  }

  Future<void> _openFlow() async {
    if (_deviceId == null) {
      _toast('bot.select_device_first'.tr(), ok: false);
      return;
    }
    final done = await showDialog<bool>(
      context: context,
      builder: (_) => _FlowDialog(deviceId: _deviceId!),
    );
    if (done == true) await _load(offset: 0);
  }

  @override
  Widget build(BuildContext context) {
    final from = _total == 0 ? 0 : _offset + 1;
    final to = _offset + _rules.length;
    final primary = Theme.of(context).colorScheme.primary;

    return Scaffold(
      floatingActionButton: _deviceId == null
          ? null
          : FloatingActionButton.extended(
              onPressed: () => _openForm(),
              icon: const Icon(Icons.add),
              label: Text('bot.create_rule'.tr()),
            ),
      body: RefreshIndicator(
        onRefresh: () async {
          AppHaptics.lightImpact();
          await _load(offset: _offset);
        },
        child: ListView(
          padding: const EdgeInsets.fromLTRB(16, 16, 16, 96),
          children: [
            if (_devices.isEmpty)
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(16),
                  child: Text('bot.no_device_warn'.tr(), style: TextStyle(color: primary)),
                ),
              )
            else
              DropdownButtonFormField<int>(
                initialValue: _deviceId,
                decoration: InputDecoration(labelText: 'bot.select_device'.tr(), border: const OutlineInputBorder()),
                items: [for (final d in _devices) DropdownMenuItem(value: d.id, child: Text(d.name))],
                onChanged: (v) => setState(() => _deviceId = v),
              ),
            const SizedBox(height: 12),
            Row(
              children: [
                Expanded(
                  child: TextField(
                    controller: _q,
                    decoration: InputDecoration(
                      labelText: 'bot.search_hint'.tr(),
                      prefixIcon: const Icon(Icons.search),
                      border: const OutlineInputBorder(),
                      suffixIcon: IconButton(icon: const Icon(Icons.arrow_forward), onPressed: () => _load()),
                    ),
                    onSubmitted: (_) => _load(),
                  ),
                ),
                const SizedBox(width: 8),
                OutlinedButton.icon(
                  onPressed: _openFlow,
                  icon: const Icon(Icons.account_tree_outlined),
                  label: Text('bot.menu_flow_btn'.tr()),
                ),
              ],
            ),
            const SizedBox(height: 16),
            if (_loading && _rules.isEmpty)
              Column(
                children: [
                  AppShimmer.cardPlaceholder(context: context, height: 100),
                  AppShimmer.cardPlaceholder(context: context, height: 100),
                  AppShimmer.cardPlaceholder(context: context, height: 100),
                ],
              )
            else if (_rules.isEmpty)
              Center(
                child: Padding(
                  padding: const EdgeInsets.all(24),
                  child: Column(
                    children: [
                      Icon(Icons.smart_toy_outlined, size: 64, color: Colors.grey.shade400),
                      const SizedBox(height: 12),
                      Text('bot.empty_title'.tr(), style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16)),
                    ],
                  ),
                ),
              )
            else ...[
              for (final r in _rules)
                _RuleCard(
                  rule: r,
                  onEdit: () => _openForm(edit: r),
                  onToggle: () => _toggle(r),
                  onDelete: () => _confirmDelete(r),
                ),
              const SizedBox(height: 8),
              Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  Text('bot.showing_pagination'.tr(args: ['$from', '$to', '$_total']), style: const TextStyle(fontSize: 12, color: Colors.grey)),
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
            ],
          ],
        ),
      ),
    );
  }
}

class _RuleCard extends StatelessWidget {
  final BotRuleModel rule;
  final VoidCallback onEdit, onToggle, onDelete;

  const _RuleCard({required this.rule, required this.onEdit, required this.onToggle, required this.onDelete});

  @override
  Widget build(BuildContext context) {
    final isAi = rule.kind == 'ai';
    final isDark = Theme.of(context).brightness == Brightness.dark;
    final tint = isAi ? const Color(0xFF8B5CF6) : const Color(0xFF10B981);

    return Container(
      margin: const EdgeInsets.only(bottom: 12),
      decoration: BoxDecoration(
        color: isDark ? const Color(0xFF1E293B) : Colors.white,
        borderRadius: BorderRadius.circular(16),
        border: Border.all(
          color: rule.isActive
              ? tint.withValues(alpha: 0.3)
              : (isDark ? const Color(0xFF334155) : const Color(0xFFE2E8F0)),
        ),
        boxShadow: [
          BoxShadow(
            color: Colors.black.withValues(alpha: isDark ? 0.2 : 0.04),
            blurRadius: 8,
            offset: const Offset(0, 2),
          ),
        ],
      ),
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Container(
                  padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                  decoration: BoxDecoration(
                    color: tint.withValues(alpha: 0.15),
                    borderRadius: BorderRadius.circular(8),
                    border: Border.all(color: tint.withValues(alpha: 0.3)),
                  ),
                  child: Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Icon(isAi ? Icons.auto_awesome : Icons.chat_bubble_outline, size: 12, color: tint),
                      const SizedBox(width: 4),
                      Text(
                        isAi ? 'bot.ai_prompt'.tr() : rule.keyword,
                        style: TextStyle(color: tint, fontWeight: FontWeight.bold, fontSize: 12),
                      ),
                    ],
                  ),
                ),
                const SizedBox(width: 8),
                if (!isAi)
                  Text(
                    rule.matchType == 'exact' ? 'bot.match_exact'.tr() : 'bot.match_contains'.tr(),
                    style: TextStyle(fontSize: 11, color: Colors.grey.shade500),
                  ),
                const Spacer(),
                Switch(
                  value: rule.isActive,
                  activeThumbColor: tint,
                  onChanged: (_) {
                    AppHaptics.selectionClick();
                    onToggle();
                  },
                ),
              ],
            ),
            if (rule.deviceName != null)
              Padding(
                padding: const EdgeInsets.only(top: 6),
                child: Row(
                  children: [
                    Icon(Icons.phone_android, size: 12, color: Colors.grey.shade500),
                    const SizedBox(width: 4),
                    Text(
                      rule.deviceName!,
                      style: TextStyle(fontSize: 11, color: Colors.grey.shade500, fontWeight: FontWeight.w500),
                    ),
                  ],
                ),
              ),
            Padding(
              padding: const EdgeInsets.only(top: 8, bottom: 4),
              child: Text(
                rule.replyText,
                maxLines: 3,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(fontSize: 13, height: 1.4),
              ),
            ),
            const Divider(height: 16),
            Row(
              mainAxisAlignment: MainAxisAlignment.end,
              children: [
                AppBouncingButton(
                  onPressed: onEdit,
                  child: Container(
                    padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
                    decoration: BoxDecoration(
                      color: isDark ? const Color(0xFF334155) : const Color(0xFFF1F5F9),
                      borderRadius: BorderRadius.circular(8),
                    ),
                    child: Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        const Icon(Icons.edit_outlined, size: 14),
                        const SizedBox(width: 4),
                        Text('bot.edit_btn'.tr(), style: const TextStyle(fontSize: 12, fontWeight: FontWeight.bold)),
                      ],
                    ),
                  ),
                ),
                const SizedBox(width: 8),
                AppBouncingButton(
                  onPressed: onDelete,
                  child: Container(
                    padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
                    decoration: BoxDecoration(
                      color: const Color(0xFFEF4444).withValues(alpha: 0.12),
                      borderRadius: BorderRadius.circular(8),
                    ),
                    child: Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        const Icon(Icons.delete_outline, size: 14, color: Color(0xFFEF4444)),
                        const SizedBox(width: 4),
                        Text('bot.delete_btn'.tr(), style: const TextStyle(fontSize: 12, fontWeight: FontWeight.bold, color: Color(0xFFEF4444))),
                      ],
                    ),
                  ),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

/// Form rule: manual (kata kunci + balasan) atau AI (instruksi). Mengikuti modal rule di bot.js.
class _RuleForm extends StatefulWidget {
  final int? deviceId;
  final BotRuleModel? edit;
  const _RuleForm({required this.deviceId, this.edit});

  @override
  State<_RuleForm> createState() => _RuleFormState();
}

class _RuleFormState extends State<_RuleForm> {
  late String _type;
  late final TextEditingController _keyword;
  late final TextEditingController _reply;
  late final TextEditingController _ai;
  late String _match;
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    final e = widget.edit;
    _type = e?.kind ?? 'manual';
    _keyword = TextEditingController(text: e?.keyword ?? '');
    _reply = TextEditingController(text: e?.replyText ?? '');
    _ai = TextEditingController(text: e?.kind == 'ai' ? e!.replyText : '');
    _match = e?.matchType == 'exact' ? 'exact' : 'contains';
  }

  @override
  void dispose() {
    _keyword.dispose();
    _reply.dispose();
    _ai.dispose();
    super.dispose();
  }

  Future<void> _save() async {
    final api = ApiService();
    final editing = widget.edit != null;
    setState(() => _busy = true);
    final ({bool ok, String? error, dynamic data}) res;
    if (_type == 'ai') {
      final text = _ai.text.trim();
      if (text.isEmpty) return _fail('bot.err_ai_msg_empty'.tr());
      res = editing
          ? await api.updateAiRule(widget.edit!.id, text)
          : await api.createAiRule(widget.deviceId!, text);
    } else {
      if (_keyword.text.trim().isEmpty) return _fail('bot.err_kw_empty'.tr());
      if (_reply.text.trim().isEmpty) return _fail('bot.err_reply_empty'.tr());
      final body = {'keyword': _keyword.text.trim(), 'reply_text': _reply.text, 'match_type': _match};
      res = editing
          ? await api.updateReply(widget.edit!.id, body)
          : await api.createReply(widget.deviceId!, body);
    }
    if (!mounted) return;
    if (res.ok) {
      Navigator.pop(context, true);
    } else {
      _fail(res.error ?? 'common.error'.tr());
    }
  }

  void _fail(String msg) {
    setState(() => _busy = false);
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(msg)));
  }

  @override
  Widget build(BuildContext context) {
    final editing = widget.edit != null;
    return Padding(
      padding: EdgeInsets.only(
        left: 16,
        right: 16,
        top: 16,
        bottom: MediaQuery.viewInsetsOf(context).bottom + 16,
      ),
      child: SingleChildScrollView(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Text(editing ? 'bot.edit_rule'.tr() : 'bot.create_bot_rule'.tr(), style: Theme.of(context).textTheme.titleLarge),
            const SizedBox(height: 12),
            SegmentedButton<String>(
              segments: [
                ButtonSegment(value: 'manual', label: Text('bot.tab_keyword'.tr())),
                ButtonSegment(value: 'ai', label: Text('bot.tab_ai'.tr())),
              ],
              selected: {_type},
              onSelectionChanged: editing ? null : (s) => setState(() => _type = s.first),
            ),
            const SizedBox(height: 12),
            if (_type == 'manual') ...[
              TextField(
                controller: _keyword,
                decoration: InputDecoration(labelText: 'contacts.keyword'.tr(), border: const OutlineInputBorder()),
              ),
              const SizedBox(height: 10),
              DropdownButtonFormField<String>(
                initialValue: _match,
                decoration: InputDecoration(labelText: 'bot.match_type'.tr(), border: const OutlineInputBorder()),
                items: [
                  DropdownMenuItem(value: 'contains', child: Text('bot.match_contains'.tr())),
                  DropdownMenuItem(value: 'exact', child: Text('bot.match_exact'.tr())),
                ],
                onChanged: (v) => setState(() => _match = v ?? 'contains'),
              ),
              const SizedBox(height: 10),
              TextField(
                controller: _reply,
                maxLines: 4,
                decoration: InputDecoration(labelText: 'bot.reply_label'.tr(), border: const OutlineInputBorder()),
              ),
            ] else
              TextField(
                controller: _ai,
                maxLines: 6,
                maxLength: 4000,
                decoration: InputDecoration(
                  labelText: 'bot.ai_instruction_label'.tr(),
                  alignLabelWithHint: true,
                  border: const OutlineInputBorder(),
                ),
              ),
            const SizedBox(height: 12),
            FilledButton(
              onPressed: _busy ? null : _save,
              child: Text('common.save'.tr()),
            ),
          ],
        ),
      ),
    );
  }
}

/// Pasang Menu Flow: nama bot dan nama organisasi, sama seperti modalFlowBot di bot.js.
class _FlowDialog extends StatefulWidget {
  final int deviceId;
  const _FlowDialog({required this.deviceId});

  @override
  State<_FlowDialog> createState() => _FlowDialogState();
}

class _FlowDialogState extends State<_FlowDialog> {
  final _bot = TextEditingController(text: 'VIRA');
  final _org = TextEditingController(text: 'Layanan Mandiri');
  bool _busy = false;

  @override
  void dispose() {
    _bot.dispose();
    _org.dispose();
    super.dispose();
  }

  Future<void> _install() async {
    setState(() => _busy = true);
    final res = await ApiService().installFlowBot(
      widget.deviceId,
      _bot.text.trim().isEmpty ? 'VIRA' : _bot.text.trim(),
      _org.text.trim().isEmpty ? 'Layanan Mandiri' : _org.text.trim(),
    );
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(
      content: Text(res.ok ? 'bot.flow_installed'.tr() : (res.error ?? 'bot.flow_install_failed'.tr())),
    ));
    Navigator.pop(context, res.ok);
  }

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      title: Text('bot.flow_title'.tr()),
      content: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          TextField(controller: _bot, decoration: InputDecoration(labelText: 'bot.flow_bot_name'.tr())),
          const SizedBox(height: 8),
          TextField(controller: _org, decoration: InputDecoration(labelText: 'bot.flow_org_name'.tr())),
        ],
      ),
      actions: [
        TextButton(onPressed: _busy ? null : () => Navigator.pop(context, false), child: Text('common.cancel'.tr())),
        FilledButton(onPressed: _busy ? null : _install, child: Text(_busy ? 'bot.flow_installing'.tr() : 'bot.flow_install_btn'.tr())),
      ],
    );
  }
}
