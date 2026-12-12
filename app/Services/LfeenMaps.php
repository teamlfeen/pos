<?php

namespace App\Services;

use App\Models\Establishment;
use App\Support\ActivityCatalog;
use App\Support\Locales;
use Illuminate\Support\Facades\Cache;

/**
 * خرائط لفين (TAS-3206): جذر maps.lfeen.com خريطة لكل فروع المنشآت التي نشرت صفحة فروعها (TAS-3204)،
 * مع بحث وفلاتر (المدينة، ونوع النشاط، ومفتوح الآن، والأقرب). يظهر ما تعرضه المنشأة للجمهور فقط:
 * الاسم الظاهر لصفحتها (العلامة التجارية)، لا الاسم القانوني ولا بيانات العميل (طلب حسن 07/12).
 * البيانات تُبنى مرة كل بضع دقائق لكل لغة، وتُمسح حين يحفظ التاجر إعداد صفحة فروعه.
 */
class LfeenMaps
{
    /** مدة التخزين المؤقت للبيانات (ثوانٍ)، وحالة الدوام تُحسب في المتصفح من ساعات الفرع */
    public const TTL = 600;

    public static function data(?string $lang = null): array
    {
        $lang = in_array($lang ??= app()->getLocale(), Locales::BASE, true) ? $lang : 'ar';

        return Cache::remember(self::key($lang), self::TTL, function () use ($lang) {
            $was = app()->getLocale();
            app()->setLocale($lang);
            try {
                return self::build();
            } finally {
                app()->setLocale($was);
            }
        });
    }

    public static function forget(): void
    {
        foreach (Locales::BASE as $l) {
            Cache::forget(self::key($l));
        }
    }

    private static function key(string $lang): string
    {
        return 'lfeen-maps:v1:'.$lang;
    }

    /** المنشآت المنشورة: الصفحة مفعّلة ولها اسم ظاهر، وليست موقوفة من المنصة */
    public static function establishments()
    {
        return Establishment::query()->whereNotNull('branches_slug')->with('subscription')->orderBy('id')->get()
            ->filter(fn (Establishment $e) => BranchesPage::enabled($e) && filled(BranchesPage::title($e)) && $e->subscription?->status !== 'suspended')
            ->values();
    }

    /**
     * brands: المنشآت (الاسم الظاهر والشعار ورابط صفحتها)، وplaces: فروعها، وsectors وcities للفلاتر.
     * الفرع يحمل رقم منشأته في brands (b) ليبقى الحجم صغيرًا مع كثرة الفروع.
     */
    private static function build(): array
    {
        $brands = $places = $sectors = [];
        foreach (self::establishments() as $est) {
            $title = (string) BranchesPage::title($est);
            $s = BranchesPage::settings($est);
            $rows = BranchesPage::locations($est, $s['hidden'], $s['wa_text'], $title);
            if ($rows === []) {
                continue;
            }
            $bi = count($brands);
            $brands[] = ['slug' => $est->branches_slug, 'name' => $title, 'logo' => $est->logoUrl(), 'mono' => (bool) $est->logoMono(), 'url' => BranchesPage::url($est)];
            foreach ($rows as $b) {
                $kind = $b['kind'] ?? $est->business_kind;
                $sector = ActivityCatalog::sectorOf($kind);
                if ($sector) {
                    $sectors[$sector] = __(ActivityCatalog::SECTORS[$sector]['label']);
                }
                $places[] = [
                    'id' => $b['public_id'], 'b' => $bi, 'name' => $b['name'],
                    'kind' => isset(ActivityCatalog::kinds()[$kind ?? '']) ? __(ActivityCatalog::kinds()[$kind]) : null, 'sector' => $sector,
                    'city' => $b['city'], 'district' => $b['district'], 'address' => $b['address'],
                    'lat' => $b['lat'] !== null ? round((float) $b['lat'], 6) : null, 'lng' => $b['lng'] !== null ? round((float) $b['lng'], 6) : null,
                    'phone' => $b['phone'] ? preg_replace('/[^0-9+]/', '', $b['phone']) : null, 'wa' => $b['whatsapp'], 'map' => $b['map'], 'menu' => $b['menu'],
                    'hours' => $b['hours'], 'h' => $b['hours_raw'] ? ['days' => $b['hours_raw']['days'], 'periods' => $b['hours_raw']['periods']] : null,
                    'url' => BranchesPage::branchUrl($est, $b['public_id']),
                ];
            }
        }
        asort($sectors);
        $cities = collect($places)->pluck('city')->filter()->unique()->sort()->values()->all();

        return ['brands' => $brands, 'places' => $places, 'sectors' => $sectors, 'cities' => $cities, 'tz' => config('app.display_timezone')];
    }
}
