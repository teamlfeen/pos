<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\SerialMove;
use App\Models\SerialNumber;
use App\Models\StockMovement;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * توزيع حركة مخزون الصنف المتتبَّع بالرقم التسلسلي على القطع (يُستدعى من StockService::move):
 * - الداخل: أرقام جديدة (الشراء)، أو نفس القطع اللي خرجت على مستند (restore_from: مرتجع بيع، استلام/رفض/إلغاء تحويل).
 * - الخارج: الأرقام المختارة، والباقي بالأقدم استلامًا أولًا، ثم الكمية «بدون رقم» (رصيد قبل التفعيل).
 * - الحالة بعد الخروج حسب السبب: بيع ← مباع للعميل، تحويل ← في الطريق، مردود مشتريات ← للمورد، غيره ← مستبعد.
 *
 * $opt: ['serials' => [..], 'batch_no' => دفعة القطع الجديدة] و/أو ['restore_from' => مستند] و ['prefer_purchase' => رقم فاتورة الشراء].
 */
class SerialService
{
    private const OUT_STATUS = ['sale' => 'sold', 'transfer_out' => 'in_transit', 'purchase_return' => 'supplier_return'];

    public function apply(StockMovement $m, Product $product, float $before, ?array $opt): void
    {
        $qty = abs((float) $m->quantity);
        if (abs($qty - round($qty)) > 0.0005) {
            throw ValidationException::withMessages(['items' => __('«:name» يتتبع الأرقام التسلسلية: يجب أن تكون الكمية عددًا صحيحًا من القطع.', ['name' => $product->name])]);
        }
        $serials = SerialNumber::parse($opt['serials'] ?? []);
        if (count($serials) > (int) round($qty)) {
            throw ValidationException::withMessages(['items' => __('«:name»: عدد الأرقام التسلسلية (:count) أكثر من الكمية (:qty).', ['name' => $product->name, 'count' => count($serials), 'qty' => $qty])]);
        }
        (float) $m->quantity > 0
            ? $this->in($m, $product, (int) round($qty), $serials, $opt)
            : $this->out($m, $product, (int) round($qty), $before, $serials, $opt);
    }

    private function in(StockMovement $m, Product $product, int $qty, array $serials, ?array $opt): void
    {
        if (! empty($opt['restore_from'])) {
            // نفس القطع اللي طلعت على المستند وما تحركت بعده
            $candidates = $this->outstanding($opt['restore_from'], $product);
            if ($serials) {
                $missing = array_diff($serials, $candidates->pluck('serial')->all());
                if ($missing) {
                    throw ValidationException::withMessages(['items' => __('الرقم :serials لم يخرج على هذا المستند من «:name».', ['serials' => implode('، ', $missing), 'name' => $product->name])]);
                }
                $candidates = $candidates->whereIn('serial', $serials);
            }
            foreach ($candidates->take($qty) as $s) {
                $s->fill(['status' => 'in_stock', 'location_id' => $m->location_id, 'invoice_id' => null, 'party_id' => null, 'sold_at' => null])->save();
                $this->log($s, $m, 1);
            }

            return; // الباقي (قطع خرجت قبل التفعيل) يرجع «بدون رقم»
        }
        if (! $serials) {
            return; // زيادة جرد/تسوية بدون أرقام
        }
        if (count($serials) !== $qty) {
            throw ValidationException::withMessages(['items' => __('«:name»: اكتب :qty رقم تسلسلي (مكتوب :count)', ['name' => $product->name, 'qty' => $qty, 'count' => count($serials)])]);
        }
        $existing = SerialNumber::with('product:id,public_id,name')->where('establishment_id', $product->establishment_id)->whereIn('serial', $serials)->lockForUpdate()->get()->keyBy('serial');
        $purchase = $m->source instanceof Purchase ? $m->source : null;
        foreach ($serials as $serial) {
            $s = $existing[$serial] ?? null;
            if ($s && $s->product_id !== $product->id) {
                throw ValidationException::withMessages(['items' => __('الرقم :serial مسجل على صنف آخر («:name»).', ['serial' => $serial, 'name' => (string) $s->product?->name])]);
            }
            if ($s && in_array($s->status, ['in_stock', 'in_transit'], true)) {
                throw ValidationException::withMessages(['items' => __('الرقم :serial موجود في المخزون مسبقًا (:status).', ['serial' => $serial, 'status' => $s->statusLabel()])]);
            }
            $s ??= new SerialNumber(['establishment_id' => $product->establishment_id, 'product_id' => $product->id, 'serial' => $serial]);
            $s->fill([
                'status' => 'in_stock', 'location_id' => $m->location_id, 'cost' => (float) $m->unit_cost,
                'invoice_id' => null, 'party_id' => null, 'sold_at' => null,
                'received_on' => now(config('app.display_timezone'))->toDateString(),
                'batch_no' => ! empty($opt['batch_no']) ? mb_substr(trim($opt['batch_no']), 0, 40) : null,
            ]);
            if ($purchase) {
                $s->purchase_id = $purchase->id;
                $s->supplier_id = $purchase->party_id;
            }
            $s->save();
            $this->log($s, $m, 1);
        }
    }

    private function out(StockMovement $m, Product $product, int $qty, float $before, array $serials, ?array $opt): void
    {
        $available = SerialNumber::where(['product_id' => $product->id, 'location_id' => $m->location_id, 'status' => 'in_stock'])
            ->lockForUpdate()->orderBy('received_on')->orderBy('id')->get();
        if ($serials) {
            $missing = array_diff($serials, $available->pluck('serial')->all());
            if ($missing) {
                $first = SerialNumber::where(['product_id' => $product->id])->where('serial', reset($missing))->first();
                throw ValidationException::withMessages(['items' => __('الرقم :serial من «:name» :state — لا يمكن إخراجه من هذا الموقع.', ['serial' => reset($missing), 'name' => $product->name, 'state' => $first
                    ? ($first->location_id && $first->location_id !== $m->location_id ? __('حالته «:status» في :location', ['status' => $first->statusLabel(), 'location' => (string) $first->location?->name]) : __('حالته «:status»', ['status' => $first->statusLabel()]))
                    : __('غير مسجل')])]);
            }
        }
        $chosen = $available->whereIn('serial', $serials);
        $rest = $available->whereNotIn('serial', $serials);
        if (! empty($opt['prefer_purchase'])) {
            $rest = $rest->sortBy(fn ($s) => $s->purchase_id === (int) $opt['prefer_purchase'] ? 0 : 1);
        }
        // المحجوزة بعربون لطلب آخر (TAS-2931) آخر ما يُختار تلقائيًا، إلا إن كان هذا الطلب هو الحاجز
        $rest = $rest->sortBy(fn ($s) => $s->isReserved() && $s->reserved_order_id !== ($opt['order_id'] ?? null) ? 1 : 0);
        // الباقي بالأقدم استلامًا، والقطعة المرقمة قبل الكمية «بدون رقم» (عشان نعرف وين راحت)
        $picked = $chosen->concat($rest->take($qty - $chosen->count()));

        $status = self::OUT_STATUS[$m->reason] ?? 'removed';
        $invoice = $m->source instanceof Invoice ? $m->source : null;
        foreach ($picked as $s) {
            $s->status = $status;
            $s->location_id = $status === 'sold' ? $m->location_id : null; // المباع يحفظ موقع البيع
            if ($status !== 'in_transit') {
                $s->reserved_order_id = null; // خرجت من المخزون فلا حجز (والمنقولة تبقى محجوزة حتى تصل)
                $s->reserved_until = null;
            }
            if ($status === 'sold') {
                $s->invoice_id = $invoice?->id;
                $s->party_id = $invoice?->party_id;
                $s->sold_at = now();
            }
            $s->save();
            $this->log($s, $m, -1);
        }
    }

    private function log(SerialNumber $s, StockMovement $m, int $direction): void
    {
        SerialMove::create(['serial_number_id' => $s->id, 'stock_movement_id' => $m->id, 'direction' => $direction, 'status' => $s->status, 'location_id' => $m->location_id]);
    }

    /** القطع اللي آخر حركة لها خروج على هذا المستند (يعني لسه عند العميل/في الطريق) */
    public function outstanding(Model $source, Product $product): Collection
    {
        $moves = SerialMove::query()->join('stock_movements', 'stock_movements.id', '=', 'serial_moves.stock_movement_id')
            ->where(['stock_movements.source_type' => $source->getMorphClass(), 'stock_movements.source_id' => $source->getKey(), 'stock_movements.product_id' => $product->id])
            ->where('serial_moves.direction', -1)->pluck('serial_moves.id', 'serial_moves.serial_number_id');
        if ($moves->isEmpty()) {
            return collect();
        }
        $latest = SerialMove::whereIn('serial_number_id', $moves->keys())->groupBy('serial_number_id')->selectRaw('serial_number_id, MAX(id) id')->pluck('id', 'serial_number_id');

        return SerialNumber::whereIn('id', $moves->keys()->filter(fn ($id) => ($latest[$id] ?? null) === $moves[$id]))->orderBy('id')->lockForUpdate()->get();
    }

    /** أرقام القطع اللي تحركت بحركة مخزون معينة */
    public static function forMovement(?StockMovement $m): array
    {
        return $m ? SerialMove::where('stock_movement_id', $m->id)->join('serial_numbers', 'serial_numbers.id', '=', 'serial_moves.serial_number_id')->orderBy('serial_moves.id')->pluck('serial_numbers.serial')->all() : [];
    }
}
