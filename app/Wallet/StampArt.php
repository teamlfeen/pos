<?php

namespace App\Wallet;

use App\Models\Activity;
use App\Models\Branch;
use App\Models\Establishment;
use App\Support\ActivityCatalog;

/**
 * ختم بطاقة الأختام حسب النشاط (TAS-3944، طلب حسن): الافتراضي رسم مصمت أبيض يناسب النشاط بدل علامة الصح،
 * كوب للمقهى، وسيارة للمغسلة، وكأس للعصائر…، والختم المكتسب يُطبع عليه شعار المتجر، وغير المكتسب باهت بلا شعار.
 * المصدر SVG (مربع 100×100، بلون currentColor) لمعاينة التصميم، ونسخ PNG بيضاء في resources/stamp-art للرسم بـ GD
 * (php resources/stamp-art/render.php ثم render.mjs لرسوم بطاقة الهدية).
 */
class StampArt
{
    public const DEFAULT = 'bag';

    /**
     * [الاسم، الأنشطة (مفاتيح ActivityCatalog أو قطاع كامل sector:<key>)، مسار SVG، مكان الشعار [x, y, w, h] أو null]
     */
    public const ICONS = [
        'cup' => ['كوب', ['cafe', 'roastery'],
            'M33 9h34l4 7H29zM26 18h48a2 2 0 012 2v4a2 2 0 01-2 2H26a2 2 0 01-2-2v-4a2 2 0 012-2zM28 29h44l-5.4 58.6A5 5 0 0161.6 92H38.4a5 5 0 01-5-4.4z',
            [37, 44, 26, 28]],
        'car' => ['سيارة', ['car_wash', 'sector:automotive'],
            'M12 72a5 5 0 01-5-5v-9a8 8 0 016.6-7.9L25 48l10.6-14.2A9 9 0 0142.8 30h17.6a9 9 0 017.6 4.2L77 48l9 1.4a8 8 0 017 7.9V67a5 5 0 01-5 5h-3.2a11 11 0 00-21.6 0H39.8a11 11 0 00-21.6 0zM41 36a3 3 0 00-2.4 1.2L32 46h17V36zM55 36v10h16l-6-8.6a3 3 0 00-2.5-1.4zM22 73a7 7 0 1014 0 7 7 0 10-14 0zM67 73a7 7 0 1014 0 7 7 0 10-14 0z',
            [38, 50, 26, 14]],
        'glass' => ['كأس عصير', ['juice'],
            'M57 22l8-16 4 2-7 14zM27 24h46l-6.2 63.5A5 5 0 0161.8 92H38.2a5 5 0 01-5-4.5z',
            [37, 40, 26, 30]],
        'cupcake' => ['كب كيك', ['bakery', 'sweets', 'ice_cream', 'dates'],
            'M50 8a6 6 0 110 12 6 6 0 110-12zM24 50c-4-8 2-14 9-14 1-9 8-14 17-14s16 5 17 14c7 0 13 6 9 14zM25 56h50l-6.6 32a5 5 0 01-4.9 4H36.5a5 5 0 01-4.9-4z',
            [37, 61, 26, 24]],
        'cloche' => ['طبق التقديم', ['restaurant', 'fast_food', 'grill', 'shawarma', 'pizza', 'seafood', 'food_truck', 'catering'],
            'M50 22a6 6 0 110 12 6 6 0 110-12zM16 70a34 34 0 0168 0zM10 75h80a3 3 0 010 6H10a3 3 0 010-6z',
            [35, 46, 30, 19]],
        'perfume' => ['زجاجة عطر', ['perfumes', 'oud', 'cosmetics'],
            'M39 8h22a3 3 0 013 3v14a3 3 0 01-3 3H39a3 3 0 01-3-3V11a3 3 0 013-3zM43 30h14v8H43zM32 40h36a8 8 0 018 8v36a8 8 0 01-8 8H32a8 8 0 01-8-8V48a8 8 0 018-8z',
            [34, 50, 32, 32]],
        'scissors' => ['مقص', ['salon', 'barber'],
            'M30 58a14 14 0 110 28 14 14 0 110-28zm0 7a7 7 0 100 14 7 7 0 100-14zM70 58a14 14 0 110 28 14 14 0 110-28zm0 7a7 7 0 100 14 7 7 0 100-14zM36 59L68 8l5 3-30 52zM64 59L32 8l-5 3 30 52z',
            null],
        'bag' => ['حقيبة تسوق', [],
            'M22 34h56l-3.6 53.4A5 5 0 0169.4 92H30.6a5 5 0 01-5-4.6zM36 34v-6a14 14 0 0128 0v6h-6v-6a8 8 0 00-16 0v6z',
            [34, 48, 32, 32]],
    ];

    /** رسم النشاط (بالنشاط نفسه ثم بقطاعه)، وإلا حقيبة التسوق */
    public static function forKind(?string $kind): string
    {
        if (! $kind) {
            return self::DEFAULT;
        }
        foreach ([$kind, 'sector:'.ActivityCatalog::sectorOf($kind)] as $needle) {
            foreach (self::ICONS as $key => $icon) {
                if (in_array($needle, $icon[1], true)) {
                    return $key;
                }
            }
        }

        return self::DEFAULT;
    }

    /** نشاط فرع هوية البطاقة إن حُدد، وإلا النشاط الرئيسي للمنشأة */
    public static function forEstablishment(Establishment $est, ?int $branch = null): string
    {
        $kind = $branch ? Branch::where('establishment_id', $est->id)->find($branch)?->activity?->kind : null;

        return self::forKind($kind ?? Activity::where('establishment_id', $est->id)->where('is_primary', true)->value('kind') ?? $est->business_kind);
    }

    public static function svg(string $key): string
    {
        return '<path d="'.(self::ICONS[$key] ?? self::ICONS[self::DEFAULT])[2].'" fill="currentColor" fill-rule="evenodd"/>';
    }

    /** مكان الشعار على الرسم بوحدات المربع 100، وnull = رسم بلا مكان للشعار */
    public static function logoBox(string $key): ?array
    {
        return (self::ICONS[$key] ?? self::ICONS[self::DEFAULT])[3];
    }

    /** نسخة PNG البيضاء على شفاف */
    public static function png(string $key): ?\GdImage
    {
        $path = resource_path('stamp-art/'.(isset(self::ICONS[$key]) ? $key : self::DEFAULT).'.png');

        return is_file($path) ? (imagecreatefrompng($path) ?: null) : null;
    }
}
