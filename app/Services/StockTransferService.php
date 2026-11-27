<?php

namespace App\Services;

use App\Models\Location;
use App\Models\Product;
use App\Models\StockTransfer;
use App\Models\User;
use App\Support\DocumentNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * تحويل المخزون على مرحلتين:
 * الإرسال يخرج الكمية من المصدر (سند صرف TR)، والاستلام يدخل المستلَم فعلاً للوجهة (سند استلام GR) والفرق عجز.
 * الإلغاء قبل الاستلام يرجّع الكمية للمصدر.
 */
class StockTransferService
{
    public function __construct(private readonly StockService $stock) {}

    public function transfer(array $data, User $user, bool $receiveNow = false): StockTransfer
    {
        $estId = $user->establishment_id;
        $scope = fn ($q) => $q->where('establishment_id', $estId);
        $from = Location::with('branch')->whereHas('branch', $scope)->findOrFail($data['from_location_id']);
        $to = Location::with('branch')->whereHas('branch', $scope)->findOrFail($data['to_location_id']);
        if ($from->id === $to->id) {
            throw ValidationException::withMessages(['to_location_id' => 'اختر موقعاً مختلفاً.']);
        }
        $rows = array_values(array_filter($data['items'] ?? [], fn ($i) => (float) ($i['quantity'] ?? 0) > 0));
        if (! $rows) {
            throw ValidationException::withMessages(['items' => 'أضف صنفاً واحداً على الأقل.']);
        }
        $products = Product::where('establishment_id', $estId)->whereIn('id', array_column($rows, 'product_id'))->get()->keyBy('id');

        // نجمع الصنف المكرر في سطر واحد، ونحفظ اسمه ووحدته وتكلفته وقت الإرسال للسند
        $items = [];
        foreach ($rows as $r) {
            $p = $products[$r['product_id']] ?? throw ValidationException::withMessages(['items' => 'صنف غير موجود.']);
            $items[$p->id] ??= ['product_id' => $p->id, 'sku' => $p->sku, 'name' => $p->name, 'unit' => $p->unit, 'cost' => (float) $p->cost, 'quantity' => 0.0, 'received_quantity' => null];
            $items[$p->id]['quantity'] += (float) $r['quantity'];
        }
        $items = array_values($items);

        $transfer = DB::transaction(function () use ($estId, $from, $to, $items, $products, $user, $data) {
            $transfer = StockTransfer::create([
                'establishment_id' => $estId,
                'number' => DocumentNumber::next($estId, $from->branch_id, 'transfer', $from->branch->code),
                'from_location_id' => $from->id,
                'to_location_id' => $to->id,
                'status' => 'sent',
                'items' => $items,
                'notes' => $data['notes'] ?? null,
                'created_by' => $user->id,
            ]);
            foreach ($items as $i) {
                $this->stock->move($from->id, $products[$i['product_id']], -$i['quantity'], 'transfer_out', $transfer, $user);
            }

            return $transfer;
        });

        return $receiveNow ? $this->receive($transfer, [], null, $user) : $transfer;
    }

    /** @param array<int, float> $received  product_id => الكمية المستلمة (الافتراضي كامل المرسل) */
    public function receive(StockTransfer $transfer, array $received, ?string $notes, User $user): StockTransfer
    {
        return DB::transaction(function () use ($transfer, $received, $notes, $user) {
            $transfer = StockTransfer::with('toLocation.branch')->lockForUpdate()->findOrFail($transfer->id);
            if ($transfer->status !== 'sent') {
                throw ValidationException::withMessages(['transfer' => 'التحويل '.StockTransfer::STATUSES[$transfer->status].' بالفعل.']);
            }
            $products = Product::whereIn('id', array_column($transfer->items, 'product_id'))->get()->keyBy('id');
            $items = [];
            foreach ($transfer->items as $i) {
                $qty = array_key_exists($i['product_id'], $received) ? (float) $received[$i['product_id']] : (float) $i['quantity'];
                if ($qty < 0 || $qty > (float) $i['quantity']) {
                    throw ValidationException::withMessages(['received' => 'الكمية المستلمة من «'.$i['name'].'» لازم بين 0 و'.(float) $i['quantity'].'.']);
                }
                $i['received_quantity'] = $qty;
                $items[] = $i;
                if ($qty > 0 && isset($products[$i['product_id']])) {
                    $this->stock->move($transfer->to_location_id, $products[$i['product_id']], $qty, 'transfer_in', $transfer, $user, $i['cost'] ?? null);
                }
            }
            if ($items && collect($items)->contains(fn ($i) => $i['received_quantity'] < $i['quantity']) && blank($notes)) {
                throw ValidationException::withMessages(['receive_notes' => 'اكتب سبب العجز في الكمية المستلمة.']);
            }
            $branch = $transfer->toLocation->branch;
            $transfer->update([
                'status' => 'received', 'items' => $items, 'receive_notes' => $notes,
                'receipt_number' => DocumentNumber::next($transfer->establishment_id, $branch->id, 'transfer_receipt', $branch->code),
                'received_by' => $user->id, 'received_at' => now(),
            ]);

            return $transfer;
        });
    }

    public function cancel(StockTransfer $transfer, User $user): void
    {
        DB::transaction(function () use ($transfer, $user) {
            $transfer = StockTransfer::lockForUpdate()->findOrFail($transfer->id);
            if ($transfer->status !== 'sent') {
                throw ValidationException::withMessages(['transfer' => 'يمكن إلغاء التحويل قبل الاستلام فقط.']);
            }
            $products = Product::whereIn('id', array_column($transfer->items, 'product_id'))->get()->keyBy('id');
            foreach ($transfer->items as $i) {
                if (isset($products[$i['product_id']])) {
                    $this->stock->move($transfer->from_location_id, $products[$i['product_id']], (float) $i['quantity'], 'transfer_cancel', $transfer, $user, $i['cost'] ?? null);
                }
            }
            $transfer->update(['status' => 'cancelled', 'cancelled_by' => $user->id, 'cancelled_at' => now()]);
        });
    }
}
