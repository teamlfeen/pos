<?php

namespace App\Http\Middleware;

use App\Models\Branch;
use App\Models\Establishment;
use App\Models\OnlineStore;
use App\Services\GymMemberships;
use App\Services\MenuSlug;
use App\Support\Brand;
use App\Support\StoreDomain;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * نطاقات المنصة (config/brand، TAS-2915)، قبل التوجيه:
 * - store.lfeen.com/{slug}… يفتح المتجر (‎/s/{slug}…‎)، وmenu.lfeen.com/{token}… يفتح قائمة الفرع (‎/m/{token}…‎)،
 * - نطاق الخرائط (TAS-3206): جذره خريطة متاجر لفين (‎/places‎)، وmaps.lfeen.com/b/{slug}… صفحة فروع المنشأة،
 *   والروابط القديمة maps.lfeen.com/{slug}… (TAS-3204) و‎/فروع/{slug}…‎ (TAS-3206) تُحوَّل إليها 301.
 * - كل نطاق يعرض صفحاته فقط، وصفحة GET من غيرها تُحوَّل 301 إلى نطاق غرضها (المتجر والمنيو ولوحة المنصة واللوحة).
 * - النطاق القديم (pos.roydigi.com) يُحوَّل 301 بالمسار نفسه، عدا الواجهات البرمجية وMCP وإشعارات الدفع وكل طلب غير GET،
 *   فتبقى البطاقات وروابط الدفع والمساعدات المربوطة تعمل عليه.
 * - بوابة مشتركي النادي (fit.lfeen.com، TAS-3617): ‎/{slug}‎ «عضويتي» (‎/s/{slug}/membership‎)، و‎/{slug}/store‎ واجهة المتجر،
 *   و‎/{slug}/…‎ بقية صفحات المتجر (الدخول، والباقات، والسلة، والدفع)، فتبقى جلسة المشترك على نطاق واحد.
 * - بوابة لفين الطبي (med.lfeen.com، TAS-3064): جذرها الاستقبال والزيارات، وصفحات القسم الطبي والمختبر على pos تُحوَّل إليها.
 *   وبقية صفحات اللوحة تعمل عليها كما هي (الفاتورة بعد الزيارة…) فلا ينقطع شيء بين البوابتين.
 */
class PlatformHosts
{
    /** صفحات مشتركة تعمل على كل نطاق */
    private const SHARED = ['brand/*', 'build/*', 'media/*', 'storage/*', 'locale', 'locale/*', 'terms', 'privacy', 'cookies', 'en/terms', 'en/privacy', 'en/cookies', 'up', 'favicon.ico', 'robots.txt', 'api/*', '.well-known/*'];

    /** مسارات كل غرض على نطاقه */
    private const PATHS = [
        'store' => ['s/*', 'o/*', 'pay/*', 'lp/*', 'lfp/*', 'c/*', 'my-account', 'my-account/*', 'm/*', 't/*'],
        'fit' => ['s/*', 'o/*', 'pay/*', 'lp/*', 'lfp/*', 'c/*', 'my-account', 'my-account/*', 'booking/*', 'ap/*'], // الحجز داخل البوابة (TAS-3618)
        'menu' => ['m/*', 't/*', 'my-account', 'my-account/*'],
        'maps' => ['b/*', 'places', 'places/*', 'places.json'],
        'admin' => ['admin', 'admin/*'],
        'mcp' => ['mcp', 'oauth/*', 'u/*', 'login', 'en/login', 'logout', 'forgot-password', 'en/forgot-password', 'reset-password', 'reset-password/*'],
    ];

    /** ما لا يُحوَّل من النطاق القديم: يُطلب آليًا أو يحمل توقيعًا مرتبطًا بالمضيف */
    private const LEGACY_KEEP = ['api/*', 'mcp', 'oauth/*', '.well-known/*', 'u/*', 'payments/*', 'up', 'build/*', 'brand/*', 'media/*', 'storage/*'];

    public function handle(Request $request, Closure $next): Response
    {
        $host = strtolower($request->getHost());
        $read = in_array($request->method(), ['GET', 'HEAD'], true);

        if (Brand::isLegacy($host)) {
            return $read && ! $request->is(...self::LEGACY_KEEP) && ! $request->has('signature') && ($to = $this->target($request))
                ? redirect()->away($to, 301) : $next($request);
        }
        $purpose = Brand::purposeOf($host);
        if (! $purpose) {
            // نطاق المنيو الخاص (menu.cookieme.sa/{امتداد الفرع أو رمزه}) يفتح قائمة الفرع (TAS-3044)
            return $next(($path = $this->expandOwnMenu($host, $request)) ? $this->withPath($request, $path) : $request);
        }

        if ($purpose === 'pay') {
            // النطاق القصير لروابط الدفع (TAS-3099): ‎/{رمز}‎ ← ‎/lp/{رمز}‎، وغيره إلى صفحته على نطاق غرضه
            $seg = $request->path();
            if (preg_match('/^[A-Za-z0-9]{8}$/', $seg)) {
                return $next($this->withPath($request, '/lp/'.$seg));
            }

            return $read && ! $request->is(...self::SHARED) && ($to = $request->is('/') ? (($r = Brand::root('pos')) ? $r.'/' : null) : $this->target($request))
                ? redirect()->away($to, 301) : $next($request);
        }
        if ($purpose === 'maps' && ($res = $this->maps($request, $next, $read))) {
            return $res;
        }
        if ($purpose === 'store' && $read && ! $request->has('signature') && ($to = $this->fitPortal($request))) {
            return redirect()->away($to, 301);
        }
        if (in_array($purpose, ['store', 'menu', 'fit'], true) && ($path = $this->expand($purpose, $request))) {
            return $next($this->withPath($request, $path));
        }
        if (! $read || $request->has('signature')) {
            return $next($request);
        }
        // على نطاق الخرائط: الرابط الطويل ‎/places‎ (مثل عودة زر اللغة) إلى الجذر
        if ($purpose === 'maps' && $request->is('places')) {
            return redirect()->away($this->on('maps', $request), 301);
        }
        if ($request->is('/')) {
            // جذر لوحة المنصة يفتحها، وجذر المتجر والمنيو وMCP يفتح الصفحة الرئيسية للمنصة
            $home = match ($purpose) {
                'admin' => '/admin',
                'med' => '/medical',
                'pos' => null,
                default => ($r = Brand::root('pos')) ? $r.'/' : null,
            };

            return $home ? redirect()->away($home) : $next($request);
        }
        if ($purpose === 'pos' || $purpose === 'med') {
            // من لوحة التحكم وبوابة لفين الطبي: صفحات المتجر والمنيو ولوحة المنصة إلى نطاقاتها، والقسم الطبي من pos إلى بوابته
            $to = $request->is('admin', 'admin/*') ? $this->on('admin', $request)
                : ($request->is('s/*', 'c/*') ? $this->on('store', $request) : ($request->is('m/*') ? $this->on('menu', $request) : ($request->is('b/*', 'places') ? $this->on('maps', $request)
                : ($purpose === 'pos' && $request->is(...Brand::MED_PATHS) ? $this->on('med', $request) : null))));
            // رابط المتجر المختصر على نطاق اللوحة (pos.lfeen.com/{slug}) يُحوَّل إلى نطاق المتجر، ما لم يكن صفحة في اللوحة
            if (! $to && $purpose === 'pos' && ($path = $this->expand('store', $request)) && ! $this->routed($request)) {
                $to = $this->on('store', $this->withPath($request, $path));
            }

            return $to ? redirect()->away($to, 301) : $next($request);
        }
        if ($request->is(...self::PATHS[$purpose], ...self::SHARED)) {
            return $next($request);
        }
        $to = $this->target($request);

        return $to && parse_url($to, PHP_URL_HOST) !== $host ? redirect()->away($to, 301) : $next($request);
    }

    /**
     * جذر الرابط المولَّد (URL::formatHostUsing، BUG-3857): صفحة GET لا يخدمها نطاق المنصة الحالي تُبنى بجذر نطاق غرضها،
     * فرابط المسوّق المنسوخ من لوحة المنصة يكون pos.lfeen.com/r/… لا adminpos.lfeen.com/r/…
     * وصفحات النطاق نفسه والمشتركة والنماذج (غير GET) تبقى على نطاق الطلب حتى لا تنقطع الجلسة.
     */
    public static function linkRoot(string $root, mixed $route): string
    {
        $purpose = Brand::purposeOf((string) parse_url($root, PHP_URL_HOST));
        if (! $purpose || ! isset(self::PATHS[$purpose]) || ! $route instanceof Route || $route->getDomain() || ! in_array('GET', $route->methods(), true)) {
            return $root;
        }
        $path = trim($route->uri(), '/');
        if (Str::is([...self::PATHS[$purpose], ...self::SHARED], $path)) {
            return $root;
        }

        return Brand::root(self::purposeFor(fn (string ...$p) => Str::is($p, $path))) ?? Brand::root('pos') ?? $root;
    }

    /** غرض الصفحة من مسارها: $is يطابق أنماط المسار */
    private static function purposeFor(Closure $is): string
    {
        return match (true) {
            $is('admin', 'admin/*') => 'admin',
            $is('s/*', 'c/*') => 'store', // محادثة العميل مع المتجر (‎/c/{رمز}‎) على نطاق المتجر وحده، حتى لا يختلف نطاق الصفحة عن نموذجها
            $is('m/*') => 'menu',
            $is('b/*', 'places') && Brand::root('maps') => 'maps',
            $is(...Brand::MED_PATHS) && Brand::root('med') => 'med',
            default => 'pos',
        };
    }

    /** الرابط المقابل على نطاق غرض الصفحة */
    private function target(Request $request): ?string
    {
        return $this->on(self::purposeFor($request->is(...)), $request) ?? $this->on('pos', $request);
    }

    private function on(string $purpose, Request $request): ?string
    {
        $root = Brand::root($purpose);
        $qs = $request->getQueryString();

        return $root ? $root.Brand::shortPath($purpose, '/'.ltrim($request->path(), '/')).($qs ? '?'.$qs : '') : null;
    }

    /**
     * مسارات نطاق الخرائط قبل التوجيه: الجذر خريطة المتاجر، و‎/b/{slug}…‎ صفحة فروع المنشأة، و‎/sitemap.xml‎ خريطة الموقع،
     * والروابط القديمة ‎/{slug}…‎ و‎/branches/{slug}…‎ و‎/فروع/{slug}…‎ تُحوَّل 301 إلى ‎/b/{slug}…‎. null = يكمل الوسيط كالمعتاد.
     */
    private function maps(Request $request, Closure $next, bool $read): ?Response
    {
        $segs = $request->segments();
        $first = $segs[0] ?? null;
        if ($first === null) {
            return $next($this->withPath($request, '/places'));
        }
        if ($first === 'sitemap.xml' && count($segs) === 1) {
            return $next($this->withPath($request, '/places/sitemap.xml'));
        }
        $rest = implode('/', array_map('rawurlencode', array_slice($segs, 1)));
        if ($first === Brand::MAPS_BRANCHES && $rest !== '') {
            return $next($this->withPath($request, '/b/'.$rest));
        }
        if (! $read || $request->has('signature')) {
            return null;
        }
        $old = in_array($first, ['branches', Brand::MAPS_BRANCHES_OLD], true) && $rest !== '' ? '/b/'.$rest : $this->expand('maps', $request);

        return $old ? redirect()->away($this->on('maps', $this->withPath($request, $old)), 301) : null;
    }

    /**
     * على نطاق المتجر: بوابة النادي (gym_portal، TAS-3618) لا تفتح متجرًا، فكل صفحاتها تُحوَّل إلى fit بالمسار نفسه.
     * و«عضويتي» في متجر النادي القديم (‎/{slug}/membership‎ أو ‎/s/{slug}/membership‎) إلى بوابته إن كان رابطها على fit (TAS-3617)
     */
    private function fitPortal(Request $request): ?string
    {
        if (! ($fit = Brand::root('fit')) || ! preg_match('#^(?:s/)?([a-z0-9-]{3,40})(/.*)?$#', $request->path(), $m)) {
            return null;
        }
        $rest = $m[2] ?? '';
        $store = OnlineStore::query()->where(['slug' => $m[1], 'payment_only' => false])->first();
        $est = $store && ($store->gym_portal || $rest === '/membership') ? $store->establishment : null;
        $portal = $est && GymMemberships::on($est) ? GymMemberships::portalUrl($est) : null;
        if (! $portal || ! str_starts_with($portal, $fit.'/')) {
            return null; // النادي الذي له نطاق خاص يبقى على نطاقه
        }
        $qs = $request->getQueryString();
        $to = $store->gym_portal ? $fit.'/'.$store->slug.(in_array($rest, ['', '/membership'], true) ? '' : $rest) : $portal;

        return $to.($qs ? '?'.$qs : '');
    }

    /** المسار الكامل لرابط مختصر على نطاق المتجر أو المنيو أو النادي، أو null إن لم يكن مختصرًا */
    private function expand(string $purpose, Request $request): ?string
    {
        $seg = $request->segments()[0] ?? null;
        if ($seg === null || $request->is(...self::PATHS[$purpose], ...self::SHARED)) {
            return null;
        }
        $ok = match ($purpose) {
            'menu' => preg_match('/^[A-Za-z0-9]{32}$/', $seg) || (preg_match('/^[a-z0-9-]{3,30}$/', $seg) && Branch::query()->where('menu_slug', $seg)->exists()),
            'maps' => preg_match('/^[a-z0-9-]{3,40}$/', $seg) && Establishment::query()->where('branches_slug', $seg)->exists(),
            default => preg_match('/^[a-z0-9-]{3,40}$/', $seg) && OnlineStore::query()->where(['slug' => $seg, 'payment_only' => false])->exists(),
        };

        if ($ok && $purpose === 'fit') {
            $rest = substr($request->path(), strlen($seg));

            return '/s/'.$seg.match ($rest) {
                '' => '/membership', '/'.Brand::FIT_STORE => '', default => $rest
            };
        }

        return $ok ? (['menu' => '/m/', 'maps' => '/b/'][$purpose] ?? '/s/').ltrim($request->path(), '/') : null;
    }

    /** مسار قائمة الفرع لرابط مختصر على نطاق منيو خاص، لفرع من المنشأة نفسها فقط */
    private function expandOwnMenu(string $host, Request $request): ?string
    {
        $seg = $request->segments()[0] ?? null;
        if ($seg === null || ! preg_match('/^[A-Za-z0-9][A-Za-z0-9-]{2,31}$/', $seg) || in_array($seg, ['up', 'locale', 'terms', 'privacy', 'cookies'], true) || StoreDomain::isMainHost($host)) {
            return null;
        }
        $domain = StoreDomain::domainFor($host);
        $branch = $domain?->purpose === 'menu' ? MenuSlug::find($seg) : null;

        return $branch && $branch->establishment_id === $domain->establishment_id ? '/m/'.ltrim($request->path(), '/') : null;
    }

    /** هل للمسار صفحة مسجّلة في التطبيق */
    private function routed(Request $request): bool
    {
        try {
            app('router')->getRoutes()->match($request);

            return true;
        } catch (HttpException) {
            return false;
        }
    }

    /** نسخة من الطلب بمسار آخر (الاستعلام والمحتوى والترويسات كما هي) */
    private function withPath(Request $request, string $path): Request
    {
        $server = $request->server->all();
        $qs = $request->getQueryString();
        $server['REQUEST_URI'] = $path.($qs ? '?'.$qs : '');

        return $request->duplicate(server: $server);
    }
}
