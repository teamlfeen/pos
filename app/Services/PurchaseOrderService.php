<?php

namespace App\Services;

use App\Mailbox\MailService;
use App\Models\CashRegister;
use App\Models\Location;
use App\Models\Party;
use App\Models\PartyAddress;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderAdvance;
use App\Models\User;
use App\Support\DocumentNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * أوامر الشراء: حفظ (مسودة/مرسل بدون استلام)، إرسال برابط للمورد، استلام جزئي/كامل = فاتورة مشتريات
 * (PurchaseService::create) بأسعار الأمر، وإلغاء/إغلاق الباقي. اقتراح الأصناف من حد الطلب.
 */
class PurchaseOrderService
{
    public function __construct(private readonly PurchaseService $purchases, private readonly PaymentRecorder $recorder) {}

    /**
     * دفعة مقدمة للمورد: $d {cash_register_id, method cash|card|transfer, amount, financial_account_id?, payment_terminal_id?, reference?, note?}.
     * الحد = قيمة الأمر اللي ما استُلمت بعد − الدفعة المتبقية الحالية.
     */
    public function payAdvance(PurchaseOrder $po, array $d, User $user): PurchaseOrderAdvance
    {
        return DB::transaction(function () use ($po, $d, $user) {
            $po = $this->lock($po);
            if (! in_array($po->status, ['draft', 'sent', 'partial'], true)) {
                throw ValidationException::withMessages(['advance' => __('أمر الشراء :status — لا يمكن تسجيل دفعة مقدمة.', ['status' => __(PurchaseOrder::STATUSES[$po->status])])]);
            }
            $amount = round((float) $d['amount'], 2);
            $max = $this->advanceLimit($po);
            if ($amount - $max > 0.009) {
                throw ValidationException::withMessages(['amount' => __('أقصى دفعة مقدمة على هذا الأمر :max (قيمة الباقي الذي لم يُستلم).', ['max' => number_format($max, 2)])]);
            }

            return $this->advanceMove($po, 'paid', 'out', 'supplier_advance', $amount, $d, $user);
        });
    }

    /**
     * يقفل الأمر (وبنوده) قبل فحص الباقي أو الدفعة المقدمة: طلبان متزامنان (نقرتان أو موظفان) لا يستلمان الأمر
     * أو يستردان دفعته مرتين. القراءة بعد القفل تبدأ لقطة MySQL جديدة، فتشمل ما حفظه الطلب الآخر.
     */
    private function lock(PurchaseOrder $po, bool $items = false): PurchaseOrder
    {
        $po = PurchaseOrder::lockForUpdate()->findOrFail($po->id);

        return $items ? $po->setRelation('items', $po->items()->lockForUpdate()->get()) : $po;
    }

    public function advanceLimit(PurchaseOrder $po): float
    {
        return max(0, round($po->total - (float) $po->purchases()->sum('total') - $po->advanceBalance(), 2));
    }

    /** استرداد جزء/كل الباقي من المورد لصندوق أو حساب */
    public function refundAdvance(PurchaseOrder $po, array $d, User $user): PurchaseOrderAdvance
    {
        return DB::transaction(function () use ($po, $d, $user) {
            $po = $this->lock($po);
            $amount = round((float) $d['amount'], 2);
            $this->assertBalance($po, $amount);

            return $this->advanceMove($po, 'refunded', 'in', 'supplier_advance_refund', $amount, $d, $user);
        });
    }

    /** الباقي يصير رصيد لنا عند المورد (يخفض المستحق له في الفواتير القادمة) */
    public function creditAdvance(PurchaseOrder $po, ?float $amount, ?string $note, User $user): PurchaseOrderAdvance
    {
        return DB::transaction(function () use ($po, $amount, $note, $user) {
            $po = $this->lock($po);
            $amount = round($amount ?? $po->advanceBalance(), 2);
            $this->assertBalance($po, $amount);
            $po->supplier->increment('balance', $amount); // سالب = مستحق للمورد، فرصيدنا عنده يزيده

            return $po->advances()->create([
                'establishment_id' => $po->establishment_id, 'party_id' => $po->party_id, 'branch_id' => $po->branch_id,
                'kind' => 'credited', 'amount' => $amount, 'note' => $note, 'user_id' => $user->id,
            ]);
        });
    }

    private function assertBalance(PurchaseOrder $po, float $amount): void
    {
        $balance = $po->advanceBalance();
        if ($amount <= 0 || $amount - $balance > 0.009) {
            throw ValidationException::withMessages(['amount' => __('الدفعة المقدمة المتبقية على الأمر :balance.', ['balance' => number_format($balance, 2)])]);
        }
    }

    private function advanceMove(PurchaseOrder $po, string $kind, string $direction, string $category, float $amount, array $d, User $user): PurchaseOrderAdvance
    {
        $register = CashRegister::with('branch', 'openSession')->where('branch_id', $po->branch_id)->where('is_active', true)->find($d['cash_register_id'] ?? 0)
            ?? throw ValidationException::withMessages(['cash_register_id' => __('اختر صندوقًا من فرع :branch.', ['branch' => $po->branch->name])]);

        return DB::transaction(function () use ($po, $kind, $direction, $category, $amount, $d, $user, $register) {
            $movement = $this->recorder->record($register, $direction, ['amount' => $amount] + $d, $category, $user, $po, $po->party_id,
                ($kind === 'paid' ? 'دفعة مقدمة على ' : 'استرداد دفعة مقدمة ').$po->number.' — '.$po->supplier->name);

            return $po->advances()->create([
                'establishment_id' => $po->establishment_id, 'party_id' => $po->party_id, 'branch_id' => $po->branch_id,
                'kind' => $kind, 'amount' => $amount, 'cash_movement_id' => $movement->id, 'note' => $d['note'] ?? null, 'user_id' => $user->id,
            ]);
        });
    }

    public function save(?PurchaseOrder $po, array $d, User $user): PurchaseOrder
    {
        if ($po && ! $po->isEditable()) {
            throw ValidationException::withMessages(['order' => __('أمر الشراء :status — لا يمكن تعديله.', ['status' => __(PurchaseOrder::STATUSES[$po->status])])]);
        }
        $estId = $user->establishment_id;
        $location = Location::with('branch.establishment')->whereIn('branch_id', $user->branchIds())->findOrFail($d['location_id']);
        $supplier = Party::where('establishment_id', $estId)->where('is_supplier', true)->find($d['party_id'] ?? 0)
            ?? throw ValidationException::withMessages(['party_id' => __('اختر المورد.')]);
        $lines = $this->lines($location->branch->establishment, $supplier, $d['items'] ?? []);
        // فرع المورد من فروعه هو فقط، والنص ينحفظ مع الأمر
        $sb = ! empty($d['supplier_branch_id']) ? PartyAddress::where('party_id', $supplier->id)->where('kind', 'branch')->find($d['supplier_branch_id']) : null;

        return DB::transaction(function () use ($po, $d, $user, $estId, $location, $supplier, $lines, $sb) {
            $fields = [
                'branch_id' => $location->branch_id, 'location_id' => $location->id, 'party_id' => $supplier->id,
                'supplier_branch_id' => $sb?->id, 'supplier_branch' => $sb?->snapshot(),
                'expected_on' => $d['expected_on'] ?? null, 'supplier_reference' => $d['supplier_reference'] ?? null,
                'payment_terms' => $d['payment_terms'] ?? null, 'notes' => $d['notes'] ?? null, 'terms' => $d['terms'] ?? null,
                'subtotal' => round(array_sum(array_column($lines, 'net')), 2),
                'vat' => round(array_sum(array_column($lines, 'vat')), 2),
                'total' => round(array_sum(array_column($lines, 'line_total')), 2),
            ];
            if (! $po) {
                $po = PurchaseOrder::create($fields + [
                    'establishment_id' => $estId, 'user_id' => $user->id, 'status' => 'draft', 'source' => $d['source'] ?? null,
                    'number' => DocumentNumber::next($estId, $location->branch_id, 'purchase_order', $location->branch->code),
                    'order_date' => $d['order_date'] ?? now(config('app.display_timezone'))->toDateString(),
                ]);
            } else {
                // بعد القفل: أمر استُلم أو أُلغي في اللحظة نفسها لا تُستبدل بنوده (BUG-4339)
                $po = $this->lock($po);
                if (! $po->isEditable()) {
                    throw ValidationException::withMessages(['order' => __('أمر الشراء :status — لا يمكن تعديله.', ['status' => __(PurchaseOrder::STATUSES[$po->status])])]);
                }
                $po->update($fields + (isset($d['order_date']) ? ['order_date' => $d['order_date']] : []));
                $po->items()->delete();
            }
            foreach ($lines as $i => $l) {
                unset($l['net']);
                $po->items()->create($l + ['sort' => $i]);
            }

            return $po->load('items');
        });
    }

    private function lines($est, Party $supplier, array $items): array
    {
        $items = array_values(array_filter($items, fn ($i) => ! empty($i['product_id']) && (float) ($i['quantity'] ?? 0) > 0));
        if (! $items) {
            throw ValidationException::withMessages(['items' => __('أضف صنفًا واحدًا على الأقل.')]);
        }
        $products = Product::with('taxRate', 'units')->where('establishment_id', $est->id)->where('type', 'stock')
            ->whereIn('id', array_column($items, 'product_id'))->get()->keyBy('id');
        $lines = [];
        foreach ($items as $row) {
            $p = $products[$row['product_id']] ?? throw ValidationException::withMessages(['items' => __('صنف غير موجود أو غير مخزني.')]);
            $unit = ! empty($row['unit_id']) ? ($p->units->firstWhere('id', (int) $row['unit_id']) ?? throw ValidationException::withMessages(['items' => __('وحدة «:name» غير صحيحة.', ['name' => $p->name])])) : null;
            $qty = round((float) $row['quantity'], 3);
            // الافتراضي = متوسط التكلفة مقرّب لهللة (سعر يقدر المورد يلتزم به)
            $cost = isset($row['unit_cost']) && $row['unit_cost'] !== '' && $row['unit_cost'] !== null ? (float) $row['unit_cost']
                : round($unit ? ($unit->cost !== null ? (float) $unit->cost : (float) $p->cost * (float) $unit->factor) : (float) $p->cost, 2);
            if ($cost < 0) {
                throw ValidationException::withMessages(['items' => __('تكلفة «:name» غير صحيحة.', ['name' => $p->name])]);
            }
            $tax = Tax::forPurchase($p, $est, $supplier);
            $net = round($qty * $cost, 2);
            $vat = round($net * $tax['vat_rate'] / 100, 2);
            $lines[] = [
                'product_id' => $p->id, 'product_unit_id' => $unit?->id, 'name' => $p->name,
                'unit_name' => $unit?->name ?? Product::unitLabel($p->unit), 'unit_factor' => $unit ? (float) $unit->factor : 1,
                'quantity' => $qty, 'unit_cost' => round($cost, 4), 'vat_rate' => $tax['vat_rate'], 'vat' => $vat, 'line_total' => round($net + $vat, 2), 'net' => $net,
                'description' => isset($row['description']) ? (mb_substr(trim((string) $row['description']), 0, 500) ?: null) : null,
            ];
        }

        return $lines;
    }

    public function send(PurchaseOrder $po): PurchaseOrder
    {
        $first = DB::transaction(function () use ($po) {
            $locked = $this->lock($po);
            if (! in_array($locked->status, ['draft', 'sent'], true)) {
                throw ValidationException::withMessages(['order' => __('أمر الشراء :status.', ['status' => __(PurchaseOrder::STATUSES[$locked->status])])]);
            }
            $first = $locked->status === 'draft';
            $locked->update(['status' => 'sent', 'sent_at' => $locked->sent_at ?? now(), 'public_token' => $locked->public_token ?? Str::random(40)]);

            return $first;
        });
        $po->refresh();
        if ($first && ! MailService::$paused) {
            app(MailService::class)->auto('purchase_order', $po); // إن فُعّل في إعدادات البريد وللمورد بريد
        }

        return $po;
    }

    /**
     * استلام: $qty [item_id => الكمية بوحدة الأمر]، $extra: supplier_invoice_number, purchase_date, cash_register_id, payments,
     * costs [item_id => تكلفة فعلية]، batches [item_id => {batch_no, expires_on}]، serials [item_id => أرقام القطع]
     */
    public function receive(PurchaseOrder $po, array $qty, array $extra, User $user): Purchase
    {
        return DB::transaction(function () use ($po, $qty, $extra, $user) {
            $po = $this->lock($po, true);
            if (! in_array($po->status, ['draft', 'sent', 'partial'], true)) {
                throw ValidationException::withMessages(['order' => __('أمر الشراء :status — لا يمكن الاستلام.', ['status' => __(PurchaseOrder::STATUSES[$po->status])])]);
            }
            $items = [];
            foreach ($po->items as $i) {
                $q = round((float) ($qty[$i->id] ?? 0), 3);
                if ($q <= 0) {
                    continue;
                }
                if ($q > $i->remaining() + 0.0005) {
                    throw ValidationException::withMessages(['lines' => __('«:name»: المستلم أكثر من الباقي (:remaining :unit).', ['name' => $i->name, 'remaining' => $i->remaining(), 'unit' => $i->unit_name])]);
                }
                $items[] = [
                    'purchase_order_item_id' => $i->id, 'product_id' => $i->product_id, 'unit_id' => $i->product_unit_id, 'quantity' => $q,
                    'unit_cost' => isset($extra['costs'][$i->id]) && $extra['costs'][$i->id] !== '' ? (float) $extra['costs'][$i->id] : $i->unit_cost,
                    'vat_rate' => $i->vat_rate,
                    'batch_no' => $extra['batches'][$i->id]['batch_no'] ?? null, 'expires_on' => $extra['batches'][$i->id]['expires_on'] ?? null,
                    'serials' => $extra['serials'][$i->id] ?? null,
                ];
            }
            if (! $items) {
                throw ValidationException::withMessages(['lines' => __('اكتب الكمية المستلمة لصنف واحد على الأقل.')]);
            }

            $purchase = $this->purchases->create([
                'party_id' => $po->party_id, 'location_id' => $po->location_id, 'purchase_order_id' => $po->id,
                'cash_register_id' => $extra['cash_register_id'] ?? null,
                'supplier_invoice_number' => $extra['supplier_invoice_number'] ?? null,
                'purchase_date' => $extra['purchase_date'] ?? null,
                'notes' => trim('استلام أمر الشراء '.$po->number.'. '.($extra['notes'] ?? '')),
                'items' => $items,
                // الدفعة المقدمة أولًا (تلقائي: الأقل من المتاح والإجمالي)، والباقي حسب الدفع المختار
                'payments' => array_merge(! empty($extra['use_advance']) && $po->advanceBalance() > 0 ? [['method' => 'advance', 'amount' => null]] : [], $extra['payments'] ?? []),
            ], $user);
            foreach ($items as $row) {
                $po->items->firstWhere('id', $row['purchase_order_item_id'])->increment('received_quantity', $row['quantity']);
            }
            $done = $po->items()->get()->every(fn ($i) => $i->remaining() <= 0.0005);
            $po->update(['status' => $done ? 'received' : 'partial', 'sent_at' => $po->sent_at ?? now()]);
            // طلبات الشراء الداخلية التي اكتمل استلام أصنافها تصير «وصل»، ويُبلَّغ عميل الطلب المسبق (TAS-3661)
            app(PurchaseRequestService::class)->arrivedFromOrder($po);

            return $purchase;
        });
    }

    public function cancel(PurchaseOrder $po, ?string $reason): PurchaseOrder
    {
        DB::transaction(function () use ($po, $reason) {
            // الحالة بعد القفل: استلام تزامن مع الإلغاء يجعل الأمر «مغلقًا» لا «ملغى» (BUG-4339)
            $locked = $this->lock($po);
            if (! in_array($locked->status, ['draft', 'sent', 'partial'], true)) {
                throw ValidationException::withMessages(['order' => __('أمر الشراء :status.', ['status' => __(PurchaseOrder::STATUSES[$locked->status])])]);
            }
            // بعد استلام جزئي: الباقي يتقفل والأمر «مغلق»
            $locked->update(['status' => $locked->status === 'partial' ? 'closed' : 'cancelled', 'close_reason' => $reason]);
        });

        return $po->refresh();
    }

    /** أصناف وصلت حد الطلب في موقع: الكمية المقترحة ترجّع الرصيد لضعف حد الطلب */
    public static function suggestions(int $locationId): array
    {
        return DB::table('stock_levels')->join('products', 'products.id', '=', 'stock_levels.product_id')
            ->where('stock_levels.location_id', $locationId)->where('stock_levels.reorder_level', '>', 0)
            ->whereColumn('stock_levels.quantity', '<=', 'stock_levels.reorder_level')
            ->where('products.is_active', true)->where('products.type', 'stock')->where('products.has_variants', false)
            ->orderBy('products.name')
            ->get(['products.id', 'products.name', 'stock_levels.quantity', 'stock_levels.reorder_level'])
            ->map(fn ($r) => ['product_id' => $r->id, 'name' => $r->name, 'stock' => (float) $r->quantity, 'reorder' => (float) $r->reorder_level,
                'quantity' => max(1, ceil((float) $r->reorder_level * 2 - max(0, (float) $r->quantity)))])
            ->all();
    }

    /**
     * آخر تكلفة لكل (مورد، صنف) من فواتير المشتريات المعتمدة، محوّلة للوحدة الأساسية.
     * يرجّع [product_id => {cost, date, number, unit_name, unit_cost, best: {cost, date, supplier}|null}]،
     * وbest = أقل آخر سعر عند مورد آخر لو أرخص من المورد المختار (أو ما اشترينا منه هذا الصنف).
     */
    public function lastCosts(int $estId, int $supplierId): array
    {
        $ranked = DB::table('purchase_items')->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->where('purchases.establishment_id', $estId)->where('purchases.kind', 'purchase')->where('purchases.status', '!=', 'cancelled')
            ->where('purchase_items.quantity', '>', 0)
            ->selectRaw('purchases.party_id, purchase_items.product_id, purchases.purchase_date, purchases.number, purchase_items.unit_name,
                purchase_items.unit_cost, purchase_items.unit_factor,
                ROW_NUMBER() OVER (PARTITION BY purchases.party_id, purchase_items.product_id ORDER BY purchases.purchase_date DESC, purchases.id DESC) rn');
        $last = DB::query()->fromSub($ranked, 'x')->where('rn', 1)->get();
        $names = Party::whereIn('id', $last->pluck('party_id')->unique())->pluck('name', 'id');
        $base = fn ($r) => round((float) $r->unit_cost / max(0.0001, (float) ($r->unit_factor ?: 1)), 4);

        $out = [];
        foreach ($last->groupBy('product_id') as $productId => $rows) {
            $mine = $rows->firstWhere('party_id', $supplierId);
            $other = $rows->where('party_id', '!=', $supplierId)->sortBy($base)->first();
            $best = $other && (! $mine || $base($other) < $base($mine) - 0.0001)
                ? ['cost' => $base($other), 'date' => (string) $other->purchase_date, 'supplier' => $names[$other->party_id] ?? '—'] : null;
            if (! $mine && ! $best) {
                continue;
            }
            $out[$productId] = ($mine ? ['cost' => $base($mine), 'date' => (string) $mine->purchase_date, 'number' => $mine->number,
                'unit_name' => $mine->unit_name, 'unit_cost' => (float) $mine->unit_cost] : ['cost' => null]) + ['best' => $best];
        }

        return $out;
    }
}
