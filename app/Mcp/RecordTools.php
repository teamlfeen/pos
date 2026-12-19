<?php

namespace App\Mcp;

use App\Models\Branch;
use App\Models\Location;
use App\Models\Party;
use App\Models\Quotation;
use App\Services\PartyPhones;
use App\Services\QuotationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * إضافة السجلات التي كان المساعد يقرؤها فقط (TAS-3632): العميل والمورد، وجرد رصيد صنف في موقع، وعرض السعر.
 * كلها عمليات Actions: معاينة dry_run، وموافقة التاجر في وضع «بموافقتي»، والتراجع (حذف الطرف ما دام بلا حركات،
 * وعكس فرق الجرد، وإلغاء العرض). اسم العميل وجواله وبريده بمفاتيح customer_* فلا تُقبل ما دام قفل «بيانات العملاء» مغلقًا.
 */
trait RecordTools
{
    public static function recordDefinitions(): array
    {
        $id = fn ($d) => ['type' => 'string', 'description' => $d];
        $dry = ['type' => 'boolean', 'description' => 'true = يعيد النتيجة دون حفظ'];
        $summary = ['type' => 'string', 'description' => 'وصف قصير للعملية يراه المالك'];
        $party = ['kind' => ['type' => 'string', 'enum' => array_keys(Party::KINDS)], 'vat_number' => ['type' => ['string', 'null'], 'description' => '15 رقمًا للشركة'],
            'cr_number' => ['type' => ['string', 'null']], 'credit_limit' => ['type' => ['number', 'null'], 'minimum' => 0], 'payment_terms_days' => ['type' => ['integer', 'null'], 'minimum' => 0, 'maximum' => 365],
            'notes' => ['type' => ['string', 'null']], 'dry_run' => $dry, 'summary' => $summary];

        return [
            'save_customer' => ['customers.write', false, 'يضيف عميلًا جديدًا: customer_name، وkind (individual فرد افتراضيًا، أو company)، وcustomer_phone (جوال سعودي 05…)، وcustomer_email، وvat_number وcr_number للشركة (يحتاجان فتح قفل «الرقم الموحد والسجل والرقم الضريبي»)، وcredit_limit حد البيع الآجل، وpayment_terms_days، وnotes. يُرفض الجوال المسجل لطرف آخر. يحتاج فتح قفل «بيانات العملاء». التراجع يحذفه ما دام بلا مستندات ولا رصيد. dry_run يتحقق دون حفظ.',
                ['customer_name' => ['type' => 'string', 'maxLength' => 255], 'customer_phone' => ['type' => ['string', 'null']], 'customer_email' => ['type' => ['string', 'null']], ...$party], ['customer_name']],
            'save_supplier' => ['purchases.write', false, 'يضيف موردًا جديدًا: name، وkind (company افتراضيًا، أو individual)، وphone، وemail (يُستعمل لإرسال أوامر الشراء)، وvat_number وcr_number (يحتاجان فتح قفل «الرقم الموحد والسجل والرقم الضريبي»)، وpayment_terms_days مدة السداد، وcredit_limit، وnotes. يُرفض الجوال المسجل لطرف آخر. التراجع يحذفه ما دام بلا مستندات ولا رصيد. dry_run يتحقق دون حفظ.',
                ['name' => ['type' => 'string', 'maxLength' => 255], 'phone' => ['type' => ['string', 'null']], 'email' => ['type' => ['string', 'null']], ...$party], ['name']],
            'adjust_stock' => ['inventory.write', false, 'جرد سريع: يضبط رصيد صنف مخزني في موقع على الكمية المعدودة فعلًا: items [{product, location (من list_branches أو get_stock)، counted}]. يُرحَّل الفرق حركة «تسوية» على المخزون وفي الدفاتر بخدمة المخزون نفسها، ويحتاج صلاحية الجرد لمن ربط المساعد. الأصناف ذات المتغيرات تُجرد من لوحة التحكم. التراجع يعكس الفرق. dry_run يعرض الرصيد الحالي والفرق.',
                ['items' => ['type' => 'array', 'maxItems' => 200, 'items' => ['type' => 'object', 'properties' => ['product' => ['type' => 'string'], 'location' => ['type' => 'string'], 'counted' => ['type' => 'number', 'minimum' => 0]], 'required' => ['product', 'location', 'counted']]],
                    'dry_run' => $dry, 'summary' => $summary], ['items']],
            'save_quotation' => ['accounting.write', false, 'ينشئ عرض سعر مسودة: customer (معرّف العميل أو رمزه) أو customer_name لمشترٍ غير مسجل، وbranch (الافتراضي أول فرع)، وitems [{product, quantity, price اختياري شامل الضريبة كسعر الصنف (الافتراضي سعر النظام بقائمة أسعار العميل وعروضه)، discount مبلغ خصم السطر، description}]، وvalid_until، وnotes، وterms. الأسعار والضريبة تُحسب بخدمة عروض الأسعار نفسها. أرسله بعدها بـ send_email (document_type=quotation). التراجع يلغيه. dry_run يحسب الإجماليات دون حفظ.',
                ['customer' => $id('معرّف العميل أو رمزه'), 'customer_name' => ['type' => 'string', 'maxLength' => 255], 'branch' => $id('معرّف الفرع'),
                    'items' => ['type' => 'array', 'maxItems' => 200, 'items' => ['type' => 'object', 'properties' => ['product' => ['type' => 'string'], 'quantity' => ['type' => 'number', 'exclusiveMinimum' => 0], 'price' => ['type' => 'number', 'minimum' => 0], 'discount' => ['type' => 'number', 'minimum' => 0], 'description' => ['type' => 'string']], 'required' => ['product', 'quantity']]],
                    'valid_until' => ['type' => 'string', 'description' => 'آخر يوم لصلاحية العرض (YYYY-MM-DD)'], 'notes' => ['type' => ['string', 'null']], 'terms' => ['type' => ['string', 'null']], 'dry_run' => $dry, 'summary' => $summary], ['items']],
        ];
    }

    // ───────────── العملاء والموردون ─────────────

    private function saveCustomer(array $a): array
    {
        return $this->saveParty('customer', ['name' => $a['customer_name'] ?? null, 'phone' => $a['customer_phone'] ?? null, 'email' => $a['customer_email'] ?? null] + $a);
    }

    private function saveSupplier(array $a): array
    {
        return $this->saveParty('supplier', $a);
    }

    private function saveParty(string $role, array $a): array
    {
        $user = $this->grant->user;
        $user?->canRoute('parties.store', 'POST') || throw new RuntimeException(__('حساب من ربط المساعد لا يملك صلاحية إضافة العملاء والموردين في لوحة التحكم.'));
        $a['kind'] ??= $role === 'supplier' ? 'company' : 'individual';
        $a['phone'] = filled($a['phone'] ?? null) ? PartyPhones::normalize($a['phone']) : null;
        $d = $this->validate($a, ['kind' => ['required', Rule::in(array_keys(Party::KINDS))], 'name' => ['required', 'string', 'max:255'], 'phone' => ['nullable', 'regex:/^(\+?966|0)?5\d{8}$/'],
            'email' => ['nullable', 'email', 'max:255'], 'vat_number' => ['nullable', 'digits:15'], 'cr_number' => ['nullable', 'string', 'max:20'], 'credit_limit' => ['nullable', 'numeric', 'min:0'],
            'payment_terms_days' => ['nullable', 'integer', 'min:0', 'max:365'], 'notes' => ['nullable', 'string', 'max:5000']]);
        if ($d['kind'] === 'individual') {
            $d['vat_number'] = $d['cr_number'] = null;
        }
        if ($owner = PartyPhones::owner($this->grant->establishment_id, $d['phone'] ?? null)) {
            throw new RuntimeException(PartyPhones::taken($owner).' '.__('استعمل الطرف الموجود بدل إضافة جديد.'));
        }
        $payload = array_filter($d, fn ($v) => $v !== null && $v !== '') + ['is_customer' => $role === 'customer', 'is_supplier' => $role === 'supplier'];
        $label = $role === 'customer' ? __('عميل جديد «:name»', ['name' => $d['name']]) : __('مورد جديد «:name»', ['name' => $d['name']]);
        if (! empty($a['dry_run'])) {
            return ['dry_run' => true, 'summary' => $label, 'party' => $this->partyFields($payload)];
        }
        $change = Changes::record($this->grant, $role === 'customer' ? 'save_customer' : 'save_supplier', $a['summary'] ?? $label, 'party', null, null, $payload);
        $party = $change->status === 'applied' ? Party::find($change->fresh()->target_id) : null;

        return $this->changeResult($change) + ($party ? ['party' => ['id' => $party->public_id, 'code' => $party->code] + $this->partyFields($payload)] : []);
    }

    /** ما يُعاد للمساعد: بيانات العميل بمفاتيح customer_* (تُحجب بالقفل)، والمورد منشأة فتظهر بياناته */
    private function partyFields(array $p): array
    {
        $out = array_intersect_key($p, array_flip(['kind', 'vat_number', 'cr_number', 'credit_limit', 'payment_terms_days', 'is_customer', 'is_supplier']));
        $contact = array_intersect_key($p, array_flip(['name', 'phone', 'email']));

        return $out + (empty($p['is_customer']) ? $contact : collect($contact)->mapWithKeys(fn ($v, $k) => ['customer_'.$k => $v])->all());
    }

    // ───────────── الجرد ─────────────

    private function adjustStock(array $a): array
    {
        $this->needCan('stock-count');
        $user = $this->grant->user;
        $rows = [];
        foreach (array_slice((array) ($a['items'] ?? []), 0, 200) as $row) {
            $p = $this->ownProduct((string) ($row['product'] ?? ''));
            $p->isStocked() || throw new RuntimeException(__('«:name» ليس صنفًا مخزنيًا، فلا رصيد له.', ['name' => $p->name]));
            ! $p->has_variants || throw new RuntimeException(__('«:name» له متغيرات، ورصيده على كل متغير: اجرده من لوحة التحكم.', ['name' => $p->name]));
            $loc = Location::where('public_id', (string) ($row['location'] ?? ''))->whereIn('branch_id', $user->branchIds())->first()
                ?? throw new RuntimeException(__('الموقع غير موجود أو خارج فروع من ربط المساعد. استعمل list_branches.'));
            is_numeric($row['counted'] ?? null) && (float) $row['counted'] >= 0 && (float) $row['counted'] <= 10000000 || throw new RuntimeException(__('الكمية المعدودة لـ «:name» غير صحيحة.', ['name' => $p->name]));
            $current = (float) DB::table('stock_levels')->where(['location_id' => $loc->id, 'product_id' => $p->id])->value('quantity');
            $rows[] = ['location_id' => $loc->id, 'product_id' => $p->id, 'counted' => round((float) $row['counted'], 3),
                'product' => $p->name, 'location' => $loc->name, 'current' => $current, 'difference' => round((float) $row['counted'] - $current, 3)];
        }
        $rows || throw new RuntimeException(__('أرسل items.'));
        $show = fn ($r) => array_intersect_key($r, array_flip(['product', 'location', 'current', 'counted', 'difference']));
        if (! empty($a['dry_run'])) {
            return ['dry_run' => true, 'items' => array_map($show, $rows)];
        }
        $payload = ['items' => array_map(fn ($r) => array_intersect_key($r, array_flip(['location_id', 'product_id', 'counted'])), $rows)];
        $change = Changes::record($this->grant, 'adjust_stock', $a['summary'] ?? __('جرد :n صنف', ['n' => count($rows)]), 'stock_count', null, null, $payload);

        return $this->changeResult($change) + ['items' => array_map($show, $rows)];
    }

    // ───────────── عروض الأسعار ─────────────

    private function saveQuotation(array $a): array
    {
        $this->needCan('quote');
        $user = $this->grant->user;
        $d = $this->validate($a, ['customer_name' => ['nullable', 'string', 'max:255'], 'items' => ['required', 'array', 'min:1', 'max:200'], 'items.*.product' => ['required', 'string'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'], 'items.*.price' => ['nullable', 'numeric', 'min:0'], 'items.*.discount' => ['nullable', 'numeric', 'min:0'], 'items.*.description' => ['nullable', 'string', 'max:500'],
            'valid_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'], 'notes' => ['nullable', 'string', 'max:2000'], 'terms' => ['nullable', 'string', 'max:5000']]);
        $customer = filled($a['customer'] ?? null) ? $this->party($a['customer']) : null;
        if ($customer && ! $customer->is_customer) {
            throw new RuntimeException(__('«:name» مورد وليس عميلًا.', ['name' => $customer->name]));
        }
        $customer || filled($d['customer_name'] ?? null) || throw new RuntimeException(__('حدد العميل (customer) أو اكتب اسم المشتري (customer_name).'));
        $branch = Branch::whereIn('id', $user->branchIds())->when(filled($a['branch'] ?? null), fn ($q) => $q->where('public_id', $a['branch']), fn ($q) => $q->orderBy('id'))->first()
            ?? throw new RuntimeException(__('الفرع غير موجود أو خارج فروع من ربط المساعد. استعمل list_branches.'));
        $items = array_map(fn ($row) => ['product_id' => $this->ownProduct($row['product'])->id, 'quantity' => (float) $row['quantity'], 'price' => isset($row['price']) ? (float) $row['price'] : null,
            'discount' => (float) ($row['discount'] ?? 0), 'description' => $row['description'] ?? null], $d['items']);
        $payload = ['branch_id' => $branch->id, 'party_id' => $customer?->id, 'buyer_name' => $customer ? null : $d['customer_name'], 'items' => $items,
            'valid_until' => $d['valid_until'] ?? null, 'notes' => $d['notes'] ?? null, 'terms' => $d['terms'] ?? null];
        if (! empty($a['dry_run'])) {
            // الحساب بالخدمة نفسها داخل معاملة تُلغى: الأسعار والعروض والضريبة كما ستُحفظ
            $q = rescue(function () use ($payload, $user) {
                DB::beginTransaction();
                try {
                    return app(QuotationService::class)->save(null, $payload, $user)->toArray();
                } finally {
                    DB::rollBack();
                }
            }, fn ($e) => throw new RuntimeException(Actions::message($e)), false);

            return ['dry_run' => true, 'branch' => $branch->name, 'customer' => $this->partyOut($customer) ?? ['customer_name' => $d['customer_name']], 'subtotal' => $this->money($q['subtotal']),
                'discount' => $this->money($q['discount']), 'vat' => $this->money($q['vat']), 'total' => $this->money($q['total']),
                'items' => collect($q['items'])->map(fn ($i) => ['name' => $i['name'], 'quantity' => (float) $i['quantity'], 'unit_price' => (float) $i['unit_price'], 'discount' => (float) $i['discount'], 'total' => $this->money($i['line_total'])])->all()];
        }
        $change = Changes::record($this->grant, 'save_quotation', $a['summary'] ?? __('عرض سعر لـ «:name»', ['name' => $customer?->code ?? $d['customer_name']]), 'quotation', null, null, $payload);
        $q = $change->status === 'applied' ? Quotation::find($change->fresh()->target_id) : null;

        return $this->changeResult($change) + ($q ? ['quotation' => ['id' => $q->public_id, 'number' => $q->number, 'status' => $q->status, 'total' => $this->money($q->total)]] : []);
    }
}
