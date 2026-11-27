import 'dart:async';

import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import 'package:provider/provider.dart';

import '../api.dart';
import '../state.dart';
import '../theme.dart';
import '../widgets.dart';

double _d(dynamic v) => v == null ? 0 : (v is num ? v.toDouble() : double.tryParse('$v') ?? 0);

/// طلبات تحويل المخزون: الموظف يطلب أصناف لموقع فرعه من مستودع/فرع آخر، وأمين المخزون هناك يصرفها بتحويل
class TransferRequestsScreen extends StatefulWidget {
  const TransferRequestsScreen({super.key});

  @override
  State<TransferRequestsScreen> createState() => _TransferRequestsScreenState();
}

class _TransferRequestsScreenState extends State<TransferRequestsScreen> {
  List<Map<String, dynamic>> _items = [];
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() => _loading = _items.isEmpty);
    try {
      final r = await context.read<AppState>().api.transferRequests();
      setState(() {
        _items = (r['data'] as List).cast<Map<String, dynamic>>();
        _error = null;
      });
    } on ApiException catch (e) {
      setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _new() async {
    final created = await Navigator.push<Map<String, dynamic>>(context, MaterialPageRoute(builder: (_) => const NewTransferRequestScreen()));
    if (created != null && mounted) {
      toast(context, 'تم إرسال الطلب ${created['number']} — بانتظار الصرف');
      _load();
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('طلبات التحويل')),
      floatingActionButton: FloatingActionButton.extended(onPressed: _new, icon: const Icon(Icons.add_rounded), label: const Text('طلب تحويل')),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : RefreshIndicator(
              onRefresh: _load,
              child: _error != null
                  ? ListView(padding: const EdgeInsets.all(16), children: [ErrorBox(_error!)])
                  : _items.isEmpty
                      ? ListView(children: [
                          EmptyState(
                            icon: Icons.swap_horiz_rounded,
                            title: 'ما عندك طلبات تحويل',
                            subtitle: 'اطلب أصناف لفرعك من المستودع أو من فرع ثاني، وأمين المخزون هناك يصرفها لك.',
                            action: FilledButton.icon(onPressed: _new, icon: const Icon(Icons.add_rounded), label: const Text('طلب تحويل')),
                          ),
                        ])
                      : ListView.separated(
                          padding: const EdgeInsets.fromLTRB(16, 4, 16, 96),
                          itemCount: _items.length,
                          separatorBuilder: (_, _) => const SizedBox(height: 10),
                          itemBuilder: (_, i) => _RequestCard(_items[i], onChanged: _load),
                        ),
            ),
    );
  }
}

String _status(String s) => s == 'sent' ? 'ordered' : (s == 'received' ? 'accepted' : s);

class _RequestCard extends StatelessWidget {
  const _RequestCard(this.r, {required this.onChanged});

  final Map<String, dynamic> r;
  final VoidCallback onChanged;

  @override
  Widget build(BuildContext context) {
    final c = Theme.of(context).colorScheme;
    final items = (r['items'] as List).cast<Map<String, dynamic>>();
    final t = r['transfer'] as Map<String, dynamic>?;
    return Card(
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: () => _details(context),
        child: Padding(
          padding: const EdgeInsets.all(14),
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Row(children: [
              Text('\u2066${r['number']}\u2069', style: const TextStyle(fontWeight: FontWeight.w700)),
              if (r['priority'] == 'urgent') ...[
                const SizedBox(width: 6),
                Container(
                  padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
                  decoration: BoxDecoration(color: c.error.withValues(alpha: .12), borderRadius: BorderRadius.circular(999)),
                  child: Text('عاجل', style: TextStyle(color: c.error, fontSize: 12, fontWeight: FontWeight.w700)),
                ),
              ],
              const Spacer(),
              StatusChip(_status('${r['status']}'), '${r['status_label']}'),
            ]),
            const SizedBox(height: 8),
            _Route(r),
            const SizedBox(height: 8),
            Text(items.map((i) => '${i['name']} × ${qty(_d(i['sent_quantity'] ?? i['quantity']))}').join('، '), maxLines: 2, overflow: TextOverflow.ellipsis),
            if (t != null) ...[
              const SizedBox(height: 6),
              Text('التحويل \u2066${t['number']}\u2069 · ${t['status_label']}', style: TextStyle(color: c.onSurfaceVariant, fontSize: 13)),
            ],
            if (r['status'] == 'rejected' && r['review']?['note'] != null) ...[
              const SizedBox(height: 6),
              Text('سبب الرفض: ${r['review']['note']}', style: TextStyle(color: c.error, fontSize: 13)),
            ],
          ]),
        ),
      ),
    );
  }

  void _details(BuildContext context) {
    final items = (r['items'] as List).cast<Map<String, dynamic>>();
    final review = r['review'] as Map<String, dynamic>?;
    final t = r['transfer'] as Map<String, dynamic>?;
    final app = context.read<AppState>();
    Future<void> act(BuildContext ctx, Future<Object?> Function() call, String done) async {
      try {
        await call();
        if (ctx.mounted) {
          Navigator.pop(ctx);
          toast(context, done);
        }
        onChanged();
      } on ApiException catch (e) {
        if (ctx.mounted) toast(ctx, e.message);
      }
    }

    showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (ctx) => DraggableScrollableSheet(
        expand: false,
        initialChildSize: .65,
        maxChildSize: .92,
        builder: (_, sc) => ListView(controller: sc, padding: const EdgeInsets.fromLTRB(18, 0, 18, 24), children: [
          Row(children: [
            Text('طلب \u2066${r['number']}\u2069', style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700)),
            const Spacer(),
            StatusChip(_status('${r['status']}'), '${r['status_label']}'),
          ]),
          const SizedBox(height: 12),
          _Route(r),
          const SizedBox(height: 8),
          InfoRow('التاريخ', dateTime(DateTime.tryParse('${r['created_at']}')?.toLocal())),
          if (r['needed_by'] != null) InfoRow('مطلوب قبل', '\u2066${r['needed_by']}\u2069'),
          if (review?['by'] != null) InfoRow(r['status'] == 'rejected' ? 'رفضه' : 'صرفه', '${review!['by']}'),
          if (t != null) InfoRow('التحويل', '\u2066${t['number']}\u2069'),
          if (review?['note'] != null) Padding(padding: const EdgeInsets.only(top: 4), child: Text('${review!['note']}')),
          if (r['notes'] != null) Padding(padding: const EdgeInsets.only(top: 8), child: Text('ملاحظاتك: ${r['notes']}')),
          const Divider(height: 24),
          for (final i in items)
            ListTile(
              contentPadding: EdgeInsets.zero,
              title: Text('${i['name']}'),
              subtitle: Text([
                'عند المصدر ${qty(_d(i['src']))} ${i['unit']}',
                if (i['note'] != null) '${i['note']}',
              ].join(' · ')),
              trailing: Column(mainAxisAlignment: MainAxisAlignment.center, crossAxisAlignment: CrossAxisAlignment.end, children: [
                Text('${qty(_d(i['quantity']))} ${i['unit']}', style: const TextStyle(fontWeight: FontWeight.w700)),
                if (i['sent_quantity'] != null)
                  Text('المصروف ${qty(_d(i['sent_quantity']))}',
                      style: TextStyle(color: _d(i['sent_quantity']) < _d(i['quantity']) ? Theme.of(context).colorScheme.error : Theme.of(context).colorScheme.onSurfaceVariant, fontSize: 12)),
              ]),
            ),
          if (r['can_receive'] == true) ...[
            const SizedBox(height: 12),
            FilledButton.icon(
              style: FilledButton.styleFrom(minimumSize: const Size.fromHeight(50)),
              icon: const Icon(Icons.inventory_rounded),
              label: const Text('استلام'),
              onPressed: () async {
                final done = await Navigator.push<bool>(ctx, MaterialPageRoute(builder: (_) => ReceiveTransferScreen(r)));
                if (done == true && ctx.mounted) {
                  Navigator.pop(ctx);
                  toast(context, 'تم الاستلام — دخلت الكميات ${r['to']['name']}');
                  onChanged();
                }
              },
            ),
            const SizedBox(height: 6),
            Text('التالف أو غير المطابق يُرفض من شاشة التحويل في الموقع.', textAlign: TextAlign.center, style: TextStyle(color: Theme.of(context).colorScheme.onSurfaceVariant, fontSize: 12.5)),
          ] else if (r['status'] == 'sent') ...[
            const SizedBox(height: 12),
            Text('في الطريق — يستلمه أمين مخزون ${r['to']['branch']} عند الوصول.', textAlign: TextAlign.center, style: TextStyle(color: Theme.of(context).colorScheme.onSurfaceVariant)),
          ],
          if (r['status'] == 'pending') ...[
            const SizedBox(height: 12),
            OutlinedButton.icon(
              icon: const Icon(Icons.close_rounded),
              label: const Text('إلغاء الطلب'),
              onPressed: () => act(ctx, () => app.api.cancelTransferRequest(r['id']), 'تم إلغاء الطلب'),
            ),
          ],
        ]),
      ),
    );
  }
}

/// من ← إلى
class _Route extends StatelessWidget {
  const _Route(this.r);

  final Map<String, dynamic> r;

  @override
  Widget build(BuildContext context) {
    final c = Theme.of(context).colorScheme;
    Widget side(String label, Map<String, dynamic> l) => Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(label, style: TextStyle(color: c.onSurfaceVariant, fontSize: 11.5)),
            Text('${l['name']}', style: const TextStyle(fontWeight: FontWeight.w600), overflow: TextOverflow.ellipsis),
            Text('${l['branch']}', style: TextStyle(color: c.onSurfaceVariant, fontSize: 12), overflow: TextOverflow.ellipsis),
          ]),
        );
    return Container(
      padding: const EdgeInsets.all(10),
      decoration: BoxDecoration(color: c.surfaceContainerHigh, borderRadius: BorderRadius.circular(12)),
      child: Row(children: [
        side('من', r['from']),
        Padding(padding: const EdgeInsets.symmetric(horizontal: 8), child: Icon(Icons.arrow_forward_rounded, color: c.onSurfaceVariant)),
        side('إلى', r['to']),
      ]),
    );
  }
}

class _Line {
  _Line(this.productId, this.name, this.unit, this.src, this.dst);

  final int productId;
  final String name;
  final String unit;
  double src;
  double dst;
  double quantity = 1;
  String note = '';
}

class NewTransferRequestScreen extends StatefulWidget {
  const NewTransferRequestScreen({super.key});

  @override
  State<NewTransferRequestScreen> createState() => _NewTransferRequestScreenState();
}

class _NewTransferRequestScreenState extends State<NewTransferRequestScreen> {
  List<Map<String, dynamic>> _to = [], _from = [];
  int? _toId, _fromId;
  final List<_Line> _lines = [];
  bool _urgent = false;
  DateTime? _neededBy;
  final _notes = TextEditingController();
  bool _busy = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    final app = context.read<AppState>();
    app.api.transferRequestLocations().then((r) {
      if (!mounted) return;
      setState(() {
        _to = (r['to'] as List).cast<Map<String, dynamic>>();
        _from = (r['from'] as List).cast<Map<String, dynamic>>();
        // الافتراضي: معرض فرع الصندوق الحالي، والمصدر أول مستودع في فرع ثاني
        final mine = _to.where((l) => l['branch'] == app.register?.branch.name);
        _toId = (mine.where((l) => l['type'] == 'showroom').firstOrNull ?? mine.firstOrNull ?? _to.firstOrNull)?['id'];
        final to = _to.where((l) => l['id'] == _toId).firstOrNull;
        _fromId = (_from.where((l) => l['type'] == 'warehouse' && l['branch_id'] != to?['branch_id']).firstOrNull ??
                _from.where((l) => l['id'] != _toId).firstOrNull)?['id'];
      });
    }).catchError((e) => setState(() => _error = '$e'));
  }

  /// تغيير المصدر/الوجهة يحدّث أرصدة الأسطر
  Future<void> _refreshStock() async {
    if (_fromId == null || _toId == null) return;
    for (final l in _lines) {
      try {
        final r = await context.read<AppState>().api.transferRequestProducts(_fromId!, _toId!, l.name);
        final p = (r).where((p) => p['id'] == l.productId).firstOrNull;
        if (p != null && mounted) setState(() => l..src = _d(p['src'])..dst = _d(p['dst']));
      } on ApiException catch (_) {}
    }
  }

  Future<void> _add() async {
    if (_fromId == null || _toId == null) return;
    final p = await showSearch<Map<String, dynamic>?>(context: context, delegate: _ProductSearch(context.read<AppState>(), _fromId!, _toId!));
    if (p == null) return;
    setState(() {
      final same = _lines.where((l) => l.productId == p['id']).firstOrNull;
      if (same != null) {
        same.quantity += 1;
      } else {
        _lines.add(_Line(p['id'], '${p['name']}', '${p['unit'] ?? ''}', _d(p['src']), _d(p['dst'])));
      }
    });
  }

  Future<void> _submit() async {
    if (_fromId == null || _toId == null || _lines.isEmpty) return;
    setState(() => _busy = true);
    try {
      final r = await context.read<AppState>().api.submitTransferRequest({
        'from_location_id': _fromId,
        'to_location_id': _toId,
        'priority': _urgent ? 'urgent' : 'normal',
        'needed_by': _neededBy == null ? null : DateFormat('yyyy-MM-dd', 'en').format(_neededBy!),
        'notes': _notes.text.trim().isEmpty ? null : _notes.text.trim(),
        'items': [for (final l in _lines) {'product_id': l.productId, 'quantity': l.quantity, if (l.note.trim().isNotEmpty) 'note': l.note.trim()}],
      });
      if (mounted) Navigator.pop(context, r);
    } on ApiException catch (e) {
      setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final c = Theme.of(context).colorScheme;
    DropdownMenuItem<int> item(Map<String, dynamic> l) => DropdownMenuItem(value: l['id'] as int, child: Text('${l['branch']} — ${l['name']}', overflow: TextOverflow.ellipsis));
    return Scaffold(
      appBar: AppBar(title: const Text('طلب تحويل مخزون')),
      bottomNavigationBar: SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 8, 16, 12),
          child: FilledButton(
            onPressed: _busy || _lines.isEmpty || _fromId == null || _toId == null || _fromId == _toId ? null : _submit,
            style: FilledButton.styleFrom(minimumSize: const Size.fromHeight(52)),
            child: _busy ? const SizedBox.square(dimension: 22, child: CircularProgressIndicator(strokeWidth: 2.5)) : Text('إرسال الطلب (${_lines.length} صنف)'),
          ),
        ),
      ),
      body: ListView(padding: const EdgeInsets.fromLTRB(16, 4, 16, 24), children: [
        if (_error != null) Padding(padding: const EdgeInsets.only(bottom: 12), child: ErrorBox(_error!)),
        DropdownButtonFormField<int>(
          initialValue: _toId,
          key: ValueKey('to-${_toId == null}'),
          isExpanded: true,
          decoration: const InputDecoration(labelText: 'يستلم في (موقعك)', prefixIcon: Icon(Icons.call_received_rounded)),
          items: [for (final l in _to) item(l)],
          onChanged: (v) {
            setState(() => _toId = v);
            _refreshStock();
          },
        ),
        const SizedBox(height: 12),
        DropdownButtonFormField<int>(
          initialValue: _fromId,
          key: ValueKey('from-${_fromId == null}'),
          isExpanded: true,
          decoration: InputDecoration(
            labelText: 'مطلوب من',
            prefixIcon: const Icon(Icons.call_made_rounded),
            errorText: _fromId != null && _fromId == _toId ? 'اختر موقعاً غير موقع الاستلام' : null,
          ),
          items: [for (final l in _from) item(l)],
          onChanged: (v) {
            setState(() => _fromId = v);
            _refreshStock();
          },
        ),
        const SizedBox(height: 12),
        OutlinedButton.icon(onPressed: _add, icon: const Icon(Icons.search_rounded), label: const Text('أضف صنف')),
        const SizedBox(height: 12),
        if (_lines.isEmpty)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 24),
            child: Text('أضف الأصناف — يظهر رصيدها عند المصدر وعندك.', textAlign: TextAlign.center, style: TextStyle(color: c.onSurfaceVariant)),
          ),
        for (final l in _lines)
          Card(
            child: Padding(
              padding: const EdgeInsets.fromLTRB(12, 8, 4, 8),
              child: Column(children: [
                Row(children: [
                  Expanded(
                    child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                      Text(l.name, style: const TextStyle(fontWeight: FontWeight.w700)),
                      Text('عند المصدر ${qty(l.src)} · عندك ${qty(l.dst)} ${l.unit}',
                          style: TextStyle(color: l.quantity > l.src ? c.error : c.onSurfaceVariant, fontSize: 12.5)),
                    ]),
                  ),
                  IconButton(onPressed: () => setState(() => l.quantity > 1 ? l.quantity -= 1 : _lines.remove(l)), icon: Icon(l.quantity > 1 ? Icons.remove_rounded : Icons.delete_outline_rounded)),
                  Text(qty(l.quantity), style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w700)),
                  IconButton(onPressed: () => setState(() => l.quantity += 1), icon: const Icon(Icons.add_rounded)),
                ]),
                TextFormField(
                  initialValue: l.note,
                  onChanged: (v) => l.note = v,
                  maxLength: 300,
                  decoration: const InputDecoration(isDense: true, hintText: 'ملاحظة (اختياري)', counterText: ''),
                ),
              ]),
            ),
          ),
        const SizedBox(height: 12),
        SwitchListTile(
          contentPadding: EdgeInsets.zero,
          value: _urgent,
          onChanged: (v) => setState(() => _urgent = v),
          title: const Text('عاجل'),
          subtitle: const Text('يظهر أول القائمة عند أمين المخزون'),
        ),
        ListTile(
          contentPadding: EdgeInsets.zero,
          leading: const Icon(Icons.event_outlined),
          title: const Text('مطلوب قبل'),
          subtitle: Text(_neededBy == null ? 'اختياري' : '\u2066${DateFormat('yyyy-MM-dd', 'en').format(_neededBy!)}\u2069'),
          trailing: _neededBy == null ? null : IconButton(onPressed: () => setState(() => _neededBy = null), icon: const Icon(Icons.close_rounded)),
          onTap: () async {
            final now = DateTime.now();
            final d = await showDatePicker(context: context, firstDate: now, lastDate: now.add(const Duration(days: 180)), initialDate: _neededBy ?? now.add(const Duration(days: 1)));
            if (d != null) setState(() => _neededBy = d);
          },
        ),
        TextField(controller: _notes, maxLines: 3, maxLength: 1000, decoration: const InputDecoration(labelText: 'ملاحظات للمرسل')),
      ]),
    );
  }
}

/// بحث الأصناف مع رصيدها عند المصدر والوجهة
class _ProductSearch extends SearchDelegate<Map<String, dynamic>?> {
  _ProductSearch(this.app, this.from, this.to) : super(searchFieldLabel: 'اسم الصنف أو الرمز أو الباركود');

  final AppState app;
  final int from, to;
  Timer? _debounce;

  @override
  List<Widget> buildActions(BuildContext context) => [if (query.isNotEmpty) IconButton(onPressed: () => query = '', icon: const Icon(Icons.clear_rounded))];

  @override
  Widget buildLeading(BuildContext context) => IconButton(onPressed: () => close(context, null), icon: const BackButtonIcon());

  @override
  Widget buildResults(BuildContext context) => _results();

  @override
  Widget buildSuggestions(BuildContext context) => _results();

  Widget _results() {
    _debounce?.cancel();
    final completer = Completer<List<Map<String, dynamic>>>();
    _debounce = Timer(const Duration(milliseconds: 250), () async {
      try {
        completer.complete(await app.api.transferRequestProducts(from, to, query.trim()));
      } catch (e) {
        completer.completeError(e);
      }
    });
    return FutureBuilder<List<Map<String, dynamic>>>(
      future: completer.future,
      builder: (context, s) {
        if (s.hasError) return Padding(padding: const EdgeInsets.all(16), child: ErrorBox('${s.error}'));
        if (!s.hasData) return const Center(child: CircularProgressIndicator());
        final list = s.data!;
        if (list.isEmpty) return const EmptyState(icon: Icons.search_off_rounded, title: 'ما فيه نتائج');
        final c = Theme.of(context).colorScheme;
        return ListView.separated(
          itemCount: list.length,
          separatorBuilder: (_, _) => const Divider(height: 1),
          itemBuilder: (_, i) {
            final p = list[i];
            final src = _d(p['src']);
            return ListTile(
              title: Text('${p['name']}'),
              subtitle: Text('عند المصدر ${qty(src)} · عندك ${qty(_d(p['dst']))} ${p['unit'] ?? ''}', style: TextStyle(color: src <= 0 ? c.error : null)),
              trailing: const Icon(Icons.add_circle_outline_rounded),
              onTap: () => close(context, p),
            );
          },
        );
      },
    );
  }
}

/// استلام التحويل: الكمية المستلمة لكل صنف (تبدأ بالمرسل)، والعجز يحتاج سبب
class ReceiveTransferScreen extends StatefulWidget {
  const ReceiveTransferScreen(this.r, {super.key});

  final Map<String, dynamic> r;

  @override
  State<ReceiveTransferScreen> createState() => _ReceiveTransferScreenState();
}

class _ReceiveTransferScreenState extends State<ReceiveTransferScreen> {
  late final List<Map<String, dynamic>> _items =
      (widget.r['items'] as List).cast<Map<String, dynamic>>().where((i) => _d(i['sent_quantity']) > 0).toList();
  late final Map<int, double> _got = {for (final i in _items) i['product_id'] as int: _d(i['sent_quantity'])};
  final _notes = TextEditingController();
  bool _busy = false;
  String? _error;

  bool get _short => _items.any((i) => _got[i['product_id']]! + 0.0005 < _d(i['sent_quantity']));

  Future<void> _submit() async {
    if (_short && _notes.text.trim().isEmpty) {
      setState(() => _error = 'فيه عجز: اكتب السبب.');
      return;
    }
    setState(() => _busy = true);
    try {
      await context.read<AppState>().api.receiveTransferRequest(widget.r['id'], lines: {for (final e in _got.entries) '${e.key}': e.value}, notes: _notes.text.trim());
      if (mounted) Navigator.pop(context, true);
    } on ApiException catch (e) {
      setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final c = Theme.of(context).colorScheme;
    final t = widget.r['transfer'] as Map<String, dynamic>?;
    return Scaffold(
      appBar: AppBar(title: Text('استلام \u2066${t?['number'] ?? widget.r['number']}\u2069')),
      bottomNavigationBar: SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 8, 16, 12),
          child: FilledButton(
            onPressed: _busy ? null : _submit,
            style: FilledButton.styleFrom(minimumSize: const Size.fromHeight(52)),
            child: _busy ? const SizedBox.square(dimension: 22, child: CircularProgressIndicator(strokeWidth: 2.5)) : Text(_short ? 'استلام مع تسجيل العجز' : 'استلام كامل الكمية'),
          ),
        ),
      ),
      body: ListView(padding: const EdgeInsets.fromLTRB(16, 4, 16, 24), children: [
        _Route(widget.r),
        const SizedBox(height: 12),
        if (_error != null) Padding(padding: const EdgeInsets.only(bottom: 12), child: ErrorBox(_error!)),
        for (final i in _items)
          Builder(builder: (_) {
            final id = i['product_id'] as int;
            final sent = _d(i['sent_quantity']);
            final got = _got[id]!;
            return Card(
              child: Padding(
                padding: const EdgeInsets.fromLTRB(12, 8, 4, 8),
                child: Row(children: [
                  Expanded(
                    child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                      Text('${i['name']}', style: const TextStyle(fontWeight: FontWeight.w700)),
                      Text(got < sent ? 'المرسل ${qty(sent)} · عجز ${qty(sent - got)} ${i['unit']}' : 'المرسل ${qty(sent)} ${i['unit']}',
                          style: TextStyle(color: got < sent ? c.error : c.onSurfaceVariant, fontSize: 12.5)),
                    ]),
                  ),
                  IconButton(onPressed: got <= 0 ? null : () => setState(() => _got[id] = (got - 1).clamp(0, sent).toDouble()), icon: const Icon(Icons.remove_rounded)),
                  Text(qty(got), style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w700)),
                  IconButton(onPressed: got >= sent ? null : () => setState(() => _got[id] = (got + 1).clamp(0, sent).toDouble()), icon: const Icon(Icons.add_rounded)),
                ]),
              ),
            );
          }),
        const SizedBox(height: 12),
        TextField(
          controller: _notes,
          maxLines: 2,
          maxLength: 500,
          decoration: InputDecoration(labelText: _short ? 'سبب العجز (مطلوب)' : 'ملاحظات الاستلام (اختياري)'),
        ),
      ]),
    );
  }
}
