<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

/**
 * مكتبة أيقونات التصنيفات (TAS-2914): أيقونات المنيو (MenuArt) وأيقونات التجزئة، مقسومة مجموعات للبحث في نافذة التصنيف.
 * خطية 24×24 بلون النص الحالي، والمفتاح يُحفظ في categories.icon. العرض بالأولوية: الصورة ثم الأيقونة ثم الحرف الأول.
 */
class CategoryIcons
{
    /** أيقونات التجزئة: [الاسم، مسار SVG بخط 1.6] (أيقونات الطعام والعام من MenuArt) */
    public const EXTRA = [
        'basket' => ['سلة تسوق', 'M3 10h18l-2 10H5zM7 10l4-6M17 10l-4-6M9 14v3M15 14v3M12 14v3'],
        'cart' => ['عربة', 'M3 4h2l2.4 11h11l2-8H6.5M9 20a1 1 0 100-2 1 1 0 000 2zM17 20a1 1 0 100-2 1 1 0 000 2z'],
        'meat' => ['لحوم', 'M14.5 3.5a6 6 0 016 6c0 3.3-2.7 5.5-6 5.5h-2l-4 4a2 2 0 11-2.8-2.8l4-4V10.2c0-3.6 2-6.7 4.8-6.7z'],
        'apple' => ['فواكه', 'M12 7c-2-1.5-7-1.5-7 4 0 5 3 10 5 10 1 0 1.4-.6 2-.6s1 .6 2 .6c2 0 5-5 5-10 0-5.5-5-5.5-7-4zM12 7c0-2 1-3.5 3-4'],
        'carrot' => ['خضار', 'M15.5 8.5a3 3 0 00-4.2 0L4 20l11.5-7.3a3 3 0 000-4.2zM17 7l3.5-3.5M17.5 2.5v4.5M21.5 6.5H17'],
        'candy' => ['حلوى', 'M9 9a4.2 4.2 0 106 6 4.2 4.2 0 00-6-6zM9 9L5.5 5.5 3 8l3-.3zM15 15l3.5 3.5L21 16l-3 .3z'],
        'frozen' => ['مجمدات', 'M12 2v20M3.3 7l17.4 10M3.3 17l17.4-10M9 4l3 2 3-2M9 20l3-2 3 2'],
        'water' => ['مياه', 'M10 2h4v3h-4zM9 5h6l1 3v12a2 2 0 01-2 2h-4a2 2 0 01-2-2V8zM8 11h8M8 16h8'],
        'shirt' => ['ملابس', 'M8 3L3 6l2 4 2-1v12h10V9l2 1 2-4-5-3a4 4 0 01-8 0z'],
        'dress' => ['فساتين', 'M9 3h6l-1 4 4 14H6l4-14zM9 3l3 4 3-4'],
        'shoe' => ['أحذية', 'M3 18v-7l4-1 3 3 5 1.5c3 .8 6 1.5 6 3.5v2H3zM3 16h18'],
        'bag' => ['حقائب', 'M5 8h14l-1 13H6zM9 8V6a3 3 0 016 0v2'],
        'watch' => ['ساعات', 'M12 8a4 4 0 100 8 4 4 0 000-8zM9 7l1-4h4l1 4M9 17l1 4h4l1-4M12 10.5V12l1 1'],
        'glasses' => ['نظارات', 'M2 14a4 4 0 008 0 4 4 0 00-8 0zM14 14a4 4 0 008 0 4 4 0 00-8 0zM10 13.5c1.3-1 2.7-1 4 0M2 13l2-6M22 13l-2-6'],
        'ring' => ['مجوهرات', 'M12 9a6 6 0 100 12 6 6 0 000-12zM9 3h6l2 3-5 3-5-3z'],
        'perfume' => ['عطور', 'M9 3h6v3H9zM10 6v2M14 6v2M6 8h12v13H6zM9 14h6'],
        'makeup' => ['تجميل', 'M9 21h6V11H9zM10 11V6l4-3v8M8 21h8'],
        'scissors' => ['حلاقة وخياطة', 'M6 9a3 3 0 100-6 3 3 0 000 6zM6 21a3 3 0 100-6 3 3 0 000 6zM8.1 7.8L20 18M8.1 16.2L20 6'],
        'phone' => ['جوالات', 'M7 2.5h10a1 1 0 011 1v17a1 1 0 01-1 1H7a1 1 0 01-1-1v-17a1 1 0 011-1zM11 18.5h2'],
        'laptop' => ['حاسبات', 'M4 5h16v10H4zM2 19h20M2 19l2-4M22 19l-2-4'],
        'tv' => ['شاشات', 'M3 4h18v12H3zM8 20h8M12 16v4'],
        'headphones' => ['سماعات', 'M4 15v-3a8 8 0 0116 0v3M4 15h3v5H5a1 1 0 01-1-1zM20 15h-3v5h2a1 1 0 001-1z'],
        'camera' => ['كاميرات', 'M3 8h4l2-3h6l2 3h4v12H3zM12 10a3.5 3.5 0 100 7 3.5 3.5 0 000-7z'],
        'game' => ['ألعاب إلكترونية', 'M6 8h12a4 4 0 014 4v2a3 3 0 01-5.4 1.8L15 14H9l-1.6 1.8A3 3 0 012 14v-2a4 4 0 014-4zM7 11v3M5.5 12.5h3M15.5 12h.01M17.5 13.5h.01'],
        'plug' => ['كهربائيات', 'M9 2v5M15 2v5M6 7h12v4a6 6 0 01-12 0zM12 17v5'],
        'bulb' => ['إضاءة', 'M9 18h6M10 21h4M12 3a6 6 0 00-3.5 10.9c.6.5 1 1.2 1 2.1h5c0-.9.4-1.6 1-2.1A6 6 0 0012 3z'],
        'battery' => ['بطاريات وشواحن', 'M3 7h16v10H3zM21 10.5v3M6 10v4M9 10v4'],
        'printer' => ['طابعات', 'M7 8V3h10v5M7 17H4V8h16v9h-3M7 14h10v7H7z'],
        'wifi' => ['اتصالات', 'M2 9a15 15 0 0120 0M5 12.5a10 10 0 0114 0M8.5 16a5 5 0 017 0M12 19.5h.01'],
        'sofa' => ['أثاث', 'M4 11V8a2 2 0 012-2h12a2 2 0 012 2v3M2 13a2 2 0 014 0v2h12v-2a2 2 0 014 0v5H2zM5 18v2M19 18v2'],
        'bed' => ['مفروشات', 'M3 20V6M3 11h18v9M21 15H3M7 11V8h5v3'],
        'plant' => ['نباتات', 'M12 21v-8M12 13c0-4 3-6 7-6 0 4-3 6-7 6zM12 15c0-3-2.5-5-6-5 0 3 2.5 5 6 5zM7 21h10'],
        'flower' => ['ورود', 'M12 9.5a2.5 2.5 0 100 5 2.5 2.5 0 000-5zM12 9.5C10 6 12 3 12 3s2 3 0 6.5M14.4 11.2C17.8 9.5 21 10.5 21 10.5s-1.5 3-5.2 2.6M13.5 14.2c2 3.3.7 6.3.7 6.3s-2.7-1.6-2.2-5.4M10.5 14.2c-2 3.3-.7 6.3-.7 6.3s2.7-1.6 2.2-5.4M9.6 11.2C6.2 9.5 3 10.5 3 10.5s1.5 3 5.2 2.6'],
        'spray' => ['منظفات', 'M8 9h6v12H8zM9 9V6h4l3-2M17.5 3.5h2M17.5 6.5h2M10 6H7'],
        'paint' => ['دهانات', 'M4 4h13v5H4zM17 6.5h3v5l-8 1.5V16M10.5 16h3v5h-3z'],
        'key' => ['مفاتيح وأقفال', 'M15 3a6 6 0 00-5.7 7.9L3 17.2V21h3.8v-2.3H9v-2.2h2.2l1.9-1.9A6 6 0 1015 3zM16.5 7.5h.01'],
        'car' => ['سيارات', 'M3 16v-3l2.2-5.2A1 1 0 016.1 7h11.8a1 1 0 01.9.8L21 13v3h-2.5M9 16h6M3 16h2.5M3 13h18M7.5 18a1.8 1.8 0 100-3.6 1.8 1.8 0 000 3.6zM16.5 18a1.8 1.8 0 100-3.6 1.8 1.8 0 000 3.6z'],
        'gear' => ['قطع غيار', 'M12 8a4 4 0 100 8 4 4 0 000-8zM12 2v3M12 19v3M2 12h3M19 12h3M4.9 4.9L7 7M17 17l2.1 2.1M4.9 19.1L7 17M17 7l2.1-2.1'],
        'drop' => ['زيوت وسوائل', 'M12 3s6 6.5 6 11a6 6 0 01-12 0c0-4.5 6-11 6-11z'],
        'wrench' => ['صيانة', 'M14.7 6.3a4 4 0 00-5.4 5.1L3 17.7 6.3 21l6.3-6.3a4 4 0 005.1-5.4l-2.4 2.4-2.6-.7-.7-2.6z'],
        'hammer' => ['عدد وأدوات', 'M13 7l4 4M4 20l8.5-8.5M10 5l3-2 6 6-2 3-2-2-2.5 2.5-3-3L12 7z'],
        'pill' => ['أدوية', 'M10.5 20.5a5 5 0 01-7-7l6-6a5 5 0 017 7zM8.5 8.5l7 7'],
        'medical' => ['صحة', 'M9 3h6v6h6v6h-6v6H9v-6H3V9h6z'],
        'bottle' => ['أطفال', 'M10 2h4M9 5h6l1 3v12a2 2 0 01-2 2h-4a2 2 0 01-2-2V8zM8 12h3M8 15h3'],
        'blocks' => ['ألعاب', 'M4 12h7v8H4zM13 12h7v8h-7zM8.5 4h7v8h-7z'],
        'paw' => ['حيوانات أليفة', 'M12 13c-3 0-6 3.5-6 6 0 1.2 1 2 2.2 2 1.4 0 2.4-1 3.8-1s2.4 1 3.8 1c1.2 0 2.2-.8 2.2-2 0-2.5-3-6-6-6zM5 8a1.8 2.2 0 100 4.4A1.8 2.2 0 005 8zM19 8a1.8 2.2 0 100 4.4A1.8 2.2 0 0019 8zM9 3.8a1.8 2.2 0 100 4.4 1.8 2.2 0 000-4.4zM15 3.8a1.8 2.2 0 100 4.4 1.8 2.2 0 000-4.4z'],
        'dumbbell' => ['رياضة', 'M6 7v10M18 7v10M3 9.5v5M21 9.5v5M6 12h12'],
        'book' => ['كتب', 'M4 4.5A1.5 1.5 0 015.5 3H20v15H5.5A1.5 1.5 0 004 19.5zM4 19.5A1.5 1.5 0 005.5 21H20v-3M8 7h8'],
        'pen' => ['قرطاسية', 'M16.5 3.5l4 4L8 20H4v-4zM14 6l4 4'],
        'box' => ['طرود ومستلزمات', 'M3 7.5L12 3l9 4.5v9L12 21l-9-4.5zM3 7.5l9 4.5 9-4.5M12 12v9'],
        'coins' => ['ذهب وعملات', 'M12 4c4.4 0 8 1.3 8 3s-3.6 3-8 3-8-1.3-8-3 3.6-3 8-3zM4 7v5c0 1.7 3.6 3 8 3s8-1.3 8-3V7M4 12v5c0 1.7 3.6 3 8 3s8-1.3 8-3v-5'],
    ];

    /** مجموعات البحث: المفتاح → [الاسم، المفاتيح] */
    public const GROUPS = [
        'food' => ['طعام وبقالة', ['basket', 'cart', 'meat', 'fish', 'egg', 'cheese', 'apple', 'carrot', 'lemon', 'bread', 'croissant', 'frozen', 'candy', 'chocolate', 'cookie', 'cake', 'cupcake', 'donut', 'icecream', 'burger', 'pizza', 'bowl', 'chef', 'swirl']],
        'drinks' => ['مشروبات', ['coffee', 'tea', 'cup', 'milk', 'water']],
        'fashion' => ['أزياء وتجميل', ['shirt', 'dress', 'shoe', 'bag', 'watch', 'glasses', 'ring', 'perfume', 'makeup', 'scissors']],
        'electronics' => ['إلكترونيات', ['phone', 'laptop', 'tv', 'headphones', 'camera', 'game', 'plug', 'bulb', 'battery', 'printer', 'wifi']],
        'home' => ['المنزل', ['home', 'sofa', 'bed', 'plant', 'flower', 'spray', 'paint', 'key']],
        'auto' => ['سيارات وعدد', ['car', 'gear', 'drop', 'wrench', 'hammer']],
        'health' => ['صحة وأطفال ورياضة', ['pill', 'medical', 'bottle', 'blocks', 'paw', 'dumbbell']],
        'office' => ['مكتب وكتب', ['book', 'pen', 'box', 'coins']],
        'general' => ['عام', ['star', 'heart', 'sparkle', 'diamond', 'gift', 'tag', 'fire', 'leaf', 'smile', 'clock', 'truck', 'shield']],
    ];

    /** كل الأيقونات: المفتاح → [الاسم، المسار] */
    public static function all(): array
    {
        return MenuArt::ICONS + self::EXTRA;
    }

    public static function keys(): array
    {
        return array_keys(self::all());
    }

    /** مفتاح معروف: من الأيقونات المرسومة أو المكتبة الكبيرة (#47) */
    public static function has(?string $key): bool
    {
        return $key !== null && (isset(self::all()[$key]) || IconLibrary::has($key));
    }

    /** قاعدة تحقق للحقل icon */
    public static function rule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) {
            if (! is_string($value) || ! self::has($value)) {
                $fail(__('اختر أيقونة من المكتبة.'));
            }
        };
    }

    public static function name(?string $key): ?string
    {
        if (IconLibrary::has($key)) {
            return IconLibrary::name($key);
        }

        return self::has($key) ? __(self::all()[$key][0]) : null;
    }

    /** الأيقونة SVG (فارغة لمفتاح غير معروف) */
    public static function svg(?string $key, string $class = 'size-6'): HtmlString
    {
        if (IconLibrary::has($key)) {
            return IconLibrary::svg($key, $class);
        }
        if (! self::has($key)) {
            return new HtmlString('');
        }

        return new HtmlString('<svg class="'.e($class).'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="'.self::all()[$key][1].'"/></svg>');
    }

    /** للمنتقي: [[المفتاح، الاسم المترجم، SVG]…] لكل مجموعة */
    public static function picker(): array
    {
        $all = self::all();

        return collect(self::GROUPS)->map(fn ($g) => [__($g[0]), collect($g[1])->filter(fn ($k) => isset($all[$k]))
            ->map(fn ($k) => [$k, __($all[$k][0]), (string) self::svg($k, 'size-5')])->values()->all()])->all();
    }
}
