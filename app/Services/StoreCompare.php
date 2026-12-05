<?php

namespace App\Services;

use App\Models\Category;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Support\RichText;
use App\Support\Vehicles;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * مقارنة المنتجات في المتجر (TAS-2936): يفعّلها التاجر لأقسام يختارها (السيارات، الجوالات…)، لا لكل المنتجات.
 * المنتج يُقارن بما في أول قسم مفعّل من مساره (من الجذر)، فمنتجات القسم وفروعه تُقارن معًا وحدها.
 * الحقول: صفوف عامة يختارها التاجر، ومواصفات المنتج المكتوبة، ومواصفات السيارات المعلّمة «للمقارنة» في قالبها ومزاياها.
 * ومعها «شوهدت مؤخرًا» على جهاز العميل.
 */
class StoreCompare
{
    /** أقصى عدد منتجات في المقارنة */
    public const MAX = 4;

    /** صفوف المقارنة التي يختارها التاجر */
    public const FIELDS = ['price' => 'السعر', 'rating' => 'التقييم', 'brand' => 'الماركة', 'stock' => 'التوفر', 'options' => 'الخيارات (الألوان والمقاسات…)',
        'specs' => 'المواصفات المكتوبة في المنتج', 'warranty' => 'الضمان', 'vehicle' => 'مواصفات السيارات المعلّمة «للمقارنة» في قالبها', 'features' => 'مزايا السيارات',
        'sku' => 'رمز المنتج', 'desc' => 'الوصف المختصر'];

    public const FIELDS_OFF = ['sku', 'desc'];

    /** عدد المنتجات في «شوهدت مؤخرًا» */
    public const RECENT_COUNTS = [4, 6, 8, 12];

    public static function settings(OnlineStore $store): array
    {
        $s = (array) ($store->compare_settings ?? []);
        $f = (array) ($s['fields'] ?? []);

        return [
            'on' => (bool) ($s['on'] ?? false),
            'cats' => array_values(array_unique(array_filter(array_map('strval', (array) ($s['cats'] ?? [])), 'strlen'))),
            'fields' => collect(self::FIELDS)->map(fn ($_, $k) => (bool) ($f[$k] ?? ! in_array($k, self::FIELDS_OFF, true)))->all(),
            'diff' => (bool) ($s['diff'] ?? false), // تُفتح الصفحة على «الفروق فقط»
            'recent' => (bool) ($s['recent'] ?? false),
            'recent_count' => in_array((int) ($s['recent_count'] ?? 0), self::RECENT_COUNTS, true) ? (int) $s['recent_count'] : 8,
        ];
    }

    /** يطبّع ما يرسله التاجر أو المساعد ويدمجه في الحالي، والأقسام من المنشأة نفسها فقط (معرّفات عامة) */
    public static function clean(OnlineStore $store, array $in): array
    {
        $cur = self::settings($store);
        if (array_key_exists('cats', $in)) {
            $valid = Category::where('establishment_id', $store->establishment_id)->whereIn('public_id', array_map('strval', (array) $in['cats']))->pluck('public_id')->all();
            $cur['cats'] = array_values(array_intersect(array_map('strval', (array) $in['cats']), $valid));
        }
        foreach (['on', 'diff', 'recent'] as $k) {
            if (array_key_exists($k, $in)) {
                $cur[$k] = (bool) $in[$k];
            }
        }
        if (isset($in['recent_count']) && in_array((int) $in['recent_count'], self::RECENT_COUNTS, true)) {
            $cur['recent_count'] = (int) $in['recent_count'];
        }
        foreach ((array) ($in['fields'] ?? []) as $k => $v) {
            if (isset(self::FIELDS[$k])) {
                $cur['fields'][$k] = (bool) $v;
            }
        }

        return $cur;
    }

    /** مجموعة المقارنة: أول قسم مفعّل في مسار المنتج من الجذر، وnull = المنتج لا يُقارن */
    public static function group(?array $set, array $cats): ?string
    {
        if (! $set || ! $set['on'] || ! $set['cats']) {
            return null;
        }
        foreach ($cats as $c) {
            if (in_array($c, $set['cats'], true)) {
                return $c;
            }
        }

        return null;
    }

    /**
     * جدول المقارنة: [{title, rows: [{label, vals: [نص أو true/false أو null لكل عمود], diff, kind}]}].
     * $cols بطاقات المنتجات (tiles) بالترتيب، و$models المنتجات الأصلية بمعرّفها العام. الصف الفارغ في كل الأعمدة يسقط.
     */
    public static function table(OnlineStore $store, array $set, Collection $cols, Collection $models, string $cur): array
    {
        $f = $set['fields'];
        $est = $store->establishment;
        $m = fn (array $t) => $models[$t['pid']] ?? null;
        $money = fn ($v) => number_format((float) $v, 2);
        $sections = [];

        $general = [];
        if ($f['price']) {
            $general[] = self::row(__('السعر'), $cols->map(fn ($t) => ($t['price_max'] > $t['price'] ? __('يبدأ من').' ' : '').$money($t['offer'] ?? $t['price']).' '.$cur));
        }
        $cars = $f['vehicle'] || $f['features'] ? $cols->map(fn ($t) => ($p = $m($t)) && Vehicles::isVehicle($p) ? Vehicles::sheet($est, $p) : null) : collect();
        if ($cars->filter()->isNotEmpty()) {
            $general[] = self::row(__('الحالة'), $cars->map(fn ($s) => $s ? __(Vehicles::CONDITIONS[$s['condition']] ?? '') ?: null : null));
        }
        if ($f['rating']) {
            $general[] = self::row(__('التقييم'), $cols->map(fn ($t) => ($t['rating_count'] ?? 0) > 0 ? number_format((float) $t['rating_avg'], 1).' / 5 ('.trans_choice('{1} تقييم واحد|{2} تقييمان|[3,10] :count تقييمات|[11,*] :count تقييمًا', $t['rating_count']).')' : null));
        }
        if ($f['brand']) {
            $general[] = self::row(__('الماركة'), $cols->map(fn ($t) => $t['brand'] ?: null));
        }
        if ($f['stock']) {
            $general[] = self::row(__('التوفر'), $cols->map(fn ($t) => match (true) {
                $t['stock'] === null => __('متوفر'), $t['stock'] <= 0 => __('نفدت الكمية'), $t['stock'] <= 5 => __('كمية محدودة'), default => __('متوفر'),
            }));
        }
        if ($f['options']) {
            $names = $cols->flatMap(fn ($t) => array_keys($t['opts'] ?? []))->unique()->values();
            foreach ($names as $name) {
                // بترتيب المتغيرات في قالبها (المقاسات بترتيبها القياسي)
                $general[] = self::row((string) $name, $cols->map(fn ($t) => isset($t['opts'][$name])
                    ? collect($t['variants'] ?? [])->pluck('vals.'.$name)->filter(fn ($v) => $v !== null && $v !== '')->merge($t['opts'][$name])->unique()->implode('، ') : null));
            }
        }
        if ($f['warranty']) {
            $general[] = self::row(__('الضمان'), $cols->map(fn ($t) => ($p = $m($t)) && $p->warranty_months ? trans_choice('{1} شهر|{2} شهران|[3,10] :count أشهر|[11,*] :count شهرًا', $p->warranty_months) : null));
        }
        if ($f['sku']) {
            $general[] = self::row(__('رمز المنتج'), $cols->map(fn ($t) => $m($t)?->sku ?: null));
        }
        if ($f['desc']) {
            $general[] = self::row(__('الوصف'), $cols->map(fn ($t) => ($d = trim(RichText::plain((string) $m($t)?->descriptionLabel()))) !== '' ? Str::limit($d, 160) : null), false);
        }
        $sections[] = ['title' => __('نظرة عامة'), 'rows' => $general];

        // مواصفات السيارات: الحقول المعلّمة «للمقارنة» بترتيب مجموعات القالب
        if ($f['vehicle'] && $cars->filter()->isNotEmpty()) {
            $fields = Vehicles::fields($est);
            $vals = $cars->map(fn ($s) => $s ? collect($s['groups'])->flatMap(fn ($g) => collect($g['rows'])->mapWithKeys(fn ($r) => [$r['key'] => $r['value']]))->all() : []);
            foreach (Vehicles::settings($est)['groups'] as $g) {
                if ($g['hidden']) {
                    continue;
                }
                $rows = [];
                foreach ($g['fields'] as $fd) {
                    if (! $fd['hidden'] && ($fields[$fd['key']]['compare'] ?? false)) {
                        $rows[] = self::row(Vehicles::label($fd), $vals->map(fn ($v) => $v[$fd['key']] ?? null));
                    }
                }
                $sections[] = ['title' => Vehicles::label($g), 'rows' => $rows];
            }
        }

        // مزايا السيارات: كل ميزة في أي سيارة، وعلامة لمن فيها
        if ($f['features'] && $cars->filter()->isNotEmpty()) {
            $byGroup = [];
            foreach ($cars as $i => $s) {
                foreach ($s['features'] ?? [] as $g) {
                    $byGroup[$g['key']]['label'] = $g['label'];
                    foreach ($g['items'] as $it) {
                        $byGroup[$g['key']]['items'][$it['key']]['label'] = $it['label'];
                        $byGroup[$g['key']]['items'][$it['key']]['on'][$i] = $it['on'];
                    }
                }
            }
            foreach ($byGroup as $g) {
                $rows = [];
                foreach ($g['items'] ?? [] as $it) {
                    if (in_array(true, $it['on'], true)) {
                        $rows[] = self::row($it['label'], $cars->keys()->map(fn ($i) => $cars[$i] ? (bool) ($it['on'][$i] ?? false) : null), true, 'bool');
                    }
                }
                $sections[] = ['title' => $g['label'], 'rows' => $rows];
            }
        }

        // المواصفات المكتوبة في المنتج: كل العناوين بترتيب ظهورها
        if ($f['specs']) {
            $specs = $cols->map(fn ($t) => Product::localizedSpecs($m($t)?->specs ?: []));
            $labels = $specs->flatMap(fn ($s) => array_keys($s))->unique()->values();
            $sections[] = ['title' => __('المواصفات'), 'rows' => $labels->map(fn ($l) => self::row((string) $l, $specs->map(fn ($s) => $s[$l] ?? null)))->all()];
        }

        return array_values(array_filter(array_map(fn ($s) => ['title' => $s['title'], 'rows' => array_values(array_filter($s['rows']))], $sections), fn ($s) => $s['rows']));
    }

    /** صف: null حين يخلو في كل الأعمدة. diff = تختلف قيمه (والفارغ قيمة مختلفة) */
    private static function row(string $label, Collection $vals, bool $diff = true, string $kind = 'text'): ?array
    {
        $vals = $vals->values();
        if ($vals->every(fn ($v) => $v === null || $v === '')) {
            return null;
        }
        $norm = $vals->map(fn ($v) => is_bool($v) ? ($v ? '1' : '0') : mb_strtolower(trim((string) $v)));

        return ['label' => $label, 'vals' => $vals->all(), 'diff' => $diff && $vals->count() > 1 && $norm->unique()->count() > 1, 'kind' => $kind];
    }
}
