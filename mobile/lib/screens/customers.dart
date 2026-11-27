import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:intl/intl.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';

import '../api.dart';
import '../models.dart';
import '../state.dart';
import '../theme.dart';
import '../widgets.dart';

double _d(dynamic v) => v == null ? 0 : (v is num ? v.toDouble() : double.tryParse('$v') ?? 0);
String _date(String? iso) => iso == null ? '' : '\u2066${DateFormat('yyyy-MM-dd', 'en').format(DateTime.parse(iso).toLocal())}\u2069';

Future<void> _open(BuildContext context, String url) async {
  if (!await launchUrl(Uri.parse(url), mode: LaunchMode.externalApplication) && context.mounted) toast(context, 'تعذّر فتح الرابط');
}

/// حسابات العملاء: بحث بالاسم/الجوال، والرصيد ظاهر في القائمة
class CustomersScreen extends StatefulWidget {
  const CustomersScreen({super.key});

  @override
  State<CustomersScreen> createState() => _CustomersScreenState();
}

class _CustomersScreenState extends State<CustomersScreen> {
  List<Customer> _list = [];
  bool _loading = true;
  String? _error;
  Timer? _debounce;

  @override
  void initState() {
    super.initState();
    _load('');
  }

  @override
  void dispose() {
    _debounce?.cancel();
    super.dispose();
  }

  Future<void> _load(String q) async {
    setState(() => _loading = true);
    try {
      final list = await context.read<AppState>().api.customers(q);
      if (mounted) setState(() => (_list = list, _error = null));
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    }
    if (mounted) setState(() => _loading = false);
  }

  @override
  Widget build(BuildContext context) {
    final c = Theme.of(context).colorScheme;
    return Scaffold(
      appBar: AppBar(title: const Text('حسابات العملاء')),
      body: Column(children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 4, 16, 8),
          child: TextField(
            onChanged: (v) {
              _debounce?.cancel();
              _debounce = Timer(const Duration(milliseconds: 300), () => _load(v.trim()));
            },
            decoration: const InputDecoration(hintText: 'الاسم أو الجوال أو الرقم الضريبي', prefixIcon: Icon(Icons.search_rounded)),
          ),
        ),
        if (_loading) const LinearProgressIndicator(minHeight: 2),
        Expanded(
          child: _error != null
              ? ListView(padding: const EdgeInsets.all(16), children: [ErrorBox(_error!)])
              : _list.isEmpty && !_loading
                  ? const EmptyState(icon: Icons.person_search_outlined, title: 'لا يوجد عميل بهذا البحث')
                  : ListView.separated(
                      itemCount: _list.length,
                      separatorBuilder: (_, _) => const Divider(indent: 16, endIndent: 16),
                      itemBuilder: (ctx, i) {
                        final cu = _list[i];
                        return ListTile(
                          title: Text(cu.name),
                          subtitle: Text([cu.phone, if (cu.vatNumber != null) 'ض: ${cu.vatNumber}'].whereType<String>().join(' · ')),
                          trailing: cu.balance == 0
                              ? null
                              : Column(mainAxisAlignment: MainAxisAlignment.center, crossAxisAlignment: CrossAxisAlignment.end, children: [
                                  Text(money(cu.balance.abs()), style: const TextStyle(fontWeight: FontWeight.w700)),
                                  Text(cu.balance > 0 ? 'عليه' : 'له', style: TextStyle(fontSize: 12, color: c.onSurfaceVariant)),
                                ]),
                          onTap: () => Navigator.push(context, MaterialPageRoute(builder: (_) => CustomerAccountScreen(cu.id, cu.name))),
                        );
                      },
                    ),
        ),
      ]),
    );
  }
}

/// حساب عميل: الرصيد والائتمان، أعمار الرصيد، الفواتير المفتوحة، آخر الحركات، ومشاركة الكشف والتذكير بالواتساب
class CustomerAccountScreen extends StatefulWidget {
  const CustomerAccountScreen(this.id, this.name, {super.key});

  final int id;
  final String name;

  @override
  State<CustomerAccountScreen> createState() => _CustomerAccountScreenState();
}

class _CustomerAccountScreenState extends State<CustomerAccountScreen> {
  Map<String, dynamic>? _a;
  String? _error;
  bool _sharing = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      final a = await context.read<AppState>().api.customerAccount(widget.id);
      if (mounted) setState(() => (_a = a, _error = null));
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    }
  }

  Future<void> _share({bool whatsapp = true}) async {
    setState(() => _sharing = true);
    try {
      final r = await context.read<AppState>().api.customerStatementLink(widget.id);
      if (!mounted) return;
      setState(() => _a = {...?_a, 'statement_url': r['statement_url']});
      if (whatsapp && r['whatsapp_url'] != null) {
        await _open(context, r['whatsapp_url']);
      } else {
        await Clipboard.setData(ClipboardData(text: r['statement_url']));
        if (mounted) toast(context, 'تم نسخ رابط الكشف');
      }
    } on ApiException catch (e) {
      if (mounted) toast(context, e.message);
    } finally {
      if (mounted) setState(() => _sharing = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final c = Theme.of(context).colorScheme;
    final a = _a;
    return Scaffold(
      appBar: AppBar(title: Text(widget.name)),
      body: a == null && _error == null
          ? const Center(child: CircularProgressIndicator())
          : RefreshIndicator(
              onRefresh: _load,
              child: _error != null
                  ? ListView(padding: const EdgeInsets.all(16), children: [ErrorBox(_error!)])
                  : _body(context, c, a!),
            ),
    );
  }

  Widget _body(BuildContext context, ColorScheme c, Map<String, dynamic> a) {
    final balance = _d(a['balance']);
    final overdue = _d(a['overdue']);
    final buckets = (a['buckets'] as List).cast<Map<String, dynamic>>();
    final docs = (a['open_documents'] as List).cast<Map<String, dynamic>>();
    final moves = (a['movements'] as List).cast<Map<String, dynamic>>();
    final muted = TextStyle(color: c.onSurfaceVariant, fontSize: 12);
    return ListView(padding: const EdgeInsets.fromLTRB(16, 4, 16, 24), children: [
      Card(
        color: balance > 0 ? c.primary : null,
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(balance > 0 ? 'مستحق على العميل' : balance < 0 ? 'رصيد للعميل' : 'الحساب مسدد',
                style: TextStyle(color: balance > 0 ? c.onPrimary.withValues(alpha: .8) : c.onSurfaceVariant)),
            const SizedBox(height: 4),
            Text(money(balance.abs()), style: TextStyle(color: balance > 0 ? c.onPrimary : c.onSurface, fontSize: 26, fontWeight: FontWeight.w800)),
            const SizedBox(height: 8),
            Wrap(spacing: 16, runSpacing: 4, children: [
              for (final t in [
                if (overdue > 0) 'متأخر ${money(overdue)}',
                'السداد: ${a['payment_terms_days'] != null ? '${a['payment_terms_days']} يوم' : 'فوري'}',
                if (a['credit_limit'] != null) 'المتاح من الائتمان ${money(_d(a['available_credit']))}',
              ])
                Text(t, style: TextStyle(fontSize: 13, color: balance > 0 ? c.onPrimary : c.onSurfaceVariant, fontWeight: t.startsWith('متأخر') ? FontWeight.w700 : null)),
            ]),
          ]),
        ),
      ),
      const SizedBox(height: 8),
      Row(children: [
        Expanded(
          child: FilledButton.icon(
            onPressed: _sharing ? null : () => _share(whatsapp: a['phone'] != null),
            icon: const Icon(Icons.ios_share_rounded, size: 18),
            label: Text(a['phone'] != null ? 'إرسال الكشف' : 'نسخ رابط الكشف'),
          ),
        ),
        if (a['reminder_url'] != null) ...[
          const SizedBox(width: 8),
          Expanded(
            child: OutlinedButton.icon(
              onPressed: () => _open(context, a['reminder_url']),
              icon: const Icon(Icons.notifications_active_outlined, size: 18),
              label: const Text('تذكير بالسداد'),
            ),
          ),
        ],
      ]),
      if (a['statement_url'] != null)
        Align(
          alignment: AlignmentDirectional.centerStart,
          child: TextButton.icon(onPressed: () => _open(context, a['statement_url']), icon: const Icon(Icons.open_in_new_rounded, size: 16), label: const Text('فتح الكشف')),
        ),
      if (balance > 0) ...[
        const SizedBox(height: 12),
        const Text('أعمار الرصيد', style: TextStyle(fontWeight: FontWeight.w700)),
        const SizedBox(height: 8),
        GridView.count(
          crossAxisCount: 3,
          shrinkWrap: true,
          physics: const NeverScrollableScrollPhysics(),
          mainAxisSpacing: 8,
          crossAxisSpacing: 8,
          childAspectRatio: 1.7,
          children: [
            for (final b in buckets)
              Container(
                padding: const EdgeInsets.all(10),
                decoration: BoxDecoration(borderRadius: BorderRadius.circular(12), border: Border.all(color: c.outlineVariant)),
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, mainAxisAlignment: MainAxisAlignment.center, children: [
                  Text('${b['label']}', style: muted, maxLines: 1, overflow: TextOverflow.ellipsis),
                  const SizedBox(height: 2),
                  FittedBox(
                    child: Text(money(_d(b['amount'])),
                        style: TextStyle(fontWeight: FontWeight.w700, color: b['key'] != 'current' && _d(b['amount']) > 0 ? c.error : null)),
                  ),
                ]),
              ),
          ],
        ),
      ],
      if (docs.isNotEmpty) ...[
        const SizedBox(height: 16),
        Text('الفواتير المفتوحة (${docs.length})', style: const TextStyle(fontWeight: FontWeight.w700)),
        Card(
          child: Column(children: [
            for (final d in docs)
              ListTile(
                dense: true,
                title: Text('\u2066${d['number']}\u2069', style: const TextStyle(fontWeight: FontWeight.w600)),
                subtitle: Text('تستحق \u2066${d['due']}\u2069'),
                trailing: Column(mainAxisAlignment: MainAxisAlignment.center, crossAxisAlignment: CrossAxisAlignment.end, children: [
                  Text(money(_d(d['open'])), style: const TextStyle(fontWeight: FontWeight.w700)),
                  Text(
                    d['days'] > 0 ? 'متأخر ${d['days']} يوم' : d['days'] == 0 ? 'يستحق اليوم' : 'باقي ${-d['days']} يوم',
                    style: TextStyle(fontSize: 12, color: d['days'] > 0 ? c.error : c.onSurfaceVariant, fontWeight: d['days'] > 0 ? FontWeight.w700 : null),
                  ),
                ]),
              ),
          ]),
        ),
      ],
      const SizedBox(height: 16),
      const Text('آخر الحركات', style: TextStyle(fontWeight: FontWeight.w700)),
      if (moves.isEmpty)
        const EmptyState(icon: Icons.receipt_long_outlined, title: 'لا توجد حركات')
      else
        Card(
          child: Column(children: [
            for (final m in moves)
              ListTile(
                dense: true,
                onTap: m['url'] == null ? null : () => _open(context, m['url']),
                // فاتورة مدفوع جزء منها: الأثر على الرصيد = الصافي، والمدفوع يظهر جنبها
                title: Text(_d(m['debit']) > 0 && _d(m['credit']) > 0 && _d(m['credit']) < _d(m['debit']) ? '${m['description']} · دُفع ${money(_d(m['credit']))}' : '${m['description']}'),
                subtitle: Text([_date(m['date']), if (m['document'] != null) '\u2066${m['document']}\u2069'].join(' · ')),
                trailing: Column(mainAxisAlignment: MainAxisAlignment.center, crossAxisAlignment: CrossAxisAlignment.end, children: [
                  Text(_d(m['debit']) > 0 && _d(m['debit']) == _d(m['credit']) ? 'مسددة' : _d(m['debit']) >= _d(m['credit']) ? '+${money(_d(m['debit']) - _d(m['credit']))}' : '−${money(_d(m['credit']) - _d(m['debit']))}',
                      style: const TextStyle(fontWeight: FontWeight.w700)),
                  Text('الرصيد ${money(_d(m['balance']))}', style: muted),
                ]),
              ),
          ]),
        ),
    ]);
  }
}
