<?php

namespace App\Support;

use App\Models\Establishment;
use App\Models\GiftCard;
use Illuminate\Support\HtmlString;

/**
 * تصاميم بطاقة الهدية حسب النشاط (TAS-3283): لكل تصميم رسم رئيسي (مربع 200×200) ونقش من رموز صغيرة (24×24)،
 * وكلها خطوط بلون النص (currentColor) فتظهر بيضاء على وجه البطاقة الأسود وسوداء في الحراري والوضع الفاتح.
 * يُقترح التصميم من نشاط المنشأة الرئيسي (business_kind)، ويُحفظ على البطاقة عند إصدارها فلا يتغيّر شكلها بعد ذلك.
 * نسخ PNG (للـ PDF والمحفظة) في resources/gift-art وتُولَّد من svg() بأداة resources/gift-art/README.md.
 */
class GiftCardArt
{
    public const DEFAULT = 'classic';

    /** المقاس المنطقي لوجه البطاقة (نسبة البطاقة البنكية ISO ID-1) */
    public const W = 856;

    public const H = 540;

    /**
     * [الاسم، الأنشطة (مفاتيح ActivityCatalog أو قطاع كامل sector:<key>)، رموز النقش، الرسم الرئيسي]
     */
    public const DESIGNS = [
        'classic' => ['كلاسيكي', [], ['star', 'sparkle', 'diamond'], 'classic'],
        'coffee' => ['قهوة وأكواب', ['cafe', 'roastery'], ['mug', 'bean', 'togo'], 'coffee'],
        'carwash' => ['غسيل سيارات', ['car_wash'], ['car', 'bubble', 'drop', 'sparkle'], 'carwash'],
        'garage' => ['سيارات وصيانة', ['sector:automotive'], ['car', 'wrench', 'gear'], 'garage'],
        'restaurant' => ['مطعم', ['restaurant', 'fast_food', 'grill', 'shawarma', 'pizza', 'seafood', 'food_truck', 'catering'], ['plate', 'burger', 'pizza', 'bowl'], 'restaurant'],
        'sweets' => ['حلويات ومخبوزات', ['bakery', 'sweets', 'ice_cream', 'dates'], ['cupcake', 'donut', 'croissant', 'icecream'], 'sweets'],
        'juice' => ['عصائر', ['juice'], ['glass', 'citrus', 'leaf'], 'juice'],
        'flowers' => ['زهور', ['flowers', 'plants'], ['flower', 'leaf', 'heart'], 'flowers'],
        'beauty' => ['تجميل وعناية', ['salon', 'barber', 'cosmetics', 'perfumes', 'oud'], ['scissors', 'perfume', 'sparkle'], 'beauty'],
        'fashion' => ['أزياء', ['sector:fashion', 'jewelry', 'watches'], ['shirt', 'hanger', 'bag'], 'fashion'],
        'gifts' => ['هدايا', ['toys_gifts', 'party'], ['gift', 'star', 'heart'], 'gifts'],
        'grocery' => ['تموينات', ['sector:food', 'minimarket', 'wholesale'], ['basket', 'citrus', 'leaf'], 'grocery'],
        'tech' => ['إلكترونيات', ['sector:electronics'], ['phone', 'headphones', 'bolt'], 'tech'],
        'shopping' => ['تسوق', ['sector:general', 'sector:home', 'sector:building', 'sector:stationery', 'sector:sports', 'sector:pets_agri'], ['bag', 'tag', 'star'], 'shopping'],
    ];

    /** رموز النقش: مسارات 24×24 بخط واحد */
    private const MOTIFS = [
        'star' => 'M12 2.5l2.9 6 6.6.9-4.8 4.6 1.2 6.5L12 17.4l-5.9 3.1 1.2-6.5-4.8-4.6 6.6-.9z',
        'sparkle' => 'M12 3l1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8zM19 3v4M17 5h4M5 17v4M3 19h4',
        'diamond' => 'M6 3.5h12l4 5.5-10 12L2 9zM2 9h20M10 3.5L8 9l4 12 4-12-2-5.5',
        'mug' => 'M4 9h12v6a5 5 0 01-5 5H9a5 5 0 01-5-5zM16 10h1.5a2.5 2.5 0 010 5H16M8 3c-1 1.2 1 2 0 3.5M12 3c-1 1.2 1 2 0 3.5',
        'bean' => 'M12 3c4.4 0 7 4 7 9s-2.6 9-7 9-7-4-7-9 2.6-9 7-9zM12 3c-2.5 3-2.5 6 0 9s2.5 6 0 9',
        'togo' => 'M6 7h12l-1.6 14H7.6zM5 4.5h14V7H5zM7 12h10',
        'car' => 'M3 16v-3l2.2-5.2A1 1 0 016.1 7h11.8a1 1 0 01.9.8L21 13v3h-2.5M9 16h6M3 16h2.5M3 13h18M7.5 18a1.8 1.8 0 100-3.6 1.8 1.8 0 000 3.6zM16.5 18a1.8 1.8 0 100-3.6 1.8 1.8 0 000 3.6z',
        'bubble' => 'M12 4a8 8 0 100 16 8 8 0 000-16zM8 10a4.5 4.5 0 013.5-3.5',
        'drop' => 'M12 3s6 6.5 6 11a6 6 0 01-12 0c0-4.5 6-11 6-11z',
        'wrench' => 'M14.7 6.3a4 4 0 00-5.2 5.2L3.5 17.5l3 3 6-6a4 4 0 005.2-5.2l-2.5 2.5-2.5-.5-.5-2.5z',
        'gear' => 'M12 8.5a3.5 3.5 0 100 7 3.5 3.5 0 000-7zM12 2.5v3M12 18.5v3M2.5 12h3M18.5 12h3M5.3 5.3l2.1 2.1M16.6 16.6l2.1 2.1M5.3 18.7l2.1-2.1M16.6 7.4l2.1-2.1',
        'plate' => 'M12 6a7 7 0 100 14 7 7 0 000-14zM12 9.5a3.5 3.5 0 100 7 3.5 3.5 0 000-7zM2.5 4v5a1.5 1.5 0 003 0V4M4 9v11M21.5 4c-1.5 1-2 4-2 7h2v9',
        'burger' => 'M4 11a8 6 0 0116 0zM3 13.5h18M5 16h14v1a3 3 0 01-3 3H8a3 3 0 01-3-3zM9 8h.01M12 7h.01M15 8h.01',
        'pizza' => 'M12 21L3.5 6.5a17 17 0 0117 0zM5.2 9.5a14 14 0 0113.6 0M10 12h.01M13.5 14h.01M12 17.5h.01',
        'bowl' => 'M3 11h18a9 9 0 01-18 0zM8 7.5c0-1.8 1.5-1.8 1.5-3.5M12.5 7.5c0-1.8 1.5-1.8 1.5-3.5',
        'cupcake' => 'M6 12h12l-1.8 8.2a1 1 0 01-1 .8H8.8a1 1 0 01-1-.8zM5.5 12a6.5 5 0 0113 0M12 4.5V7M10 12l.6 9M14 12l-.6 9',
        'donut' => 'M12 3a9 9 0 100 18 9 9 0 000-18zM12 9a3 3 0 100 6 3 3 0 000-6zM7 7.5l1 .7M16.5 7l-.8.9M17.5 14.5l-1-.3M7.5 16l.8-.8',
        'croissant' => 'M4 15c1.5-5 5-8 8-8s6.5 3 8 8c-2 1.5-5 2-8 2s-6-.5-8-2zM9 8.5l1.5 8M15 8.5l-1.5 8M12 7v10',
        'icecream' => 'M7 11a5 5 0 0110 0zM7 11l5 10 5-10M9.5 14h5',
        'glass' => 'M6 6h12l-1.5 15h-9zM6.4 10h11.2M12 6l2-4h3',
        'citrus' => 'M12 3a9 9 0 100 18 9 9 0 000-18zM12 6v12M6 12h12M7.8 7.8l8.4 8.4M16.2 7.8l-8.4 8.4',
        'leaf' => 'M11 20A7 7 0 019.8 6.1C15.5 5 17 4.5 19 2c1 2 2 4.2 2 8 0 5.5-4.8 10-10 10zM2 21c0-3 1.9-5.4 5.1-6C9.5 14.5 12 13 13 12',
        'flower' => 'M12 9.5a2.5 2.5 0 100 5 2.5 2.5 0 000-5zM12 9.5C10 6 12 3 12 3s2 3 0 6.5M14.4 11.2C17.8 9.5 21 10 21 10s-1.6 3-5.6 3.3M13.6 14.3c1.6 3.4.4 6.7.4 6.7s-3-1.6-3.3-5.6M9.7 13.3C6.4 15 3 14 3 14s1.6-3 5.6-3.3',
        'heart' => 'M19 14c1.5-1.5 3-3.2 3-5.5A5.5 5.5 0 0016.5 3c-1.8 0-3 .5-4.5 2-1.5-1.5-2.7-2-4.5-2A5.5 5.5 0 002 8.5c0 2.3 1.5 4 3 5.5l7 7z',
        'scissors' => 'M6 9a3 3 0 100-6 3 3 0 000 6zM6 21a3 3 0 100-6 3 3 0 000 6zM8.1 7.8L20 18M8.1 16.2L20 6',
        'perfume' => 'M7 10h10v10a1 1 0 01-1 1H8a1 1 0 01-1-1zM10 10V7h4v3M9.5 7V4h5v3M9.5 14h5',
        'shirt' => 'M8 3L3 6l2 4 2-1v12h10V9l2 1 2-4-5-3a4 4 0 01-8 0z',
        'hanger' => 'M12 7a2 2 0 112-2c0 1.2-2 1.5-2 3.5M12 8.5L2.5 15.5a1 1 0 00.6 1.8h17.8a1 1 0 00.6-1.8z',
        'bag' => 'M5 8h14l-1 13H6zM9 8V6a3 3 0 016 0v2',
        'gift' => 'M3 8h18v4H3zM5 12v9h14v-9M12 8v13M12 8S10.5 3.5 8 4.6 9.5 8 12 8zm0 0s1.5-4.5 4-3.4S14.5 8 12 8z',
        'basket' => 'M3 10h18l-2 10H5zM7 10l4-6M17 10l-4-6M9 14v3M15 14v3M12 14v3',
        'phone' => 'M7 2.5h10a1 1 0 011 1v17a1 1 0 01-1 1H7a1 1 0 01-1-1v-17a1 1 0 011-1zM11 18.5h2',
        'headphones' => 'M4 15v-3a8 8 0 0116 0v3M4 15h3v5H5a1 1 0 01-1-1zM20 15h-3v5h2a1 1 0 001-1z',
        'bolt' => 'M13 2L4 14h7l-1 8 9-12h-7z',
        'tag' => 'M20.5 12.5l-8 8-9-9V3.5h8zM7.5 7.5h.01',
    ];

    /** التصاميم للنماذج: المفتاح → الاسم المترجم */
    public static function options(): array
    {
        return collect(self::DESIGNS)->map(fn ($d) => __($d[0]))->all();
    }

    public static function keys(): array
    {
        return array_keys(self::DESIGNS);
    }

    /** التصميم المناسب لنشاط (بالنشاط نفسه ثم بقطاعه)، وإلا الكلاسيكي */
    public static function forKind(?string $kind): string
    {
        if (! $kind) {
            return self::DEFAULT;
        }
        $sector = ActivityCatalog::sectorOf($kind);
        foreach ([$kind, 'sector:'.$sector] as $needle) {
            foreach (self::DESIGNS as $key => $d) {
                if (in_array($needle, $d[1], true)) {
                    return $key;
                }
            }
        }

        return self::DEFAULT;
    }

    /** المقترح للمنشأة: من إعداد بطاقات الهدايا إن حُدد، وإلا من نشاطها الرئيسي */
    public static function suggest(Establishment $est): string
    {
        $chosen = $est->settings['gift_cards']['design'] ?? null;

        return isset(self::DESIGNS[$chosen]) ? $chosen : self::forKind($est->business_kind);
    }

    /** تصميم بطاقة محفوظة (البطاقات القديمة بلا تصميم تأخذ المقترح للمنشأة) */
    public static function of(GiftCard $card, ?Establishment $est = null): string
    {
        if (isset(self::DESIGNS[$card->design])) {
            return $card->design;
        }

        return self::suggest($est ?? $card->establishment);
    }

    /**
     * وجه البطاقة كاملًا: نقش خفيف في الخلفية، والرسم الرئيسي في الطرف المقابل للمبلغ.
     * $end = جهة الرسم (left للعربية لأن المبلغ يبدأ من اليمين، وright للإنجليزية).
     */
    public static function face(string $key, string $end = 'left', string $class = ''): HtmlString
    {
        $key = isset(self::DESIGNS[$key]) ? $key : self::DEFAULT;
        [$w, $h] = [self::W, self::H];
        // الرسم في وسط الطرف المقابل للمبلغ، فوق سطر الرقم والصلاحية (ينتهي عند ثلثي الارتفاع تقريبًا)
        $size = 252;
        $x = $end === 'left' ? 40 : $w - 40 - $size;
        $y = 96;
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$w.' '.$h.'" class="'.e($class).'" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" preserveAspectRatio="xMidYMid meet">'
            .'<g opacity=".13" stroke-width="1.5">'.self::pattern($key, $w, $h, $end).'</g>'
            .'<g opacity=".9" transform="translate('.$x.' '.$y.') scale('.round($size / 200, 3).')" stroke-width="3.2">'.self::hero($key).'</g>'
            .'</svg>';

        return new HtmlString($svg);
    }

    /** شريط المحفظة (375×144): نقش ورسم صغير في الطرف الأيسر، فالرصيد يبقى في اليمين */
    public static function strip(string $key, string $class = ''): HtmlString
    {
        $key = isset(self::DESIGNS[$key]) ? $key : self::DEFAULT;
        [$w, $h] = [750, 288];

        return new HtmlString('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$w.' '.$h.'" class="'.e($class).'" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
            .'<g opacity=".16" stroke-width="1.6">'.self::pattern($key, $w, $h, 'left', 4).'</g>'
            .'<g opacity=".7" transform="translate(22 54) scale(.9)" stroke-width="3.8">'.self::hero($key).'</g>'
            .'</svg>');
    }

    /** الرسم الرئيسي وحده (للحراري والمعاينات الصغيرة) */
    public static function heroSvg(string $key, string $class = '', float $stroke = 3.6): HtmlString
    {
        $key = isset(self::DESIGNS[$key]) ? $key : self::DEFAULT;

        return new HtmlString('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 200 200" class="'.e($class).'" fill="none" stroke="currentColor" stroke-width="'.$stroke.'" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.self::hero($key).'</svg>');
    }

    /** ملف PNG أبيض بخلفية شفافة: face-left/face-right/strip/hero (null إن لم يُولَّد) */
    public static function png(string $key, string $variant): ?string
    {
        $key = isset(self::DESIGNS[$key]) ? $key : self::DEFAULT;
        $path = resource_path('gift-art/'.$key.'-'.$variant.'.png');

        return is_file($path) ? $path : null;
    }

    public static function pngDataUri(string $key, string $variant): ?string
    {
        $path = self::png($key, $variant);

        return $path ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($path)) : null;
    }

    /** نقش ثابت (لا عشوائية) من رموز التصميم على شبكة مزاحة، مع ترك مكان الرسم الرئيسي أخف */
    private static function pattern(string $key, int $w, int $h, string $end, int $rows = 5): string
    {
        $motifs = self::DESIGNS[$key][2];
        $cols = (int) round($rows * $w / $h);
        [$cw, $ch] = [$w / $cols, $h / $rows];
        $out = '';
        $i = 0;
        for ($r = 0; $r < $rows; $r++) {
            for ($c = 0; $c < $cols; $c++, $i++) {
                $size = 30 + (($i * 7) % 4) * 6;
                $cx = ($c + .5 + ($r % 2 ? .25 : -.25)) * $cw + ((($i * 37) % 11) - 5) * 2;
                $cy = ($r + .5) * $ch + ((($i * 53) % 9) - 4) * 2;
                $rot = ((($i * 29) % 7) - 3) * 9;
                $m = $motifs[($i + $r) % count($motifs)];
                $s = round($size / 24, 3);
                $out .= '<path transform="translate('.round($cx - $size / 2, 1).' '.round($cy - $size / 2, 1).') rotate('.$rot.' '.($size / 2).' '.($size / 2).') scale('.$s.')" vector-effect="non-scaling-stroke" d="'.self::MOTIFS[$m].'"/>';
            }
        }

        return $out;
    }

    /** الرسوم الرئيسية: مربع 200×200 بخطوط (عرض الخط من العنصر الأب) */
    private static function hero(string $key): string
    {
        $fill = 'fill="currentColor" stroke="none"';
        $bean = fn ($x, $y, $rot) => '<g transform="translate('.$x.' '.$y.') rotate('.$rot.')"><ellipse rx="8" ry="11.5"/><path d="M0-11.5c-4 5-4 9 0 11.5s4 7 0 11.5"/></g>';
        $spark = fn ($x, $y, $s) => '<path transform="translate('.$x.' '.$y.') scale('.$s.')" d="M0-10l2.6 7.4L10 0 2.6 2.6 0 10-2.6 2.6-10 0-2.6-2.6z" '.$fill.'/>';
        $bubble = fn ($x, $y, $r) => '<circle cx="'.$x.'" cy="'.$y.'" r="'.$r.'"/><path d="M'.round($x - $r * .55, 1).' '.round($y - $r * .1, 1).'a'.round($r * .58, 1).' '.round($r * .58, 1).' 0 0 1 '.round($r * .45, 1).'-'.round($r * .45, 1).'" stroke-width="2"/>';
        $petal = fn ($x, $y, $r) => collect(range(0, 4))->map(fn ($i) => '<ellipse cx="'.round($x + cos($i * 2 * M_PI / 5 - M_PI / 2) * $r * .62, 1).'" cy="'.round($y + sin($i * 2 * M_PI / 5 - M_PI / 2) * $r * .62, 1).'" rx="'.round($r * .34, 1).'" ry="'.round($r * .52, 1).'" transform="rotate('.($i * 72).' '.round($x + cos($i * 2 * M_PI / 5 - M_PI / 2) * $r * .62, 1).' '.round($y + sin($i * 2 * M_PI / 5 - M_PI / 2) * $r * .62, 1).')"/>')->join('').'<circle cx="'.$x.'" cy="'.$y.'" r="'.round($r * .28, 1).'" '.$fill.'/>';
        $car = '<path d="M34 146h-10a5 5 0 01-5-5v-13c0-6 4-10.5 10-11.5l22-4 22-19c4.5-4 9.5-6 15.5-6h38c6 0 11 2 15.5 6l19 19 21 3.5c6 1 10.5 6 10.5 12v12a5 5 0 01-5 5h-9M66 146h66"/>'
            .'<circle cx="50" cy="146" r="15"/><circle cx="50" cy="146" r="5.5"/><circle cx="149" cy="146" r="15"/><circle cx="149" cy="146" r="5.5"/>'
            .'<path d="M60 113l18-16c3-2.6 6.5-4 10.5-4H101v20zM108 93h13c4 0 7.5 1.4 10.5 4l16 16H108zM104.5 93v42M84 124h9M117 124h9M178 124h7M20 126h6"/>';

        return match ($key) {
            'coffee' => // كوب سفري بغطاء وكم، وكوب خزفي ببخار على صحنه، وحبوب قهوة
                '<path d="M38 40h58a4 4 0 014 4v6H34v-6a4 4 0 014-4zM30 50h74l-2.4 11H32.4zM34 61l9.5 109h47L100 61"/>'
                .'<path d="M38.5 94h57l-3.6 40h-49.8z"/><path d="M67 108.5c-2.4-3.6-9-2-7.2 2.8 1.2 3 7.2 7.2 7.2 7.2s6-4.2 7.2-7.2c1.8-4.8-4.8-6.4-7.2-2.8z" '.$fill.'/>'
                .'<path d="M112 122h56v32a20 20 0 01-20 20h-16a20 20 0 01-20-20zM168 130h6a11.5 11.5 0 010 23h-7.5M102 182h76"/>'
                .'<path d="M126 112c-6-8 6-12 0-21M140 110c-6-8 6-12 0-21M154 112c-6-8 6-12 0-21"/>'
                .$bean(150, 46, 35).$bean(178, 70, -20).$bean(124, 30, -55),
            'carwash' => // سيارة جانبية تحت فقاعات وقطرات، ولمعة، وماء عند العجلات
                $car.$bubble(36, 58, 11).$bubble(64, 34, 7).$bubble(96, 56, 14).$bubble(132, 32, 9).$bubble(164, 58, 12).$bubble(186, 30, 6)
                .'<path d="M116 70s5 6 5 9.5a5 5 0 01-10 0c0-3.5 5-9.5 5-9.5zM70 74s4 5 4 7.8a4 4 0 01-8 0c0-2.8 4-7.8 4-7.8zM154 80s4 5 4 7.8a4 4 0 01-8 0c0-2.8 4-7.8 4-7.8z"/>'
                .$spark(186, 96, .9).$spark(14, 92, .6)
                .'<path d="M8 176q8-6 16 0t16 0 16 0 16 0 16 0 16 0 16 0 16 0 16 0 16 0 16 0 16 0"/>',
            'garage' => // سيارة ومفتاح ربط وترس
                $car.'<path d="M8 176h184" />'
                .'<g transform="translate(34 30) scale(2.3)" stroke-width="1.5"><path d="'.self::MOTIFS['wrench'].'"/></g>'
                .'<g transform="translate(118 26) scale(2.4)" stroke-width="1.5"><path d="'.self::MOTIFS['gear'].'"/></g>',
            'restaurant' => // غطاء طبق على صحن، وشوكة وسكين
                '<path d="M44 142a56 56 0 01112 0zM100 86V80M93 80h14M64 124a38 38 0 0118-24M30 150h140M46 160h108"/>'
                .'<circle cx="100" cy="76" r="5"/>'
                .'<path d="M12 40v32a8 8 0 0016 0V40M20 40v30M20 80v92M178 40c10 6 13 30 11 54h-11zM183.5 94v78"/>'
                .'<path d="M70 52q4-7 0-14M100 44q4-7 0-14M130 52q4-7 0-14"/>',
            'sweets' => // كب كيك بكرزة ودونات بحبيبات
                '<path d="M28 112h64l-8.5 60H36.5zM45 112l3 60M60 112v60M75 112l-3 60"/>'
                .'<path d="M24 112a10 10 0 015-17 15 15 0 0114-18 18 18 0 0134 0 15 15 0 0114 18 10 10 0 015 17z"/>'
                .'<circle cx="60" cy="52" r="7"/><path d="M61 45c2-8 8-12 13-12"/>'
                .'<circle cx="146" cy="126" r="42"/><circle cx="146" cy="126" r="13"/>'
                .'<path d="M146 94a32 32 0 0130 22c2 6-4 8-6 4s-6-2-6 3-6 6-7 1-6-4-8 0M146 94a32 32 0 00-30 22c-2 6 4 8 6 4"/>'
                .'<path d="M128 106l5 3M162 104l-3 5M172 128l5 1M120 132l-5 1M132 148l-3 4M160 150l4 3"/>',
            'juice' => // كأس عصير بشفاطة وشريحة برتقال، وبرتقالة بورقة
                '<path d="M52 56h70l-9 116H61zM55.5 84h63M70 110h6M66 134h8"/>'
                .'<path d="M100 56l14-38h14"/><circle cx="122" cy="58" r="19"/><path d="M122 39v38M103 58h38M108.5 44.5l27 27M135.5 44.5l-27 27"/>'
                .'<rect x="72" y="92" width="16" height="16" rx="3" transform="rotate(14 80 100)"/><rect x="92" y="118" width="14" height="14" rx="3" transform="rotate(-12 99 125)"/>'
                .'<circle cx="162" cy="150" r="22"/><path d="M162 128c2-8 8-12 16-12-2 8-8 12-16 12zM154 146h.01M168 158h.01"/>',
            'flowers' => // باقة ورد بثلاث زهرات وأوراق في غلاف بفيونكة
                $petal(70, 56, 25).$petal(132, 50, 26).$petal(100, 96, 21)
                .'<path d="M70 78l28 72M132 73l-30 77M100 115l0 35M84 116c-14-6-26-2-30 6 10 6 22 4 30-6zM120 118c14-6 26-2 30 6-10 6-22 4-30-6z"/>'
                .'<path d="M62 132l38 54 38-54M80 132l20 54M120 132l-20 54"/>'
                .'<path d="M100 150c-14-14-30-12-28-2 2 8 18 6 28 2zM100 150c14-14 30-12 28-2-2 8-18 6-28 2zM94 152l-10 18M106 152l10 18"/>',
            'beauty' => // مقص مفتوح وزجاجة عطر ولمعات
                '<circle cx="30" cy="156" r="14"/><circle cx="72" cy="156" r="14"/><path d="M36 143l15-46M66 143L51 97"/>'
                .'<path d="M51 97l-6-14 25-56-15 62zM51 97l6-14-25-56 15 62z"/><circle cx="51" cy="97" r="3.5" '.$fill.'/>'
                .'<path d="M112 94h64a8 8 0 018 8v62a8 8 0 01-8 8h-64a8 8 0 01-8-8v-62a8 8 0 018-8zM130 94V80h28v14M126 80V60h36v20M126 118h36v30h-36z"/>'
                .'<path d="M162 66c8-6 16-6 22 0M184 66l6-4M184 66l7 2"/>'
                .$spark(98, 46, 1).$spark(184, 36, .7).$spark(22, 46, .7),
            'fashion' => // قميص على علّاقة
                '<path d="M100 30a10 10 0 1110 10c-5 0-10 4-10 9v9M100 58L30 98h140z"/>'
                .'<path d="M58 98l-26 15 11 25 15-8v66h84v-66l15 8 11-25-26-15c-6 11-20 18-42 18s-36-7-42-18z"/>'
                .'<path d="M80 98l20 24 20-24"/><circle cx="100" cy="140" r="2.8" '.$fill.'/><circle cx="100" cy="160" r="2.8" '.$fill.'/><circle cx="100" cy="180" r="2.8" '.$fill.'/>',
            'gifts' => // صندوق هدية بشريط وفيونكة، وقصاصات احتفال
                '<path d="M42 102h116v72H42zM32 80h136v22H32zM92 80v94M108 80v94"/>'
                .'<path d="M100 80c-18-30-50-24-42-6 6 12 28 10 42 6zM100 80c18-30 50-24 42-6-6 12-28 10-42 6z"/>'
                .$spark(26, 40, .9).$spark(176, 36, 1.1).$spark(150, 14, .6)
                .'<path d="M20 70l8 4M178 64l-6 6M60 22l4 8M130 30l2-8"/>',
            'grocery' => // سلة فيها خبز وفاكهة وورق أخضر
                '<path d="M24 104h152l-15 68H39zM56 104a44 44 0 0188 0M62 104l6 68M100 104v68M138 104l-6 68M31 136h138"/>'
                .'<path d="M112 104l34-62a8 8 0 0114 8l-30 54M128 72l8 5M136 58l8 5"/>'
                .'<circle cx="72" cy="86" r="16"/><path d="M72 70c0-6 3-10 8-12M72 70c-6-6-14-6-18-2"/>'
                .'<path d="M40 104c-4-14 2-26 14-30-2 12-6 22-14 30z"/>',
            'tech' => // جوال وسماعة رأس وشحنة
                '<path d="M38 36h58a9 9 0 019 9v118a9 9 0 01-9 9H38a9 9 0 01-9-9V45a9 9 0 019-9zM58 46h18M57 160h20"/>'
                .'<path d="M120 138v-24a34 34 0 0168 0v24M114 132h16v38h-7a9 9 0 01-9-9zM194 132h-16v38h7a9 9 0 009-9z"/>'
                .'<path d="M70 82l-16 24h14l-4 20 16-26H66z"/>',
            'shopping' => // كيسا تسوق ببطاقة سعر
                '<path d="M28 74h78l8 98H20zM48 74V62a19 19 0 0138 0v12"/>'
                .'<path d="M98 100h78l6 72H92zM118 100V88a19 19 0 0138 0v12"/>'
                .'<path d="M146 130l-11 11-12-12v-11h11z"/><circle cx="128" cy="123" r="1.5" '.$fill.'/>'
                .$spark(186, 56, .9).$spark(14, 46, .7),
            default => // كلاسيكي: ميدالية بنجمة ثمانية وحلقات ولمعات
                '<circle cx="100" cy="100" r="70"/><circle cx="100" cy="100" r="60" stroke-dasharray="2 7"/>'
                .'<path d="M100 52l11 27 27-11-11 27 27 11-27 11 11 27-27-11-11 27-11-27-27 11 11-27-27-11 27-11-11-27 27 11z"/>'
                .'<circle cx="100" cy="100" r="11"/>'
                .$spark(28, 28, 1).$spark(176, 34, .8).$spark(170, 172, 1).$spark(24, 168, .7),
        };
    }
}
