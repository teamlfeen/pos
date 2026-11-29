<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Validation\ValidationException;

/**
 * إضافات الصنف: تتحقق من الخيارات المختارة لسطر (تتبع مجموعات الصنف، والحد الأدنى والأعلى لكل مجموعة)
 * وتُرجع نسخة السطر {id, group, name, price} وسعرها الإضافي. يحتاج الصنف علاقة modifierGroups محمّلة.
 */
class Modifiers
{
    /**
     * @param  array<int|string>|null  $ids  null = لم تُرسل خيارات (فاتورة من خارج نقطة البيع)، فلا يُفرض الحد الأدنى
     * @return list<array{id: int, group: string, name: string, price: float}>
     */
    public static function resolve(Product $product, ?array $ids): array
    {
        $strict = $ids !== null;
        $groups = $product->relationLoaded('modifierGroups') ? $product->modifierGroups : $product->modifierGroups()->get();
        $ids = array_values(array_unique(array_map('intval', $ids ?? [])));
        if ($groups->isEmpty()) {
            if ($ids) {
                throw ValidationException::withMessages(['items' => __('«:name» ليس له إضافات.', ['name' => $product->name])]);
            }

            return [];
        }
        $picked = [];
        $known = [];
        foreach ($groups as $g) {
            $chosen = $g->options->whereIn('id', $ids);
            $known = array_merge($known, $chosen->pluck('id')->all());
            if ($g->max_select && $chosen->count() > $g->max_select) {
                throw ValidationException::withMessages(['items' => $g->max_select === 1
                    ? __('«:group» في «:name»: اختر خيارًا واحدًا فقط.', ['group' => $g->name, 'name' => $product->name])
                    : __('«:group» في «:name»: :n خيارات على الأكثر.', ['group' => $g->name, 'name' => $product->name, 'n' => $g->max_select])]);
            }
            // الحد الأدنى يُفرض متى أُرسلت الخيارات (نقطة البيع ترسلها دائمًا للصنف ذي الإضافات)
            if ($strict && $chosen->count() < $g->min_select) {
                throw ValidationException::withMessages(['items' => __('اختر «:group» لـ«:name».', ['group' => $g->name, 'name' => $product->name])]);
            }
            foreach ($chosen as $o) {
                $picked[] = ['id' => $o->id, 'group' => $g->name, 'name' => $o->name, 'price' => round((float) $o->price, 2)];
            }
        }
        if (array_diff($ids, $known)) {
            throw ValidationException::withMessages(['items' => __('خيار غير متاح لـ«:name». حدّث الصفحة وأعد الاختيار.', ['name' => $product->name])]);
        }

        return $picked;
    }

    /** مجموع الزيادة على سعر الوحدة */
    public static function extra(array $picked): float
    {
        return round(array_sum(array_column($picked, 'price')), 2);
    }

    /** نص الخيارات تحت اسم الصنف: «كبير، + جبن إضافي» */
    public static function text(?array $picked): string
    {
        return implode(__('، '), array_map(fn ($m) => $m['name'], $picked ?? []));
    }
}
