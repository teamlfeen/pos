<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Promotion;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/** أفضل عرض ساري لكل سطر بيع (بدون تراكم عروض) */
class Promotions
{
    /** @return Collection<int, Promotion> */
    public static function running(int $establishmentId, ?int $branchId, ?CarbonInterface $at = null): Collection
    {
        $at ??= now();

        return Promotion::where('establishment_id', $establishmentId)->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $at))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', $at))
            ->get()->filter(fn (Promotion $p) => $p->runsAt($at, $branchId))->values();
    }

    /** @return array{promotion: ?Promotion, discount: float} */
    public static function best(Collection $running, Product $product, float $qty, float $price, float $factor): array
    {
        $gross = round($qty * $price, 2);
        $baseQty = $qty * $factor;
        $basePrice = $factor > 0 ? $price / $factor : $price;
        $best = ['promotion' => null, 'discount' => 0.0];
        foreach ($running as $promo) {
            if (! $promo->appliesTo($product)) {
                continue;
            }
            $d = $promo->discountFor($baseQty, $basePrice, $gross);
            if ($d > $best['discount'] + 0.0001) {
                $best = ['promotion' => $promo, 'discount' => $d];
            }
        }

        return $best;
    }
}
