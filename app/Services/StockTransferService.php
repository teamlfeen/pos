<?php

namespace App\Services;

use App\Models\Location;
use App\Models\Product;
use App\Models\SerialNumber;
use App\Models\StockTransfer;
use App\Models\User;
use App\Support\DocumentNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * تحويل المخزون على مرحلتين:
 * الإرسال يخرج الكمية من المصدر (سند صرف TR)، والاستلام يدخل السليم للوجهة (سند استلام GR)،
 * والمرفوض يرجع للمرسل أو يُتلف بسببه، والباقي عجز.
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
            throw ValidationException::withMessages(['to_location_id' => __('اختر موقعًا مختلفًا.')]);
        }
        $rows = array_values(array_filter($data['items'] ?? [], fn ($i) => (float) ($i['quantity'] ?? 0) > 0));
        if (! $rows) {
            throw ValidationException::withMessages(['items' => __('أضف صنفًا واحدًا على الأقل.')]);
        }
        $products = Product::where('establishment_id', $estId)->whereIn('id', array_column($rows, 'product_id'))->get()->keyBy('id');

        // نجمع الصنف المكرر في سطر واحد، ونحفظ اسمه ووحدته وتكلفته وقت الإرسال للسند
        $items = [];
        foreach ($rows as $r) {
            $p = $products[$r['product_id']] ?? throw ValidationException::withMessages(['items' => __('صنف غير موجود.')]);
            $items[$p->id] ??= ['product_id' => $p->id, 'sku' => $p->sku, 'name' => $p->name, 'unit' => $p->unit, 'cost' => (float) $p->cost, 'quantity' => 0.0, 'received_quantity' => null];
            $items[$p->id]['quantity'] += (float) $r['quantity'];
            if ($p->track_serials && ! empty($r['serials'])) {
                $items[$p->id]['serials'] = array_values(array_unique([...($items[$p->id]['serials'] ?? []), ...SerialNumber::parse($r['serials'])]));
            }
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
            foreach ($items as $k => $i) {
                $product = $products[$i['product_id']];
                // القطع المتتبَّعة: المختارة يدويًا ثم الأقدم، وتنحفظ على السطر للسند والاستلام
                $movement = $this->stock->move($from->id, $product, -$i['quantity'], 'transfer_out', $transfer, $user,
                    batch: $product->track_serials ? ['serials' => $i['serials'] ?? []] : null);
                if ($product->track_serials) {
                    $items[$k]['serials'] = SerialService::forMovement($movement);
                }
            }
            if ($products->contains('track_serials', true)) {
                $transfer->update(['items' => $items]);
            }

            return $transfer;
        });

        return $receiveNow ? $this->receive($transfer, [], null, $user) : $transfer;
    }

    /**
     * @param  array<int, float|array{received?: float, rejected?: float, reason?: string, note?: string, action?: string}>  $lines
     *                                                                                                                             product_id => الكمية المستلمة، أو تفاصيل السطر (السليم والمرفوض وسببه وملاحظته ومصيره)
     */
    public function receive(StockTransfer $transfer, array $lines, ?string $notes, User $user): StockTransfer
    {
        return DB::transaction(function () use ($transfer, $lines, $notes, $user) {
            $transfer = StockTransfer::with('toLocation.branch')->lockForUpdate()->findOrFail($transfer->id);
            if ($transfer->status !== 'sent') {
                throw ValidationException::withMessages(['transfer' => __('التحويل :status بالفعل.', ['status' => __(StockTransfer::STATUSES[$transfer->status])])]);
            }
            $products = Product::whereIn('id', array_column($transfer->items, 'product_id'))->get()->keyBy('id');
            $items = [];
            foreach ($transfer->items as $i) {
                $sent = (float) $i['quantity'];
                $in = $lines[$i['product_id']] ?? [];
                $in = is_array($in) ? $in : ['received' => $in];
                $rejected = round((float) ($in['rejected'] ?? 0), 3);
                $qty = isset($in['received']) && $in['received'] !== '' ? round((float) $in['received'], 3) : max(0, $sent - $rejected);
                $note = trim((string) ($in['note'] ?? '')) ?: null;
                if ($qty < 0 || $rejected < 0 || $qty + $rejected > $sent + 0.0001) {
                    throw ValidationException::withMessages(['received' => __('«:name»: يجب ألا يتجاوز السليم + المرفوض الكمية المرسلة (:sent).', ['name' => $i['name'], 'sent' => (string) (float) $sent])]);
                }
                $reason = $rejected > 0 ? ($in['reason'] ?? null) : null;
                if ($rejected > 0 && ! isset(StockTransfer::REJECT_REASONS[$reason])) {
                    throw ValidationException::withMessages(['received' => __('«:name»: اختر سبب رفض الكمية من زر الملاحظة.', ['name' => $i['name']])]);
                }
                $action = $rejected > 0 ? (($in['action'] ?? 'return') === 'waste' ? 'waste' : 'return') : null;
                $items[] = [...$i, 'received_quantity' => $qty, 'rejected_quantity' => $rejected, 'reject_reason' => $reason, 'reject_action' => $action, 'note' => $note ? mb_substr($note, 0, 500) : null];

                $product = $products[$i['product_id']] ?? null;
                if ($product && $qty > 0) {
                    $this->stock->move($transfer->to_location_id, $product, $qty, 'transfer_in', $transfer, $user, $i['cost'] ?? null, batch: ['restore_from' => $transfer]);
                }
                // المرفوض يرجع للمرسل، أو يُتلف (يبقى خارج المخزون)
                if ($product && $rejected > 0 && $action === 'return') {
                    $this->stock->move($transfer->from_location_id, $product, $rejected, 'transfer_reject', $transfer, $user, $i['cost'] ?? null, batch: ['restore_from' => $transfer]);
                }
            }
            $short = collect($items)->filter(fn ($i) => $i['quantity'] - $i['received_quantity'] - $i['rejected_quantity'] > 0.0001);
            if ($short->isNotEmpty() && blank($notes) && $short->contains(fn ($i) => ! $i['note'])) {
                throw ValidationException::withMessages(['receive_notes' => __('يوجد عجز في الكمية: اكتب السبب في ملاحظات الاستلام أو في ملاحظة الصنف.')]);
            }
            $branch = $transfer->toLocation->branch;
            $transfer->update([
                'status' => 'received', 'items' => $items, 'receive_notes' => $notes,
                'receipt_number' => DocumentNumber::next($transfer->establishment_id, $branch->id, 'transfer_receipt', $branch->code),
                'received_by' => $user->id, 'received_at' => now(),
            ]);
            TransferRequestService::syncFromTransfer($transfer);

            return $transfer;
        });
    }

    public function cancel(StockTransfer $transfer, User $user): void
    {
        DB::transaction(function () use ($transfer, $user) {
            $transfer = StockTransfer::lockForUpdate()->findOrFail($transfer->id);
            if ($transfer->status !== 'sent') {
                throw ValidationException::withMessages(['transfer' => __('يمكن إلغاء التحويل قبل الاستلام فقط.')]);
            }
            $products = Product::whereIn('id', array_column($transfer->items, 'product_id'))->get()->keyBy('id');
            foreach ($transfer->items as $i) {
                if (isset($products[$i['product_id']])) {
                    $this->stock->move($transfer->from_location_id, $products[$i['product_id']], (float) $i['quantity'], 'transfer_cancel', $transfer, $user, $i['cost'] ?? null, batch: ['restore_from' => $transfer]);
                }
            }
            $transfer->update(['status' => 'cancelled', 'cancelled_by' => $user->id, 'cancelled_at' => now()]);
            TransferRequestService::syncFromTransfer($transfer);
        });
    }
}
