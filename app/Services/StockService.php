<?php

namespace App\Services;

use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** كل تغيير على الكمية يمر من هنا: يحدّث stock_levels ويسجّل stock_movements */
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
    ): void {
        if (! $product->isStocked() || $quantity == 0) {
            return;
        }

        $level = DB::table('stock_levels')
            ->where(['location_id' => $locationId, 'product_id' => $product->id])
            ->lockForUpdate()->first();
        $current = (float) ($level->quantity ?? 0);

        if ($quantity < 0 && ! $allowNegative && $current + $quantity < -0.0001) {
            throw ValidationException::withMessages([
                'items' => "الكمية غير كافية من «{$product->name}» (المتوفر ".rtrim(rtrim(number_format($current, 3, '.', ''), '0'), '.').').',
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

        StockMovement::create([
            'location_id' => $locationId,
            'product_id' => $product->id,
            'quantity' => $quantity,
            'unit_cost' => $unitCost ?? $product->cost,
            'reason' => $reason,
            'source_type' => $source?->getMorphClass(),
            'source_id' => $source?->getKey(),
            'user_id' => $user?->id,
        ]);
    }

    /** متوسط التكلفة المرجّح عند الشراء */
    public function updateAverageCost(Product $product, float $incomingQty, float $incomingCost): void
    {
        $onHand = (float) DB::table('stock_levels')->where('product_id', $product->id)->sum('quantity');
        $oldQty = max(0, $onHand - $incomingQty);
        $total = $oldQty + $incomingQty;
        if ($total <= 0) {
            return;
        }
        // incomingQty سالب = مردود مشتريات بتكلفته يخرج من المتوسط
        $product->forceFill(['cost' => max(0, round(($oldQty * (float) $product->cost + $incomingQty * $incomingCost) / $total, 4))])->save();
    }
}
