<?php

namespace App\Shipping;

use App\Models\Product;
use App\Models\ProductUnit;

/**
 * حمولة الشحنة (TAS-3774): الكيلوجرامات المعروفة من أوزان الأصناف (الكمية × معامل الوحدة × الوزن)،
 * والقطع التي لا وزن لأصنافها تُقدَّر بوزن القطعة لدى شركة الشحن (ShippingCarrier::weightFor).
 */
final class Load
{
    public function __construct(public readonly float $loose, public readonly float $kg = 0.0) {}

    /** @param  iterable<array{product_id:int, quantity:float|string, unit_id?:int|null, product_unit_id?:int|null}>  $lines */
    public static function of(iterable $lines): self
    {
        $lines = collect($lines)->map(fn ($l) => (array) $l);
        $weights = Product::whereIn('id', $lines->pluck('product_id')->filter()->unique())->whereNotNull('weight')->pluck('weight', 'id');
        $unitIds = $lines->map(fn ($l) => $l['unit_id'] ?? $l['product_unit_id'] ?? null)->filter()->unique();
        $factors = $unitIds->isEmpty() ? collect() : ProductUnit::whereIn('id', $unitIds)->pluck('factor', 'id');
        $loose = $kg = 0.0;
        foreach ($lines as $l) {
            $qty = (float) ($l['quantity'] ?? 0);
            $w = (float) ($weights[$l['product_id'] ?? 0] ?? 0);
            if ($w > 0) {
                $kg += $qty * (float) ($factors[$l['unit_id'] ?? $l['product_unit_id'] ?? 0] ?? 1) * $w;
            } else {
                $loose += $qty;
            }
        }

        return new self($loose, round($kg, 3));
    }
}
