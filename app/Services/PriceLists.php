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

    /** رمز قائمة «سعر الأونلاين»: يبيع بها المتجر الإلكتروني، والصنف الذي ليس له سطر فيها يُباع بسعر المحل */
    public const ONLINE = 'ONLINE';

    public static function wholesale(int $establishmentId, bool $create = false): ?PriceList
    {
        return self::special($establishmentId, self::WHOLESALE, $create);
    }

    public static function online(int $establishmentId, bool $create = false): ?PriceList
    {
        return self::special($establishmentId, self::ONLINE, $create);
    }

    /** يحفظ سعر الجملة للصنف (فارغ = يحذفه، فيُباع بالسعر العادي حتى في قائمة الجملة) */
    public static function setWholesale(Product $product, ?float $price): void
    {
        self::setSpecial($product, self::WHOLESALE, $price);
        $product->unsetRelation('wholesaleItem');
    }

    /** يحفظ سعر الأونلاين للصنف (فارغ = يحذفه، فيُباع في المتجر الإلكتروني بسعر المحل) */
    public static function setOnline(Product $product, ?float $price): void
    {
        self::setSpecial($product, self::ONLINE, $price);
        $product->unsetRelation('onlineItem');
    }

    /** قائمة المتجر الإلكتروني: قائمة «سعر الأونلاين» إن كانت فعّالة لفرعه */
    public static function forStore(int $establishmentId, int $branchId): ?PriceList
    {
        $list = PriceList::with('items')->where('establishment_id', $establishmentId)->where('code', self::ONLINE)->first();

        return $list && $list->appliesTo($branchId) ? $list : null;
    }

    private static function special(int $establishmentId, string $code, bool $create): ?PriceList
    {
        $list = PriceList::where('establishment_id', $establishmentId)->where('code', $code)->first();
        if ($list || ! $create) {
            return $list;
        }

        return PriceList::create($code === self::ONLINE
            ? ['establishment_id' => $establishmentId, 'code' => $code, 'name' => __('سعر الأونلاين'), 'with_promotions' => true,
                'notes' => __('تُعبّأ من خانة «سعر الأونلاين» في نافذة الصنف ومن الاستيراد، ويبيع بها المتجر الإلكتروني.')]
            : ['establishment_id' => $establishmentId, 'code' => $code, 'name' => __('سعر الجملة'),
                'notes' => __('تُعبّأ من خانة «سعر الجملة» في نافذة الصنف ومن الاستيراد.')]);
    }

    private static function setSpecial(Product $product, string $code, ?float $price): void
    {
        $list = self::special($product->establishment_id, $code, $price !== null);
        if (! $list) {
            return;
        }
        $row = ['price_list_id' => $list->id, 'product_id' => $product->id, 'product_unit_id' => null, 'category_id' => null];
        $price === null
            ? $list->items()->where($row)->where('min_quantity', '<=', 1)->delete()
            : $list->items()->updateOrCreate($row + ['min_quantity' => 1], ['price' => round($price, 2), 'adjust_pct' => null]);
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
