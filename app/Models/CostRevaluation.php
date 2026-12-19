<?php

namespace App\Models;

use App\Accounting\Ledger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * إعادة تقييم الكمية الموجودة عند تغيّر متوسط تكلفة الصنف (BUG-3571).
 * reason: manual (تعديل التكلفة)، purchase (شراء على رصيد سالب)، reconcile (تسوية رصيد قديم).
 */
class CostRevaluation extends Model
{
    public const REASONS = ['manual' => 'تعديل التكلفة', 'purchase' => 'شراء على رصيد سالب', 'reconcile' => 'تسوية تقييم المخزون'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'old_cost' => 'decimal:4', 'new_cost' => 'decimal:4', 'value' => 'decimal:2'];
    }

    protected static function booted(): void
    {
        static::saved(fn (CostRevaluation $r) => Ledger::queue($r));
    }

    /** يسجّل إعادة التقييم بقيمتها (لا شيء لفرق أقل من هللة) */
    public static function record(Product $product, float $quantity, float $old, float $new, float $value, string $reason): ?self
    {
        $value = round($value, 2);
        if (abs($value) < 0.01) {
            return null;
        }

        return static::create([
            'establishment_id' => $product->establishment_id, 'product_id' => $product->id, 'quantity' => $quantity,
            'old_cost' => $old, 'new_cost' => $new, 'value' => $value, 'reason' => $reason, 'user_id' => auth()->id(),
        ]);
    }

    /** الكمية الموجودة للصنف في كل المواقع */
    public static function onHand(Product $product): float
    {
        return (float) \Illuminate\Support\Facades\DB::table('stock_levels')->where('product_id', $product->id)->sum('quantity');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withoutGlobalScope('templates')->withTrashed();
    }
}
