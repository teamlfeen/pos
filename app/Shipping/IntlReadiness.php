<?php

namespace App\Shipping;

use App\Models\OnlineOrder;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * جاهزية الصنف للشحن الدولي (TAS-3759): خمسة حقول، لكل منها 20%: رمز التنسيق الجمركي، والوزن، وبلد المنشأ،
 * والوصف بالعربية، والوصف بالإنجليزية. والمرشحات بتعبيرات SQL تعمل على MySQL وSQLite معًا.
 */
final class IntlReadiness
{
    /** الحقول بترتيب الأعمدة ← تسميتها */
    public const FIELDS = [
        'hs_code' => 'رمز التنسيق الجمركي',
        'weight' => 'الوزن',
        'origin_country' => 'بلد المنشأ',
        'description' => 'الوصف بالعربية',
        'description_en' => 'الوصف بالإنجليزية',
    ];

    /** الأصناف التي تُشحن: الجاهز من مورّد (ومنه ما يُحضَّر بمخزون) والأطقم، لا الخدمات ولا الرقمي ولا ما يُحضَّر عند البيع */
    public const TYPES = ['stock', 'bundle'];

    /** إجراءات سجل الصنف لكل مصدر تغيير (product_logs.action) */
    public const SOURCES = ['intl_row' => 'السطر', 'intl_bulk' => 'تعبئة جماعية', 'intl_import' => 'استيراد'];

    public const FILTERS = ['ready', 'incomplete'];

    public static function has(Product $p, string $field): bool
    {
        $v = $p->getAttribute($field);

        return $field === 'weight' ? (float) $v > 0 : trim((string) $v) !== '';
    }

    /** @return list<string> الحقول الناقصة */
    public static function missing(Product $p): array
    {
        return array_values(array_filter(array_keys(self::FIELDS), fn ($f) => ! self::has($p, $f)));
    }

    public static function percent(Product $p): int
    {
        return (count(self::FIELDS) - count(self::missing($p))) * 20;
    }

    /** تعبير SQL: 1 إن كان الحقل معبّأً */
    public static function filledSql(string $field, string $table = 'products'): string
    {
        abort_unless(isset(self::FIELDS[$field]), 500);
        $col = $table.'.'.$field;

        return $field === 'weight'
            ? "(CASE WHEN {$col} IS NOT NULL AND {$col} > 0 THEN 1 ELSE 0 END)"
            : "(CASE WHEN {$col} IS NOT NULL AND TRIM({$col}) <> '' THEN 1 ELSE 0 END)";
    }

    /** تعبير SQL: عدد الحقول المعبّأة (0 إلى 5) */
    public static function scoreSql(string $table = 'products'): string
    {
        return '('.implode(' + ', array_map(fn ($f) => self::filledSql($f, $table), array_keys(self::FIELDS))).')';
    }

    /** أصناف المنشأة التي تُشحن، بلا المتغيرات (يُعدَّل الصنف الأب، وتأخذ متغيراته بياناته) */
    public static function eligible(int $establishmentId): Builder
    {
        return Product::withTemplates()->where('products.establishment_id', $establishmentId)->whereNull('products.parent_id')
            ->whereIn('products.type', self::TYPES);
    }

    /** المرشح: ready = كل الحقول، incomplete = ناقص منها شيء، missing:<الحقل> = هذا الحقل ناقص */
    public static function filter(Builder $q, ?string $filter): Builder
    {
        $total = count(self::FIELDS);

        return match (true) {
            $filter === 'ready' => $q->whereRaw(self::scoreSql()." = {$total}"),
            $filter === 'incomplete' => $q->whereRaw(self::scoreSql()." < {$total}"),
            self::validFilter($filter) && str_starts_with((string) $filter, 'missing:') => $q->whereRaw(self::filledSql(substr($filter, 8)).' = 0'),
            default => $q,
        };
    }

    public static function validFilter(?string $filter): bool
    {
        return in_array($filter, self::FILTERS, true) || (str_starts_with((string) $filter, 'missing:') && isset(self::FIELDS[substr((string) $filter, 8)]));
    }

    /** عدد الأصناف الجاهزة من مجموعة (استعلام تجميعي واحد) @return array{total:int, ready:int} */
    public static function summary(int $establishmentId): array
    {
        $row = self::eligible($establishmentId)->reorder()->toBase()
            ->selectRaw('COUNT(*) AS total_count, SUM(CASE WHEN '.self::scoreSql().' = '.count(self::FIELDS).' THEN 1 ELSE 0 END) AS ready_count')->first();

        return ['total' => (int) ($row->total_count ?? 0), 'ready' => (int) ($row->ready_count ?? 0)];
    }

    /**
     * أصناف الطلب غير الجاهزة للشحن الدولي، لتحذير التاجر قبل البوليصة.
     * (الطلب لا يحفظ دولة الوصول اليوم، فالشحن محلي؛ تُستدعى حين تُضاف الدولة وتكون غير SA.)
     *
     * @return Collection<int, array{product: Product, percent: int, missing: list<string>}>
     */
    public static function notReadyFor(OnlineOrder $order): Collection
    {
        $order->loadMissing('items');
        $ids = $order->items->pluck('product_id')->filter()->unique();
        $products = Product::withTemplates()->whereIn('id', $ids)->with('parent')->get();

        return $products->map(function (Product $p) {
            // المتغير يأخذ رمز الصنف الأب وبلده ووصفه إن لم تكن له
            $src = $p->parent ?? $p;

            return ['product' => $p, 'percent' => self::percent($src), 'missing' => self::missing($src)];
        })->filter(fn ($r) => in_array($r['product']->type, self::TYPES, true) && $r['missing'] !== [])->values();
    }
}
