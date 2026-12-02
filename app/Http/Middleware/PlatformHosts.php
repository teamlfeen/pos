<?php

namespace App\Http\Middleware;

use App\Models\OnlineStore;
use App\Support\Brand;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * نطاقات المنصة (config/brand، TAS-2915)، قبل التوجيه:
 * - store.lfeen.com/{slug}… يفتح المتجر (‎/s/{slug}…‎)، وmenu.lfeen.com/{token}… يفتح قائمة الفرع (‎/m/{token}…‎).
 * - كل نطاق يعرض صفحاته فقط، وصفحة GET من غيرها تُحوَّل 301 إلى نطاق غرضها (المتجر والمنيو ولوحة المنصة واللوحة).
 * - النطاق القديم (pos.roydigi.com) يُحوَّل 301 بالمسار نفسه، عدا الواجهات البرمجية وMCP وإشعارات الدفع وكل طلب غير GET،
 *   فتبقى البطاقات وروابط الدفع والمساعدات المربوطة تعمل عليه.
 */
class PlatformHosts
{
    /** صفحات مشتركة تعمل على كل نطاق */
    private const SHARED = ['brand/*', 'build/*', 'media/*', 'storage/*', 'locale', 'locale/*', 'terms', 'privacy', 'cookies', 'en/terms', 'en/privacy', 'en/cookies', 'up', 'favicon.ico', 'robots.txt', 'api/*', '.well-known/*'];

    /** مسارات كل غرض على نطاقه */
    private const PATHS = [
        'store' => ['s/*', 'o/*', 'pay/*', 'lp/*', 'my-account', 'my-account/*', 'm/*', 't/*'],
        'menu' => ['m/*', 't/*', 'my-account', 'my-account/*'],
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
            return $next($request);
        }

        if (in_array($purpose, ['store', 'menu'], true) && ($path = $this->expand($purpose, $request))) {
            return $next($this->withPath($request, $path));
        }
        if (! $read || $request->has('signature')) {
            return $next($request);
        }
        if ($request->is('/')) {
            // جذر لوحة المنصة يفتحها، وجذر المتجر والمنيو وMCP يفتح الصفحة الرئيسية للمنصة
            $home = match ($purpose) {
                'admin' => '/admin',
                'pos' => null,
                default => ($r = Brand::root('pos')) ? $r.'/' : null,
            };

            return $home ? redirect()->away($home) : $next($request);
        }
        if ($purpose === 'pos') {
            // من لوحة التحكم: صفحات المتجر والمنيو ولوحة المنصة إلى نطاقاتها
            $to = $request->is('admin', 'admin/*') ? $this->on('admin', $request)
                : ($request->is('s/*') ? $this->on('store', $request) : ($request->is('m/*') ? $this->on('menu', $request) : null));

            return $to ? redirect()->away($to, 301) : $next($request);
        }
        if ($request->is(...self::PATHS[$purpose], ...self::SHARED)) {
            return $next($request);
        }
        $to = $this->target($request);

        return $to && parse_url($to, PHP_URL_HOST) !== $host ? redirect()->away($to, 301) : $next($request);
    }

    /** الرابط المقابل على نطاق غرض الصفحة */
    private function target(Request $request): ?string
    {
        $purpose = match (true) {
            $request->is('admin', 'admin/*') => 'admin',
            $request->is('s/*') => 'store',
            $request->is('m/*') => 'menu',
            default => 'pos',
        };

        return $this->on($purpose, $request) ?? $this->on('pos', $request);
    }

    private function on(string $purpose, Request $request): ?string
    {
        $root = Brand::root($purpose);
        $qs = $request->getQueryString();

        return $root ? $root.Brand::shortPath($purpose, '/'.ltrim($request->path(), '/')).($qs ? '?'.$qs : '') : null;
    }

    /** المسار الكامل لرابط مختصر على نطاق المتجر أو المنيو، أو null إن لم يكن مختصرًا */
    private function expand(string $purpose, Request $request): ?string
    {
        $seg = $request->segments()[0] ?? null;
        if ($seg === null || $request->is(...self::PATHS[$purpose], ...self::SHARED)) {
            return null;
        }
        $ok = $purpose === 'menu'
            ? preg_match('/^[A-Za-z0-9]{32}$/', $seg)
            : preg_match('/^[a-z0-9-]{3,40}$/', $seg) && OnlineStore::query()->where('slug', $seg)->exists();

        return $ok ? ($purpose === 'menu' ? '/m/' : '/s/').ltrim($request->path(), '/') : null;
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
