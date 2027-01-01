<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Category;
use App\Models\Establishment;
use App\Models\Product;
use App\Models\ProductBranchPrice;
use App\Support\Addons;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * المنيو الإلكتروني لكل فرع (TAS-2947): منيو افتراضي للمنشأة (settings.menu_layout) يتبعه كل فرع بلا تخصيص،
 * وتخصيص للفرع (branches.menu_layout): أقسام ومنتجات مخفية، وترتيب الأقسام، وساعات الطلب من المنيو.
 * السعر الخاص بالفرع هو سعر الفرع نفسه (product_branch_prices) الذي تستعمله نقطة البيع.
 */
class BranchMenu
{
    /** أيام الأسبوع بترتيب Carbon (0 = الأحد) */
    public const DAYS = ['الأحد', 'الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت'];

    public const EMPTY = ['hidden_categories' => [], 'hidden_products' => [], 'order' => [], 'hours' => ['on' => false, 'from' => '08:00', 'to' => '23:00', 'days' => [0, 1, 2, 3, 4, 5, 6], 'periods' => [['from' => '08:00', 'to' => '23:00']]]];

    /** أقصى عدد فترات الدوام في اليوم (صباحية ومسائية…) */
    public const MAX_PERIODS = 4;

    /**
     * المنيو مفتوح للفرع: فرع مطعم (RestaurantOrders::branchOn)، أو فرع تجزئة بإضافة digital_menu (TAS-2970)،
     * وقناة «المنيو الإلكتروني» مفعّلة على الفرع (TAS-3866)
     */
    public static function enabled(Branch $branch): bool
    {
        return $branch->hasChannel('menu') && (RestaurantOrders::branchOn($branch) || self::retail($branch));
    }

    /** منيو التجزئة (بقالة، ميني ماركت، سوبرماركت): الطلب استلام أو توصيل فقط، ويصير طلبًا إلكترونيًا على متجر الفرع */
    public static function retail(Branch $branch): bool
    {
        return $branch->activity?->mode === 'retail' && Addons::on($branch->establishment, 'digital_menu');
    }

    /** المنيو الافتراضي للمنشأة */
    public static function defaults(Establishment $est): array
    {
        return self::clean((array) ($est->settings['menu_layout'] ?? []));
    }

    /** للفرع تخصيص خاص به (وإلا يتبع الافتراضي) */
    public static function custom(Branch $branch): bool
    {
        return is_array($branch->menu_layout);
    }

    /** الإعداد الفعلي للفرع: تخصيصه، وإلا الافتراضي */
    public static function for(Branch $branch): array
    {
        return self::custom($branch) ? self::clean($branch->menu_layout) : self::defaults($branch->establishment);
    }

    public static function clean(array $l): array
    {
        $ids = fn ($v) => array_values(array_unique(array_map('intval', array_filter((array) $v, fn ($x) => is_numeric($x) && (int) $x > 0))));
        $h = (array) ($l['hours'] ?? []);
        $time = fn ($v, $d) => is_string($v) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v) ? $v : $d;
        // الفترات (طلب حسن 08/12): [{from, to}] مرتبة بالبداية، وبلا فترات تُبنى فترة واحدة من from/to القديمين
        $periods = collect((array) ($h['periods'] ?? []))->map(fn ($p) => (array) $p)
            ->map(fn ($p) => ['from' => $time($p['from'] ?? $p[0] ?? null, null), 'to' => $time($p['to'] ?? $p[1] ?? null, null)])
            ->filter(fn ($p) => $p['from'] && $p['to'] && $p['from'] !== $p['to'])
            ->unique(fn ($p) => $p['from'].'-'.$p['to'])->sortBy('from')->take(self::MAX_PERIODS)->values()->all();
        $periods = $periods ?: [['from' => $time($h['from'] ?? null, self::EMPTY['hours']['from']), 'to' => $time($h['to'] ?? null, self::EMPTY['hours']['to'])]];

        return [
            'hidden_categories' => $ids($l['hidden_categories'] ?? []),
            'hidden_products' => $ids($l['hidden_products'] ?? []),
            'order' => $ids($l['order'] ?? []),
            'hours' => [
                'on' => (bool) ($h['on'] ?? false),
                'from' => $periods[0]['from'],
                'to' => $periods[0]['to'],
                'days' => array_values(array_unique(array_map('intval', array_filter((array) ($h['days'] ?? self::EMPTY['hours']['days']), fn ($d) => is_numeric($d) && $d >= 0 && $d <= 6)))),
                'periods' => $periods,
            ],
        ];
    }

    /** يحفظ الإعداد للفرع، أو للمنيو الافتراضي حين $branch = null. $follow = يعود الفرع إلى الافتراضي */
    public static function save(Establishment $est, ?Branch $branch, array $layout, bool $follow = false): void
    {
        $layout = self::clean($layout);
        if ($branch) {
            $branch->forceFill(['menu_layout' => $follow ? null : $layout])->save();

            return;
        }
        $s = (array) $est->settings;
        $s['menu_layout'] = $layout;
        $est->forceFill(['settings' => $s])->save();
    }

    /** أسعار الفرع للوحدة الأساسية: [product_id => price|null]؛ null أو '' يحذف السعر الخاص فيعود الصنف إلى سعره العام */
    public static function savePrices(Branch $branch, array $prices): void
    {
        $valid = Product::query()->where('establishment_id', $branch->establishment_id)->whereIn('id', array_map('intval', array_keys($prices)))->pluck('id')->all();
        foreach ($prices as $pid => $price) {
            if (! in_array((int) $pid, $valid, true)) {
                continue;
            }
            $where = ['product_id' => (int) $pid, 'branch_id' => $branch->id, 'product_unit_id' => null];
            if ($price === null || $price === '') {
                ProductBranchPrice::query()->where($where)->delete();
            } else {
                ProductBranchPrice::query()->updateOrCreate($where, ['price' => round((float) $price, 2)]);
                // سعر الفرع لا يُقرأ إلا لصنف «يختلف سعره بين الفروع» (Product::salePrice)، فيُفعَّل هنا ليظهر في المنيو ونقطة البيع (مراجعة TAS-2947)
                Product::query()->whereKey((int) $pid)->where('branch_pricing', false)->update(['branch_pricing' => true]);
            }
        }
    }

    /** يطبق الإعداد على أقسام المنيو (من TableRequests::menu): يحذف المخفي ويرتب الأقسام، والقسم «أخرى» آخرًا */
    public static function apply(array $menu, array $layout): array
    {
        $hiddenP = array_flip($layout['hidden_products']);
        $hiddenC = array_flip($layout['hidden_categories']);
        $out = [];
        foreach ($menu as $c) {
            if ($c['id'] !== null && isset($hiddenC[$c['id']])) {
                continue;
            }
            $c['items'] = array_values(array_filter($c['items'], fn ($p) => ! isset($hiddenP[$p['id']])));
            if ($c['items']) {
                $out[] = $c;
            }
        }
        $rank = array_flip($layout['order']);
        $pos = array_flip(array_keys($out));
        uksort($out, fn ($a, $b) => [$out[$a]['id'] === null ? 1 : 0, $rank[$out[$a]['id']] ?? PHP_INT_MAX, $pos[$a]] <=> [$out[$b]['id'] === null ? 1 : 0, $rank[$out[$b]['id']] ?? PHP_INT_MAX, $pos[$b]]);

        return array_values($out);
    }

    /** يرفض صنفًا مخفيًا في الفرع (بنفسه أو بقسمه) */
    public static function assertVisible(Branch $branch, Product $p, ?array $layout = null): void
    {
        $layout ??= self::for($branch);
        // بأقسامه كلها (TAS-3751): الصنف الظاهر في قسم إضافي غير مخفي يبقى متاحًا
        $cats = $p->allCategoryIds();
        if (in_array($p->id, $layout['hidden_products'], true) || ($cats && ! array_diff($cats, $layout['hidden_categories']))) {
            throw ValidationException::withMessages(['items' => __('«:name» غير متاح في هذا الفرع. احذفه من السلة.', ['name' => $p->name])]);
        }
    }

    /** الطلب من المنيو متاح الآن حسب الساعات (بلا ساعات = متاح دائمًا). الفترة قد تتجاوز منتصف الليل */
    public static function openNow(Branch $branch, ?Carbon $now = null): bool
    {
        $h = self::for($branch)['hours'];
        if (! $h['on']) {
            return true;
        }
        $now = ($now ?? now())->copy()->tz(config('app.display_timezone'));
        $t = $now->format('H:i');
        $today = in_array($now->dayOfWeek, $h['days'], true);
        foreach ($h['periods'] as $p) {
            $in = $p['from'] <= $p['to']
                ? $today && $t >= $p['from'] && $t < $p['to']
                // بعد منتصف الليل تُحسب الفترة لليوم السابق
                : ($t >= $p['from'] ? $today : ($t < $p['to'] && in_array(($now->dayOfWeek + 6) % 7, $h['days'], true)));
            if ($in) {
                return true;
            }
        }

        return false;
    }

    /** قواعد تحقق ساعات الدوام: periods[] {from, to}، ومن وإلى القديمان لفترة واحدة. $p بادئة الحقول (مثل «hours.») */
    public static function hoursRules(string $p = ''): array
    {
        return [
            $p.'on' => ['nullable', 'boolean'],
            $p.'from' => ['nullable', 'date_format:H:i'], $p.'to' => ['nullable', 'date_format:H:i', 'different:'.$p.'from'],
            $p.'periods' => ['nullable', 'array', 'max:'.self::MAX_PERIODS],
            $p.'periods.*.from' => ['required', 'date_format:H:i'], $p.'periods.*.to' => ['required', 'date_format:H:i', 'different:'.$p.'periods.*.from'],
            $p.'days' => ['required_if:'.$p.'on,1', 'nullable', 'array'], $p.'days.*' => ['integer', 'between:0,6'],
        ];
    }

    public static function hoursAttributes(string $p = ''): array
    {
        return [$p.'from' => __('من'), $p.'to' => __('إلى'), $p.'periods' => __('فترات الدوام'), $p.'periods.*.from' => __('من'), $p.'periods.*.to' => __('إلى')];
    }

    /** الساعات من مدخلات تحققت بـ hoursRules؛ بلا فترات ولا من/إلى تبقى فترات $current. الفترات المتداخلة خطأ تحقق على {$key}periods */
    public static function hoursInput(array $h, array $current, string $key = ''): array
    {
        $periods = array_values(array_map(fn ($x) => ['from' => $x['from'], 'to' => $x['to']], (array) ($h['periods'] ?? [])));
        if (! $periods && ! empty($h['from']) && ! empty($h['to'])) {
            $periods = [['from' => $h['from'], 'to' => $h['to']]];
        }
        $periods = $periods ?: $current['periods'];
        if ($error = self::periodsError($periods)) {
            throw ValidationException::withMessages([$key.'periods' => $error]);
        }

        return ['on' => (bool) ($h['on'] ?? false), 'days' => array_map('intval', (array) ($h['days'] ?? $current['days'])), 'periods' => $periods, 'from' => $periods[0]['from'], 'to' => $periods[0]['to']];
    }

    /** خطأ الفترات المتداخلة (بالدقائق، والفترة التي تتجاوز منتصف الليل تمتد إلى اليوم التالي) أو null */
    public static function periodsError(array $periods): ?string
    {
        $min = fn ($t) => (int) substr($t, 0, 2) * 60 + (int) substr($t, 3, 2);
        $spans = collect($periods)->map(fn ($p) => [$min($p['from']), $min($p['to']) <= $min($p['from']) ? $min($p['to']) + 1440 : $min($p['to'])])->sortBy(0)->values();
        foreach ($spans as $i => [$a, $b]) {
            $next = $spans[$i + 1] ?? null;
            if (($next && $next[0] < $b) || (! $next && $i > 0 && $b > $spans[0][0] + 1440)) {
                return __('فترات الدوام متداخلة. اجعل كل فترة تبدأ بعد نهاية التي قبلها.');
            }
        }

        return null;
    }

    public static function assertOpen(Branch $branch): void
    {
        if (! self::openNow($branch)) {
            throw ValidationException::withMessages(['items' => __('الطلب من المنيو متاح :hours. يمكنك تصفح القائمة الآن.', ['hours' => self::hoursText($branch)])]);
        }
    }

    /** «من 08:00 إلى 12:00 ومن 16:00 إلى 23:00، الأحد، الاثنين» */
    public static function hoursText(Branch $branch): string
    {
        $h = self::for($branch)['hours'];
        $days = count($h['days']) === 7 ? __('كل يوم') : implode(__('، '), array_map(fn ($d) => __(self::DAYS[$d]), $h['days']));
        // كل فترة لا تنقسم على سطرين (مسافة غير قابلة للكسر)، والسطر ينكسر بين الفترات
        $periods = implode(__(' و'), array_map(fn ($p) => str_replace(' ', "\u{00A0}", lcfirst(__('من :from إلى :to', $p))), $h['periods']));

        return __(':periods، :days', ['periods' => $periods, 'days' => $days]);
    }

    /** فروع المنشأة التي لها منيو (نشاطها مطعم)، للتبديل بينها في الصفحة العامة */
    public static function siblings(Branch $branch): array
    {
        return Branch::query()->with('activity:id,mode')->where(['establishment_id' => $branch->establishment_id, 'is_active' => true])->orderBy('name')->get()
            ->filter(fn ($b) => $b->activity?->mode === 'restaurant')
            // نافذة اختيار الفرع (TAS-3958): العنوان، والحالة الآن، والاتجاهات، والموقع لترتيبها بالأقرب إلى العميل (السحابي بلا موقع ظاهر)
            ->map(fn ($b) => ['id' => $b->id, 'name' => __($b->name), 'url' => $b->menuUrl(), 'current' => $b->id === $branch->id,
                'address' => Branch::addressLine($b->sellerAddress()) ?: null, 'map' => $b->directionsUrl(), 'open' => self::for($b)['hours']['on'] ? self::openNow($b) : null,
                'lat' => $b->isCloud() || $b->lat === null ? null : (float) $b->lat, 'lng' => $b->isCloud() || $b->lng === null ? null : (float) $b->lng])->values()->all();
    }

    /** أقسام المنشأة ومنتجات كل قسم لمحرر المنيو، بسعر الفرع (أو السعر العام في الافتراضي) */
    public static function editor(Establishment $est, ?Branch $branch): array
    {
        $cats = Category::query()->where('establishment_id', $est->id)->orderBy('sort')->orderBy('name')->get(['id', 'name']);
        $products = Product::with('branchPrices')->where(['establishment_id' => $est->id, 'is_active' => true, 'is_sellable' => true])->orderBy('name')
            ->get(['id', 'name', 'category_id', 'price', 'parent_id']);
        // الصنف تحت كل أقسامه (TAS-3751)
        $extras = Product::extraCategoryMap($products);
        $byCat = collect();
        foreach ($products as $p) {
            foreach (array_values(array_filter($p->allCategoryIds($extras[$p->id] ?? []), fn ($c) => $cats->contains('id', $c))) ?: [0] as $c) {
                $byCat[$c] = ($byCat[$c] ?? collect())->push($p);
            }
        }
        $rows = $cats->filter(fn ($c) => isset($byCat[$c->id]))->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'products' => $byCat[$c->id]])->values()->all();
        if (isset($byCat[0])) {
            $rows[] = ['id' => null, 'name' => __('أخرى'), 'products' => $byCat[0]];
        }

        return array_map(fn ($r) => array_merge($r, ['products' => $r['products']->map(fn ($p) => [
            'id' => $p->id, 'name' => $p->name, 'price' => (float) $p->price,
            'branch_price' => $branch ? $p->branchPrices->first(fn ($bp) => (int) $bp->branch_id === $branch->id && $bp->product_unit_id === null)?->price : null,
        ])->all()]), $rows);
    }
}
