<?php

namespace App\Support;

/**
 * رابط موقع الفرع على الخريطة (TAS-2744): روابط Google Maps وApple Maps بـ https فقط، أو «خط العرض، خط الطول»
 * فيُحوَّل إلى رابط Google Maps. يُستخرج أيضًا من نص حر (لترحيل الروابط المكتوبة في «وصف العنوان»).
 */
class MapLink
{
    /** النطاقات المقبولة: المضيف ومسار يبدأ به (فارغ = أي مسار) */
    private const HOSTS = [
        'maps.app.goo.gl' => '', 'goo.gl' => '/maps', 'maps.google.com' => '', 'www.google.com' => '/maps', 'google.com' => '/maps',
        'www.google.com.sa' => '/maps', 'google.com.sa' => '/maps', 'maps.apple.com' => '', 'maps.apple' => '',
    ];

    private const COORDS = '/^\s*(-?\d{1,2}(?:\.\d+)?)\s*[,،]\s*(-?\d{1,3}(?:\.\d+)?)\s*$/u';

    /** الرابط المحفوظ من المدخل، أو null للفارغ، أو false لغير المقبول */
    public static function normalize(?string $input): string|false|null
    {
        $input = trim((string) $input);
        if ($input === '') {
            return null;
        }
        if (preg_match(self::COORDS, $input, $m)) {
            [$lat, $lng] = [(float) $m[1], (float) $m[2]];

            return abs($lat) <= 90 && abs($lng) <= 180 ? 'https://www.google.com/maps?q='.round($lat, 6).','.round($lng, 6) : false;
        }

        return self::allowed($input) ? $input : false;
    }

    public static function allowed(string $url): bool
    {
        if (strlen($url) > 500 || ! filter_var($url, FILTER_VALIDATE_URL)) {
            return false;
        }
        $p = parse_url($url);
        if (($p['scheme'] ?? '') !== 'https' || isset($p['user']) || isset($p['pass']) || isset($p['port'])) {
            return false;
        }
        $prefix = self::HOSTS[strtolower($p['host'] ?? '')] ?? null;

        return $prefix !== null && ($prefix === '' || str_starts_with($p['path'] ?? '', $prefix));
    }

    /** أول رابط خرائط مقبول في نص حر */
    public static function find(?string $text): ?string
    {
        preg_match_all('~https?://[^\s<>"\'،]+~u', (string) $text, $m);
        foreach ($m[0] as $url) {
            $url = rtrim($url, '.,;)');
            if (self::allowed($url)) {
                return $url;
            }
        }

        return null;
    }
}
