<?php

namespace App\Services;

use App\Models\Product;
use App\Models\StockBatch;
use App\Models\StockMovement;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * توزيع حركة مخزون الصنف المتتبَّع على الدفعات (يُستدعى من StockService::move):
 * - الداخل بدفعة (استلام مشتريات) → يزيد الدفعة؛ والراجع (مرتجع بيع، استلام/رفض/إلغاء تحويل) يرجع لنفس دفعات الخروج.
 * - الخارج → دفعة محددة، أو الأقرب انتهاءً أولًا (FEFO). البيع والتحويل والتصنيع ما يأخذون منتهي الصلاحية.
 * - الكمية بدون دفعة (رصيد افتتاحي أو قبل التفعيل) = رصيد الموقع − مجموع الدفعات، وتخرج بعد الدفعات.
 *
 * $batch: ['batch_no' => , 'expires_on' => ] أو ['restore_from' => المستند اللي خرجت عليه الكمية].
 */
class BatchService
{
    /** حركات ما تبيع منتهي الصلاحية */
    public const FRESH_ONLY = ['sale', 'transfer_out', 'production_use'];

    public function apply(StockMovement $m, Product $product, float $before, ?array $batch): void
    {
        $qty = (float) $m->quantity;
        $qty > 0 ? $this->in($m, $product, $qty, $batch) : $this->out($m, $product, -$qty, $before, $batch);
    }

    private function in(StockMovement $m, Product $product, float $qty, ?array $batch): void
    {
        if (! empty($batch['batch_no'])) {
            $row = StockBatch::firstOrNew(['product_id' => $product->id, 'location_id' => $m->location_id, 'batch_no' => trim($batch['batch_no'])]);
            $row->expires_on ??= $batch['expires_on'] ?? null;
            $row->received_on ??= now(config('app.display_timezone'))->toDateString();
            $this->add($row, $m, $qty);

            return;
        }
        if (! empty($batch['restore_from'])) {
            // نفس دفعات الخروج (بالنسبة لحد كمية كل دفعة)، والدفعة تنفتح في الموقع الجديد لو ما كانت فيه
            $left = $qty;
            foreach ($this->consumed($batch['restore_from'], $product) as $c) {
                if ($left <= 0.0005) {
                    break;
                }
                $take = min($left, $c->qty);
                $row = StockBatch::firstOrNew(['product_id' => $product->id, 'location_id' => $m->location_id, 'batch_no' => $c->batch_no]);
                $row->expires_on ??= $c->expires_on;
                $row->received_on ??= now(config('app.display_timezone'))->toDateString();
                $this->add($row, $m, $take);
                $left -= $take;
            }
        }
        // الباقي يدخل «بدون دفعة»
    }

    private function out(StockMovement $m, Product $product, float $qty, float $before, ?array $batch): void
    {
        $batches = StockBatch::where(['product_id' => $product->id, 'location_id' => $m->location_id])->where('quantity', '>', 0)->lockForUpdate()
            ->when(! empty($batch['batch_no']), fn ($q) => $q->where('batch_no', $batch['batch_no']))
            ->orderByRaw('expires_on IS NULL')->orderBy('expires_on')->orderBy('id')->get();
        if (! empty($batch['batch_no']) && (float) $batches->sum('quantity') + 0.0005 < $qty) {
            throw ValidationException::withMessages(['items' => __('الدفعة :batch من «:product» لا تتوفر فيها الكمية المطلوبة.', ['batch' => $batch['batch_no'], 'product' => $product->name])]);
        }
        $today = now(config('app.display_timezone'))->toDateString();
        $fresh = in_array($m->reason, self::FRESH_ONLY, true);
        $expired = $batches->filter(fn ($b) => $b->expires_on && $b->expires_on->toDateString() < $today);
        $usable = $fresh && empty($batch['batch_no']) ? $batches->diff($expired) : $batches;

        $left = $qty;
        foreach ($usable as $b) {
            if ($left <= 0.0005) {
                break;
            }
            $take = min($left, (float) $b->quantity);
            $this->add($b, $m, -$take);
            $left -= $take;
        }
        if ($left > 0.0005 && $fresh) {
            // الباقي من الكمية بدون دفعة؛ لو ما تكفي والمتبقي منتهي = نمنع البيع
            $unbatched = $before - (float) $batches->sum('quantity');
            if ($left - $unbatched > 0.0005 && $expired->isNotEmpty()) {
                throw ValidationException::withMessages(['items' => __('«:product»: الكمية المتبقية منتهية الصلاحية (الدفعة :batch انتهت :date) — أتلفها من شاشة الدفعات.', ['product' => $product->name, 'batch' => $expired->first()->batch_no, 'date' => $expired->first()->expires_on->format('Y-m-d')])]);
            }
        }
    }

    private function add(StockBatch $row, StockMovement $m, float $qty): void
    {
        $row->quantity = round((float) $row->quantity + $qty, 3);
        $row->save();
        $row->moves()->create(['stock_movement_id' => $m->id, 'quantity' => round($qty, 3)]);
    }

    /** الدفعات اللي أخذ منها المستند الصنف (الأقرب انتهاءً أولًا) */
    private function consumed(Model $source, Product $product)
    {
        return DB::table('stock_batch_moves')->join('stock_movements', 'stock_movements.id', '=', 'stock_batch_moves.stock_movement_id')
            ->join('stock_batches', 'stock_batches.id', '=', 'stock_batch_moves.stock_batch_id')
            ->where(['stock_movements.source_type' => $source->getMorphClass(), 'stock_movements.source_id' => $source->getKey(), 'stock_movements.product_id' => $product->id])
            ->where('stock_batch_moves.quantity', '<', 0)
            ->groupBy('stock_batches.batch_no', 'stock_batches.expires_on')
            ->selectRaw('stock_batches.batch_no, stock_batches.expires_on, -SUM(stock_batch_moves.quantity) qty')
            ->orderByRaw('stock_batches.expires_on IS NULL')->orderBy('stock_batches.expires_on')->get();
    }
}
