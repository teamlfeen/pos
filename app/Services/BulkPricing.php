<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * تعديل الأسعار جماعيًا (TAS-3758، مثل «تعديل الأسعار» في سلة وأفضل منه):
 * حساب القيمة الجديدة لحقل سعر بزيادة أو تخفيض أو قيمة ثابتة، بمبلغ أو نسبة وتقريب اختياري،
 * ثم حفظ ما تغيّر من الجدول في معاملة واحدة، ولا يقل أقل سعر عن سعر البيع.
 */
class BulkPricing
{
    /** الحقول التي تُعدَّل ← تسميتها */
    public const FIELDS = ['price' => 'سعر البيع', 'min_price' => 'أقل سعر', 'cost' => 'التكلفة'];

    public const OPS = ['increase' => 'زيادة', 'decrease' => 'تخفيض', 'set' => 'قيمة ثابتة'];

    public const ROUNDING = ['none' => 'بلا تقريب', 'whole' => 'أقرب ريال', 'half' => 'أقرب نصف ريال', '95' => 'ينتهي بـ .95'];

    /** القيمة الجديدة: لا تقل عن صفر، والنسبة لا تصلح للقيمة الثابتة */
    public static function next(float $old, string $op, string $unit, float $value, string $round = 'none'): float
    {
        $delta = $unit === 'percent' ? $old * $value / 100 : $value;
        $v = match ($op) {
            'increase' => $old + $delta,
            'decrease' => $old - $delta,
            default => $value,
        };
        $v = max(0, $v);

        return round(match ($round) {
            'whole' => round($v),
            'half' => round($v * 2) / 2,
            // 12.30 ← 12.95، و0.40 ← 0.95 (لا ينزل السعر عن قيمته بأكثر من ريال)
            '95' => $v <= 0 ? 0 : floor($v) + 0.95,
            default => $v,
        }, 2);
    }

    /**
     * يحفظ صفوف الجدول: [public_id => [field => value]]، والحقل الفارغ في أقل سعر = بلا حد.
     * يُرجع عدد الأصناف التي تغيّرت، ويرفض الصف الذي يصير فيه أقل سعر فوق سعر البيع.
     */
    public static function save(int $establishmentId, array $rows, bool $canCost): int
    {
        $fields = $canCost ? array_keys(self::FIELDS) : ['price', 'min_price'];
        /** @var Collection<string, Product> $products */
        $products = Product::withTemplates()->where('establishment_id', $establishmentId)
            ->whereIn('public_id', array_keys($rows))->get()->keyBy('public_id');

        $errors = [];
        $changes = [];
        foreach ($rows as $pid => $row) {
            $p = $products->get($pid);
            if (! $p) {
                continue;
            }
            $new = [];
            foreach ($fields as $f) {
                if (! array_key_exists($f, $row)) {
                    continue;
                }
                $v = $row[$f] === null || $row[$f] === '' ? null : round((float) $row[$f], $f === 'cost' ? 4 : 2);
                if ($f !== 'min_price' && $v === null) {
                    continue;
                }
                $old = $p->getAttribute($f) === null ? null : (float) $p->getAttribute($f);
                if ($old !== $v) {
                    $new[$f] = $v;
                }
            }
            if (! $new) {
                continue;
            }
            $price = $new['price'] ?? (float) $p->price;
            $min = array_key_exists('min_price', $new) ? $new['min_price'] : ($p->min_price === null ? null : (float) $p->min_price);
            if ($min !== null && $min > $price) {
                $errors["rows.$pid.min_price"] = __('«:name»: أقل سعر بيع يجب ألا يتجاوز سعر البيع.', ['name' => $p->name]);

                continue;
            }
            $changes[] = [$p, $new];
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        Product::$logAction = 'bulk';
        try {
            DB::transaction(function () use ($changes) {
                foreach ($changes as [$p, $new]) {
                    $p->update($new);
                }
            });
        } finally {
            Product::$logAction = 'updated';
        }

        return count($changes);
    }
}
