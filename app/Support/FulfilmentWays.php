<?php

namespace App\Support;

/**
 * أيقونات طرق الاستلام في إتمام طلب المتجر ونصوصها (TAS-3810): الاستلام من الفرع، والتوصيل، ومندوب المتجر، والخزانة أو النقطة.
 * التاجر يختار من «تصميم المتجر ← إتمام الطلب» أيقونة كل طريقة واسمها ووصفها، والفارغ يبقى على الافتراضي.
 * شركات الشحن تظهر دائمًا بشعارها الفعلي، وأيقونة الخزانة بديل لشركة بلا شعار محلي.
 */
class FulfilmentWays
{
    /** الطريقة => [الاسم الافتراضي، الأيقونة الافتراضية، شرحها في الإعداد] */
    public const WAYS = [
        'pickup' => ['استلام', 'store', 'بطاقة الاستلام، وتحتها نقاط الاستلام'],
        'delivery' => ['توصيل', 'truck', 'بطاقة التوصيل إلى العنوان'],
        'courier' => ['مندوب المتجر', 'scooter', 'التوصيل بمندوبك داخل خيارات التوصيل'],
        'locker' => ['خزانة أو نقطة استلام', 'locker', 'شركة شحن تسلّم من خزانة أو نقطة قريبة'],
    ];

    /** مكتبة الأيقونات: خط واحد بلون النص، 24×24 */
    public const ICONS = [
        'store' => ['متجر', '<path d="M3 9l1.5-5h15L21 9M3 9h18M3 9v1a3 3 0 0 0 6 0 3 3 0 0 0 6 0 3 3 0 0 0 6 0V9M5 13v7h14v-7M10 20v-4h4v4"/>'],
        'bag' => ['كيس تسوق', '<path d="M5 8h14l-1 12H6z"/><path d="M9 8V6a3 3 0 0 1 6 0v2"/>'],
        'hand' => ['استلام باليد', '<path d="M3 15h3l4 2h4a1.5 1.5 0 0 0 0-3h-3"/><path d="M6 20h9l6-4a1.6 1.6 0 0 0-2-2.5L15 15"/><rect x="9" y="3" width="8" height="7" rx="1"/><path d="M13 3v3"/>'],
        'car' => ['استلام من السيارة', '<path d="M5 16V12l2-5h10l2 5v4"/><path d="M3 16h18v2H3zM5 12h14"/><circle cx="7.5" cy="18" r="1.5"/><circle cx="16.5" cy="18" r="1.5"/>'],
        'truck' => ['شاحنة', '<path d="M3 6h11v10H3zM14 9h4l3 3v4h-7"/><circle cx="7" cy="17.5" r="1.8"/><circle cx="17" cy="17.5" r="1.8"/>'],
        'van' => ['سيارة توصيل', '<path d="M2 7h12l4 4h3v5H2z"/><path d="M14 7v4h4"/><circle cx="6.5" cy="17" r="1.8"/><circle cx="17" cy="17" r="1.8"/>'],
        'scooter' => ['دراجة نارية', '<circle cx="5.5" cy="17" r="2.5"/><circle cx="18.5" cy="17" r="2.5"/><path d="M8 17h6l3-7h-3M13 6h3l2.5 11"/><path d="M3 11h7v3H5"/>'],
        'bike' => ['دراجة', '<circle cx="5.5" cy="16.5" r="3.5"/><circle cx="18.5" cy="16.5" r="3.5"/><path d="M5.5 16.5L9 9h6l3.5 7.5M9 9l3 7.5L15 9M8 6h3"/>'],
        'box' => ['طرد', '<path d="M3 7l9-4 9 4v10l-9 4-9-4z"/><path d="M3 7l9 4 9-4M12 11v10M7.5 5l9 4"/>'],
        'plane' => ['شحن سريع', '<path d="M2 14l20-9-6 15-3-6z"/><path d="M13 14l9-9"/>'],
        'locker' => ['خزانة', '<rect x="4" y="3" width="16" height="18" rx="1.5"/><path d="M12 3v18M4 9h8M4 15h8M12 12h8M9 6v.01M9 12v.01M15 9v.01"/>'],
        'pin' => ['نقطة على الخريطة', '<path d="M12 21s-7-6.2-7-11.5a7 7 0 0 1 14 0C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/>'],
        'clock' => ['موعد', '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>'],
        'gift' => ['هدية', '<rect x="3" y="8" width="18" height="4"/><path d="M5 12v9h14v-9M12 8v13M12 8S10.5 3 8 4s0 4 4 4zm0 0s1.5-5 4-4 0 4-4 4z"/>'],
    ];

    /** الإعداد كما يُحفظ: لكل طريقة {icon, title, title_en, sub, sub_en}، والقيم غير المعروفة تسقط */
    public static function clean(array $ways): array
    {
        $out = [];
        foreach (self::WAYS as $k => $_) {
            $w = (array) ($ways[$k] ?? []);
            $text = fn ($f, $max) => filled($w[$f] ?? null) ? mb_substr(trim(strip_tags((string) $w[$f])), 0, $max) : null;
            $icon = $w['icon'] ?? null;
            $out[$k] = [
                'icon' => $icon === 'none' || isset(self::ICONS[$icon]) || ($k === 'pickup' && $icon === 'logo') ? $icon : null,
                'title' => $text('title', 40), 'title_en' => $text('title_en', 40),
                'sub' => $text('sub', 90), 'sub_en' => $text('sub_en', 90),
            ];
        }

        return $out;
    }

    /**
     * طريقة واحدة جاهزة للعرض بلغة الزائر: الاسم والوصف (null = الافتراضي في الصفحة) والأيقونة.
     *
     * @return array{title: string, sub: ?string, icon: ?string, logo: bool}
     */
    public static function view(array $ways, string $key, ?string $defaultSub = null): array
    {
        $w = self::clean($ways)[$key];
        $en = app()->getLocale() === 'en';
        $icon = $w['icon'] ?? 'auto';

        return [
            // «استلام» مترجمة في مكان آخر إلى Receive (استلام البضاعة)، وهنا هي طريقة الطلب
            'title' => ($en ? $w['title_en'] : null) ?? $w['title'] ?? ($en && $key === 'pickup' ? 'Pickup' : __(self::WAYS[$key][0])),
            'sub' => ($en ? $w['sub_en'] : null) ?? $w['sub'] ?? $defaultSub,
            // شعار كل نقطة استلام في قائمة النقاط تحت البطاقة (TAS-3836)، فالبطاقة بأيقونتها («logo» القديمة = تلقائي)
            'icon' => $icon === 'none' ? null : self::svg($icon === 'auto' || $icon === 'logo' ? self::WAYS[$key][1] : $icon),
        ];
    }

    public static function svg(string $icon, string $cls = 'h-6 w-6'): string
    {
        $d = self::ICONS[$icon][1] ?? self::ICONS['box'][1];

        return '<svg class="'.$cls.' shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.$d.'</svg>';
    }
}
