<?php

namespace App\Support;

/**
 * مكتبة أيقونات المتجر الإلكتروني (TAS-2790): خطية 24×24 بسمك واحد، يختار منها التاجر أيقونات الرأس وشريط التنقل والشريط العلوي.
 * المفتاح ثابت (يُحفظ في التصميم)، والاسم عربي للبحث في النافذة، والأيقونات مجمّعة لتسهيل التصفح.
 */
class StoreIcons
{
    public const GROUPS = [
        'shop' => 'التسوق',
        'nav' => 'التنقل',
        'people' => 'الحساب والتواصل',
        'info' => 'معلومات وخدمات',
        'ui' => 'الواجهة',
    ];

    /** key => [group, label, svg] */
    public const ALL = [
        'bag' => ['shop', 'حقيبة', '<path d="M6 7h12l-1 13H7L6 7z"/><path d="M9 7a3 3 0 0 1 6 0"/>'],
        'bag-alt' => ['shop', 'حقيبة تسوق', '<path d="M5 8h14l-.9 11.2A2 2 0 0 1 16.1 21H7.9a2 2 0 0 1-2-1.8L5 8z"/><path d="M9 11V6a3 3 0 0 1 6 0v5"/>'],
        'cart' => ['shop', 'عربة', '<circle cx="9" cy="20" r="1.3"/><circle cx="18" cy="20" r="1.3"/><path d="M2.5 3.5h2.6l2.4 12h11l2-8.5H6.2"/>'],
        'basket' => ['shop', 'سلة', '<path d="M3 10h18l-1.6 9.1A2 2 0 0 1 17.4 21H6.6a2 2 0 0 1-2-1.9L3 10z"/><path d="m8 10 3-6M16 10l-3-6M9 14v3M15 14v3"/>'],
        'heart' => ['shop', 'قلب', '<path d="M12 20s-7-4.4-9.2-8.6C1.2 8.3 3 4.5 6.6 4.5c2.1 0 3.5 1.2 5.4 3.2 1.9-2 3.3-3.2 5.4-3.2 3.6 0 5.4 3.8 3.8 6.9C19 15.6 12 20 12 20z"/>'],
        'bookmark' => ['shop', 'إشارة مرجعية', '<path d="M6 3h12v18l-6-4-6 4V3z"/>'],
        'star' => ['shop', 'نجمة', '<path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1 6.2L12 17.3 6.5 20.2l1-6.2L3 9.6l6.2-.9L12 3z"/>'],
        'tag' => ['shop', 'بطاقة سعر', '<path d="M3 12V4h8l10 10-8 8L3 12z"/><circle cx="7.5" cy="8.5" r="1.3"/>'],
        'percent' => ['shop', 'خصم', '<path d="M19 5 5 19"/><circle cx="7" cy="7" r="2.5"/><circle cx="17" cy="17" r="2.5"/>'],
        'ticket' => ['shop', 'قسيمة', '<path d="M3 8a2 2 0 0 0 0 4v0a2 2 0 0 1 0 4v2h18v-2a2 2 0 0 1 0-4 2 2 0 0 1 0-4V6H3v2z"/><path d="M14 6v12" stroke-dasharray="2 2"/>'],
        'gift' => ['shop', 'هدية', '<rect x="3.5" y="8" width="17" height="4" rx="1"/><path d="M5 12v8h14v-8M12 8v12"/><path d="M12 8S10.5 3.5 8 4.5 9 8 12 8zm0 0s1.5-4.5 4-3.5S15 8 12 8z"/>'],
        'box' => ['shop', 'طرد', '<path d="M3 7.5 12 3l9 4.5v9L12 21l-9-4.5v-9z"/><path d="m3 7.5 9 4.5 9-4.5M12 12v9"/>'],
        'truck' => ['shop', 'شحن', '<path d="M2 6h12v10H2zM14 9h4l4 4v3h-8"/><circle cx="6" cy="18" r="1.8"/><circle cx="17.5" cy="18" r="1.8"/>'],
        'receipt' => ['shop', 'فاتورة', '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2V3z"/><path d="M9 8h6M9 12h6"/>'],
        'wallet' => ['shop', 'محفظة', '<path d="M4 7a2 2 0 0 1 2-2h12v4"/><rect x="3" y="7" width="18" height="13" rx="2"/><path d="M16 13.5h2"/>'],
        'card' => ['shop', 'بطاقة دفع', '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18M7 15h3"/>'],
        'store' => ['shop', 'متجر', '<path d="M4 9.5V20h16V9.5"/><path d="M3 9.5 5 4h14l2 5.5a2.5 2.5 0 0 1-4.5 1.4 2.5 2.5 0 0 1-4.5 0 2.5 2.5 0 0 1-4.5 0A2.5 2.5 0 0 1 3 9.5z"/><path d="M10 20v-5h4v5"/>'],
        'sparkles' => ['shop', 'جديد', '<path d="M11 3 12.8 8.2 18 10l-5.2 1.8L11 17l-1.8-5.2L4 10l5.2-1.8L11 3zM18.5 15l.8 2.2 2.2.8-2.2.8-.8 2.2-.8-2.2-2.2-.8 2.2-.8.8-2.2z"/>'],
        'fire' => ['shop', 'الأكثر طلبًا', '<path d="M12 21c4 0 7-2.8 7-6.8 0-3.6-2.6-5.7-3.8-8.2-.7 2-1.8 3-3.2 3.5C12.7 6.5 11.5 4.3 9 3c.3 3-1.6 5-3 7a7.3 7.3 0 0 0-1 4.2C5 18.2 8 21 12 21z"/>'],
        'crown' => ['shop', 'مميز', '<path d="m3 8 4.5 4L12 5l4.5 7L21 8l-2 11H5L3 8z"/>'],

        'home' => ['nav', 'الرئيسية', '<path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V20h5v-6h4v6h5V9.5"/>'],
        'grid' => ['nav', 'شبكة', '<rect x="4" y="4" width="6.5" height="6.5" rx="1.5"/><rect x="13.5" y="4" width="6.5" height="6.5" rx="1.5"/><rect x="4" y="13.5" width="6.5" height="6.5" rx="1.5"/><rect x="13.5" y="13.5" width="6.5" height="6.5" rx="1.5"/>'],
        'apps' => ['nav', 'مربعات', '<circle cx="6" cy="6" r="1.8"/><circle cx="12" cy="6" r="1.8"/><circle cx="18" cy="6" r="1.8"/><circle cx="6" cy="12" r="1.8"/><circle cx="12" cy="12" r="1.8"/><circle cx="18" cy="12" r="1.8"/><circle cx="6" cy="18" r="1.8"/><circle cx="12" cy="18" r="1.8"/><circle cx="18" cy="18" r="1.8"/>'],
        'menu' => ['nav', 'قائمة', '<path d="M4 6h16M4 12h16M4 18h16"/>'],
        'list' => ['nav', 'أقسام', '<path d="M4 7h16M4 12h16M4 17h10"/>'],
        'menu-dots' => ['nav', 'المزيد', '<circle cx="5" cy="12" r="1.3"/><circle cx="12" cy="12" r="1.3"/><circle cx="19" cy="12" r="1.3"/>'],
        'layers' => ['nav', 'طبقات', '<path d="m12 3 9 5-9 5-9-5 9-5z"/><path d="m3 13 9 5 9-5"/>'],
        'search' => ['nav', 'بحث', '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>'],
        'scan' => ['nav', 'مسح الباركود', '<path d="M4 8V5a1 1 0 0 1 1-1h3M16 4h3a1 1 0 0 1 1 1v3M20 16v3a1 1 0 0 1-1 1h-3M8 20H5a1 1 0 0 1-1-1v-3M8 9v6M11 9v6M14 9v6M17 9v6"/>'],
        'filter' => ['nav', 'تصفية', '<path d="M4 5h16l-6 8v6l-4-2v-4L4 5z"/>'],
        'sliders' => ['nav', 'ضبط', '<path d="M4 7h10M18 7h2M4 17h4M12 17h8"/><circle cx="16" cy="7" r="2"/><circle cx="10" cy="17" r="2"/>'],
        'pin' => ['nav', 'موقع', '<path d="M12 21s-7-6.2-7-12a7 7 0 0 1 14 0c0 5.8-7 12-7 12z"/><circle cx="12" cy="9" r="2.5"/>'],
        'map' => ['nav', 'خريطة', '<path d="M9 4 3 6.5v13.5l6-2.5 6 2.5 6-2.5V4l-6 2.5L9 4z"/><path d="M9 4v13.5M15 6.5V20"/>'],
        'navigate' => ['nav', 'اتجاهات', '<path d="m3 11 18-8-8 18-2-8-8-2z"/>'],
        'external' => ['nav', 'رابط خارجي', '<path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/>'],
        'link' => ['nav', 'رابط', '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1"/><path d="M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>'],

        'user' => ['people', 'حساب', '<circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-4 4.5-6 8-6s6.5 2 8 6"/>'],
        'user-circle' => ['people', 'حساب في دائرة', '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="10" r="3"/><path d="M6.7 18.4C8 16.6 9.9 15.7 12 15.7s4 .9 5.3 2.7"/>'],
        'users' => ['people', 'مجموعة', '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c1-3.5 3.5-5.5 6.5-5.5s5.5 2 6.5 5.5"/><path d="M16 4.6a3.5 3.5 0 0 1 0 6.8M18 14.8c1.7.7 3 2.5 3.5 5.2"/>'],
        'login' => ['people', 'دخول', '<path d="M14 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4M10 17l5-5-5-5M15 12H3"/>'],
        'phone' => ['people', 'هاتف', '<path d="M5 3h3.5l1.8 4.5-2.3 1.4a11 11 0 0 0 7.1 7.1l1.4-2.3L21 15.5V19a2 2 0 0 1-2 2A17 17 0 0 1 3 5a2 2 0 0 1 2-2z"/>'],
        'chat' => ['people', 'محادثة', '<path d="M4 5h16v11H9l-5 4V5z"/><path d="M8 9.5h8M8 12.5h5"/>'],
        'mail' => ['people', 'بريد', '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3.5 6.5 8.5 7 8.5-7"/>'],
        'bell' => ['people', 'تنبيهات', '<path d="M6 16V11a6 6 0 0 1 12 0v5l1.5 2h-15L6 16z"/><path d="M10 20.5a2 2 0 0 0 4 0"/>'],
        'headset' => ['people', 'الدعم', '<path d="M4 14v-2a8 8 0 0 1 16 0v2"/><rect x="3" y="13" width="4" height="6" rx="1.5"/><rect x="17" y="13" width="4" height="6" rx="1.5"/><path d="M19 19c0 1.5-2 2.5-5 2.5"/>'],
        'share' => ['people', 'مشاركة', '<circle cx="18" cy="5" r="2.5"/><circle cx="6" cy="12" r="2.5"/><circle cx="18" cy="19" r="2.5"/><path d="m8.2 10.8 7.6-4.4M8.2 13.2l7.6 4.4"/>'],

        'info' => ['info', 'معلومات', '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>'],
        'help' => ['info', 'مساعدة', '<circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .9-1 1.6v.3M12 17h.01"/>'],
        'clock' => ['info', 'ساعات العمل', '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>'],
        'calendar' => ['info', 'تقويم', '<rect x="3.5" y="5" width="17" height="15" rx="2"/><path d="M3.5 10h17M8 3v4M16 3v4"/>'],
        'shield' => ['info', 'حماية', '<path d="M12 3 4.5 6v5.5c0 4.5 3.2 8.3 7.5 9.5 4.3-1.2 7.5-5 7.5-9.5V6L12 3z"/><path d="m9 12 2 2 4-4"/>'],
        'return' => ['info', 'استرجاع', '<path d="M9 14 4 9l5-5"/><path d="M4 9h10.5a5.5 5.5 0 0 1 0 11H11"/>'],
        'news' => ['info', 'مدونة', '<rect x="3.5" y="4" width="17" height="16" rx="2"/><path d="M7 8h10M7 12h10M7 16h6"/>'],
        'play' => ['info', 'فيديو', '<circle cx="12" cy="12" r="9"/><path d="m10 8.5 5 3.5-5 3.5v-7z"/>'],
        'download' => ['info', 'تحميل', '<path d="M12 4v11m0 0-4-4m4 4 4-4M5 19h14"/>'],
        'leaf' => ['info', 'طبيعي', '<path d="M5 19c0-8 5-14 15-15-1 10-7 15-15 15z"/><path d="M5 19 13 11"/>'],
        'coffee' => ['info', 'مقهى', '<path d="M4 9h13v5a5 5 0 0 1-5 5H9a5 5 0 0 1-5-5V9z"/><path d="M17 10.5h1.5a2.5 2.5 0 0 1 0 5H17M8 3v3M12 3v3"/>'],
        'food' => ['info', 'مطعم', '<path d="M6 3v8a2 2 0 0 0 2 2v8M10 3v8a2 2 0 0 1-2 2M8 3v6M17 21V3c-2 1-3.5 3.5-3.5 7v3H17"/>'],
        // مراحل العمل في قسم «كيف نعمل؟» (TAS-3301)
        'check' => ['info', 'تم', '<circle cx="12" cy="12" r="9"/><path d="m8 12.5 2.5 2.5L16 9.5"/>'],
        'edit' => ['info', 'نموذج طلب', '<path d="M14 3.5H7a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2h5"/><path d="M14 3.5 19 8.5v2.5M14 3.5v5h5"/><path d="m19.5 14.5 1.5 1.5-5.5 5.5H14v-1.5z"/>'],
        'document' => ['info', 'مستندات', '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h4"/>'],
        'tools' => ['info', 'صيانة', '<path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.8-3.8a6 6 0 0 1-7.9 7.9l-6.9 6.9a2.1 2.1 0 0 1-3-3l6.9-6.9a6 6 0 0 1 7.9-7.9z"/>'],
        'warehouse' => ['info', 'مستودع', '<path d="M3 20V9l9-5 9 5v11"/><path d="M7 20v-7h10v7M7 16h10"/>'],
        'ship' => ['info', 'شحن بحري', '<path d="M3 17c1.5 1.3 3 2 4.5 2s3-.7 4.5-2c1.5 1.3 3 2 4.5 2s3-.7 4.5-2"/><path d="M5 15 4 11h16l-1 4M7 11V7h10v4M12 4v3"/>'],
        'plane' => ['info', 'شحن جوي', '<path d="M10.5 13.5 3 11l1.5-1.5 8 .5 4-4.5c.8-.8 2.2-.8 3 0s.8 2.2 0 3l-4.5 4 .5 8L14 22l-2.5-7.5L8 17.5V20l-1.5 1-1-3.5L2 16.5l1-1.5h2.5z"/>'],

        'moon' => ['ui', 'الوضع الداكن', '<path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/>'],
        'sun' => ['ui', 'الوضع الفاتح', '<circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M4.9 4.9l1.4 1.4m11.4 11.4 1.4 1.4M2 12h2m16 0h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>'],
        'contrast' => ['ui', 'تباين', '<circle cx="12" cy="12" r="9"/><path d="M12 3a9 9 0 0 1 0 18z" fill="currentColor"/>'],
        'translate' => ['ui', 'ترجمة', '<path d="M4 5h8M8 3v2m2 0c-.6 3.6-2.8 6.6-6 8.5M6.5 9c1 1.8 2.6 3.3 4.5 4.3M12.5 21l4-9 4 9m-6.8-3h5.6"/>'],
        'globe' => ['ui', 'الكرة الأرضية', '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.5 2.7 3.8 5.7 3.8 9s-1.3 6.3-3.8 9c-2.5-2.7-3.8-5.7-3.8-9S9.5 5.7 12 3z"/>'],
        'settings' => ['ui', 'إعدادات', '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>'],
        'plus' => ['ui', 'إضافة', '<path d="M12 5v14M5 12h14"/>'],
        'arrow' => ['ui', 'سهم', '<path d="M5 12h14M13 6l6 6-6 6"/>'],
        'chevron' => ['ui', 'سهم صغير', '<path d="m9 6 6 6-6 6"/>'],
    ];

    public static function keys(): array
    {
        return array_keys(self::ALL);
    }

    public static function has(?string $key): bool
    {
        return $key !== null && isset(self::ALL[$key]);
    }

    /** محتوى SVG للأيقونة (المسارات فقط)، والمجهولة تصير قائمة */
    public static function paths(?string $key): string
    {
        return self::ALL[$key][2] ?? self::ALL['menu'][2];
    }

    public static function label(string $key): string
    {
        return __(self::ALL[$key][1] ?? $key);
    }

    /** للنافذة: المجموعات بالترتيب، وفي كل منها [key => label] */
    public static function grouped(): array
    {
        $out = array_fill_keys(array_keys(self::GROUPS), []);
        foreach (self::ALL as $k => [$g, $l]) {
            $out[$g][$k] = $l;
        }

        return $out;
    }
}
