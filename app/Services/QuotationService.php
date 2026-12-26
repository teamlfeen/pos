<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\Party;
use App\Models\PartyAddress;
use App\Models\Quotation;
use App\Models\User;
use App\Support\DocumentNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * دورة عرض السعر: مسودة → مرسل → مقبول (من الموظف أو من رابط العميل) → أمر بيع (يحجز الكمية) → فاتورة.
 * الأسعار تُحسب بنفس قواعد نقطة البيع، وتتثبت في العرض حتى الفوترة.
 */
class QuotationService
{
    /** أسطر آخر حفظ التي بأقل من التكلفة (TAS-3045)، ينبّه بها الكونترولر حين يكون الإعداد تنبيهًا */
    public array $belowCost = [];

    public function __construct(private readonly SaleService $sales) {}

    private function today(): string
    {
        return now(config('app.display_timezone'))->toDateString();
    }

    /** معاينة الأسطر بدون حفظ (للمحرر) */
    public function preview(Branch $branch, array $items, ?int $partyId = null, ?int $priceListId = null): array
    {
        $branch->loadMissing('establishment');
        $party = $partyId ? Party::where('establishment_id', $branch->establishment_id)->find($partyId) : null;
        $list = PriceLists::resolve($branch->establishment_id, $party, $branch->id, $priceListId);
        $lines = $this->sales->priceLines($branch->establishment, $this->inputItems($items), $branch->id, $list);

        return [
            'lines' => array_map(fn ($l) => [
                'product_id' => $l['product_id'], 'unit_price' => $l['unit_price'], 'list_price' => round($l['list_price'], 4),
                'discount' => $l['discount'], 'promotion_name' => $l['promotion_name'], 'promotion_discount' => $l['promotion_discount'],
                'vat_rate' => $l['vat_rate'], 'vat' => $l['vat'], 'line_total' => $l['line_total'],
                'base_price' => $l['base_price'], 'price_list_id' => $l['price_list_id'],
            ], $lines),
            'totals' => $this->totals($lines),
            'price_list' => $list ? ['id' => $list->id, 'name' => $list->name] : null,
            'below_cost' => BelowCost::mode($branch->establishment) === 'allow' ? [] : BelowCost::messages(BelowCost::lines($lines)),
        ];
    }

    public function save(?Quotation $q, array $d, User $user): Quotation
    {
        if ($q && ! $q->isEditable()) {
            throw ValidationException::withMessages(['quotation' => __('العرض :status — لا يمكن تعديله. انسخه إلى عرض جديد.', ['status' => __(Quotation::STATUSES[$q->status])])]);
        }
        $branch = Branch::with('establishment')->where('establishment_id', $user->establishment_id)->findOrFail($q?->branch_id ?? $d['branch_id']);
        if (! $user->canAccessBranch($branch->id)) {
            throw ValidationException::withMessages(['branch_id' => __('ليست لديك صلاحية على هذا الفرع.')]);
        }
        $party = ! empty($d['party_id']) ? Party::where('establishment_id', $user->establishment_id)->where('is_customer', true)->find($d['party_id']) : null;
        if (! $party && empty($d['buyer_name'])) {
            throw ValidationException::withMessages(['party_id' => __('اختر العميل أو اكتب اسمه.')]);
        }
        // عنوان التسليم من عناوين العميل نفسه فقط، وينحفظ نصه وقت الحفظ (لو تعدل العنوان لاحقًا يبقى المستند كما هو)
        $address = $party && ! empty($d['delivery_address_id']) ? PartyAddress::where('party_id', $party->id)->where('kind', 'address')->find($d['delivery_address_id']) : null;
        $location = ! empty($d['location_id']) ? Location::where('branch_id', $branch->id)->find($d['location_id']) : null;
        $location ??= Location::where('branch_id', $branch->id)->where('is_active', true)->orderByRaw("CASE WHEN type = 'warehouse' THEN 0 ELSE 1 END")->orderBy('id')->first();
        $list = PriceLists::resolve($branch->establishment_id, $party, $branch->id, ! empty($d['price_list_id']) ? (int) $d['price_list_id'] : null);
        $input = $this->inputItems($d['items'] ?? []);
        $lines = $this->sales->priceLines($branch->establishment, $input, $branch->id, $list);
        SaleService::assertMinPrices($input, $lines);
        // البيع بأقل من التكلفة (TAS-3045): المنع يوقف من له حد خصم، والتنبيه يظهر بعد الحفظ
        $mode = BelowCost::mode($branch->establishment);
        $this->belowCost = $mode === 'allow' ? [] : BelowCost::lines($lines);
        if ($this->belowCost && $mode === 'block' && PosApprovalService::limit($user) !== null) {
            throw ValidationException::withMessages(['items' => BelowCost::message($this->belowCost[0]).' '.__('البيع بخسارة ممنوع في إعدادات المنشأة: اطلب من المدير تعديل السعر أو الموافقة.')]);
        }

        return DB::transaction(function () use ($q, $d, $user, $branch, $party, $address, $location, $lines, $list) {
            $fields = [
                'party_id' => $party?->id,
                'price_list_id' => $list?->id,
                'buyer_name' => $party ? $party->name : trim((string) $d['buyer_name']),
                'buyer_phone' => $party ? $party->phone : ($d['buyer_phone'] ?? null),
                'location_id' => $location?->id,
                'valid_until' => $d['valid_until'] ?? null,
                'delivery_on' => $d['delivery_on'] ?? null,
                'delivery_address_id' => $address?->id,
                'delivery_address' => $address?->snapshot(),
                'customer_ref' => filled($d['customer_ref'] ?? null) ? trim($d['customer_ref']) : null,
                'salesperson_id' => $d['salesperson_id'] ?? ($q?->salesperson_id ?? $user->id),
                'payment_terms' => $d['payment_terms'] ?? null,
                'payment_days' => ($d['payment_terms'] ?? null) === 'credit' ? (int) $d['payment_days'] : null,
                'advance_percent' => ($d['payment_terms'] ?? null) === 'advance' && ! empty($d['advance_percent']) ? (float) $d['advance_percent'] : null,
                'notes' => $d['notes'] ?? null,
                'terms' => $d['terms'] ?? null,
                ...$this->totals($lines),
            ];
            if (! $q) {
                $q = Quotation::create([
                    'establishment_id' => $user->establishment_id, 'branch_id' => $branch->id, 'user_id' => $user->id,
                    'number' => DocumentNumber::next($user->establishment_id, $branch->id, 'quotation', $branch->code),
                    'issued_on' => $this->today(), 'status' => 'draft', 'source_id' => $d['source_id'] ?? null, ...$fields,
                ]);
            } else {
                $q->update($fields);
                $q->items()->delete();
            }
            foreach (array_values($lines) as $i => $l) {
                $q->items()->create([
                    'product_id' => $l['product_id'], 'product_unit_id' => $l['product_unit_id'], 'name' => $l['name'],
                    'unit_name' => $l['unit_name'], 'unit_factor' => $l['unit_factor'], 'quantity' => $l['quantity'],
                    'list_price' => round($l['list_price'], 4), 'price_locked' => $l['price_locked'], 'unit_price' => $l['unit_price'],
                    'price_list_id' => $l['price_list_id'], 'base_price' => $l['base_price'], 'price_list_saving' => $l['price_list_saving'],
                    'discount' => round($l['discount'] - $l['promotion_discount'], 2),
                    'promotion_id' => $l['promotion_id'], 'promotion_name' => $l['promotion_name'], 'promotion_discount' => $l['promotion_discount'],
                    'vat_rate' => $l['vat_rate'], 'vat' => $l['vat'], 'net' => $l['net'], 'line_total' => $l['line_total'],
                    'description' => isset($d['items'][$i]['description']) ? (mb_substr(trim((string) $d['items'][$i]['description']), 0, 500) ?: null) : null,
                    'sort' => $i,
                ]);
            }

            return $q->load('items');
        });
    }

    public function markSent(Quotation $q): Quotation
    {
        if (! in_array($q->status, ['draft', 'sent'], true)) {
            throw ValidationException::withMessages(['quotation' => __('العرض :status.', ['status' => __(Quotation::STATUSES[$q->status])])]);
        }
        $q->update(['status' => 'sent', 'sent_at' => $q->sent_at ?? now()]);

        return $q;
    }

    public function accept(Quotation $q, string $via = 'staff'): Quotation
    {
        // بعد القفل: قبول العميل من الرابط لا يعيد عرضًا ألغاه الموظف أو رفضه في اللحظة نفسها (BUG-4339)
        DB::transaction(function () use ($q, $via) {
            $locked = Quotation::lockForUpdate()->findOrFail($q->id);
            if (! in_array($locked->status, ['draft', 'sent'], true) || ($via === 'link' && ! $locked->canRespond())) {
                throw ValidationException::withMessages(['quotation' => __('لا يمكن قبول العرض الآن.')]);
            }
            if ($locked->isExpired()) {
                throw ValidationException::withMessages(['quotation' => __('انتهت صلاحية العرض — مدّد التاريخ أو انسخه لعرض جديد.')]);
            }
            $locked->update(['status' => 'accepted', 'accepted_at' => now(), 'accepted_via' => $via]);
        });

        return $q->refresh();
    }

    public function reject(Quotation $q, ?string $reason, string $via = 'staff'): Quotation
    {
        // مقفول كالفوترة: رفض يتزامن مع فوترة العرض لا يكتب «مرفوض» فوق عرض فُوتر
        return DB::transaction(function () use ($q, $reason, $via) {
            $q = Quotation::lockForUpdate()->findOrFail($q->id);
            if (! in_array($q->status, Quotation::OPEN, true) || ($via === 'link' && ! $q->canRespond())) {
                throw ValidationException::withMessages(['quotation' => __('لا يمكن رفض العرض الآن.')]);
            }
            $q->update(['status' => 'rejected', 'close_reason' => $reason ? mb_substr($reason, 0, 255) : null, 'closed_at' => now()]);

            return $q;
        });
    }

    /**
     * تحويل عرض السعر لأمر بيع مسودة: ياخذ رقم SO ويتعدل بحرية، وما يحجز شي حتى «تأكيد الأمر».
     * يقبل أي عرض مفتوح (حتى المنتهي — الأمر ما له صلاحية).
     */
    public function toOrder(Quotation $q, User $user): Quotation
    {
        return DB::transaction(function () use ($q, $user) {
            $q = Quotation::with('branch')->lockForUpdate()->findOrFail($q->id);
            if (! in_array($q->status, Quotation::OPEN, true)) {
                throw ValidationException::withMessages(['quotation' => __('العرض :status.', ['status' => __(Quotation::STATUSES[$q->status])])]);
            }
            $q->update([
                'status' => 'order_draft', 'drafted_at' => now(), 'ordered_by' => $user->id,
                'accepted_at' => $q->accepted_at ?? now(), 'accepted_via' => $q->accepted_via ?? 'staff',
                'order_number' => $q->order_number ?? DocumentNumber::next($q->establishment_id, $q->branch_id, 'sales_order', $q->branch->code),
            ]);

            return $q;
        });
    }

    /** تأكيد العرض أمر بيع: رقم SO وحجز الكمية من المستودع */
    public function confirm(Quotation $q, User $user, ?string $deliveryOn = null): Quotation
    {
        return DB::transaction(function () use ($q, $user, $deliveryOn) {
            $q = Quotation::with('items.product', 'branch.establishment')->lockForUpdate()->findOrFail($q->id);
            if (! in_array($q->status, [...Quotation::OPEN, 'order_draft'], true)) {
                throw ValidationException::withMessages(['quotation' => __('العرض :status.', ['status' => __(Quotation::STATUSES[$q->status])])]);
            }
            if ($q->isExpired()) {
                throw ValidationException::withMessages(['quotation' => __('انتهت صلاحية العرض — مدّد التاريخ أو حوّله لأمر بيع مسودة.')]);
            }
            if (! $q->location_id) {
                throw ValidationException::withMessages(['location_id' => __('حدد المستودع الذي يُحجز منه.')]);
            }
            $this->assertStock($q);
            $q->update([
                'status' => 'ordered', 'ordered_at' => now(), 'ordered_by' => $user->id, 'delivery_on' => $deliveryOn ?? $q->delivery_on,
                'accepted_at' => $q->accepted_at ?? now(), 'accepted_via' => $q->accepted_via ?? 'staff',
                'order_number' => $q->order_number ?? DocumentNumber::next($q->establishment_id, $q->branch_id, 'sales_order', $q->branch->code),
            ]);

            return $q;
        });
    }

    /** يتحقق إن المتاح (الرصيد − حجوزات غيره) يكفي الأمر */
    private function assertStock(Quotation $q): void
    {
        if ((bool) ($q->branch->establishment->settings['allow_negative_stock'] ?? false)) {
            return;
        }
        $items = $q->items->filter(fn ($i) => $i->product?->isStocked());
        if ($items->isEmpty()) {
            return;
        }
        $avail = Reservations::available($q->location_id, $items->pluck('product_id')->unique()->values()->all(), $q->id);
        foreach ($items->groupBy('product_id') as $pid => $rows) {
            $need = $rows->sum(fn ($i) => $i->baseQuantity());
            if ($need - $avail[$pid]['available'] > 0.0001) {
                $a = $avail[$pid];
                throw ValidationException::withMessages(['items' => __('«:name»: المطلوب :need والمتاح :available (الرصيد :on_hand:reserved).', ['name' => $rows->first()->name, 'need' => Reservations::fmt($need), 'available' => Reservations::fmt(max(0, $a['available'])),
                    'on_hand' => Reservations::fmt($a['on_hand']), 'reserved' => $a['reserved'] > 0 ? __('، محجوز :qty لأوامر أخرى', ['qty' => Reservations::fmt($a['reserved'])]) : ''])]);
            }
        }
    }

    /**
     * إصدار فاتورة من العرض/الأمر بالأسعار المثبتة. أمر البيع يقبل تسليمًا جزئيًا ($quantities: item_id => كمية)،
     * والدفع: deposit_amount من العربون (عربون الأمر أولًا) والباقي بـ method.
     */
    public function invoice(Quotation $q, CashRegister $register, array $pay, User $user, string $type = 'simplified', ?array $quantities = null): Invoice
    {
        return DB::transaction(function () use ($q, $register, $pay, $user, $type, $quantities) {
            $q = Quotation::with('items', 'branch.establishment')->lockForUpdate()->findOrFail($q->id);
            if (! in_array($q->status, ['accepted', 'ordered'], true)) {
                throw ValidationException::withMessages(['quotation' => in_array($q->status, ['invoiced', 'cancelled', 'rejected'], true)
                    ? __('لا يمكن فوترة العرض لأن حالته «:status».', ['status' => __(Quotation::STATUSES[$q->status])]) : __('أكّد العرض (قبول أو أمر بيع) قبل الفوترة.')]);
            }
            if ($register->branch_id !== $q->branch_id) {
                throw ValidationException::withMessages(['cash_register_id' => __('اختر صندوقًا من فرع العرض.')]);
            }
            if ($quantities !== null && $q->status !== 'ordered') {
                throw ValidationException::withMessages(['quantities' => __('التسليم الجزئي لأوامر البيع المؤكدة فقط.')]);
            }

            $deliver = [];
            foreach ($q->items as $i) {
                $qty = $quantities === null ? $i->remaining() : round((float) ($quantities[$i->id] ?? 0), 3);
                if ($qty < 0 || $qty - $i->remaining() > 0.0005) {
                    throw ValidationException::withMessages(['quantities' => __('كمية «:name» أكبر من الباقي (:remaining).', ['name' => $i->name, 'remaining' => Reservations::fmt($i->remaining())])]);
                }
                if ($qty > 0) {
                    $deliver[$i->id] = $qty;
                }
            }
            if (! $deliver) {
                throw ValidationException::withMessages(['quantities' => __('حدد كمية صنف واحد على الأقل.')]);
            }

            // الخصم اليدوي وخصم العرض الترويجي يتوزعون بنسبة الكمية المسلّمة
            $items = $q->items->filter(fn ($i) => isset($deliver[$i->id]))->map(function ($i) use ($deliver) {
                $ratio = $deliver[$i->id] / (float) $i->quantity;

                return [
                    'product_id' => $i->product_id, 'unit_id' => $i->product_unit_id, 'quantity' => $deliver[$i->id],
                    'price' => (float) $i->list_price, 'discount' => round((float) $i->discount * $ratio, 2),
                    'price_list_id' => $i->price_list_id, 'base_price' => $i->base_price, 'description' => $i->description,
                    'locked_promotion' => $i->promotion_id ? ['id' => $i->promotion_id, 'name' => $i->promotion_name, 'discount' => round((float) $i->promotion_discount * $ratio, 2)] : null,
                ];
            })->values()->all();

            $total = $this->totals($this->sales->priceLines($q->branch->establishment, $items, $q->branch_id))['total'];
            $invoice = $this->sales->create($register, [
                'party_id' => $q->party_id,
                'buyer_name' => $q->party_id ? null : $q->buyer_name,
                'type' => $type,
                'items' => $items,
                'payments' => $this->payments($pay, $total),
                'notes' => trim(($q->order_number ? 'أمر بيع '.$q->order_number : 'عرض سعر '.$q->number).($q->notes ? ' — '.$q->notes : '')),
                'location_id' => $q->location_id ?? $register->location_id,
            ], $user, ['quotation_id' => $q->id]);

            foreach ($q->items as $i) {
                if (isset($deliver[$i->id])) {
                    $i->update(['delivered_quantity' => round((float) $i->delivered_quantity + $deliver[$i->id], 3)]);
                }
            }
            $done = $q->items->every(fn ($i) => $i->remaining() <= 0.0005);
            $q->update(['invoice_id' => $invoice->id] + ($done ? ['status' => 'invoiced', 'closed_at' => now()] : []));

            return $invoice;
        });
    }

    /** دفعات الفاتورة: من العربون أولًا ثم الباقي بالطريقة المختارة (النقد يقبل مبلغ مستلم أكبر) */
    private function payments(array $pay, float $total): array
    {
        if (isset($pay[0]['method'])) {
            return $pay; // دفعات جاهزة
        }
        $deposit = round(min((float) ($pay['deposit_amount'] ?? 0), $total), 2);
        $rest = round($total - $deposit, 2);
        $out = $deposit > 0 ? [['method' => 'deposit', 'amount' => $deposit]] : [];
        if ($rest > 0) {
            $method = $pay['method'] ?? 'cash';
            $out[] = [
                'method' => $method,
                'amount' => $method === 'cash' && (float) ($pay['tendered'] ?? 0) > $rest ? (float) $pay['tendered'] : $rest,
                'payment_terminal_id' => $pay['payment_terminal_id'] ?? null,
                'financial_account_id' => $pay['financial_account_id'] ?? null,
                'reference' => $pay['reference'] ?? null,
            ];
        }

        return $out;
    }

    /** إلغاء العرض أو أمر البيع: يفك الحجز (العربون المرتبط يبقى للعميل ويُرد أو يُستخدم) */
    public function cancel(Quotation $q, ?string $reason): Quotation
    {
        // مقفول كالفوترة: إلغاء يتزامن مع فوترة الأمر لا يكتب «ملغي» فوق أمر فُوتر، والتسليم يُقرأ بعد القفل
        return DB::transaction(function () use ($q, $reason) {
            $q = Quotation::lockForUpdate()->findOrFail($q->id);
            if (in_array($q->status, ['invoiced', 'cancelled'], true)) {
                throw ValidationException::withMessages(['quotation' => __('العرض :status.', ['status' => __(Quotation::STATUSES[$q->status])])]);
            }
            $q->load('items');
            // أمر سُلّم جزء منه: يُقفل الباقي ويبقى مفوترًا بما سُلّم
            $partly = $q->isPartlyDelivered();
            $q->update(['status' => $partly ? 'invoiced' : 'cancelled', 'closed_at' => now(),
                'close_reason' => mb_substr(($partly ? 'أُلغي الباقي بدون تسليم' : '').($partly && $reason ? ': ' : '').($reason ?? ''), 0, 255) ?: null]);

            return $q;
        });
    }

    /** نسخة جديدة (مسودة) بأسعار اليوم */
    public function duplicate(Quotation $q, User $user): Quotation
    {
        $q->loadMissing('items');

        return $this->save(null, [
            'branch_id' => $q->branch_id, 'party_id' => $q->party_id, 'buyer_name' => $q->buyer_name, 'buyer_phone' => $q->buyer_phone,
            'location_id' => $q->location_id, 'delivery_address_id' => $q->delivery_address_id, 'notes' => $q->notes, 'terms' => $q->terms, 'source_id' => $q->id,
            'valid_until' => $q->valid_until ? now(config('app.display_timezone'))->addDays(max(1, $q->issued_on->diffInDays($q->valid_until)))->toDateString() : null,
            'items' => $q->items->map(fn ($i) => [
                'product_id' => $i->product_id, 'unit_id' => $i->product_unit_id, 'quantity' => (float) $i->quantity,
                'price' => $i->price_locked ? (float) $i->list_price : null, 'discount' => (float) $i->discount, 'description' => $i->description,
            ])->all(),
        ], $user);
    }

    /** مدخلات المحرر → مدخلات التسعير (السعر يُرسل فقط لو عدّله الموظف) */
    private function inputItems(array $items): array
    {
        return array_values(array_map(fn ($i) => [
            'product_id' => (int) ($i['product_id'] ?? 0),
            'unit_id' => ! empty($i['unit_id']) ? (int) $i['unit_id'] : null,
            'quantity' => (float) ($i['quantity'] ?? 0),
            'price' => isset($i['price']) && $i['price'] !== '' && $i['price'] !== null ? (float) $i['price'] : null,
            'discount' => (float) ($i['discount'] ?? 0),
        ], array_filter($items, fn ($i) => ! empty($i['product_id']))));
    }

    private function totals(array $lines): array
    {
        return [
            'subtotal' => round(array_sum(array_column($lines, 'net')), 2),
            'discount' => round(array_sum(array_column($lines, 'discount')), 2),
            'vat' => round(array_sum(array_column($lines, 'vat')), 2),
            'total' => round(array_sum(array_column($lines, 'line_total')), 2),
        ];
    }
}
