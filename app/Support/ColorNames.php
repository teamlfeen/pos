<?php

namespace App\Support;

/**
 * لون الدائرة في خيارات البطاقة (TAS-2841): قيمة خيار «اللون» تُعرض دائرة ملونة إن عُرف اسمها بالعربية أو الإنجليزية
 * أو كُتبت بصيغة #RRGGBB، وإلا تُعرض زرًّا بالنص.
 */
class ColorNames
{
    private const MAP = [
        'أسود' => '#111111', 'اسود' => '#111111', 'black' => '#111111',
        'أبيض' => '#ffffff', 'ابيض' => '#ffffff', 'white' => '#ffffff',
        'رمادي' => '#9ca3af', 'gray' => '#9ca3af', 'grey' => '#9ca3af', 'فضي' => '#c0c0c0', 'silver' => '#c0c0c0',
        'أحمر' => '#dc2626', 'احمر' => '#dc2626', 'red' => '#dc2626', 'عنابي' => '#7f1d1d', 'خمري' => '#7f1d1d', 'maroon' => '#7f1d1d', 'burgundy' => '#7f1d1d',
        'وردي' => '#f472b6', 'زهري' => '#f472b6', 'pink' => '#f472b6', 'فوشي' => '#d946ef', 'fuchsia' => '#d946ef',
        'برتقالي' => '#f97316', 'orange' => '#f97316', 'أصفر' => '#facc15', 'اصفر' => '#facc15', 'yellow' => '#facc15', 'ذهبي' => '#d4a017', 'gold' => '#d4a017',
        'أخضر' => '#16a34a', 'اخضر' => '#16a34a', 'green' => '#16a34a', 'زيتي' => '#556b2f', 'olive' => '#556b2f', 'فيروزي' => '#14b8a6', 'turquoise' => '#14b8a6',
        'أزرق' => '#2563eb', 'ازرق' => '#2563eb', 'blue' => '#2563eb', 'كحلي' => '#1e3a8a', 'navy' => '#1e3a8a', 'سماوي' => '#38bdf8', 'sky' => '#38bdf8',
        'بنفسجي' => '#7c3aed', 'purple' => '#7c3aed', 'ليلكي' => '#c4b5fd', 'lilac' => '#c4b5fd',
        'بني' => '#78350f', 'brown' => '#78350f', 'بيج' => '#e7d8c0', 'beige' => '#e7d8c0', 'كريمي' => '#f5ecd7', 'cream' => '#f5ecd7', 'عاجي' => '#fffff0', 'ivory' => '#fffff0',
        'جملي' => '#c19a6b', 'camel' => '#c19a6b', 'نحاسي' => '#b87333', 'copper' => '#b87333', 'وردي فاتح' => '#fbcfe8', 'light pink' => '#fbcfe8',
    ];

    /** اسم الخيار خيار لون: «اللون»، «لون»، Color، Colour */
    public static function isColorOption(string $name): bool
    {
        return (bool) preg_match('/لون|colou?r/iu', $name);
    }

    /** لون CSS لقيمة، أو null إن لم يُعرف */
    public static function css(string $value): ?string
    {
        $v = trim($value);
        if (preg_match('/^#[0-9a-f]{6}$/i', $v)) {
            return $v;
        }
        $k = mb_strtolower($v);

        return self::MAP[$k] ?? self::MAP[preg_replace('/^ال/u', '', $k)] ?? null;
    }
}
