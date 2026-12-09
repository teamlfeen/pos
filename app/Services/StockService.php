<?php

namespace App\Services;

use App\Models\CostRevaluation;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** كل تغيير على الكمية يمر من هنا: يحدّث stock_levels ويسجّل stock_movements (والدفعات للصنف المتتبَّع) */
class StockService
{
    public function move(
        int $locationId,
        Product $product,
        float $quantity,
        string $reason,
        ?Model $source = null,
        ?User $user = null,
        ?float $unitCost = null,
        bool $allowNegative = false,
        ?array $batch = null,
    ): ?StockMovement {
        if (! $product->isStocked() || $quantity == 0) {
            return null;
        }

        $level = DB::table('stock_levels')
            ->where(['location_id' => $locationId, 'product_id' => $product->id])
            ->lockForUpdate()->first();
        $current = (float) ($level->quantity ?? 0);

        if ($quantity < 0 && ! $allowNegative && $current + $quantity < -0.0001) {
            throw ValidationException::withMessages([
                'items' => __('الكمية غير كافية من «:name» (المتوفر :available).', ['name' => $product->name, 'available' => rtrim(rtrim(number_format($current, 3, '.', ''), '0'), '.')]),
            ]);
        }

        if ($level) {
            DB::table('stock_levels')->where(['location_id' => $locationId, 'product_id' => $product->id])
                ->update(['quantity' => $current + $quantity, 'updated_at' => now()]);
        } else {
            DB::table('stock_levels')->insert([
                'location_id' => $locationId, 'product_id' => $product->id,
                'quantity' => $quantity, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $movement = StockMovement::create([
            'location_id' => $locationId,
            'product_id' => $product->id,
            'quantity' => $quantity,
            'unit_cost' => $unitCost ?? $product->cost,
            'reason' => $reason,
            'source_type' => $source?->getMorphClass(),
            'source_id' => $source?->getKey(),
            'user_id' => $user?->id,
        ]);
        // الصنف المتتبَّع: توزيع الحركة على الدفعات (FEFO)
        if ($product->track_batches) {
            app(BatchService::class)->apply($movement, $product, $current, $batch);
        }
        // الأرقام التسلسلية/IMEI: كل قطعة وين راحت ($batch['serials'] / restore_from)
        if ($product->track_serials) {
            app(SerialService::class)->apply($movement, $product, $current, $batch);
        }
        // «نبّهني عند التوفر» في المتجر الإلكتروني
        if ($quantity > 0) {
            StockAlerts::touched([$product->id]);
        }

        return $movement;
    }

    /** متوسط التكلفة المرجّح عند الشراء */
    public function updateAverageCost(Product $product, float $incomingQty, float $incomingCost): void
    {
        $onHand = (float) DB::table('stock_levels')->where('product_id', $product->id)->sum('quantity');
        $before = $onHand - $incomingQty;
        $oldQty = max(0, $before);
        $total = $oldQty + $incomingQty;
        $old = (float) $product->cost;
        if ($total > 0) {
            // incomingQty سالب = مردود مشتريات بتكلفته يخرج من المتوسط
            $product->costFromPurchase = true;
            $product->forceFill(['cost' => max(0, round(($oldQty * $old + $incomingQty * $incomingCost) / $total, 4))])->save();
            $product->costFromPurchase = false;
        }
        // شراء على رصيد سالب (BUG-3571): المبيع قبله خرج بالتكلفة القديمة، فيُعاد تقييم الفرق
        // حتى يساوي حساب المخزون الكمية × المتوسط الجديد
        if ($before < 0 && $product->type === 'stock') {
            $new = (float) $product->cost;
            CostRevaluation::record($product, $onHand, $old, $new, $onHand * $new - $before * $old - $incomingQty * $incomingCost, 'purchase');
        }
    }
}
