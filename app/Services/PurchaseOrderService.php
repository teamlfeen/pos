<?php

namespace App\Services;

use App\Models\Location;
use App\Models\Party;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseOrder;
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
    public function __construct(private readonly PurchaseService $purchases) {}

    public function save(?PurchaseOrder $po, array $d, User $user): PurchaseOrder
    {
        if ($po && ! $po->isEditable()) {
            throw ValidationException::withMessages(['order' => 'أمر الشراء '.PurchaseOrder::STATUSES[$po->status].' — ما يتعدل.']);
        }
        $estId = $user->establishment_id;
        $location = Location::with('branch.establishment')->whereIn('branch_id', $user->branchIds())->findOrFail($d['location_id']);
        $supplier = Party::where('establishment_id', $estId)->where('is_supplier', true)->find($d['party_id'] ?? 0)
            ?? throw ValidationException::withMessages(['party_id' => 'اختر المورد.']);
        $lines = $this->lines($location->branch->establishment, $supplier, $d['items'] ?? []);

        return DB::transaction(function () use ($po, $d, $user, $estId, $location, $supplier, $lines) {
            $fields = [
                'branch_id' => $location->branch_id, 'location_id' => $location->id, 'party_id' => $supplier->id,
                'expected_on' => $d['expected_on'] ?? null, 'supplier_reference' => $d['supplier_reference'] ?? null,
                'payment_terms' => $d['payment_terms'] ?? null, 'notes' => $d['notes'] ?? null, 'terms' => $d['terms'] ?? null,
                'subtotal' => round(array_sum(array_column($lines, 'net')), 2),
                'vat' => round(array_sum(array_column($lines, 'vat')), 2),
                'total' => round(array_sum(array_column($lines, 'line_total')), 2),
            ];
            if (! $po) {
                $po = PurchaseOrder::create($fields + [
                    'establishment_id' => $estId, 'user_id' => $user->id, 'status' => 'draft',
                    'number' => DocumentNumber::next($estId, $location->branch_id, 'purchase_order', $location->branch->code),
                    'order_date' => $d['order_date'] ?? now(config('app.display_timezone'))->toDateString(),
                ]);
            } else {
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
            throw ValidationException::withMessages(['items' => 'أضف صنفاً واحداً على الأقل.']);
        }
        $products = Product::with('taxRate', 'units')->where('establishment_id', $est->id)->where('type', 'stock')
            ->whereIn('id', array_column($items, 'product_id'))->get()->keyBy('id');
        $lines = [];
        foreach ($items as $row) {
            $p = $products[$row['product_id']] ?? throw ValidationException::withMessages(['items' => 'صنف غير موجود أو غير مخزني.']);
            $unit = ! empty($row['unit_id']) ? ($p->units->firstWhere('id', (int) $row['unit_id']) ?? throw ValidationException::withMessages(['items' => "وحدة «{$p->name}» غير صحيحة."])) : null;
            $qty = round((float) $row['quantity'], 3);
            // الافتراضي = متوسط التكلفة مقرّب لهللة (سعر يقدر المورد يلتزم به)
            $cost = isset($row['unit_cost']) && $row['unit_cost'] !== '' && $row['unit_cost'] !== null ? (float) $row['unit_cost']
                : round($unit ? ($unit->cost !== null ? (float) $unit->cost : (float) $p->cost * (float) $unit->factor) : (float) $p->cost, 2);
            if ($cost < 0) {
                throw ValidationException::withMessages(['items' => "تكلفة «{$p->name}» غير صحيحة."]);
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
        if (! in_array($po->status, ['draft', 'sent'], true)) {
            throw ValidationException::withMessages(['order' => 'أمر الشراء '.PurchaseOrder::STATUSES[$po->status].'.']);
        }
        $po->update(['status' => 'sent', 'sent_at' => $po->sent_at ?? now(), 'public_token' => $po->public_token ?? Str::random(40)]);

        return $po;
    }

    /**
     * استلام: $qty [item_id => الكمية بوحدة الأمر]، $extra: supplier_invoice_number, purchase_date, cash_register_id, payments,
     * costs [item_id => تكلفة فعلية]، batches [item_id => {batch_no, expires_on}]
     */
    public function receive(PurchaseOrder $po, array $qty, array $extra, User $user): Purchase
    {
        if (! in_array($po->status, ['draft', 'sent', 'partial'], true)) {
            throw ValidationException::withMessages(['order' => 'أمر الشراء '.PurchaseOrder::STATUSES[$po->status].' — ما فيه استلام.']);
        }
        $po->load('items');
        $items = [];
        foreach ($po->items as $i) {
            $q = round((float) ($qty[$i->id] ?? 0), 3);
            if ($q <= 0) {
                continue;
            }
            if ($q > $i->remaining() + 0.0005) {
                throw ValidationException::withMessages(['lines' => "«{$i->name}»: المستلم أكثر من الباقي ({$i->remaining()} {$i->unit_name})."]);
            }
            $items[] = [
                'purchase_order_item_id' => $i->id, 'product_id' => $i->product_id, 'unit_id' => $i->product_unit_id, 'quantity' => $q,
                'unit_cost' => isset($extra['costs'][$i->id]) && $extra['costs'][$i->id] !== '' ? (float) $extra['costs'][$i->id] : $i->unit_cost,
                'vat_rate' => $i->vat_rate,
                'batch_no' => $extra['batches'][$i->id]['batch_no'] ?? null, 'expires_on' => $extra['batches'][$i->id]['expires_on'] ?? null,
            ];
        }
        if (! $items) {
            throw ValidationException::withMessages(['lines' => 'اكتب الكمية المستلمة لصنف واحد على الأقل.']);
        }

        return DB::transaction(function () use ($po, $items, $extra, $user) {
            $purchase = $this->purchases->create([
                'party_id' => $po->party_id, 'location_id' => $po->location_id, 'purchase_order_id' => $po->id,
                'cash_register_id' => $extra['cash_register_id'] ?? null,
                'supplier_invoice_number' => $extra['supplier_invoice_number'] ?? null,
                'purchase_date' => $extra['purchase_date'] ?? null,
                'notes' => trim('استلام أمر الشراء '.$po->number.'. '.($extra['notes'] ?? '')),
                'items' => $items, 'payments' => $extra['payments'] ?? [],
            ], $user);
            foreach ($items as $row) {
                $po->items->firstWhere('id', $row['purchase_order_item_id'])->increment('received_quantity', $row['quantity']);
            }
            $done = $po->items()->get()->every(fn ($i) => $i->remaining() <= 0.0005);
            $po->update(['status' => $done ? 'received' : 'partial', 'sent_at' => $po->sent_at ?? now()]);

            return $purchase;
        });
    }

    public function cancel(PurchaseOrder $po, ?string $reason): PurchaseOrder
    {
        if (! in_array($po->status, ['draft', 'sent', 'partial'], true)) {
            throw ValidationException::withMessages(['order' => 'أمر الشراء '.PurchaseOrder::STATUSES[$po->status].'.']);
        }
        // بعد استلام جزئي: الباقي يتقفل والأمر «مغلق»
        $po->update(['status' => $po->status === 'partial' ? 'closed' : 'cancelled', 'close_reason' => $reason]);

        return $po;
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
