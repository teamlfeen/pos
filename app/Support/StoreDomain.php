<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\Establishment;
use App\Models\EstablishmentDomain;
use App\Models\OnlineStore;
use App\Services\MenuSlug;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

/**
 * النطاقات الخاصة لكل متجر (pos.mystore.com): التحقق من إشارة DNS، والمتجر الحالي حين يُطلب الموقع بنطاقه،
 * وبناء الروابط العامة (الفاتورة، والمتجر، والقائمة، والمحفظة…) بنطاق المتجر حين يكون مفعّلًا.
 * لكل منشأة نطاق لكل غرض (TAS-2730): الأساسي، والمتجر الإلكتروني (store.*)، والمنيو الإلكتروني (branch.menu وtable.menu).
 */
class StoreDomain
{
    /** المنشأة التي طُلب الموقع بنطاقها (يضبطها ResolveStoreDomain) */
    private static ?Establishment $current = null;

    /** غرض النطاق المطلوب به الموقع: main أو store أو menu */
    private static string $purpose = 'main';

    /** بادئات المسارات لكل غرض غير الأساسي: تُبنى روابطها بنطاق الغرض، ولا يُفتح على نطاقه غيرها */
    public const PURPOSE_ROUTES = [
        'store' => ['store.'],
        'menu' => ['branch.menu', 'table.menu'],
    ];

    /** منشأة سياق مؤقت لبناء الروابط خارج طلب مستخدم (المهام الخلفية) */
    private static ?Establishment $context = null;

    /** للاختبارات: بديل dns_get_record ‏(domain) => list<array{type:string, ip?:string, target?:string}> */
    public static ?Closure $resolver = null;

    public static function setCurrent(?Establishment $est, string $purpose = 'main'): void
    {
        self::$current = $est;
        self::$purpose = $est ? $purpose : 'main';
    }

    public static function currentPurpose(): string
    {
        return self::$purpose;
    }

    /** غرض الرابط من اسم المسار */
    public static function purposeOf(string $route): string
    {
        foreach (self::PURPOSE_ROUTES as $purpose => $prefixes) {
            foreach ($prefixes as $prefix) {
                if (str_starts_with($route, $prefix)) {
                    return $purpose;
                }
            }
        }

        return 'main';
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
        array_push($hosts, ...Brand::hosts());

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
        $reserved = array_filter(array_map('trim', explode(',', strtolower((string) config('platform.reserved_suffix')))));
        if (self::isMainHost($domain) || collect($reserved)->contains(fn ($r) => $domain === $r || str_ends_with($domain, '.'.$r))) {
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

    /** للاختبارات: بديل فحص الشهادة ‏(domain) => array{ok:bool, error:?string} */
    public static ?Closure $sslProbe = null;

    /**
     * يفحص شهادة الأمان: اتصال TLS بالنطاق على 443 مع التحقق من الشهادة واسمها (TAS-2769).
     *
     * @return array{ok:bool, error:?string}
     */
    public static function checkSsl(string $domain): array
    {
        if (self::$sslProbe) {
            return (self::$sslProbe)($domain);
        }
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $domain, 'SNI_enabled' => true]]);
        $socket = @stream_socket_client('ssl://'.$domain.':443', $code, $message, 6, STREAM_CLIENT_CONNECT, $ctx);
        if ($socket) {
            fclose($socket);

            return ['ok' => true, 'error' => null];
        }

        return ['ok' => false, 'error' => __('لم تصدر شهادة الأمان بعد. تصدر تلقائيًا عند أول زيارة للنطاق بعد التفعيل، ثم أعد التحقق.')];
    }

    /**
     * رابط التحويل لصفحة متجر أو منيو تُطلب على نطاق المنصة، حين يكون لمنشأتها نطاق مفعّل لغرضها اختار التاجر التحويل إليه.
     */
    public static function redirectFor(Request $request): ?string
    {
        if (! in_array($request->method(), ['GET', 'HEAD'], true)) {
            return null;
        }
        $seg = $request->segments();
        $estId = match ($seg[0] ?? null) {
            's' => isset($seg[1]) ? OnlineStore::query()->where('slug', $seg[1])->value('establishment_id') : null,
            'm' => isset($seg[1]) ? MenuSlug::find($seg[1])?->establishment_id : null,
            default => null,
        };
        if (! $estId) {
            return null;
        }
        $d = EstablishmentDomain::query()->where(['establishment_id' => $estId, 'purpose' => $seg[0] === 's' ? 'store' : 'menu', 'redirect' => true])
            ->whereNotNull('verified_at')->value('domain');

        return $d ? 'https://'.$d.'/'.$request->path().($request->getQueryString() ? '?'.$request->getQueryString() : '') : null;
    }

    /** النطاق المفعّل بهذا الاسم مع منشأته (للطلبات ولنقطة ask في Caddy) */
    public static function domainFor(string $host): ?EstablishmentDomain
    {
        return EstablishmentDomain::query()->with('establishment')->where('domain', strtolower($host))->whereNotNull('verified_at')->first();
    }

    public static function establishmentFor(string $host): ?Establishment
    {
        return self::domainFor($host)?->establishment;
    }

    /**
     * جذر روابط غرض (https://shop.mystore.com) أو null إن لم يُفعَّل له نطاق.
     * المتجر والمنيو بلا نطاق خاص يأخذان النطاق الأساسي إن وُجد، وإلا نطاق المنصة لغرضهما (store.lfeen.com وmenu.lfeen.com)،
     * والأساسي نطاق اللوحة (pos.lfeen.com) — TAS-2915.
     */
    public static function rootFor(?Establishment $est = null, string $purpose = 'main'): ?string
    {
        $est ??= self::$context ?? self::$current ?? auth()->user()?->establishment;
        $d = $est?->verifiedDomain($purpose) ?? ($purpose !== 'main' ? $est?->verifiedDomain('main') : null);

        // من بوابة لفين الطبي تبقى الروابط العامة (السند، والفاتورة) على نطاقها، فلا يستلم المريض نطاق نقطة البيع (BUG-4573)
        return $d ? 'https://'.$d->domain : Brand::root($purpose === 'main' ? (Brand::onMed() ? 'med' : 'pos') : $purpose);
    }

    /**
     * جذر رابط المسار: null = مضيف الطلب الحالي. على نطاق خاص يُبنى الرابط بنطاق غرضه، أو بنطاق المنصة
     * إن لم يكن لغرضه نطاق، لأن نطاق المتجر أو المنيو لا يفتح الفواتير ولا الدخول.
     */
    private static function targetRoot(string $name, ?Establishment $est): ?string
    {
        $root = self::rootFor($est, self::purposeOf($name));
        // على نطاق مشتركي النادي (TAS-3617) تبقى صفحات المتجر عليه بدل نطاق المتجر العام، فلا تنقطع جلسة المشترك
        if ($root !== null && $root === Brand::root('store') && Brand::onFit()) {
            $root = Brand::root('fit');
        }
        if (! self::$current) {
            return $root;
        }
        if ($root && parse_url($root, PHP_URL_HOST) === request()->getHost()) {
            return null;
        }

        return $root ?? rtrim((string) config('app.url'), '/');
    }

    /**
     * رابط عام (فاتورة، متجر، قائمة…) بنطاق غرضه حين يكون مفعّلًا، وإلا بالنطاق الأساسي للمتجر، وإلا بنطاق المنصة.
     */
    public static function route(string $name, mixed $parameters = [], bool $absolute = true, ?Establishment $est = null): string
    {
        if (! $absolute) {
            return route($name, $parameters, false);
        }
        $root = self::targetRoot($name, $est);
        if (! $root) {
            // على نطاق المنيو الخاص نفسه يبقى الرابط مختصرًا
            return self::$purpose === 'menu' && self::purposeOf($name) === 'menu'
                ? rtrim(url('/'), '/').Brand::shortPath('menu', route($name, $parameters, false)) : route($name, $parameters);
        }
        // على نطاق المنصة للمتجر أو المنيو يُختصر الرابط: store.lfeen.com/{slug} وmenu.lfeen.com/{token}،
        // وعلى نطاق المنيو الخاص أيضًا: menu.cookieme.sa/{امتداد الفرع} (TAS-3044)
        $purpose = self::purposeOf($name);
        $path = route($name, $parameters, false);
        if ($purpose === 'store' && $root === Brand::root('fit')) {
            return $root.Brand::shortPath('fit', $path);
        }
        $short = $purpose !== 'main' && ($root === Brand::root($purpose) || ($purpose === 'menu' && $root === self::ownRoot($est, 'menu')));

        return $root.($short ? Brand::shortPath($purpose, $path) : $path);
    }

    /** جذر النطاق الخاص بالغرض نفسه (لا الأساسي ولا نطاق المنصة) */
    private static function ownRoot(?Establishment $est, string $purpose): ?string
    {
        $est ??= self::$context ?? self::$current ?? auth()->user()?->establishment;
        $d = $est?->verifiedDomain($purpose);

        return $d ? 'https://'.$d->domain : null;
    }

    /** رابط موقّع (رمز QR للانضمام والحجز): التوقيع يشمل النطاق، فيُبنى بجذر نطاقه */
    public static function signedRoute(string $name, mixed $parameters = [], ?Establishment $est = null, mixed $expiration = null): string
    {
        $root = self::targetRoot($name, $est);
        if (! $root) {
            return URL::signedRoute($name, $parameters, $expiration);
        }
        // البروتوكول يُفرض أيضًا لأن forceRootUrl يأخذ بروتوكول الطلب الحالي
        URL::forceRootUrl($root);
        URL::forceScheme(parse_url($root, PHP_URL_SCHEME) ?: 'https');
        try {
            return URL::signedRoute($name, $parameters, $expiration);
        } finally {
            URL::forceRootUrl(null);
            URL::forceScheme(null);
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
