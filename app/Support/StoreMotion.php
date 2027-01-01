<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

/**
 * حركة واجهة المتجر (TAS-4256): العنوان المتحرك في البنر والأقسام، وظهور الأقسام مع التمرير،
 * والمؤشر المخصص وعدّاد الأقسام لسطح المكتب. كلها CSS وJS خفيف بلا مكتبات، ومن يطلب تقليل الحركة يرى المحتوى ثابتًا.
 */
class StoreMotion
{
    /** حركة العنوان: كلماته تصعد بالتتابع، أو تُكتب حرفًا حرفًا، أو تتبدل كلمات بعده */
    public const TITLE_ANIMS = ['none' => 'بلا حركة', 'rise' => 'تظهر كلماته بالتتابع', 'type' => 'يُكتب حرفًا حرفًا', 'rotate' => 'كلمات تتبدل بعده'];

    /** ظهور الأقسام حين تدخل الشاشة (إعداد عام في تصميم المتجر) */
    public const REVEALS = ['off' => 'بلا حركة', 'fade' => 'ظهور هادئ', 'rise' => 'صعود خفيف', 'zoom' => 'تكبير خفيف'];

    public const CURSORS = ['off' => 'مؤشر الجهاز', 'ring' => 'دائرة تتبع المؤشر'];

    public const COUNTERS = ['off' => 'بلا عدّاد', 'on' => 'رقم القسم الحالي على جانب الشاشة'];

    public const MAX_WORDS = 6;

    public static function anim(mixed $v): string
    {
        return is_string($v) && isset(self::TITLE_ANIMS[$v]) ? $v : 'none';
    }

    /** الكلمات المتبدلة: كل كلمة في سطر أو بينها فاصلة (عربية أو لاتينية) */
    public static function words(?string $v): array
    {
        $out = array_values(array_filter(array_map('trim', preg_split('/[\n,،|]+/u', (string) $v) ?: []), fn ($w) => $w !== ''));

        return array_slice($out, 0, self::MAX_WORDS);
    }

    /**
     * نص العنوان داخل وسمه بالحركة المختارة. بلا JS أو مع تقليل الحركة يظهر النص كاملًا كما هو،
     * وقارئ الشاشة يقرأ العنوان مرة واحدة (والكلمات المتبدلة كلها بعده).
     */
    public static function title(?string $title, string $anim = 'none', ?string $words = null): HtmlString
    {
        $title = (string) $title;
        $list = $anim === 'rotate' ? self::words($words) : [];
        if ($title === '' || $anim === 'none' || ($anim === 'rotate' && ! $list)) {
            return new HtmlString($anim === 'rotate' && $title !== '' ? self::rise($title) : e($title));
        }
        if ($anim === 'type') {
            return new HtmlString('<span data-anim="type" data-text="'.e($title).'"><span class="sr-only">'.e($title).'</span><span aria-hidden="true" data-anim-out>'.e($title).'</span></span>');
        }
        if ($anim === 'rotate') {
            $read = $title.' '.implode('، ', $list);
            $rot = '<span class="anim-rot" data-anim="rotate" data-words="'.e(json_encode($list, JSON_UNESCAPED_UNICODE)).'" aria-hidden="true">'
                .'<span class="anim-rot-w" data-anim-out>'.e($list[0]).'</span></span>';

            return new HtmlString('<span class="sr-only">'.e($read).'</span><span aria-hidden="true">'.self::rise($title).'</span> '.$rot);
        }

        return new HtmlString(self::rise($title));
    }

    /** الكلمات في عناصر بترتيبها (--i) فتصعد بالتتابع، والمسافات بينها تبقى ليلتف السطر طبيعيًا */
    private static function rise(string $title): string
    {
        $words = preg_split('/\s+/u', trim($title)) ?: [];
        $parts = [];
        foreach ($words as $i => $w) {
            $parts[] = '<span class="anim-w" style="--i:'.$i.'">'.e($w).'</span>';
        }

        return '<span data-anim="rise">'.implode(' ', $parts).'</span>';
    }
}
