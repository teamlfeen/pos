<?php

namespace App\Services;

use App\Models\Party;
use App\Models\PriceList;

/** اختيار قائمة الأسعار السارية: المحددة يدويًا، وإلا قائمة العميل أو مجموعته — بشرط أن تكون فعّالة للفرع والتاريخ */
class PriceLists
{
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
