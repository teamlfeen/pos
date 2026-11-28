<?php

namespace App\Services;

use App\Models\Party;
use App\Models\PriceList;
use App\Models\Product;

/** اختيار قائمة الأسعار السارية: المحددة يدويًا، وإلا قائمة العميل أو مجموعته — بشرط أن تكون فعّالة للفرع والتاريخ */
class PriceLists
{
    /** رمز قائمة «الجملة»: سعر الجملة في نافذة الصنف والاستيراد يُحفظ فيها، وتُختار في نقطة البيع أو تُربط بعميل أو مجموعة */
    public const WHOLESALE = 'WHOLESALE';

    public static function wholesale(int $establishmentId, bool $create = false): ?PriceList
    {
        $list = PriceList::where('establishment_id', $establishmentId)->where('code', self::WHOLESALE)->first();

        return $list ?? ($create ? PriceList::create(['establishment_id' => $establishmentId, 'code' => self::WHOLESALE, 'name' => __('سعر الجملة'),
            'notes' => __('تُعبّأ من خانة «سعر الجملة» في نافذة الصنف ومن الاستيراد.')]) : null);
    }

    /** يحفظ سعر الجملة للصنف (فارغ = يحذفه، فيُباع بالسعر العادي حتى في قائمة الجملة) */
    public static function setWholesale(Product $product, ?float $price): void
    {
        $list = self::wholesale($product->establishment_id, $price !== null);
        if (! $list) {
            return;
        }
        $row = ['price_list_id' => $list->id, 'product_id' => $product->id, 'product_unit_id' => null, 'category_id' => null];
        $price === null
            ? $list->items()->where($row)->where('min_quantity', '<=', 1)->delete()
            : $list->items()->updateOrCreate($row + ['min_quantity' => 1], ['price' => round($price, 2), 'adjust_pct' => null]);
        $product->unsetRelation('wholesaleItem');
    }

    public static function resolve(int $establishmentId, ?Party $party, int $branchId, ?int $chosenId = null): ?PriceList
    {
        $id = $chosenId ?: $party?->priceListId();
        if (! $id) {
            return null;
        }
        $list = PriceList::with('items')->where('establishment_id', $establishmentId)->find($id);

        return $list && $list->appliesTo($branchId) ? $list : null;
    }

    /** القوائم الفعّالة لفرع (لاختيارها يدويًا) */
    public static function available(int $establishmentId, int $branchId)
    {
        return PriceList::where('establishment_id', $establishmentId)->where('is_active', true)->orderBy('name')->get()
            ->filter(fn ($l) => $l->appliesTo($branchId))->values();
    }
}
