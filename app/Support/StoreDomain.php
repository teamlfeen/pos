<?php

namespace App\Support;

use App\Models\Establishment;
use Closure;

/**
 * النطاق الخاص لكل متجر (pos.mystore.com): التحقق من إشارة DNS، والمتجر الحالي حين يُطلب الموقع بنطاقه،
 * وبناء الروابط العامة (الفاتورة، والمتجر، والقائمة، والمحفظة…) بنطاق المتجر حين يكون مفعّلًا.
 */
class StoreDomain
{
    /** المنشأة التي طُلب الموقع بنطاقها (يضبطها ResolveStoreDomain) */
    private static ?Establishment $current = null;

    /** منشأة سياق مؤقت لبناء الروابط خارج طلب مستخدم (المهام الخلفية) */
    private static ?Establishment $context = null;

    /** للاختبارات: بديل dns_get_record ‏(domain) => list<array{type:string, ip?:string, target?:string}> */
    public static ?Closure $resolver = null;

    public static function setCurrent(?Establishment $est): void
    {
        self::$current = $est;
    }

    public static function current(): ?Establishment
    {
        return self::$current;
    }

    /** نطاقات المنصة نفسها (لا تُعامل نطاقَ متجر) @return list<string> */
    public static function mainHosts(): array
    {
        $hosts = array_map('trim', explode(',', (string) config('platform.main_hosts')));
        $hosts[] = parse_url((string) config('app.url'), PHP_URL_HOST);

        return array_values(array_filter(array_unique(array_map('strtolower', [...$hosts, 'localhost', '127.0.0.1']))));
    }

    public static function isMainHost(string $host): bool
    {
        return in_array(strtolower($host), self::mainHosts(), true);
    }

    /** يوحّد ما يكتبه المستخدم: بلا بروتوكول ولا مسار ولا نقطة أخيرة، وبأحرف صغيرة */
    public static function normalize(?string $input): string
    {
        $d = strtolower(trim((string) $input));
        $d = preg_replace('~^[a-z]+://~', '', $d);
        $d = explode('/', $d)[0];
        $d = explode(':', $d)[0];

        return rtrim($d, '.');
    }

    /** سبب رفض النطاق، أو null إن كان صالحًا */
    public static function invalidReason(string $domain): ?string
    {
        if (! preg_match('/^(?=.{4,190}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,24}$/', $domain)) {
            return __('اكتب النطاق كاملًا مثل pos.mystore.com، بلا http ولا مسار.');
        }
        $reserved = strtolower((string) config('platform.reserved_suffix'));
        if (self::isMainHost($domain) || ($reserved && ($domain === $reserved || str_ends_with($domain, '.'.$reserved)))) {
            return __('هذا النطاق تابع للمنصة، فاختر نطاقًا تملكه.');
        }

        return null;
    }

    /** @return list<string> */
    public static function targetIps(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) config('platform.domain_ip')))));
    }

    /** المضيف الذي يشير إليه سجل CNAME للعميل: POS_DOMAIN_CNAME، وإلا مضيف المنصة نفسه (pos.roydigi.com) — لا يُعرض رقم IP للعميل */
    public static function targetCname(): ?string
    {
        $host = config('platform.domain_cname') ?: parse_url((string) config('app.url'), PHP_URL_HOST);

        return $host && ! filter_var($host, FILTER_VALIDATE_IP) && ! in_array($host, ['localhost', '127.0.0.1'], true) ? rtrim(strtolower((string) $host), '.') : null;
    }

    /** هل يصل مضيف CNAME فعلًا إلى خادمنا؟ (خلف وكيل مثل Cloudflare يشير إلى عناوين الوكيل فلا يعمل النطاق الخاص) */
    private static function cnameReachesServer(string $target): bool
    {
        if (! self::targetIps()) {
            return true;
        }
        $records = self::$resolver ? (self::$resolver)($target) : (@dns_get_record($target, DNS_A) ?: []);

        return collect($records)->contains(fn ($r) => ($r['type'] ?? '') === 'A' && in_array($r['ip'] ?? null, self::targetIps(), true));
    }

    /**
     * يتحقق أن النطاق يشير إلى الخادم: CNAME إلى المضيف المحدد، أو سجل A بعنوانه.
     *
     * @return array{ok:bool, found:list<string>, error:?string}
     */
    public static function check(string $domain): array
    {
        $records = self::$resolver ? (self::$resolver)($domain) : (@dns_get_record($domain, DNS_A | DNS_CNAME) ?: []);
        $found = [];
        $ok = false;
        $cnameNotReady = false;
        foreach ($records as $r) {
            if (($r['type'] ?? '') === 'CNAME') {
                $target = rtrim(strtolower((string) ($r['target'] ?? '')), '.');
                $found[] = 'CNAME '.$target;
                if ($target !== '' && $target === self::targetCname()) {
                    $reaches = self::cnameReachesServer($target);
                    $ok = $ok || $reaches;
                    $cnameNotReady = ! $reaches;
                }
            } elseif (($r['type'] ?? '') === 'A') {
                $found[] = 'A '.$r['ip'];
                $ok = $ok || in_array($r['ip'], self::targetIps(), true);
            }
        }
        $error = $ok ? null : ($cnameNotReady
            ? __('السجل صحيح ويشير إلى :target، لكن المنصة لم تُجهَّز بعد لاستقبال النطاقات الخاصة. تواصل مع الدعم، ثم أعد التحقق.', ['target' => self::targetCname()])
            : ($found
            ? __('النطاق يشير إلى :found وليس إلى خادمنا. عدّل السجل كما في التعليمات ثم أعد التحقق.', ['found' => implode('، ', $found)])
            : __('لم نجد سجل DNS للنطاق بعد. أضف السجل كما في التعليمات، وقد يستغرق انتشاره حتى ساعة.')));

        return ['ok' => $ok, 'found' => $found, 'error' => $error];
    }

    /** المنشأة المفعّل لها هذا النطاق (للطلبات ولنقطة ask في Caddy) */
    public static function establishmentFor(string $host): ?Establishment
    {
        return Establishment::query()->where('custom_domain', strtolower($host))->whereNotNull('domain_verified_at')->first();
    }

    /** جذر روابط المتجر العامة (https://pos.mystore.com) أو null إن لم يُفعَّل له نطاق */
    public static function rootFor(?Establishment $est = null): ?string
    {
        $est ??= self::$context ?? auth()->user()?->establishment;

        return $est?->custom_domain && $est->domain_verified_at ? 'https://'.$est->custom_domain : null;
    }

    /**
     * رابط عام (فاتورة، متجر، قائمة…) بنطاق المتجر حين يكون مفعّلًا، وإلا بنطاق المنصة.
     * داخل نطاق المتجر نفسه يكفي route() لأن المضيف هو نطاقه.
     */
    public static function route(string $name, mixed $parameters = [], bool $absolute = true, ?Establishment $est = null): string
    {
        if (! $absolute || self::$current) {
            return route($name, $parameters, $absolute);
        }
        $root = self::rootFor($est);

        return $root ? $root.route($name, $parameters, false) : route($name, $parameters);
    }

    /** رابط موقّع (رمز QR للانضمام والحجز): التوقيع يشمل النطاق، فيُبنى بجذر نطاق المتجر */
    public static function signedRoute(string $name, mixed $parameters = [], ?Establishment $est = null): string
    {
        $root = self::$current ? null : self::rootFor($est);
        if (! $root) {
            return \Illuminate\Support\Facades\URL::signedRoute($name, $parameters);
        }
        // البروتوكول يُفرض أيضًا لأن forceRootUrl يأخذ بروتوكول الطلب الحالي
        \Illuminate\Support\Facades\URL::forceRootUrl($root);
        \Illuminate\Support\Facades\URL::forceScheme('https');
        try {
            return \Illuminate\Support\Facades\URL::signedRoute($name, $parameters);
        } finally {
            \Illuminate\Support\Facades\URL::forceRootUrl(null);
            \Illuminate\Support\Facades\URL::forceScheme(null);
        }
    }

    /** يبني الروابط داخل $fn بنطاق منشأة محددة (المهام الخلفية بلا مستخدم) */
    public static function using(?Establishment $est, Closure $fn): mixed
    {
        [$prev, self::$context] = [self::$context, $est];
        try {
            return $fn();
        } finally {
            self::$context = $prev;
        }
    }
}
