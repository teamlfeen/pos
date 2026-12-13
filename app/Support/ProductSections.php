<?php

namespace App\Support;

use App\Models\Activity;
use App\Models\Establishment;

/**
 * أقسام نافذة الصنف حسب نشاط المنشأة (TAS-3048): لا يرى التاجر إلا ما يخص نشاطه.
 * - grocery: تفاصيل الأغذية (الحجم، وكمية الطلب، والمسببات، والقيمة الغذائية) لأنشطة الأغذية والتموينات.
 * - menu: قائمة الطعام لنشاط المطاعم والمقاهي مع إضافة المطعم.
 * - allergens: مكان مسببات الحساسية (grocery، أو menu للمطعم بلا نشاط أغذية، أو null).
 * - video: مكان فيديو الصنف (store، ثم menu، ثم grocery، أو null).
 * - sizes: دليل المقاسات وجداوله الجاهزة لأنشطة الأزياء والملابس والرياضة فقط، لا للمطعم أو البقالة (TAS-3429).
 */
class ProductSections
{
    /** أنشطة التجزئة التي تبيع أغذية معبأة أو مكملات خارج قطاع «الأغذية والتموينات» */
    public const FOOD_KINDS = ['minimarket', 'wholesale', 'pharmacy'];

    /** أنشطة تبيع أدوية: قسم «بيانات الدواء» والبحث بالمادة الفعالة (TAS-2980) */
    public const DRUG_KINDS = ['pharmacy', 'medical_supplies', 'medical_center', 'hospital', 'clinic'];

    /** أنشطة تحتاج دليل المقاسات (TAS-3429): قطاعا الأزياء والرياضة، والمجوهرات (مقاسات الخواتم) */
    public const SIZE_SECTORS = ['fashion', 'sports'];

    public const SIZE_KINDS = ['jewelry', 'toys_gifts'];

    public static function for(Establishment $est): array
    {
        $acts = Activity::where(['establishment_id' => $est->id, 'is_active' => true])->get(['mode', 'kind']);
        if ($acts->isEmpty() && $est->business_mode) {
            $acts = collect([(object) ['mode' => $est->business_mode, 'kind' => $est->business_kind]]);
        }

        $store = Addons::on($est, 'online_store');
        $menu = Addons::on($est, 'restaurant') && $acts->contains('mode', 'restaurant');
        $grocery = $acts->contains(fn ($a) => $a->mode !== 'restaurant'
            && (ActivityCatalog::sectorOf($a->kind) === 'food' || in_array($a->kind, self::FOOD_KINDS, true)));
        $shows = $store || $menu || $grocery || Addons::on($est, 'digital_menu');

        return [
            'store' => $store,
            'menu' => $menu,
            'grocery' => $grocery,
            'drug' => self::drugOn($est, $acts),
            'sizes' => $acts->contains(fn ($a) => in_array(ActivityCatalog::sectorOf($a->kind), self::SIZE_SECTORS, true) || in_array($a->kind, self::SIZE_KINDS, true)),
            'allergens' => $grocery ? 'grocery' : ($menu ? 'menu' : null),
            'video' => ! $shows ? null : ($store ? 'store' : ($menu ? 'menu' : ($grocery ? 'grocery' : 'basic'))),
        ];
    }

    /** المنشأة تبيع أدوية: نشاط صيدلية أو مستلزمات طبية أو مجمع طبي */
    public static function drugOn(Establishment $est, $acts = null): bool
    {
        $acts ??= Activity::where(['establishment_id' => $est->id, 'is_active' => true])->get(['kind']);
        $kinds = $acts->pluck('kind')->push($est->business_kind)->filter()->all();

        return array_intersect($kinds, self::DRUG_KINDS) !== [];
    }
}
