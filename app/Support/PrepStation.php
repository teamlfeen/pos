<?php

namespace App\Support;

use App\Models\Activity;
use App\Models\Branch;
use App\Models\Establishment;

/**
 * اسم قسم التجهيز من نشاط الفرع (TAS-3925): «المطبخ» للمطعم، و«ركن التحضير» للمقهى والعصائر، و«المعمل» للحلويات والمخبوزات،
 * و«قسم التجهيز» لغيرها. الشاشة واحدة (/kitchen)، والاسم يُطبَّق على كل نص مترجم فيه «المطبخ» (PrepTranslator وJsLang)
 * حسب سياق الطلب: فرع الشاشة إن عُرف، وإلا نشاط التجهيز الأساسي للمنشأة.
 */
class PrepStation
{
    /** المجموعة => [الاسم العربي، الاسم الإنجليزي] */
    public const GROUPS = [
        'kitchen' => ['المطبخ', 'kitchen'],
        'bar' => ['ركن التحضير', 'prep bar'],
        'lab' => ['المعمل', 'bakehouse'],
        'prep' => ['قسم التجهيز', 'prep area'],
    ];

    private const KINDS = [
        'restaurant' => 'kitchen', 'fast_food' => 'kitchen', 'grill' => 'kitchen', 'shawarma' => 'kitchen', 'pizza' => 'kitchen', 'seafood' => 'kitchen', 'food_truck' => 'kitchen',
        'cafe' => 'bar', 'roastery' => 'bar', 'juice' => 'bar', 'ice_cream' => 'bar',
        'sweets' => 'lab', 'bakery' => 'lab',
    ];

    /**
     * اسم المنشأة في صفحات الزبون (طلب حسن 25/12): «اعتذر محل الحلويات عن الطلب» لا «المطعم» لمحل حلويات.
     * أنشطة المطبخ تبقى «المطعم»، وما ليس هنا من أنشطة التجهيز «المحل». النوع => [العربي، الإنجليزي]
     */
    private const VENUES = [
        'cafe' => ['المقهى', 'café'], 'roastery' => ['المحمصة', 'roastery'], 'bakery' => ['المخبز', 'bakery'],
        'sweets' => ['محل الحلويات', 'sweets shop'], 'juice' => ['محل العصائر', 'juice shop'], 'ice_cream' => ['محل الآيس كريم', 'ice cream shop'],
    ];

    /** مجموعة الطلب الحالي (null = لا سياق، فالنصوص كما هي) */
    private static ?string $group = null;

    /** اسم المنشأة في صفحة الزبون الحالية (null = «المطعم» كما هو) */
    private static ?array $venue = null;

    public static function group(?string $kind): string
    {
        return self::KINDS[$kind ?? ''] ?? 'prep';
    }

    /** الاسم بلغة العرض */
    public static function name(?string $kind): string
    {
        [$ar, $en] = self::GROUPS[self::group($kind)];

        return app()->getLocale() === 'ar' ? $ar : (app()->getLocale() === 'en' ? $en : __($ar));
    }

    public static function set(?string $group): void
    {
        self::$group = isset(self::GROUPS[$group ?? '']) ? $group : null;
    }

    public static function current(): ?string
    {
        return self::$group;
    }

    public static function venue(): ?array
    {
        return self::$venue;
    }

    /** صفحات الزبون فقط (المنيو والإيصال): نشاط الفرع، وإلا نشاط التجهيز الأساسي للمنشأة؛ وnull يعيد «المطعم» */
    public static function useVenue(?Branch $branch): void
    {
        $a = $branch?->activity?->mode === 'restaurant' ? $branch->activity
            : ($branch ? Activity::active($branch->establishment)->where('mode', 'restaurant')->sortByDesc('is_primary')->first() : null);
        self::$venue = ! $a || self::group($a->kind) === 'kitchen' ? null : (self::VENUES[$a->kind] ?? ['المحل', 'shop']);
    }

    /** سياق الفرع: نشاطه إن كان نشاط تجهيز (مطاعم ومقاهي)، وإلا سياق المنشأة */
    public static function useBranch(?Branch $branch): void
    {
        $a = $branch?->activity;
        if ($a && $a->mode === 'restaurant') {
            self::set(self::group($a->kind));
        } elseif ($branch) {
            self::useEstablishment($branch->establishment);
        }
    }

    /** سياق المنشأة: نشاطها الأساسي إن كان نشاط تجهيز، وإلا أول نشاط تجهيز فعّال، وبلا نشاط تجهيز لا سياق */
    public static function useEstablishment(?Establishment $est): void
    {
        $food = $est ? Activity::active($est)->where('mode', 'restaurant')->sortByDesc('is_primary')->first() : null;
        self::set($food ? self::group($food->kind) : null);
    }

    /** يطبّق اسم القسم على نص مترجم مفتاحه العربي فيه «المطبخ» معرّفًا (فـ«أجهزة مطبخ» تبقى، والمطبخ السحابي والمركزي اسما نوع فرع) */
    public static function apply(string $key, string $line, ?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $line = self::applyPrep($key, $line, $locale);

        return self::$venue && (str_contains($key, 'المطعم') || str_contains($key, 'للمطعم')) ? self::applyVenue($line, $locale) : $line;
    }

    /** «المطعم» باسم المنشأة: «للمطعم» ← «للمقهى» أو «لمحل الحلويات»، و«restaurant» ← «sweets shop» */
    private static function applyVenue(string $line, string $locale): string
    {
        [$ar, $en] = self::$venue;
        if ($locale === 'ar') {
            $bare = str_starts_with($ar, 'ال') ? mb_substr($ar, 2) : null;

            return strtr($line, ['للمطعم' => $bare !== null ? 'لل'.$bare : 'ل'.$ar, 'بالمطعم' => 'ب'.$ar, 'والمطعم' => 'و'.$ar, 'المطعم' => $ar]);
        }

        return $locale === 'en' ? preg_replace_callback('/\b([Rr])estaurant(s?)\b/', fn ($m) => ($m[1] === 'R' ? ucfirst($en) : $en).($m[2] ? 's' : ''), $line) : $line;
    }

    private static function applyPrep(string $key, string $line, string $locale): string
    {
        $g = self::$group;
        if (! $g || $g === 'kitchen' || ! (str_contains($key, 'المطبخ') || str_contains($key, 'للمطبخ')) || str_contains($key, 'سحابي') || str_contains($key, 'مركزي')) {
            return $line;
        }
        [$ar, $en] = self::GROUPS[$g];
        if ($locale === 'ar') {
            $bare = str_starts_with($ar, 'ال') ? mb_substr($ar, 2) : null; // المعمل ← للمعمل
            $line = strtr($line, [
                'للمطبخ' => $bare !== null ? 'لل'.$bare : 'ل'.$ar,
                'بالمطبخ' => 'ب'.$ar, 'والمطبخ' => 'و'.$ar, 'المطبخ' => $ar,
            ]);

            return $line;
        }
        if ($locale === 'en') {
            return preg_replace_callback('/\b([Kk])itchen(s?)\b/', fn ($m) => ($m[1] === 'K' ? ucfirst($en) : $en).($m[2] ? 's' : ''), $line);
        }

        return $line;
    }

    /** نصوص السكربت التي فيها «المطبخ» بالاسم المطبَّق (تُدمج في window.I18N) */
    public static function jsLines(array $lines): array
    {
        $prep = self::$group && self::$group !== 'kitchen';
        if (! $prep && ! self::$venue) {
            return [];
        }
        $out = [];
        foreach (array_keys($lines + JsLang::keys()) as $key) {
            if (($prep && (str_contains($key, 'المطبخ') || str_contains($key, 'للمطبخ'))) || (self::$venue && (str_contains($key, 'المطعم') || str_contains($key, 'للمطعم')))) {
                $out[$key] = self::apply($key, $lines[$key] ?? $key);
            }
        }

        return $out;
    }
}
