<?php

namespace App\Support;

use App\Models\Activity;
use App\Models\Establishment;
use App\Models\PlatformSetting;

/**
 * ربط الإضافات بنوع النشاط (TAS-2951) بدليل الأنشطة (ActivityCatalog) كما في أنواع الفروع (SITE_FOR):
 * لكل إضافة القطاعات والأنشطة التي تناسبها، أو all = تناسب كل نشاط. صفحة الإضافات تعرض المناسب لأنشطة المنشأة فقط
 * وتخفي الباقي (طلب حسن 05/12)، والمفعّل يظهر دائمًا ليُوقف. المنصة تعدّل الخريطة لكل إضافة (platform_settings.addon_fit).
 * start = أنشطة تبدأ بالإضافة مفعّلة عند التسجيل (فوق ما يحدده StoreProvisioner).
 */
final class AddonFit
{
    public const KEY = 'addon_fit';

    /** key => [all?, sectors[], kinds[], start[] (أنشطة أو قطاعات)] */
    public const MAP = [
        'online_store' => ['all' => true],
        'restaurant' => ['sectors' => ['food_service']],
        'digital_menu' => ['sectors' => ['food'], 'kinds' => ['minimarket', 'general', 'bakery', 'sweets', 'flowers']],
        'messages' => ['all' => true],
        'loyalty' => ['all' => true],
        'gift_cards' => ['all' => true],
        'digital_goods' => ['all' => true],
        // العربون ورصيد العميل المقدم (مراجعة TAS-2950): يخصان كل نشاط، فالسوبرماركت والمقهى يأخذان رصيدًا مقدمًا أيضًا
        'deposits' => ['all' => true],
        'promotions' => ['all' => true, 'start' => ['home_maintenance']],
        'influencers' => ['all' => true],
        'price_lists' => ['sectors' => ['general', 'food', 'automotive', 'electronics', 'home', 'building', 'stationery', 'pets_agri'], 'kinds' => ['perfumes', 'oud', 'cosmetics', 'medical_supplies', 'fabrics', 'clothing', 'shoes_bags']],
        'warranty' => ['sectors' => ['electronics', 'automotive'], 'kinds' => ['furniture', 'lighting', 'tools', 'electrical', 'plumbing', 'jewelry', 'watches', 'optics', 'bicycles', 'sports', 'home_maintenance'],
            'start' => ['electronics', 'mobiles', 'computers', 'appliances', 'home_maintenance']],
        'workshop' => ['kinds' => ['auto_repair', 'car_wash', 'tires', 'batteries', 'oils', 'auto_parts', 'motorcycles', 'car_dealer', 'device_repair', 'mobiles', 'computers',
            'electronics', 'appliances', 'cameras', 'gaming', 'tailoring', 'abayas', 'fabrics', 'key_shop', 'watches', 'jewelry', 'optics', 'bicycles', 'laundry', 'printing', 'general_services', 'home_maintenance'], 'start' => ['home_maintenance']],
        'vehicles' => ['kinds' => ['car_dealer', 'motorcycles']],
        'gifting' => ['sectors' => ['gifts'], 'kinds' => ['sweets', 'dates', 'perfumes', 'oud', 'roastery', 'bakery']],
        'rental' => ['sectors' => ['rental']],
        'courier' => ['sectors' => ['logistics'], 'start' => ['logistics']],
        'appointments' => ['sectors' => ['services', 'fitness'], 'kinds' => ['salon', 'optics', 'pharmacy', 'medical_supplies', 'tailoring', 'auto_repair', 'car_wash', 'tires', 'batteries', 'oils', 'motorcycles', 'car_dealer', 'device_repair'], 'start' => ['salon', 'medical_center', 'hospital', 'clinic', 'auto_repair', 'car_wash', 'tires', 'fitness', 'home_maintenance']],
        'lab' => ['kinds' => ['medical_lab', 'radiology', 'medical_center', 'hospital'], 'start' => ['medical_lab', 'radiology', 'medical_center', 'hospital']],
        'medical' => ['kinds' => ['medical_center', 'hospital', 'clinic', 'medical_lab', 'radiology'], 'start' => ['medical_center', 'hospital', 'clinic']],
        'discount_cards' => ['kinds' => ['discount_cards'], 'start' => ['discount_cards']],
        'gym' => ['sectors' => ['fitness'], 'start' => ['fitness']],
        'tourist' => ['sectors' => ['fashion', 'beauty', 'electronics', 'gifts'], 'kinds' => ['dates', 'roastery', 'carpets', 'oud']],
        'price_checker' => ['sectors' => ['general', 'food', 'electronics', 'home', 'building', 'fashion', 'beauty', 'stationery', 'sports', 'gifts', 'pets_agri', 'automotive']],
        'signage' => ['all' => true, 'start' => ['restaurant', 'cafe', 'bakery', 'sweets']],
        'serials' => ['sectors' => ['electronics'], 'kinds' => ['car_dealer', 'motorcycles', 'tires', 'batteries', 'jewelry', 'watches', 'bicycles', 'tools', 'appliances', 'equipment_rental', 'tools_rental'],
            'start' => ['electronics', 'mobiles', 'computers', 'appliances']],
        'batches' => ['sectors' => ['food', 'pets_agri'], 'kinds' => ['pharmacy', 'medical_supplies', 'cosmetics', 'perfumes', 'minimarket', 'wholesale', 'bakery', 'sweets', 'paints'],
            'start' => ['pharmacy', 'medical_supplies']],
        'scale' => ['kinds' => ['grocery', 'supermarket', 'minimarket', 'butcher', 'fish', 'produce', 'dates', 'roastery', 'spices', 'sweets', 'bakery', 'feed', 'oud'],
            'start' => ['butcher', 'fish', 'produce', 'roastery', 'spices', 'dates']],
        'recalls' => ['sectors' => ['food', 'electronics'], 'kinds' => ['pharmacy', 'medical_supplies', 'cosmetics', 'toys_gifts', 'auto_parts', 'tires', 'pets', 'feed']],
        'production' => ['sectors' => ['food_service'], 'kinds' => ['roastery', 'spices', 'dates', 'perfumes', 'oud', 'flowers', 'printing', 'packaging', 'wholesale', 'tailoring', 'butcher']],
        'smart_purchasing' => ['all' => true],
        'cheques' => ['all' => true],
        'accounting' => ['all' => true],
        'hr' => ['all' => true],
    ];

    /** القاعدة الفعلية: ما حفظته المنصة، وإلا MAP، وإضافة بلا قاعدة تناسب الكل */
    public static function rule(string $key): array
    {
        $saved = PlatformSetting::get(self::KEY)[$key] ?? null;
        $rule = is_array($saved) ? $saved + ['start' => self::MAP[$key]['start'] ?? []] : (self::MAP[$key] ?? ['all' => true]);

        return ['all' => (bool) ($rule['all'] ?? false), 'sectors' => array_values($rule['sectors'] ?? []), 'kinds' => array_values($rule['kinds'] ?? []), 'start' => array_values($rule['start'] ?? [])];
    }

    /** هل تناسب الإضافةُ أحدَ الأنشطة؟ بلا نشاط معروف = تناسب (لا نخفي شيئًا عن منشأة لم تحدد نشاطها) */
    public static function fits(string $key, array $kinds): bool
    {
        $rule = self::rule($key);
        $kinds = array_values(array_filter($kinds, fn ($k) => ActivityCatalog::sectorOf($k)));
        if ($rule['all'] || ! $kinds) {
            return true;
        }

        return collect($kinds)->contains(fn ($k) => in_array($k, $rule['kinds'], true) || in_array(ActivityCatalog::sectorOf($k), $rule['sectors'], true));
    }

    /** أنشطة المنشأة الفعّالة (ونشاط التسجيل احتياطًا) */
    public static function kindsOf(?Establishment $est): array
    {
        if (! $est) {
            return [];
        }
        $kinds = Activity::active($est)->pluck('kind')->filter()->all();

        return array_values(array_unique($kinds ?: array_filter([$est->business_kind])));
    }

    /**
     * تقسيم الإضافات للمنشأة: fit = المناسبة لأنشطتها أو المفعّلة، وother = الباقي.
     *
     * @return array{fit: list<string>, other: list<string>}
     */
    public static function split(?Establishment $est): array
    {
        $kinds = self::kindsOf($est);
        $enabled = Addons::enabled($est); // null (المنشآت القديمة) = الكل مفعّل
        $fit = $other = [];
        foreach (array_keys(Addons::ALL) as $key) {
            // ما لا تعرضه المنصة لهذه المنشأة (موقوفة أو للمنشآت الحالية فقط، TAS-3074) يظهر فقط إن كانت مفعّلة لها، بشارة «أوقفتها المنصة»
            $offered = AddonPolicy::offered($est, $key);
            in_array($key, $enabled, true) || ($offered && self::fitsFor($est, $key, $kinds)) ? $fit[] = $key : $other[] = $key;
        }

        return ['fit' => $fit, 'other' => $other];
    }

    /**
     * هل تُعرض الإضافة للمنشأة ويُسمح بتفعيلها؟ المناسبة لأنشطتها أو المفعّلة فقط (طلب حسن 05/12):
     * ما لا يخص أي نشاط من أنشطتها لا يظهر أبدًا، والمفعّل يبقى ظاهرًا ليمكن إيقافه.
     */
    public static function allowed(?Establishment $est, string $key): bool
    {
        return AddonPolicy::offered($est, $key) && (in_array($key, Addons::enabled($est), true) || self::fitsFor($est, $key, self::kindsOf($est)));
    }

    /**
     * المناسبة للمنشأة: كما في fits، إلا «المنيو الإلكتروني للتجزئة» فيعمل في فروع التجزئة فقط (BranchMenu::retail)،
     * فلا يُقترح لنشاط حلويات أو مخبز يعمل بوضع المطعم، وله منيو المطعم (طلب حسن 06/12).
     */
    public static function fitsFor(?Establishment $est, string $key, array $kinds): bool
    {
        if ($key === 'digital_menu' && $est) {
            $acts = Activity::active($est);
            if ($acts->isNotEmpty()) {
                $retail = $acts->where('mode', 'retail')->pluck('kind')->filter()->values()->all();

                return $retail !== [] && self::fits($key, $retail);
            }
        }

        return self::fits($key, $kinds);
    }

    /** إضافات مناسبة لنشاط المنشأة ولم تُفعّل بعد، بلا «تناسب الكل» (اقتراحات خاصة بالنشاط) */
    public static function suggestions(?Establishment $est, ?array $only = null): array
    {
        $kinds = self::kindsOf($est);
        if (! $kinds || ! is_array($est?->addons)) {
            return [];
        }

        return array_values(array_filter(array_keys(Addons::ALL), fn ($k) => ($only === null || in_array($k, $only, true))
            && ! self::rule($k)['all'] && ! in_array($k, $est->addons, true) && self::fitsFor($est, $k, $kinds)));
    }

    /** ما يُفعَّل عند التسجيل لهذا النشاط (فوق ما يحدده StoreProvisioner) */
    public static function starters(?string $kind): array
    {
        $sector = ActivityCatalog::sectorOf($kind);

        return array_values(array_filter(array_keys(Addons::ALL), fn ($k) => $kind && (in_array($kind, self::rule($k)['start'], true) || ($sector && in_array($sector, self::rule($k)['start'], true)))));
    }

    /** المنصة تحفظ قاعدة إضافة: all أو قطاعات وأنشطة من دليل الأنشطة فقط. reset = العودة إلى الافتراضي */
    public static function save(string $key, bool $all, array $sectors, array $kinds, bool $reset = false): void
    {
        $map = PlatformSetting::get(self::KEY);
        if ($reset) {
            unset($map[$key]);
        } else {
            $map[$key] = [
                'all' => $all,
                'sectors' => $all ? [] : array_values(array_intersect(array_keys(ActivityCatalog::SECTORS), $sectors)),
                'kinds' => $all ? [] : array_values(array_intersect(array_keys(ActivityCatalog::kinds()), $kinds)),
            ];
        }
        PlatformSetting::put(self::KEY, $map ?: null);
    }

    /** تسميات القطاعات والأنشطة في القاعدة (للعرض في لوحة المنصة) */
    public static function describe(string $key): string
    {
        $r = self::rule($key);
        if ($r['all']) {
            return __('كل الأنشطة');
        }
        $names = [...array_map(fn ($s) => __(ActivityCatalog::SECTORS[$s]['label'] ?? $s), $r['sectors']), ...array_map(fn ($k) => __(ActivityCatalog::kinds()[$k] ?? $k), $r['kinds'])];

        return $names ? implode(__('، '), $names) : __('لا نشاط (لا تظهر إلا لمن فعّلها)');
    }
}
