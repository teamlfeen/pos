<?php

namespace App\Support;

/**
 * أيقونات التواصل بألوان المنصات الرسمية (TAS-3059): دائرة بلون المنصة وشعارها أبيض، ووسائل التواصل العامة
 * (الاتصال، والبريد، والموقع، والخريطة) بلون محايد يتبع الوضع الفاتح والداكن
 */
class SocialBrand
{
    public const STYLES = ['brand' => 'بألوان المنصات', 'mono' => 'بلون واحد'];

    /** خلفية كل منصة ولون شعارها */
    private const COLORS = [
        'instagram' => 'background:radial-gradient(circle at 30% 107%,#fdf497 0%,#fdf497 5%,#fd5949 45%,#d6249f 60%,#285aeb 90%);color:#fff',
        'x' => 'background:#000;color:#fff',
        'tiktok' => 'background:#000;color:#fff',
        'snapchat' => 'background:#fffc00;color:#fff',
        'youtube' => 'background:#ff0000;color:#fff',
        'facebook' => 'background:#1877f2;color:#fff',
        'linkedin' => 'background:#0a66c2;color:#fff',
        'whatsapp' => 'background:#25d366;color:#fff',
        'telegram' => 'background:#229ed9;color:#fff',
    ];

    /** رابط الحساب من اسم المستخدم لكل منصة (TAS-2785) */
    private const PROFILE_URLS = [
        'instagram' => 'https://www.instagram.com/%s',
        'x' => 'https://x.com/%s',
        'tiktok' => 'https://www.tiktok.com/@%s',
        'snapchat' => 'https://www.snapchat.com/add/%s',
        'youtube' => 'https://www.youtube.com/@%s',
        'facebook' => 'https://www.facebook.com/%s',
        'linkedin' => 'https://www.linkedin.com/in/%s',
    ];

    /**
     * ما يكتبه التاجر في حقل الحساب يصير رابطًا كاملًا: اسم المستخدم (بـ @ أو بدونها) يُبنى رابطه،
     * والرابط بلا https:// تُضاف إليه. وغير ذلك يُعاد كما هو ليرفضه التحقق
     */
    public static function profileUrl(string $key, ?string $value): ?string
    {
        $v = trim((string) $value);
        if ($v === '' || preg_match('#^https?://#i', $v)) {
            return $v === '' ? null : $v;
        }
        if (preg_match('#^(www\.)?[a-z0-9-]+(\.[a-z0-9-]+)+/\S*$#i', $v)) {
            return 'https://'.$v;
        }
        if (isset(self::PROFILE_URLS[$key]) && preg_match('/^@?([A-Za-z0-9._-]{1,60})$/', $v, $m)) {
            return sprintf(self::PROFILE_URLS[$key], $m[1]);
        }

        return $v;
    }

    public static function style(string $key): ?string
    {
        return self::COLORS[$key] ?? null;
    }

    /** لمسات الشعار نفسه: حدّ الشبح الأسود في سناب شات، وظلّا تيك توك الأزرق والأحمر */
    public static function iconStyle(string $key): ?string
    {
        return match ($key) {
            'snapchat' => 'stroke:#000;stroke-width:1.2;paint-order:stroke',
            'tiktok' => 'filter:drop-shadow(1px 1px 0 #fe2c55) drop-shadow(-1px -1px 0 #25f4ee)',
            default => null,
        };
    }
}
