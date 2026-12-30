<?php

namespace App\Marketing;

use App\Models\OnlineStore;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * مصدر الطلب ورحلة العميل (TAS-4162):
 * كل زيارة للمتجر بوسوم UTM أو بمعرّف نقرة إعلانية أو من موقع آخر تُضاف «لمسة» في كوكي المتجر (حتى 10 لمسات، 90 يومًا)،
 * وعند الطلب تُنسخ في online_orders.attribution (الأولى والأخيرة والرحلة ومعرّفات النقر) وتُحدد قناته من آخر لمسة.
 */
class Attribution
{
    /** معرّف النقرة ← المنصة */
    public const CLICK_IDS = ['gclid' => 'google', 'gbraid' => 'google', 'wbraid' => 'google', 'fbclid' => 'meta', 'ttclid' => 'tiktok', 'ScCid' => 'snap', 'twclid' => 'x', 'msclkid' => 'microsoft', 'yclid' => 'yandex'];

    /** القناة ← الاسم في التقارير */
    public const CHANNELS = [
        'google' => 'Google Ads', 'meta' => 'Meta', 'tiktok' => 'TikTok', 'snap' => 'Snapchat', 'x' => 'X', 'microsoft' => 'Microsoft Ads', 'yandex' => 'Yandex',
        'email' => 'البريد', 'sms' => 'الرسائل النصية', 'whatsapp' => 'واتساب', 'influencer' => 'المؤثرون',
        'organic' => 'البحث المجاني', 'social' => 'التواصل الاجتماعي', 'referral' => 'مواقع أخرى', 'campaign' => 'حملات أخرى', 'direct' => 'زيارة مباشرة',
    ];

    private const SOURCES = [
        'google' => ['google', 'adwords', 'gads', 'youtube'], 'meta' => ['facebook', 'fb', 'instagram', 'ig', 'meta', 'messenger'], 'tiktok' => ['tiktok'],
        'snap' => ['snapchat', 'snap'], 'x' => ['twitter', 'x'], 'microsoft' => ['bing', 'microsoft'], 'yandex' => ['yandex'],
        'email' => ['email', 'newsletter', 'mail'], 'sms' => ['sms'], 'whatsapp' => ['whatsapp', 'wa'],
    ];

    private const PAID = ['cpc', 'ppc', 'paid', 'paidsocial', 'paid_social', 'paid-social', 'cpm', 'ads', 'ad', 'display', 'catalog', 'shopping'];

    private const SEARCH = ['google.', 'bing.', 'yahoo.', 'duckduckgo.', 'yandex.', 'baidu.', 'ecosia.', 'search.brave.'];

    private const SOCIAL = ['facebook.com' => 'meta', 'instagram.com' => 'meta', 'fb.com' => 'meta', 't.co' => 'x', 'twitter.com' => 'x', 'x.com' => 'x', 'tiktok.com' => 'tiktok', 'snapchat.com' => 'snap', 'whatsapp.com' => 'whatsapp', 'wa.me' => 'whatsapp', 'youtube.com' => 'google', 'linkedin.com' => null, 't.me' => null];

    public const MAX_TOUCHES = 10;

    public static function cookieName(OnlineStore $store): string
    {
        return 'lf_mkt_'.$store->id;
    }

    /** لمسة من هذه الزيارة، وnull إن لم يكن فيها مصدر (زيارة داخلية أو مباشرة) */
    public static function touchFrom(Request $request): ?array
    {
        $utm = collect(['source', 'medium', 'campaign', 'term', 'content'])->mapWithKeys(fn ($k) => [$k => self::clip($request->query('utm_'.$k))])->filter()->all();
        $click = collect(array_keys(self::CLICK_IDS))->mapWithKeys(fn ($k) => [$k => self::clip($request->query($k), 255)])->filter()->all();
        $ref = strtolower((string) parse_url((string) $request->headers->get('referer'), PHP_URL_HOST));
        $ref = preg_replace('/^(www\.|m\.|l\.|lm\.)/', '', $ref);
        $external = $ref !== '' && $ref !== preg_replace('/^www\./', '', strtolower($request->getHost()));
        if (! $utm && ! $click && ! $external && ! $request->filled('ref')) {
            return null;
        }
        $touch = $utm + array_filter(['click' => $click ?: null, 'ref' => $external ? mb_substr($ref, 0, 120) : null, 'inf' => self::clip($request->query('ref'), 60),
            'path' => mb_substr('/'.ltrim($request->path(), '/'), 0, 200), 'at' => now()->timestamp]);
        $touch['ch'] = self::channel($touch);

        return $touch;
    }

    /** تُضاف لمسة الزيارة إلى كوكي المتجر (لا تتكرر اللمسة نفسها في نصف ساعة) */
    public static function remember(Request $request, OnlineStore $store, Response $response): void
    {
        $touch = self::touchFrom($request);
        if (! $touch) {
            return;
        }
        $list = self::touches($request, $store);
        $last = end($list) ?: null;
        if ($last && ($last['ch'] ?? null) === $touch['ch'] && ($last['campaign'] ?? null) === ($touch['campaign'] ?? null) && $touch['at'] - ($last['at'] ?? 0) < 1800) {
            return;
        }
        $list = array_slice([...$list, $touch], -self::MAX_TOUCHES);
        $response->headers->setCookie(Cookie::create(self::cookieName($store), base64_encode(json_encode($list, JSON_UNESCAPED_UNICODE)), now()->addDays(90), '/', null, null, true, false, 'lax'));
    }

    /** @return list<array> لمسات الكوكي */
    public static function touches(Request $request, OnlineStore $store): array
    {
        $raw = json_decode((string) base64_decode((string) $request->cookie(self::cookieName($store)), true), true);

        return is_array($raw) ? array_values(array_filter($raw, fn ($t) => is_array($t) && isset($t['ch'], self::CHANNELS[$t['ch']]))) : [];
    }

    /**
     * الإحالة للطلب: من الكوكي، ومعها لمسة الطلب نفسه إن جاء بوسوم (مثل الطلب من رابط مباشر).
     *
     * @return array{0: string, 1: ?array} [القناة، الإحالة]
     */
    public static function forOrder(Request $request, OnlineStore $store, ?int $influencerId = null): array
    {
        $list = self::touches($request, $store);
        if ($t = self::touchFrom($request)) {
            $list[] = $t;
        }
        $browser = ServerEvents::browser($request); // لمطابقة التحويل في الإرسال من الخادم
        if (! $list) {
            return [$influencerId ? 'influencer' : 'direct', ['browser' => $browser]];
        }
        $first = $list[0];
        $last = end($list);
        $clicks = array_merge(...array_map(fn ($t) => (array) ($t['click'] ?? []), $list));

        return [$last['ch'], array_filter(['first' => $first, 'last' => $last, 'journey' => $list, 'click' => $clicks ?: null, 'browser' => $browser])];
    }

    /** قناة اللمسة: معرّف النقرة أولًا، ثم مصدر UTM، ثم الموقع المُحيل */
    public static function channel(array $t): string
    {
        foreach (array_keys((array) ($t['click'] ?? [])) as $k) {
            return self::CLICK_IDS[$k];
        }
        if ($src = strtolower((string) ($t['source'] ?? ''))) {
            foreach (self::SOURCES as $ch => $names) {
                if (in_array($src, $names, true) || collect($names)->contains(fn ($n) => strlen($n) > 3 && str_contains($src, $n))) {
                    $paid = in_array(strtolower((string) ($t['medium'] ?? '')), self::PAID, true);
                    // مصدر منصة إعلانية بوسيط غير مدفوع (مثل منشور عادي في إنستغرام) = تواصل اجتماعي، إلا البريد والرسائل
                    return $paid || in_array($ch, ['email', 'sms', 'whatsapp'], true) || ! isset($t['medium']) ? $ch : (in_array($ch, ['google', 'microsoft', 'yandex'], true) ? 'organic' : 'social');
                }
            }
            if (in_array(strtolower((string) ($t['medium'] ?? '')), ['influencer', 'affiliate'], true)) {
                return 'influencer';
            }

            return 'campaign';
        }
        if (! empty($t['inf'])) {
            return 'influencer';
        }
        $ref = (string) ($t['ref'] ?? '');
        if ($ref === '') {
            return 'direct';
        }
        foreach (self::SEARCH as $s) {
            if (str_starts_with($ref, $s) || str_contains($ref, '.'.$s)) {
                return 'organic';
            }
        }
        foreach (self::SOCIAL as $host => $ch) {
            if ($ref === $host || str_ends_with($ref, '.'.$host)) {
                return in_array($ch, ['whatsapp'], true) ? $ch : 'social';
            }
        }

        return 'referral';
    }

    private static function clip(mixed $v, int $max = 100): ?string
    {
        return is_string($v) && trim($v) !== '' ? mb_substr(trim(strip_tags($v)), 0, $max) : null;
    }
}
