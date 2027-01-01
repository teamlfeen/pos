<?php

namespace App\Http\Middleware;

use App\Marketing\Attribution;
use App\Models\OnlineStore;
use App\Services\StoreStats;
use App\Services\StoreThemes;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** يعد زيارات صفحات المتجر بعد عرضها بنجاح (TAS-2885): الصفحة وخطوة القمع ومشاهدة المنتج */
class TrackStoreVisit
{
    /** الصفحات التي تُعد زيارة، وخطوة القمع لكل منها */
    private const PAGES = [
        'store.show' => null, 'store.products' => null, 'store.product' => 'product', 'store.cart' => 'cart', 'store.checkout' => 'checkout',
        'store.page' => null, 'store.occasion' => null, 'store.digital' => null, 'store.branches' => null, 'store.favorites' => null,
        'store.compare' => null, 'store.recent' => null, 'store.policies' => null, 'store.orders' => null,
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        // معاينة المحرر المرئي (TAS-3757): لا تُعد زيارة، ولا تُفهرس، ولا تُحفظ في ذاكرة أي وسيط
        if (StoreThemes::editing($request) || $request->query->has('editor')) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
            $response->headers->set('Cache-Control', 'no-store, private');

            return $response;
        }
        $name = (string) $request->route()?->getName();
        $quick = $name === 'store.quick'; // العرض السريع: مشاهدة منتج دون صفحة جديدة
        if ($response->getStatusCode() !== 200 || ! $request->isMethod('GET') || (! $quick && ! array_key_exists($name, self::PAGES))
            || ! is_string($slug = $request->route('slug')) || ! StoreStats::human($request)) {
            return $response;
        }
        $store = OnlineStore::where('slug', $slug)->first(['id', 'establishment_id', 'slug']);
        if (! $store || ! StoreStats::human($request, $store)) {
            return $response;
        }
        try {
            $product = $quick || $name === 'store.product' ? (string) $request->route('product') : null;
            StoreStats::track($request, $store, $quick ? 'product' : self::PAGES[$name], $product, ! $quick);
            Attribution::remember($request, $store, $response); // مصدر الزيارة ورحلة العميل لأدوات التسويق (TAS-4162)
        } catch (\Throwable $e) {
            report($e); // العدّ لا يُفشل الصفحة
        }

        return $response;
    }
}
