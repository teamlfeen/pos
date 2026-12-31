<?php

namespace App\Mcp;

use App\Accounting\Journal;
use App\Accounting\Statements;
use App\Accounting\VatFiling;
use App\Mailbox\Documents;
use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\LedgerAccount;
use App\Models\Location;
use App\Models\MailAccount;
use App\Models\MailMessage;
use App\Models\Party;
use App\Models\Purchase;
use App\Models\PurchaseOrder;
use App\Models\Quotation;
use App\Services\Aging;
use App\Services\PurchaseOrderService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * أدوات المحاسبة والفواتير والمشتريات والبريد (TAS-3628): القوائم المالية وكشوف الحسابات والقيود والضريبة والذمم،
 * وفواتير البيع وعروض الأسعار، والموردون وأوامر الشراء وفواتير الشراء، وإرسال المستندات والرسائل من بريد المنشأة.
 * الكتابة (قيد، عكس قيد، سند، أمر شراء، بريد) عمليات تُنفَّذ بخدمات النظام نفسها عبر Changes (Actions):
 * معاينة dry_run، وموافقة التاجر في وضع «بموافقتي»، والتراجع بعكس القيد أو إلغاء السند أو الأمر. والبريد المرسل لا يُتراجع عنه.
 * عناوين العملاء وأسماؤهم بمفاتيح customer_* فتُحجب ما دام قفل «بيانات العملاء» مغلقًا.
 */
trait FinanceTools
{
    public static function financeDefinitions(): array
    {
        $id = fn ($d) => ['type' => 'string', 'description' => $d];
        $dry = ['type' => 'boolean', 'description' => 'true = يعيد النتيجة دون حفظ'];
        $summary = ['type' => 'string', 'description' => 'وصف قصير للعملية يراه المالك'];
        $date = fn ($d) => ['type' => 'string', 'description' => $d.' (YYYY-MM-DD)'];
        $page = ['type' => 'integer', 'minimum' => 1];

        return [
            // المحاسبة
            'list_ledger_accounts' => ['accounting.read', true, 'دليل الحسابات: الرمز code (يُستعمل في القيود وكشف الحساب) والاسم والنوع (asset|liability|equity|revenue|expense) وهل هو مجموعة، والرصيد حتى اليوم بطبيعة الحساب. search للبحث بالاسم أو الرمز، وleaves=true للحسابات الفرعية فقط (التي تقبل القيود).',
                ['search' => ['type' => 'string'], 'leaves' => ['type' => 'boolean']], []],
            'get_financial_statement' => ['accounting.read', true, 'قائمة مالية من الدفاتر: trial_balance (ميزان المراجعة: الافتتاحي والحركة والختامي لكل حساب) أو income_statement (قائمة الدخل: المبيعات وتكلفتها ومجمل الربح والمصروفات وصافي الربح وهوامشه) أو balance_sheet (المركز المالي في تاريخ as_of: الأصول والخصوم وحقوق الملكية وهل هو متوازن). from وto للفترة (الافتراضي هذا الشهر، وميزان المراجعة هذه السنة)، وbranch اختياري.',
                ['statement' => ['type' => 'string', 'enum' => ['trial_balance', 'income_statement', 'balance_sheet']], 'from' => $date('بداية الفترة'), 'to' => $date('نهاية الفترة'), 'as_of' => $date('تاريخ المركز المالي'), 'branch' => $id('معرّف الفرع')], ['statement']],
            'get_account_statement' => ['accounting.read', true, 'كشف حساب من دليل الحسابات برمزه: رصيد أول المدة، والحركات (التاريخ ورقم القيد والبيان والطرف والمدين والدائن والرصيد التراكمي)، والإجماليات والرصيد الختامي. party لكشف عميل أو مورد داخل الحساب (الذمم المدينة أو الدائنة). حتى 500 حركة.',
                ['account' => $id('رمز الحساب code'), 'from' => $date('البداية'), 'to' => $date('النهاية'), 'party' => $id('معرّف العميل أو المورد أو رمزه'), 'branch' => $id('معرّف الفرع')], ['account']],
            'list_journal_entries' => ['accounting.read', true, 'القيود اليومية لفترة (الافتراضي هذا الشهر): الرقم والتاريخ والنوع (manual يدوي، opening افتتاحي، auto من مستند) والبيان والمرجع والإجمالي والحالة. kind للتصفية، وsearch بالرقم أو البيان أو المرجع. 50 في الصفحة.',
                ['from' => $date('البداية'), 'to' => $date('النهاية'), 'kind' => ['type' => 'string', 'enum' => ['manual', 'opening', 'auto', 'closing']], 'search' => ['type' => 'string'], 'page' => $page], []],
            'get_journal_entry' => ['accounting.read', true, 'تفاصيل قيد برقمه: سطوره (الحساب والطرف والفرع والمدين والدائن والبيان)، والمستند المصدر للقيد التلقائي، وقيد العكس إن وُجد.', ['entry' => $id('رقم القيد أو معرّفه')], ['entry']],
            'get_vat_summary' => ['accounting.read', true, 'ملخص ضريبة القيمة المضافة لفترة (الافتراضي هذا الشهر): ضريبة المخرجات والمدخلات والصافي المستحق من المستندات، ومقارنتها بأرصدة الدفاتر (diff = الفرق).',
                ['from' => $date('البداية'), 'to' => $date('النهاية')], []],
            'get_receivables' => ['accounting.read', true, 'أعمار الذمم: side=customers (المستحق على العملاء) أو suppliers (المستحق للموردين). لكل طرف الرصيد والمتأخر وأقدم تأخير وتوزيعه (current، d30، d60، d90، over) والمستندات المفتوحة، والإجمالي.',
                ['side' => ['type' => 'string', 'enum' => ['customers', 'suppliers']], 'party' => $id('معرّف الطرف أو رمزه')], ['side']],
            'save_journal_entry' => ['accounting.write', false, 'يرحّل قيد يومية يدويًا متوازنًا: entry_date، وdescription، وreference، وbranch، وlines [{account (رمز حساب فرعي من list_ledger_accounts)، debit أو credit، party اختياري، description}] سطران على الأقل والمدين يساوي الدائن. kind=opening للقيد الافتتاحي. يُرفض في فترة مقفلة. التراجع يعكس القيد. dry_run يتحقق ويعرض السطور دون ترحيل.',
                ['entry_date' => $date('تاريخ القيد'), 'description' => ['type' => 'string', 'maxLength' => 500], 'reference' => ['type' => ['string', 'null']], 'branch' => $id('معرّف الفرع'), 'kind' => ['type' => 'string', 'enum' => ['manual', 'opening']],
                    'lines' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['account' => ['type' => 'string'], 'debit' => ['type' => 'number', 'minimum' => 0], 'credit' => ['type' => 'number', 'minimum' => 0], 'party' => ['type' => 'string'], 'description' => ['type' => 'string']]]],
                    'dry_run' => $dry, 'summary' => $summary], ['description', 'lines']],
            'reverse_journal_entry' => ['accounting.write', false, 'يعكس قيدًا يدويًا أو افتتاحيًا بقيد مقابل (القيد الأصلي يبقى للتدقيق): entry، وreason، وentry_date (الافتراضي اليوم). القيود التلقائية تتبع مستنداتها فلا تُعكس هنا. dry_run متاح.',
                ['entry' => $id('رقم القيد'), 'reason' => ['type' => 'string', 'maxLength' => 400], 'entry_date' => $date('تاريخ العكس'), 'dry_run' => $dry, 'summary' => $summary], ['entry', 'reason']],
            'save_voucher' => ['accounting.write', false, 'يسجّل سند قبض من عميل (direction=in) أو سند صرف لمورد (direction=out) على صندوق: party، وregister (معرّف الصندوق من list_branches)، وamount، وmethod ('.implode('|', array_keys(CashMovement::VOUCHER_METHODS)).')، وreference (رقم التحويل أو العملية)، وdescription. يُوزَّع على المستندات المفتوحة الأقدم أولًا. التراجع يلغي السند. dry_run يعرض الرصيد قبل وبعد.',
                ['direction' => ['type' => 'string', 'enum' => ['in', 'out']], 'party' => $id('معرّف العميل أو المورد أو رمزه'), 'register' => $id('معرّف الصندوق'), 'amount' => ['type' => 'number', 'exclusiveMinimum' => 0],
                    'method' => ['type' => 'string', 'enum' => array_keys(CashMovement::VOUCHER_METHODS)], 'reference' => ['type' => ['string', 'null']], 'description' => ['type' => ['string', 'null']], 'dry_run' => $dry, 'summary' => $summary], ['direction', 'party', 'register', 'amount', 'method']],
            // الفواتير وعروض الأسعار
            'list_invoices' => ['accounting.read', true, 'فواتير البيع والمرتجعات لفترة (الافتراضي هذا الشهر): الرقم والتاريخ والنوع والحالة وحالة الدفع والإجمالي والمدفوع والمتبقي والفرع والعميل (برمزه، واسمه حين يُفتح قفل «بيانات العملاء»). unpaid=true للآجلة غير المسددة. 50 في الصفحة.',
                ['from' => $date('البداية'), 'to' => $date('النهاية'), 'kind' => ['type' => 'string', 'enum' => ['sale', 'return']], 'unpaid' => ['type' => 'boolean'], 'party' => $id('معرّف العميل أو رمزه'), 'branch' => $id('معرّف الفرع'), 'search' => ['type' => 'string', 'description' => 'رقم الفاتورة'], 'page' => $page], []],
            'get_invoice' => ['accounting.read', true, 'تفاصيل فاتورة برقمها: البنود (الصنف والكمية والسعر والخصم والضريبة والإجمالي) والدفعات وحالة الزكاة (ZATCA).', ['invoice' => $id('رقم الفاتورة أو معرّفها')], ['invoice']],
            'list_quotations' => ['accounting.read', true, 'عروض الأسعار وأوامر البيع: الرقم والحالة والتاريخ والصلاحية والإجمالي والعميل (برمزه). status للتصفية. 50 في الصفحة.',
                ['status' => ['type' => 'string'], 'search' => ['type' => 'string'], 'page' => $page], []],
            // المشتريات والموردون
            'list_suppliers' => ['purchases.read', true, 'الموردون: المعرّف والرمز والاسم والجوال والبريد والرقم الضريبي والرصيد (سالب = مستحق للمورد) ومدة السداد. 50 في الصفحة.',
                ['search' => ['type' => 'string'], 'page' => $page], []],
            'list_purchase_orders' => ['purchases.read', true, 'أوامر الشراء: الرقم والحالة (draft مسودة، sent مرسل، partial مستلم جزئيًا، received، cancelled) والمورد والفرع والتاريخ والموعد المتوقع والإجمالي. 50 في الصفحة.',
                ['status' => ['type' => 'string'], 'supplier' => $id('معرّف المورد أو رمزه'), 'search' => ['type' => 'string'], 'page' => $page], []],
            'get_purchase_order' => ['purchases.read', true, 'تفاصيل أمر شراء برقمه: البنود والكميات المطلوبة والمستلمة والتكلفة والضريبة والإجمالي والرابط العام للمورد.', ['order' => $id('رقم أمر الشراء أو معرّفه')], ['order']],
            'save_purchase_order' => ['purchases.write', false, 'ينشئ أمر شراء مسودة لمورد: supplier، وlocation (موقع الاستلام من list_branches)، وitems [{product, quantity, unit_cost اختياري (الافتراضي متوسط التكلفة)}] لأصناف مخزنية، وexpected_on، وnotes، وpayment_terms. لا يُرسل للمورد: أرسله بعدها بـ send_email (document_type=purchase_order). التراجع يلغيه. dry_run يحسب الإجماليات دون حفظ.',
                ['supplier' => $id('معرّف المورد أو رمزه'), 'location' => $id('معرّف الموقع'), 'items' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['product' => ['type' => 'string'], 'quantity' => ['type' => 'number', 'exclusiveMinimum' => 0], 'unit_cost' => ['type' => 'number', 'minimum' => 0]]]],
                    'expected_on' => $date('موعد الاستلام المتوقع'), 'notes' => ['type' => ['string', 'null']], 'payment_terms' => ['type' => ['string', 'null']], 'dry_run' => $dry, 'summary' => $summary], ['supplier', 'items']],
            'list_purchases' => ['purchases.read', true, 'فواتير الشراء والمرتجعات لفترة (الافتراضي هذا الشهر): الرقم ورقم فاتورة المورد والتاريخ والمورد والإجمالي والمدفوع والمتبقي وتاريخ الاستحقاق. unpaid=true لغير المسددة. 50 في الصفحة.',
                ['from' => $date('البداية'), 'to' => $date('النهاية'), 'supplier' => $id('معرّف المورد أو رمزه'), 'unpaid' => ['type' => 'boolean'], 'page' => $page], []],
            // البريد
            'list_mail' => ['mail.read', true, 'بريد المنشأة: direction=out للمرسل (الافتراضي) أو in للوارد. لكل رسالة المعرّف والنوع والعنوان والحالة (queued|sent|failed) والخطأ والتاريخ والمستند المرتبط، والطرف برمزه. عناوين العملاء محجوبة حتى يُفتح قفل «بيانات العملاء». 30 في الصفحة.',
                ['direction' => ['type' => 'string', 'enum' => ['out', 'in']], 'page' => $page], []],
            'send_email' => ['mail.write', false, 'يرسل بريدًا من بريد المنشأة المربوط: document_type (invoice|quotation|purchase_order|statement) مع document (رقم المستند، أو معرّف الطرف لكشف الحساب) يرفق المستند PDF بقالبه، أو رسالة حرة لطرف (party) أو لعناوين to. to اختياري للمستند (الافتراضي بريد الطرف المسجل، ولا يظهر للمساعد)، وcc، وsubject وbody (الافتراضي قالب المستند)، وattach. لا يُتراجع عن الإرسال: اعرض المعاينة بـ dry_run أولًا وأرسل بعد موافقة التاجر.',
                ['document_type' => ['type' => 'string', 'enum' => ['invoice', 'quotation', 'purchase_order', 'statement']], 'document' => $id('رقم المستند أو معرّف الطرف لكشف الحساب'), 'party' => $id('معرّف الطرف أو رمزه لرسالة حرة'),
                    'to' => ['type' => 'array', 'items' => ['type' => 'string'], 'maxItems' => 10], 'cc' => ['type' => 'array', 'items' => ['type' => 'string'], 'maxItems' => 10],
                    'subject' => ['type' => 'string', 'maxLength' => 255], 'body' => ['type' => 'string', 'maxLength' => 20000], 'attach' => ['type' => 'boolean'], 'dry_run' => $dry, 'summary' => $summary], []],
        ];
    }

    // ───────────── المحاسبة ─────────────

    /** صلاحية مستخدم الربط في لوحة التحكم: المساعد لا يتجاوز صلاحيات من ربطه */
    private function needCan(string $ability): void
    {
        $this->grant->user?->can($ability) || throw new RuntimeException(__('حساب من ربط المساعد لا يملك صلاحية «:ability» في لوحة التحكم.', ['ability' => $ability]));
    }

    private function period(array $a, string $default = 'month'): array
    {
        $tz = config('app.display_timezone');
        $now = Carbon::now($tz);
        // createFromFormat يقبل الشهر 13 واليوم 32 ويرحّلهما (2026-13-01 = 2027-01-01)، فالتاريخ يُقبل فقط إن عاد كما كُتب
        $parse = fn ($v) => filled($v) ? (rescue(fn () => ($d = Carbon::createFromFormat('Y-m-d', (string) $v, $tz)) && $d->format('Y-m-d') === (string) $v ? $d : null, null, false) ?? throw new RuntimeException(__('التاريخ «:value» غير صحيح. الصيغة YYYY-MM-DD.', ['value' => $v]))) : null;
        $from = $parse($a['from'] ?? null) ?? ($default === 'year' ? $now->copy()->startOfYear() : $now->copy()->startOfMonth());
        $to = $parse($a['to'] ?? null) ?? $now->copy();
        $from->lte($to) || throw new RuntimeException(__('بداية الفترة بعد نهايتها.'));

        return [$from->toDateString(), $to->toDateString()];
    }

    private function account(string $code): LedgerAccount
    {
        return LedgerAccount::where('establishment_id', $this->grant->establishment_id)->where(fn ($q) => $q->where('code', $code)->orWhere('public_id', $code))->first()
            ?? throw new RuntimeException(__('الحساب غير موجود: :code. استعمل list_ledger_accounts.', ['code' => $code]));
    }

    private function party(?string $ref, ?string $side = null): Party
    {
        $ref = trim((string) $ref);
        $ref !== '' || throw new RuntimeException(__('حدد العميل أو المورد.'));

        return Party::where('establishment_id', $this->grant->establishment_id)->where(fn ($q) => $q->where('public_id', $ref)->orWhere('code', $ref))
            ->when($side === 'supplier', fn ($q) => $q->where('is_supplier', true))->first()
            ?? throw new RuntimeException($side === 'supplier' ? __('المورد غير موجود: :id', ['id' => $ref]) : __('الطرف غير موجود: :id', ['id' => $ref]));
    }

    /** الطرف بلا بياناته الشخصية: المورد منشأة فيظهر اسمه، والعميل بمفاتيح customer_* تُحجب حتى يُفتح القفل */
    private function partyOut($p): ?array
    {
        if (! $p) {
            return null;
        }
        $base = ['id' => $p->public_id, 'code' => $p->code];

        return ! empty($p->is_supplier) && empty($p->is_customer)
            ? $base + ['supplier' => true, 'name' => $p->name]
            : $base + ['customer_name' => $p->name];
    }

    private function money($v): float
    {
        return round((float) $v, 2);
    }

    private function listLedgerAccounts(array $a): array
    {
        $this->needCan('accounting');
        $today = Carbon::now(config('app.display_timezone'))->toDateString();
        $sums = (new Statements($this->grant->establishment_id))->sums(to: $today);
        $all = (new Statements($this->grant->establishment_id))->accounts();
        $balance = function (LedgerAccount $acc) use ($sums, $all) {
            $ids = $acc->is_group ? $all->filter(fn ($x) => ! $x->is_group && str_starts_with($x->code, $acc->code))->pluck('id') : collect([$acc->id]);
            $d = $ids->sum(fn ($i) => $sums[$i]['debit'] ?? 0);
            $c = $ids->sum(fn ($i) => $sums[$i]['credit'] ?? 0);

            return round($acc->natural($d, $c), 2);
        };
        $rows = $all->when(! empty($a['leaves']), fn ($c) => $c->where('is_group', false))
            ->when(filled($a['search'] ?? null), fn ($c) => $c->filter(fn ($x) => str_contains($x->code, $a['search']) || str_contains(mb_strtolower($x->name.' '.$x->name_en), mb_strtolower($a['search']))));

        return ['accounts' => $rows->sortBy('code')->values()->map(fn (LedgerAccount $x) => ['code' => $x->code, 'name' => $x->name, 'name_en' => $x->name_en, 'type' => $x->type,
            'group' => (bool) $x->is_group, 'active' => (bool) $x->is_active, 'system_key' => $x->system_key, 'balance' => $balance($x)])->all()];
    }

    private function getFinancialStatement(array $a): array
    {
        $this->needCan('accounting');
        $branch = $this->branchByRef($a['branch'] ?? null);
        $st = new Statements($this->grant->establishment_id, $branch?->id);
        $acc = fn (LedgerAccount $x) => ['code' => $x->code, 'name' => $x->name];
        $lines = fn ($section) => ['total' => $this->money($section['total']), 'lines' => collect($section['lines'])->map(fn ($l) => $acc($l['account']) + ['amount' => $this->money($l['amount'])])->values()->all()];

        switch ($a['statement'] ?? null) {
            case 'trial_balance':
                [$from, $to] = $this->period($a, 'year');
                $tb = $st->trialBalance($from, $to);

                return ['statement' => 'trial_balance', 'from' => $from, 'to' => $to, 'totals' => $tb['totals'],
                    'rows' => $tb['rows']->filter(fn ($r) => $r['active'])->map(fn ($r) => $acc($r['account']) + ['group' => (bool) $r['account']->is_group, 'depth' => $r['depth'],
                        'opening' => $r['opening'], 'debit' => $this->money($r['debit']), 'credit' => $this->money($r['credit']), 'closing' => $r['closing']])->values()->all()];
            case 'income_statement':
                [$from, $to] = $this->period($a);
                $is = $st->incomeStatement($from, $to);

                return ['statement' => 'income_statement', 'from' => $from, 'to' => $to, 'sales' => $lines($is['sales']), 'cost_of_sales' => $lines($is['cost']), 'gross_profit' => $is['gross'],
                    'operating_expenses' => $lines($is['opex']), 'bank_charges' => $lines($is['bank']), 'operating_profit' => $is['operating'], 'other_income' => $lines($is['other']),
                    'net_profit' => $is['netProfit'], 'gross_margin_pct' => $is['margin'], 'net_margin_pct' => $is['netMargin']];
            case 'balance_sheet':
                $asOf = $this->period(['from' => $a['as_of'] ?? null, 'to' => $a['as_of'] ?? null])[1];
                $bs = $st->balanceSheet($asOf);
                $side = fn ($s) => ['total' => $s['total'], 'groups' => collect($s['groups'])->map(fn ($g) => $acc($g['group']) + ['total' => $g['total'],
                    'lines' => collect($g['lines'])->map(fn ($l) => $acc($l['account']) + ['amount' => $this->money($l['amount'])])->all()])->all()];

                return ['statement' => 'balance_sheet', 'as_of' => $asOf, 'assets' => $side($bs['assets']), 'liabilities' => $side($bs['liabilities']), 'equity' => $side($bs['equity']),
                    'current_earnings' => $bs['earnings'], 'equity_total' => $bs['equityTotal'], 'liabilities_and_equity' => $bs['liabilitiesAndEquity'], 'balanced' => $bs['balanced']];
        }
        throw new RuntimeException(__('اختر statement: trial_balance أو income_statement أو balance_sheet.'));
    }

    private function getAccountStatement(array $a): array
    {
        $this->needCan('accounting');
        $account = $this->account((string) ($a['account'] ?? ''));
        $party = filled($a['party'] ?? null) ? $this->party($a['party']) : null;
        [$from, $to] = $this->period($a);
        $branch = $this->branchByRef($a['branch'] ?? null);
        $data = (new Statements($this->grant->establishment_id, $branch?->id))->ledger($account, $from, $to, $party?->id);

        return ['account' => ['code' => $account->code, 'name' => $account->name, 'type' => $account->type], 'party' => $this->partyOut($party), 'from' => $from, 'to' => $to,
            'opening' => $data['opening'], 'debit' => $data['debit'], 'credit' => $data['credit'], 'closing' => $data['closing'], 'total_rows' => $data['rows']->count(),
            'rows' => $data['rows']->take(500)->map(fn ($r) => ['date' => $r['line']->entry->entry_date->toDateString(), 'entry' => $r['line']->entry->number,
                'description' => $r['line']->description ?: $r['line']->entry->description, 'party' => $this->partyOut($r['line']->party),
                'debit' => $this->money($r['line']->debit), 'credit' => $this->money($r['line']->credit), 'balance' => $r['balance']])->values()->all()];
    }

    private function listJournalEntries(array $a): array
    {
        $this->needCan('accounting');
        [$from, $to] = $this->period($a);
        $q = JournalEntry::where('establishment_id', $this->grant->establishment_id)->whereBetween('entry_date', [$from, $to])
            ->when(filled($a['kind'] ?? null), fn ($q) => $q->where('kind', $a['kind']))
            ->when(filled($a['search'] ?? null), fn ($q) => $q->where(fn ($w) => $w->where('number', $a['search'])->orWhere('description', 'like', '%'.$a['search'].'%')->orWhere('reference', $a['search'])))
            ->orderByDesc('entry_date')->orderByDesc('id');
        $page = max(1, (int) ($a['page'] ?? 1));
        $total = (clone $q)->count();

        return ['from' => $from, 'to' => $to, 'total' => $total, 'page' => $page, 'pages' => (int) ceil($total / 50),
            'entries' => $q->forPage($page, 50)->get()->map(fn (JournalEntry $e) => $this->entryRow($e))->all()];
    }

    private function entryRow(JournalEntry $e): array
    {
        return ['id' => $e->public_id, 'number' => $e->number, 'date' => $e->entry_date->toDateString(), 'kind' => $e->kind, 'source' => $e->source_kind,
            'description' => $e->description, 'reference' => $e->reference, 'total' => $this->money($e->total), 'status' => $e->status];
    }

    private function journalEntry(string $ref): JournalEntry
    {
        return JournalEntry::where('establishment_id', $this->grant->establishment_id)->where(fn ($q) => $q->where('number', $ref)->orWhere('public_id', $ref))->first()
            ?? throw new RuntimeException(__('القيد غير موجود: :id', ['id' => $ref]));
    }

    private function getJournalEntry(array $a): array
    {
        $this->needCan('accounting');
        $e = $this->journalEntry((string) ($a['entry'] ?? ''));
        $e->load(['lines.account', 'lines.party', 'lines.branch', 'reversalOf']);
        $reversedBy = JournalEntry::where('reversal_of_id', $e->id)->first();

        return $this->entryRow($e) + ['reversal_of' => $e->reversalOf?->number, 'reversed_by' => $reversedBy?->number,
            'lines' => $e->lines->map(fn ($l) => ['account' => ['code' => $l->account?->code, 'name' => $l->account?->name], 'party' => $this->partyOut($l->party), 'branch' => $l->branch?->name,
                'debit' => $this->money($l->debit), 'credit' => $this->money($l->credit), 'description' => $l->description])->all()];
    }

    private function getVatSummary(array $a): array
    {
        $this->needCan('accounting');
        [$from, $to] = $this->period($a);

        return ['from' => $from, 'to' => $to] + app(VatFiling::class)->summary($this->grant->user, $from, $to);
    }

    private function getReceivables(array $a): array
    {
        $this->needCan('accounting');
        $side = ($a['side'] ?? '') === 'suppliers' ? 'suppliers' : 'customers';
        $party = filled($a['party'] ?? null) ? $this->party($a['party']) : null;
        $rows = Aging::parties($this->grant->establishment_id, $side, $party?->id)->sortByDesc('total')->values();
        $out = $rows->take(200)->map(fn ($r) => ['party' => $side === 'suppliers' ? ['id' => $r['party']->public_id, 'code' => $r['party']->code, 'name' => $r['party']->name]
                : ['id' => $r['party']->public_id, 'code' => $r['party']->code, 'customer_name' => $r['party']->name, 'customer_phone' => $r['party']->phone],
            'total' => $this->money($r['total']), 'overdue' => $this->money($r['overdue']), 'max_days' => $r['max_days'], 'buckets' => array_map(fn ($v) => $this->money($v), $r['buckets']),
            'documents' => collect($r['docs'])->take(20)->map(fn ($d) => collect((array) $d)->only(['number', 'doc_date', 'due_date', 'total', 'open', 'days', 'type'])->all())->values()->all()]);

        return ['side' => $side, 'parties' => $rows->count(), 'total' => $this->money($rows->sum('total')), 'overdue' => $this->money($rows->sum('overdue')), 'rows' => $out->all()];
    }

    private function saveJournalEntry(array $a): array
    {
        $this->needCan('accounting');
        $d = $this->validate($a, ['entry_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'], 'description' => ['required', 'string', 'max:500'], 'reference' => ['sometimes', 'nullable', 'string', 'max:100'],
            'kind' => ['sometimes', Rule::in(['manual', 'opening'])], 'lines' => ['required', 'array', 'min:2', 'max:100'], 'lines.*.account' => ['required', 'string'],
            'lines.*.debit' => ['nullable', 'numeric', 'min:0', 'max:999999999'], 'lines.*.credit' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'lines.*.party' => ['nullable', 'string'], 'lines.*.description' => ['nullable', 'string', 'max:255']]);
        $branch = $this->branchByRef($a['branch'] ?? null);
        $lines = [];
        $preview = [];
        foreach ($d['lines'] as $l) {
            $acc = $this->account($l['account']);
            ($acc->is_group || ! $acc->is_active) && throw new RuntimeException(__('الحساب :code مجموعة أو موقوف: اختر حسابًا فرعيًا فعّالًا.', ['code' => $acc->code]));
            $party = filled($l['party'] ?? null) ? $this->party($l['party']) : null;
            $lines[] = ['ledger_account_id' => $acc->id, 'debit' => round((float) ($l['debit'] ?? 0), 2), 'credit' => round((float) ($l['credit'] ?? 0), 2),
                'party_id' => $party?->id, 'description' => $l['description'] ?? null];
            $preview[] = ['account' => $acc->code.' '.$acc->name, 'party' => $this->partyOut($party), 'debit' => round((float) ($l['debit'] ?? 0), 2), 'credit' => round((float) ($l['credit'] ?? 0), 2)];
        }
        $debit = round(array_sum(array_column($lines, 'debit')), 2);
        $credit = round(array_sum(array_column($lines, 'credit')), 2);
        abs($debit - $credit) < 0.005 || throw new RuntimeException(__('القيد غير متوازن: المدين :debit والدائن :credit.', ['debit' => number_format($debit, 2), 'credit' => number_format($credit, 2)]));
        $payload = ['entry_date' => $d['entry_date'] ?? Carbon::now(config('app.display_timezone'))->toDateString(), 'kind' => $d['kind'] ?? 'manual', 'description' => $d['description'],
            'reference' => $d['reference'] ?? null, 'branch_id' => $branch?->id, 'lines' => $lines];
        app(Journal::class)->assertOpen($this->grant->establishment_id, $payload['entry_date']);
        if (! empty($a['dry_run'])) {
            return ['dry_run' => true, 'entry_date' => $payload['entry_date'], 'total' => $debit, 'lines' => $preview];
        }
        $change = Changes::record($this->grant, 'save_journal_entry', $a['summary'] ?? __('قيد يومية «:text» بمبلغ :amount', ['text' => mb_substr($d['description'], 0, 80), 'amount' => number_format($debit, 2)]),
            'journal_entry', null, null, $payload);
        $entry = $change->status === 'applied' ? JournalEntry::find($change->fresh()->target_id) : null;

        return $this->changeResult($change) + ['total' => $debit, 'lines' => $preview] + ($entry ? ['entry' => $this->entryRow($entry)] : []);
    }

    private function reverseJournalEntry(array $a): array
    {
        $this->needCan('accounting');
        $d = $this->validate($a, ['reason' => ['required', 'string', 'max:400'], 'entry_date' => ['sometimes', 'nullable', 'date_format:Y-m-d']]);
        $e = $this->journalEntry((string) ($a['entry'] ?? ''));
        in_array($e->kind, ['manual', 'opening'], true) || throw new RuntimeException(__('القيود التلقائية تتبع مستنداتها، وقيد الإقفال يُفتح من شاشة السنوات المالية. ألغِ المستند أو أنشئ له مرتجعًا.'));
        ($e->status === 'posted' && ! $e->reversal_of_id) || throw new RuntimeException(__('القيد معكوس أو هو نفسه قيد عكس.'));
        $date = $d['entry_date'] ?? Carbon::now(config('app.display_timezone'))->toDateString();
        app(Journal::class)->assertOpen($this->grant->establishment_id, $date);
        if (! empty($a['dry_run'])) {
            return ['dry_run' => true, 'entry' => $this->entryRow($e), 'reversal_date' => $date];
        }
        $change = Changes::record($this->grant, 'reverse_journal_entry', $a['summary'] ?? __('عكس القيد :number', ['number' => $e->number]), 'journal_reversal', $e->id, null,
            ['reason' => $d['reason'], 'entry_date' => $date]);

        return $this->changeResult($change) + ['entry' => $this->entryRow($e->fresh())];
    }

    private function saveVoucher(array $a): array
    {
        $this->needCan('manage-cash');
        $d = $this->validate($a, ['direction' => ['required', Rule::in(['in', 'out'])], 'amount' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'method' => ['required', Rule::in(array_keys(CashMovement::VOUCHER_METHODS))], 'reference' => ['nullable', 'string', 'max:100'], 'description' => ['nullable', 'string', 'max:255']]);
        $party = $this->party($a['party'] ?? null);
        $register = CashRegister::forUser($this->grant->user)->where('public_id', (string) ($a['register'] ?? ''))->first()
            ?? throw new RuntimeException(__('الصندوق غير موجود أو خارج فروع من ربط المساعد. استعمل list_branches.'));
        $amount = round((float) $d['amount'], 2);
        $after = round((float) $party->balance + ($d['direction'] === 'in' ? -$amount : $amount), 2);
        $title = $d['direction'] === 'in' ? __('سند قبض') : __('سند صرف');
        if (! empty($a['dry_run'])) {
            return ['dry_run' => true, 'voucher' => $title, 'party' => $this->partyOut($party), 'register' => $register->name, 'amount' => $amount, 'method' => $d['method'],
                'balance_before' => $this->money($party->balance), 'balance_after' => $after];
        }
        $change = Changes::record($this->grant, 'save_voucher', $a['summary'] ?? __(':title بمبلغ :amount', ['title' => $title, 'amount' => number_format($amount, 2)]), 'voucher', null, null,
            ['party_id' => $party->id, 'cash_register_id' => $register->id, 'direction' => $d['direction'], 'description' => $d['description'] ?? null,
                'payment' => ['method' => $d['method'], 'amount' => $amount, 'reference' => $d['reference'] ?? null]]);
        $voucher = $change->status === 'applied' ? CashMovement::find($change->fresh()->target_id) : null;

        return $this->changeResult($change) + ['amount' => $amount, 'party' => $this->partyOut($party->fresh())]
            + ($voucher ? ['voucher_number' => $voucher->voucher_number, 'balance_after' => $this->money($party->fresh()->balance)] : []);
    }

    // ───────────── الفواتير وعروض الأسعار ─────────────

    private function listInvoices(array $a): array
    {
        [$from, $to] = $this->period($a);
        $tz = config('app.display_timezone');
        // issued_at محفوظ بتوقيت التطبيق، فتُحوَّل حدود اليوم إليه لا إلى UTC
        $start = Carbon::parse($from, $tz)->startOfDay()->setTimezone(config('app.timezone'));
        $end = Carbon::parse($to, $tz)->endOfDay()->setTimezone(config('app.timezone'));
        $branch = $this->branchByRef($a['branch'] ?? null);
        $party = filled($a['party'] ?? null) ? $this->party($a['party']) : null;
        $q = Invoice::with(['party', 'branch:id,name'])->where('establishment_id', $this->grant->establishment_id)->whereIn('status', ['issued', 'cancelled'])
            ->whereBetween('issued_at', [$start, $end])
            ->when(filled($a['kind'] ?? null), fn ($q) => $q->where('kind', $a['kind']))
            ->when(! empty($a['unpaid']), fn ($q) => $q->where('status', 'issued')->whereRaw('total - paid - allocated > 0.004'))
            ->when($branch, fn ($q) => $q->where('branch_id', $branch->id))
            ->when($party, fn ($q) => $q->where('party_id', $party->id))
            ->when(filled($a['search'] ?? null), fn ($q) => $q->where('number', 'like', '%'.$a['search'].'%'))
            ->orderByDesc('issued_at')->orderByDesc('id');
        $page = max(1, (int) ($a['page'] ?? 1));
        $total = (clone $q)->count();

        return ['from' => $from, 'to' => $to, 'total' => $total, 'page' => $page, 'pages' => (int) ceil($total / 50), 'sum' => $this->money((clone $q)->sum('total')),
            'invoices' => $q->forPage($page, 50)->get()->map(fn (Invoice $i) => $this->invoiceRow($i))->all()];
    }

    private function invoiceRow(Invoice $i): array
    {
        return ['id' => $i->public_id, 'number' => $i->number, 'date' => $i->issued_at?->timezone(config('app.display_timezone'))->format('Y-m-d H:i'), 'kind' => $i->kind, 'type' => $i->type,
            'status' => $i->status, 'payment_status' => $i->payment_status, 'total' => $this->money($i->total), 'paid' => $this->money((float) $i->paid + (float) $i->allocated),
            'due' => $this->money(max(0, (float) $i->total - (float) $i->paid - (float) $i->allocated)), 'due_date' => $i->due_date?->toDateString(), 'branch' => $i->branch?->name,
            'customer' => $this->partyOut($i->party) ?? ($i->buyer_name ? ['customer_name' => $i->buyer_name] : null)];
    }

    private function getInvoice(array $a): array
    {
        $ref = (string) ($a['invoice'] ?? '');
        $i = Invoice::with(['items', 'payments', 'party', 'branch:id,name'])->where('establishment_id', $this->grant->establishment_id)->where(fn ($q) => $q->where('number', $ref)->orWhere('public_id', $ref))->first()
            ?? throw new RuntimeException(__('الفاتورة غير موجودة: :id', ['id' => $ref]));

        return $this->invoiceRow($i) + ['subtotal' => $this->money($i->subtotal), 'discount' => $this->money($i->discount), 'vat' => $this->money($i->vat), 'notes' => $i->notes, 'zatca_status' => $i->zatca_status,
            'items' => $i->items->map(fn ($it) => ['name' => $it->name, 'quantity' => (float) $it->quantity, 'unit_price' => $this->money($it->unit_price), 'discount' => $this->money($it->discount),
                'vat' => $this->money($it->vat), 'total' => $this->money($it->line_total)])->all(),
            'payments' => $i->payments->map(fn ($p) => ['method' => $p->method, 'amount' => $this->money($p->amount), 'reference' => $p->reference])->all()];
    }

    private function listQuotations(array $a): array
    {
        $q = Quotation::with('party')->where('establishment_id', $this->grant->establishment_id)
            ->when(filled($a['status'] ?? null), fn ($q) => $q->where('status', $a['status']))
            ->when(filled($a['search'] ?? null), fn ($q) => $q->where('number', 'like', '%'.$a['search'].'%'))
            ->orderByDesc('id');
        $page = max(1, (int) ($a['page'] ?? 1));
        $total = (clone $q)->count();

        return ['total' => $total, 'page' => $page, 'pages' => (int) ceil($total / 50), 'quotations' => $q->forPage($page, 50)->get()->map(fn (Quotation $x) => ['id' => $x->public_id, 'number' => $x->number,
            'order_number' => $x->order_number, 'status' => $x->status, 'issued_on' => $x->issued_on?->toDateString(), 'valid_until' => $x->valid_until?->toDateString(), 'total' => $this->money($x->total),
            'customer' => $this->partyOut($x->party) ?? ($x->buyer_name ? ['customer_name' => $x->buyer_name] : null)])->all()];
    }

    // ───────────── المشتريات والموردون ─────────────

    private function listSuppliers(array $a): array
    {
        $q = Party::where('establishment_id', $this->grant->establishment_id)->where('is_supplier', true)
            ->when(filled($a['search'] ?? null), fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', '%'.$a['search'].'%')->orWhere('code', $a['search'])->orWhere('phone', 'like', '%'.$a['search'].'%')))
            ->orderBy('name');
        $page = max(1, (int) ($a['page'] ?? 1));
        $total = (clone $q)->count();

        return ['total' => $total, 'page' => $page, 'pages' => (int) ceil($total / 50), 'suppliers' => $q->forPage($page, 50)->get()->map(fn (Party $p) => ['id' => $p->public_id, 'code' => $p->code,
            'name' => $p->name, 'phone' => $p->phone, 'email' => $p->email, 'vat_number' => $p->vat_number, 'balance' => $this->money($p->balance), 'payment_terms_days' => $p->payment_terms_days])->all()];
    }

    private function purchaseOrder(string $ref): PurchaseOrder
    {
        return PurchaseOrder::with(['supplier', 'branch:id,name', 'items'])->where('establishment_id', $this->grant->establishment_id)->where(fn ($q) => $q->where('number', $ref)->orWhere('public_id', $ref))->first()
            ?? throw new RuntimeException(__('أمر الشراء غير موجود: :id', ['id' => $ref]));
    }

    private function poRow(PurchaseOrder $po): array
    {
        return ['id' => $po->public_id, 'number' => $po->number, 'status' => $po->status, 'supplier' => $po->supplier ? ['id' => $po->supplier->public_id, 'name' => $po->supplier->name] : null,
            'branch' => $po->branch?->name, 'order_date' => $po->order_date?->toDateString(), 'expected_on' => $po->expected_on?->toDateString(), 'subtotal' => $this->money($po->subtotal),
            'vat' => $this->money($po->vat), 'total' => $this->money($po->total), 'sent_at' => $po->sent_at?->toDateTimeString()];
    }

    private function listPurchaseOrders(array $a): array
    {
        $this->needCan('purchase');
        $supplier = filled($a['supplier'] ?? null) ? $this->party($a['supplier'], 'supplier') : null;
        $q = PurchaseOrder::with(['supplier', 'branch:id,name'])->where('establishment_id', $this->grant->establishment_id)
            ->when(filled($a['status'] ?? null), fn ($q) => $q->where('status', $a['status']))
            ->when($supplier, fn ($q) => $q->where('party_id', $supplier->id))
            ->when(filled($a['search'] ?? null), fn ($q) => $q->where('number', 'like', '%'.$a['search'].'%'))
            ->orderByDesc('id');
        $page = max(1, (int) ($a['page'] ?? 1));
        $total = (clone $q)->count();

        return ['total' => $total, 'page' => $page, 'pages' => (int) ceil($total / 50), 'orders' => $q->forPage($page, 50)->get()->map(fn ($po) => $this->poRow($po))->all()];
    }

    private function getPurchaseOrder(array $a): array
    {
        $this->needCan('purchase');
        $po = $this->purchaseOrder((string) ($a['order'] ?? ''));

        return $this->poRow($po) + ['notes' => $po->notes, 'payment_terms' => $po->payment_terms, 'public_url' => $po->public_token ? route('purchase-orders.public', $po->public_token) : null,
            'items' => $po->items->map(fn ($i) => ['name' => $i->name, 'unit' => $i->unit_name, 'quantity' => (float) $i->quantity, 'received' => (float) ($i->received_quantity ?? 0),
                'unit_cost' => (float) $i->unit_cost, 'vat' => $this->money($i->vat), 'total' => $this->money($i->line_total)])->all()];
    }

    private function savePurchaseOrder(array $a): array
    {
        $this->needCan('purchase');
        $d = $this->validate($a, ['items' => ['required', 'array', 'min:1', 'max:200'], 'items.*.product' => ['required', 'string'], 'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.unit_cost' => ['nullable', 'numeric', 'min:0'], 'expected_on' => ['nullable', 'date_format:Y-m-d'], 'notes' => ['nullable', 'string', 'max:2000'], 'payment_terms' => ['nullable', 'string', 'max:255']]);
        $supplier = $this->party($a['supplier'] ?? null, 'supplier');
        $user = $this->grant->user;
        $location = Location::with('branch')->whereIn('branch_id', $user->branchIds())->when(filled($a['location'] ?? null), fn ($q) => $q->where('public_id', $a['location']), fn ($q) => $q->where('is_active', true)->orderBy('id'))->first()
            ?? throw new RuntimeException(__('موقع الاستلام غير موجود أو خارج فروع من ربط المساعد. استعمل list_branches.'));
        $items = [];
        foreach ($d['items'] as $row) {
            $p = $this->ownProduct($row['product']);
            $p->type === 'stock' || throw new RuntimeException(__('«:name» ليس صنفًا مخزنيًا، فلا يُطلب بأمر شراء.', ['name' => $p->name]));
            $items[] = ['product_id' => $p->id, 'quantity' => (float) $row['quantity']] + (isset($row['unit_cost']) ? ['unit_cost' => (float) $row['unit_cost']] : []);
        }
        $payload = ['party_id' => $supplier->id, 'location_id' => $location->id, 'items' => $items, 'expected_on' => $d['expected_on'] ?? null, 'notes' => $d['notes'] ?? null,
            'payment_terms' => $d['payment_terms'] ?? null, 'source' => 'assistant'];
        if (! empty($a['dry_run'])) {
            // الحساب بخدمة النظام نفسها داخل معاملة تُلغى: الأسعار والضريبة كما ستُحفظ
            $po = rescue(function () use ($payload, $user) {
                DB::beginTransaction();
                try {
                    return app(PurchaseOrderService::class)->save(null, $payload, $user)->load('items')->toArray();
                } finally {
                    DB::rollBack();
                }
            }, fn ($e) => throw new RuntimeException(Actions::message($e)), false);

            return ['dry_run' => true, 'supplier' => $supplier->name, 'location' => $location->name, 'subtotal' => $this->money($po['subtotal']), 'vat' => $this->money($po['vat']), 'total' => $this->money($po['total']),
                'items' => collect($po['items'])->map(fn ($i) => ['name' => $i['name'], 'quantity' => (float) $i['quantity'], 'unit_cost' => (float) $i['unit_cost'], 'total' => $this->money($i['line_total'])])->all()];
        }
        $change = Changes::record($this->grant, 'save_purchase_order', $a['summary'] ?? __('أمر شراء من «:supplier»', ['supplier' => $supplier->name]), 'purchase_order', null, null, $payload);
        $po = $change->status === 'applied' ? PurchaseOrder::with(['supplier', 'branch:id,name'])->find($change->fresh()->target_id) : null;

        return $this->changeResult($change) + ($po ? ['order' => $this->poRow($po)] : []);
    }

    private function listPurchases(array $a): array
    {
        $this->needCan('purchase');
        [$from, $to] = $this->period($a);
        $supplier = filled($a['supplier'] ?? null) ? $this->party($a['supplier'], 'supplier') : null;
        $q = Purchase::with(['supplier', 'branch:id,name'])->where('establishment_id', $this->grant->establishment_id)->whereBetween('purchase_date', [$from, $to.' 23:59:59'])
            ->when($supplier, fn ($q) => $q->where('party_id', $supplier->id))
            ->when(! empty($a['unpaid']), fn ($q) => $q->where('kind', 'purchase')->whereRaw('total - paid - allocated > 0.004'))
            ->orderByDesc('purchase_date')->orderByDesc('id');
        $page = max(1, (int) ($a['page'] ?? 1));
        $total = (clone $q)->count();

        return ['from' => $from, 'to' => $to, 'total' => $total, 'page' => $page, 'pages' => (int) ceil($total / 50), 'sum' => $this->money((clone $q)->sum('total')),
            'purchases' => $q->forPage($page, 50)->get()->map(fn (Purchase $p) => ['id' => $p->public_id, 'number' => $p->number, 'supplier_invoice' => $p->supplier_invoice_number, 'kind' => $p->kind,
                'date' => $p->purchase_date?->toDateString(), 'due_date' => $p->due_date?->toDateString(), 'supplier' => $p->supplier ? ['id' => $p->supplier->public_id, 'name' => $p->supplier->name] : null,
                'branch' => $p->branch?->name, 'total' => $this->money($p->total), 'paid' => $this->money((float) $p->paid + (float) $p->allocated),
                'due' => $this->money(max(0, (float) $p->total - (float) $p->paid - (float) $p->allocated)), 'payment_status' => $p->payment_status])->all()];
    }

    // ───────────── البريد ─────────────

    private function listMail(array $a): array
    {
        $dir = ($a['direction'] ?? 'out') === 'in' ? 'in' : 'out';
        $q = MailMessage::with('party')->where('establishment_id', $this->grant->establishment_id)->where('direction', $dir)->latest('id');
        $page = max(1, (int) ($a['page'] ?? 1));
        $total = (clone $q)->count();

        return ['direction' => $dir, 'connected' => MailAccount::active()->where('establishment_id', $this->grant->establishment_id)->exists(), 'total' => $total, 'page' => $page, 'pages' => (int) ceil($total / 30),
            'messages' => $q->forPage($page, 30)->get()->map(function (MailMessage $m) use ($dir) {
                $supplier = $m->party && $m->party->is_supplier && ! $m->party->is_customer;
                $addresses = $dir === 'out' ? (array) $m->recipients : array_filter([$m->from_address]);

                return ['id' => $m->public_id, 'kind' => $m->kind, 'subject' => $m->subject, 'status' => $m->status, 'error' => $m->error, 'automatic' => (bool) $m->automatic,
                    'date' => ($m->sent_at ?? $m->created_at)?->timezone(config('app.display_timezone'))->format('Y-m-d H:i'), 'document' => $m->document_type ? class_basename($m->document_type) : null,
                    'party' => $this->partyOut($m->party), ($supplier ? 'addresses' : 'customer_email') => array_values($addresses)];
            })->all()];
    }

    /** المستند المطلوب إرساله من منشأة الربط وبصلاحية من ربطه */
    private function mailDocument(string $type, string $ref)
    {
        $est = $this->grant->establishment_id;
        $ref = trim($ref);
        $ref !== '' || throw new RuntimeException(__('حدد المستند: رقمه، أو معرّف الطرف لكشف الحساب.'));
        $byRef = fn ($q) => $q->where('establishment_id', $est)->where(fn ($w) => $w->where('number', $ref)->orWhere('public_id', $ref));

        return match ($type) {
            'invoice' => $byRef(Invoice::query())->where('status', 'issued')->first() ?? throw new RuntimeException(__('الفاتورة غير موجودة أو غير صادرة: :id', ['id' => $ref])),
            'quotation' => tap($byRef(Quotation::query())->first() ?? throw new RuntimeException(__('عرض السعر غير موجود: :id', ['id' => $ref])), fn () => $this->needCan('quote')),
            'purchase_order' => tap($byRef(PurchaseOrder::query())->where('status', '!=', 'cancelled')->first() ?? throw new RuntimeException(__('أمر الشراء غير موجود أو ملغي: :id', ['id' => $ref])), fn () => $this->needCan('purchase')),
            'statement' => $this->party($ref),
            default => throw new RuntimeException(__('نوع مستند غير معروف.')),
        };
    }

    private function sendEmail(array $a): array
    {
        $d = $this->validate($a, ['document_type' => ['nullable', Rule::in(['invoice', 'quotation', 'purchase_order', 'statement'])], 'to' => ['nullable', 'array', 'max:10'], 'to.*' => ['email'],
            'cc' => ['nullable', 'array', 'max:10'], 'cc.*' => ['email'], 'subject' => ['nullable', 'string', 'max:255'], 'body' => ['nullable', 'string', 'max:20000'], 'attach' => ['nullable', 'boolean']]);
        $to = array_values(array_unique(array_map('mb_strtolower', $d['to'] ?? [])));
        $cc = array_values(array_unique(array_map('mb_strtolower', $d['cc'] ?? [])));
        if (filled($d['document_type'] ?? null)) {
            $doc = $this->mailDocument($d['document_type'], (string) ($a['document'] ?? ''));
            $draft = Documents::draft($doc);
            $party = $draft['party'];
            $subject = strtr(($d['subject'] ?? '') ?: $draft['subject'], $draft['values']);
            $body = strtr(($d['body'] ?? '') ?: $draft['body'], $draft['values']);
            $branchId = $draft['branch_id'];
            $label = __(['invoice' => 'الفاتورة :n', 'quotation' => 'عرض السعر :n', 'purchase_order' => 'أمر الشراء :n', 'statement' => 'كشف حساب :n'][$d['document_type']], ['n' => $d['document_type'] === 'statement' ? $doc->code : $doc->number]);
            $target = ['type' => $d['document_type'], 'id' => $doc->getKey()];
            $to || $draft['to'] || throw new RuntimeException(__('لا يوجد بريد مسجل لهذا الطرف. أضف بريده في بطاقته أو أرسل to.'));
        } else {
            $party = filled($a['party'] ?? null) ? $this->party($a['party']) : null;
            ($party || $to) || throw new RuntimeException(__('حدد مستندًا (document_type وdocument)، أو طرفًا (party)، أو عناوين to.'));
            $to || filled($party?->email) || throw new RuntimeException(__('لا يوجد بريد مسجل لهذا الطرف. أضف بريده في بطاقته أو أرسل to.'));
            (filled($d['subject'] ?? null) && filled($d['body'] ?? null)) || throw new RuntimeException(__('الرسالة الحرة تحتاج subject وbody.'));
            [$subject, $body, $branchId, $target] = [$d['subject'], $d['body'], null, null];
            $label = $party ? __('رسالة إلى :code', ['code' => $party->code]) : __('رسالة بريد');
        }
        $account = MailAccount::for($this->grant->establishment_id, $branchId)
            ?? throw new RuntimeException(__('لا يوجد بريد مربوط بالمنشأة أو بهذا الفرع. يربطه التاجر من الإعدادات ← البريد الإلكتروني.'));
        // عنوان الطرف لا يُحفظ في السجل ولا يعود للمساعد: يُقرأ من بطاقته وقت الإرسال (to = null)
        $recipients = $to ? ['to' => $to] : ['to' => null, 'recipient' => __('البريد المسجل للطرف')];
        $preview = ['from' => $account->from_address, 'subject' => $subject, 'body' => $body, 'attach' => $target ? ($d['attach'] ?? true) : false, 'party' => $this->partyOut($party),
            'cc' => $cc] + ($to ? ['to' => $to] : ['recipient' => __('البريد المسجل للطرف')]);
        if (! empty($a['dry_run'])) {
            return ['dry_run' => true] + $preview;
        }
        $change = Changes::record($this->grant, 'send_email', $a['summary'] ?? __('إرسال :label بالبريد', ['label' => $label]), 'email', null, null,
            $recipients + ['cc' => $cc, 'subject' => $subject, 'body' => $body, 'attach' => (bool) ($target ? ($d['attach'] ?? true) : false), 'document' => $target, 'party_id' => $party?->id, 'branch_id' => $branchId]);
        $m = $change->status === 'applied' ? MailMessage::find($change->fresh()->target_id) : null;

        return $this->changeResult($change) + ['message_id' => $m?->public_id, 'mail_status' => $m?->fresh()->status] + collect($preview)->except('body')->all()
            + ['message' => $change->status === 'pending' ? __('الرسالة محفوظة بانتظار موافقة التاجر، ولن تُرسل قبلها.') : __('وُضعت الرسالة في طابور الإرسال. تابع حالتها بـ list_mail.')];
    }
}
