<?php

namespace App\Mcp;

use App\Models\Branch;
use App\Models\Location;
use App\Models\Party;
use App\Models\Purchase;
use App\Models\PurchaseOrder;
use App\Models\Quotation;
use App\Models\StockTransfer;
use App\Services\PartyPhones;
use App\Services\QuotationService;
use App\Services\StockTransferService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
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
            'receive_purchase_order' => ['purchases.write', false, 'يستلم أمر شراء (رقمه أو معرّفه من list_purchase_orders): items [{product, quantity بوحدة الأمر}] للاستلام الجزئي، وبدونها يُستلم كل الباقي. تنشأ فاتورة شراء بتكلفة الأمر ويدخل المخزون موقع الأمر، والمبلغ آجل على المورد (يُسدَّد بسند صرف save_voucher). supplier_invoice_number رقم فاتورة المورد، وpurchase_date، وnotes. التراجع مرتجع شراء بالكميات نفسها ويعيدها إلى باقي الأمر. dry_run يعرض الكميات والإجمالي دون حفظ.',
                ['order' => $id('رقم أمر الشراء أو معرّفه'), 'items' => ['type' => 'array', 'maxItems' => 200, 'items' => ['type' => 'object', 'properties' => ['product' => ['type' => 'string'], 'quantity' => ['type' => 'number', 'exclusiveMinimum' => 0]], 'required' => ['product', 'quantity']]],
                    'supplier_invoice_number' => ['type' => ['string', 'null'], 'maxLength' => 100], 'purchase_date' => ['type' => 'string', 'description' => 'YYYY-MM-DD (الافتراضي اليوم)'], 'notes' => ['type' => ['string', 'null']], 'dry_run' => $dry, 'summary' => $summary], ['order']],
            'transfer_stock' => ['inventory.write', false, 'ينقل أصنافًا مخزنية من موقع إلى موقع (من list_branches أو get_stock): from_location، وto_location، وitems [{product, quantity}]، وnotes. receive=true (الافتراضي) يستلمه في الوجهة فورًا، وfalse يتركه «مرسلًا» حتى يستلمه موظف الوجهة من لوحة التحكم. يحتاج صلاحية تحويل المخزون لمن ربط المساعد. التراجع يلغي التحويل المرسل أو ينقل الكمية المستلمة عائدةً. dry_run يتحقق من الرصيد ويعرض الأرصدة في الموقعين.',
                ['from_location' => $id('الموقع المصدر'), 'to_location' => $id('موقع الوجهة'), 'items' => ['type' => 'array', 'maxItems' => 200, 'items' => ['type' => 'object', 'properties' => ['product' => ['type' => 'string'], 'quantity' => ['type' => 'number', 'exclusiveMinimum' => 0]], 'required' => ['product', 'quantity']]],
                    'receive' => ['type' => 'boolean'], 'notes' => ['type' => ['string', 'null']], 'dry_run' => $dry, 'summary' => $summary], ['from_location', 'to_location', 'items']],
            'update_quotation' => ['accounting.write', false, 'يغيّر حالة عرض سعر (رقمه أو معرّفه من list_quotations): action = send (مرسل للعميل دون بريد؛ للإرسال بالبريد استعمل send_email)، أو accept (قبله العميل)، أو reject مع reason، أو order (أمر بيع مسودة برقم SO دون حجز)، أو confirm (أمر بيع مؤكد يحجز الكمية من location)، وdelivery_on موعد التسليم مع order أو confirm، أو cancel مع reason. الفوترة من نقطة البيع (أوامر البيع). التراجع يعيد الحالة السابقة ما لم يتغير العرض بعدها. dry_run يتحقق من الانتقال والرصيد ويعرض الحالة قبل وبعد.',
                ['quotation' => $id('رقم العرض أو معرّفه'), 'action' => ['type' => 'string', 'enum' => array_keys(self::QUOTATION_ACTIONS)], 'reason' => ['type' => ['string', 'null'], 'maxLength' => 255],
                    'location' => $id('المستودع الذي يُحجز منه عند confirm (الافتراضي مستودع العرض أو أول موقع في فرعه)'), 'delivery_on' => ['type' => 'string', 'description' => 'YYYY-MM-DD'], 'dry_run' => $dry, 'summary' => $summary], ['quotation', 'action']],
        ];
    }

    /** إجراءات عرض السعر: [الحالة الناتجة، الوصف] */
    public const QUOTATION_ACTIONS = ['send' => ['sent', 'مرسل للعميل'], 'accept' => ['accepted', 'قبول'], 'reject' => ['rejected', 'رفض'], 'order' => ['order_draft', 'أمر بيع مسودة'],
        'confirm' => ['ordered', 'تأكيد أمر البيع'], 'cancel' => ['cancelled', 'إلغاء']];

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

    // ───────────── استلام أوامر الشراء ─────────────

    private function receivePurchaseOrder(array $a): array
    {
        $this->needCan('purchase');
        $d = $this->validate($a, ['supplier_invoice_number' => ['nullable', 'string', 'max:100'], 'purchase_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'], 'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['nullable', 'array', 'max:200'], 'items.*.product' => ['required', 'string'], 'items.*.quantity' => ['required', 'numeric', 'gt:0']]);
        $po = $this->purchaseOrder((string) ($a['order'] ?? ''));
        in_array($po->status, ['draft', 'sent', 'partial'], true) || throw new RuntimeException(__('أمر الشراء :status — لا يمكن الاستلام.', ['status' => __(PurchaseOrder::STATUSES[$po->status])]));
        $this->grant->user->branchIds()->contains($po->branch_id) || throw new RuntimeException(__('أمر الشراء خارج فروع من ربط المساعد.'));
        $qty = [];
        if (empty($d['items'])) {
            foreach ($po->items as $i) {
                $i->remaining() > 0.0005 && $qty[$i->id] = round($i->remaining(), 3);
            }
        } else {
            foreach ($d['items'] as $row) {
                $p = $this->ownProduct($row['product']);
                $item = $po->items->first(fn ($i) => $i->product_id === $p->id && $i->remaining() - ($qty[$i->id] ?? 0) > 0.0005)
                    ?? throw new RuntimeException(__('«:name» ليس في أمر الشراء أو استُلم كله.', ['name' => $p->name]));
                $qty[$item->id] = round(($qty[$item->id] ?? 0) + (float) $row['quantity'], 3);
                $qty[$item->id] <= $item->remaining() + 0.0005 || throw new RuntimeException(__('«:name»: المستلم أكثر من الباقي (:remaining :unit).', ['name' => $item->name, 'remaining' => $item->remaining(), 'unit' => $item->unit_name]));
            }
        }
        $qty || throw new RuntimeException(__('لا يوجد باقٍ للاستلام في أمر الشراء.'));
        $lines = $po->items->filter(fn ($i) => isset($qty[$i->id]))->map(fn ($i) => ['name' => $i->name, 'unit' => $i->unit_name, 'quantity' => $qty[$i->id], 'remaining_after' => round($i->remaining() - $qty[$i->id], 3),
            'total' => $this->money($qty[$i->id] * (float) $i->unit_cost * (1 + (float) $i->vat_rate / 100))])->values()->all();
        $out = ['order' => $po->number, 'supplier' => $po->supplier?->name, 'items' => $lines, 'total' => $this->money(array_sum(array_column($lines, 'total')))];
        if (! empty($a['dry_run'])) {
            return ['dry_run' => true] + $out;
        }
        $payload = ['purchase_order_id' => $po->id, 'qty' => $qty, 'extra' => array_filter(['supplier_invoice_number' => $d['supplier_invoice_number'] ?? null, 'purchase_date' => $d['purchase_date'] ?? null, 'notes' => $d['notes'] ?? null])];
        $change = Changes::record($this->grant, 'receive_purchase_order', $a['summary'] ?? __('استلام أمر الشراء :number', ['number' => $po->number]), 'po_receipt', null, null, $payload);
        $purchase = $change->status === 'applied' ? Purchase::find($change->fresh()->target_id) : null;

        return $this->changeResult($change) + $out + ($purchase ? ['purchase' => ['id' => $purchase->public_id, 'number' => $purchase->number, 'total' => $this->money($purchase->total)]] : []);
    }

    // ───────────── تحويل المخزون ─────────────

    private function transferStock(array $a): array
    {
        $this->needCan('stock-transfer');
        $user = $this->grant->user;
        $d = $this->validate($a, ['items' => ['required', 'array', 'min:1', 'max:200'], 'items.*.product' => ['required', 'string'], 'items.*.quantity' => ['required', 'numeric', 'gt:0'], 'notes' => ['nullable', 'string', 'max:1000']]);
        $loc = fn ($ref) => Location::with('branch')->where('public_id', (string) $ref)->whereIn('branch_id', $user->branchIds())->first()
            ?? throw new RuntimeException(__('الموقع غير موجود أو خارج فروع من ربط المساعد. استعمل list_branches.'));
        [$from, $to] = [$loc($a['from_location'] ?? ''), $loc($a['to_location'] ?? '')];
        $from->id !== $to->id || throw new RuntimeException(__('اختر موقعًا مختلفًا.'));
        $items = [];
        foreach ($d['items'] as $row) {
            $p = $this->ownProduct($row['product']);
            $p->isStocked() || throw new RuntimeException(__('«:name» ليس صنفًا مخزنيًا، فلا رصيد له.', ['name' => $p->name]));
            ! $p->has_variants && ! $p->track_serials || throw new RuntimeException(__('«:name» له متغيرات أو أرقام تسلسلية: حوّله من لوحة التحكم.', ['name' => $p->name]));
            $items[$p->id] ??= ['product_id' => $p->id, 'quantity' => 0.0, 'name' => $p->name];
            $items[$p->id]['quantity'] = round($items[$p->id]['quantity'] + (float) $row['quantity'], 3);
        }
        $level = fn ($l, $pid) => (float) DB::table('stock_levels')->where(['location_id' => $l, 'product_id' => $pid])->value('quantity');
        $show = array_map(fn ($i) => ['product' => $i['name'], 'quantity' => $i['quantity'], 'from_before' => $level($from->id, $i['product_id']), 'to_before' => $level($to->id, $i['product_id'])], array_values($items));
        $receive = (bool) ($a['receive'] ?? true);
        $out = ['from' => $from->name.' — '.$from->branch->name, 'to' => $to->name.' — '.$to->branch->name, 'receive' => $receive, 'items' => $show];
        $payload = ['from_location_id' => $from->id, 'to_location_id' => $to->id, 'items' => array_map(fn ($i) => array_intersect_key($i, array_flip(['product_id', 'quantity'])), array_values($items)),
            'notes' => $d['notes'] ?? null, 'receive' => $receive];
        $this->rehearse(fn () => app(StockTransferService::class)->transfer($payload, $user, $receive));
        if (! empty($a['dry_run'])) {
            return ['dry_run' => true] + $out;
        }
        $change = Changes::record($this->grant, 'transfer_stock', $a['summary'] ?? __('تحويل :n صنف من :from إلى :to', ['n' => count($items), 'from' => $from->name, 'to' => $to->name]), 'stock_transfer', null, null, $payload);
        $t = $change->status === 'applied' ? StockTransfer::find($change->fresh()->target_id) : null;

        return $this->changeResult($change) + $out + ($t ? ['transfer' => ['id' => $t->public_id, 'number' => $t->number, 'status' => $t->status]] : []);
    }

    // ───────────── حالة عرض السعر ─────────────

    private function updateQuotation(array $a): array
    {
        $this->needCan('quote');
        $user = $this->grant->user;
        $d = $this->validate($a, ['action' => ['required', Rule::in(array_keys(self::QUOTATION_ACTIONS))], 'reason' => ['nullable', 'string', 'max:255'], 'delivery_on' => ['nullable', 'date_format:Y-m-d']]);
        $ref = trim((string) ($a['quotation'] ?? ''));
        $q = Quotation::with('branch')->where('establishment_id', $this->grant->establishment_id)->where(fn ($w) => $w->where('number', $ref)->orWhere('order_number', $ref)->orWhere('public_id', $ref))->first()
            ?? throw new RuntimeException(__('عرض السعر غير موجود: :id', ['id' => $ref]));
        $user->branchIds()->contains($q->branch_id) || throw new RuntimeException(__('العرض خارج فروع من ربط المساعد.'));
        [$status, $label] = self::QUOTATION_ACTIONS[$d['action']];
        $location = null;
        if ($d['action'] === 'confirm') {
            $location = filled($a['location'] ?? null)
                ? (Location::where('public_id', (string) $a['location'])->where('branch_id', $q->branch_id)->first() ?? throw new RuntimeException(__('المستودع غير موجود في فرع العرض. استعمل list_branches.')))
                : ($q->location_id ? Location::find($q->location_id) : Location::where('branch_id', $q->branch_id)->orderBy('id')->first());
            $location || throw new RuntimeException(__('حدد المستودع الذي يُحجز منه (location).'));
        }
        $out = ['quotation' => $q->number, 'order_number' => $q->order_number, 'status_before' => $q->status, 'status_after' => $status, 'action' => __($label)] + ($location ? ['location' => $location->name] : [])
            + (filled($d['delivery_on'] ?? null) ? ['delivery_on' => $d['delivery_on']] : []);
        $payload = ['quotation_id' => $q->id, 'action' => $d['action'], 'reason' => $d['reason'] ?? null, 'location_id' => $location?->id, 'delivery_on' => $d['delivery_on'] ?? null];
        $this->rehearse(fn () => Actions::applyQuotation(Quotation::findOrFail($q->id), $payload, $user));
        if (! empty($a['dry_run'])) {
            return ['dry_run' => true] + $out;
        }
        $change = Changes::record($this->grant, 'update_quotation', $a['summary'] ?? __(':action: عرض السعر :number', ['action' => __($label), 'number' => $q->number]), 'quotation_status', null, null, $payload);
        $q->refresh();

        return $this->changeResult($change) + $out + ['quotation_now' => ['number' => $q->number, 'order_number' => $q->order_number, 'status' => $q->status]];
    }

    /** يجرّب العملية بخدمة النظام نفسها داخل معاملة تُلغى، فترفض المعاينة والإرسال ما سيفشل عند موافقة التاجر */
    private function rehearse(callable $run): void
    {
        DB::beginTransaction();
        try {
            $run();
        } catch (ValidationException|RuntimeException $e) {
            throw new RuntimeException(Actions::message($e));
        } finally {
            DB::rollBack();
        }
    }
}
