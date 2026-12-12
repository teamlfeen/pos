<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Validation\ValidationException;

/**
 * إضافات الصنف: تتحقق من الخيارات المختارة لسطر (تتبع مجموعات الصنف، والحد الأدنى والأعلى لكل مجموعة)
 * وتُرجع نسخة السطر {id, group, name, price} وسعرها الإضافي. يحتاج الصنف علاقة modifierGroups محمّلة.
 * والخيار المربوط بمكوّن مخزني يحمل في النسخة {product_id, quantity, cost}: الكمية والتكلفة لكل وحدة مبيعة،
 * فيُخصم المكوّن عند البيع ويرجع بالمرتجع حسب النسخة لا حسب الإعداد الحالي.
 */
class Modifiers
{
    /**
     * @param  array<int|string>|null  $ids  null = لم تُرسل خيارات (فاتورة من خارج نقطة البيع)، فلا يُفرض الحد الأدنى
     * @return list<array{id: int, group: string, name: string, price: float, product_id?: int, quantity?: float, cost?: float}>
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
                $row = ['id' => $o->id, 'group' => $g->name, 'name' => $o->name, 'price' => round((float) $o->price, 2)];
                if ($o->product_id && (float) $o->quantity > 0 && $o->product?->isStocked()) {
                    $row += ['product_id' => $o->product_id, 'quantity' => (float) $o->quantity, 'cost' => round((float) $o->product->cost * (float) $o->quantity, 4)];
                }
                $picked[] = $row;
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

    /** تكلفة مكونات الخيارات لكل وحدة مبيعة (تُضاف إلى تكلفة السطر) */
    public static function cost(?array $picked): float
    {
        return round(array_sum(array_map(fn ($m) => (float) ($m['cost'] ?? 0), $picked ?? [])), 4);
    }

    /**
     * المكونات المخزنية للخيارات: [product_id => الكمية لكل وحدة مبيعة] (الخياران على المكوّن نفسه يُجمعان)
     *
     * @return array<int, float>
     */
    public static function parts(?array $picked): array
    {
        $parts = [];
        foreach ($picked ?? [] as $m) {
            if (! empty($m['product_id']) && (float) ($m['quantity'] ?? 0) > 0) {
                $parts[(int) $m['product_id']] = ($parts[(int) $m['product_id']] ?? 0) + (float) $m['quantity'];
            }
        }

        return $parts;
    }

    /** نص الخيارات تحت اسم الصنف: «كبير، + جبن إضافي» */
    public static function text(?array $picked): string
    {
        // سطر «طلب مستعجل» من نموذج الطلب (TAS-2924) نصه ثابت فيُترجم عند العرض
        return implode(__('، '), array_map(fn ($m) => ($m['form'] ?? null) === 'rush' ? __($m['name']) : $m['name'], $picked ?? []));
    }
}
