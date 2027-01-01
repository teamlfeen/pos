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
     * @param  array<int|string>|null  $ids  null = لم تُرسل خيارات (فاتورة من خارج نقطة البيع)، فلا يُفرض الحد الأدنى.
     *                                       في مجموعة allow_qty يتكرر رقم الخيار بعدد مرات اختياره (TAS-3640)، وفي غيرها يُحسب مرة واحدة
     * @return list<array{id: int, group: string, name: string, price: float, qty?: int, product_id?: int, quantity?: float, cost?: float}>
     *                                                                                                                                      سطر الخيار المكرر: السعر والكمية والتكلفة للعدد كله، وqty عدده
     */
    public static function resolve(Product $product, ?array $ids): array
    {
        $strict = $ids !== null;
        $groups = $product->relationLoaded('modifierGroups') ? $product->modifierGroups : $product->modifierGroups()->get();
        $counts = array_count_values(array_map('intval', $ids ?? []));
        $ids = array_keys($counts);
        if ($groups->isEmpty()) {
            if ($ids) {
                throw ValidationException::withMessages(['items' => __('«:name» ليس له إضافات.', ['name' => $product->name])]);
            }

            return [];
        }
        $picked = [];
        $known = [];
        foreach ($groups as $g) {
            $chosen = $g->options->reject->isOut()->whereIn('id', $ids); // خيار صنف موقوف لا يُباع (TAS-3647)
            $known = array_merge($known, $chosen->pluck('id')->all());
            $qty = fn ($o) => $g->allow_qty ? $counts[$o->id] : 1;
            // في التكرار الحدّان على مجموع الكميات (6 حبات بالضبط)، ولكل خيار حد اختياري
            $n = $chosen->sum($qty);
            foreach ($g->allow_qty ? $chosen : [] as $o) {
                if ($o->max_qty && $counts[$o->id] > $o->max_qty) {
                    throw ValidationException::withMessages(['items' => __('«:option» في «:name»: :n على الأكثر.', ['option' => $o->name, 'name' => $product->name, 'n' => $o->max_qty])]);
                }
            }
            if ($g->max_select && $n > $g->max_select) {
                throw ValidationException::withMessages(['items' => $g->max_select === 1
                    ? __('«:group» في «:name»: اختر خيارًا واحدًا فقط.', ['group' => $g->name, 'name' => $product->name])
                    : __('«:group» في «:name»: :n خيارات على الأكثر.', ['group' => $g->name, 'name' => $product->name, 'n' => $g->max_select])]);
            }
            // الحد الأدنى يُفرض متى أُرسلت الخيارات (نقطة البيع ترسلها دائمًا للصنف ذي الإضافات)
            if ($strict && $n < $g->min_select) {
                throw ValidationException::withMessages(['items' => $g->allow_qty && $g->min_select > 1
                    ? __('«:group» في «:name»: اختر :min (اخترت :n).', ['group' => $g->name, 'name' => $product->name, 'min' => $g->min_select, 'n' => $n])
                    : __('اختر «:group» لـ«:name».', ['group' => $g->name, 'name' => $product->name])]);
            }
            foreach ($chosen as $o) {
                $q = $qty($o);
                $row = ['id' => $o->id, 'group' => $g->name, 'name' => $o->name, 'price' => round((float) $o->price * $q, 2)] + ($q > 1 ? ['qty' => $q] : []);
                // خيار يحل محل خامة في وصفة الصنف (TAS-3963): الأصلية لا تُخصم، والبديلة بكميتها في الوصفة ما لم تُحدد للخيار كمية،
                // والتكلفة صافية (البديلة ناقص الأصلية) فتبقى تكلفة السطر صحيحة
                $swap = $o->replaces_id ? $product->components->firstWhere('id', $o->replaces_id) : null;
                $use = (float) $o->quantity ?: ($swap ? (float) $swap->pivot->quantity : 0);
                if ($o->product_id && $use > 0 && $o->product?->isStocked()) {
                    $row += ['product_id' => $o->product_id, 'quantity' => $use * $q, 'cost' => round((float) $o->product->cost * $use * $q, 4)];
                }
                if ($swap && (float) $swap->pivot->quantity > 0) {
                    $row['replaces'] = (int) $swap->id;
                    $row['cost'] = round(($row['cost'] ?? 0) - (float) $swap->cost * (float) $swap->pivot->quantity, 4);
                }
                $picked[] = $row;
            }
        }
        if (array_diff($ids, $known)) {
            throw ValidationException::withMessages(['items' => __('خيار غير متاح لـ«:name». حدّث الصفحة وأعد الاختيار.', ['name' => $product->name])]);
        }

        return $picked;
    }

    /** أرقام الخيارات من النسخة، والمكرر بعدده، لإعادة التحقق أو مقارنة السطور */
    public static function ids(?array $picked): array
    {
        $ids = [];
        foreach ($picked ?? [] as $m) {
            if (isset($m['id'])) {
                array_push($ids, ...array_fill(0, max(1, (int) ($m['qty'] ?? 1)), (int) $m['id']));
            }
        }

        return $ids;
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

    /** خامات الوصفة التي حلت محلها الخيارات المختارة، فلا تُخصم عند البيع (TAS-3963) @return list<int> */
    public static function replaced(?array $picked): array
    {
        return array_values(array_unique(array_map('intval', array_filter(array_column($picked ?? [], 'replaces')))));
    }

    /** نص الخيارات تحت اسم الصنف: «كبير، + جبن إضافي»، والمكرر بعدده «ماربل ×3» */
    public static function text(?array $picked): string
    {
        // سطر «طلب مستعجل» من نموذج الطلب (TAS-2924) نصه ثابت فيُترجم عند العرض
        return implode(__('، '), array_map(fn ($m) => (($m['form'] ?? null) === 'rush' ? __($m['name']) : $m['name']).(($m['qty'] ?? 1) > 1 ? ' ×'.$m['qty'] : ''), $picked ?? []));
    }
}
