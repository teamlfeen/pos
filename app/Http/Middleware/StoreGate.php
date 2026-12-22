<?php

namespace App\Http\Middleware;

use App\Models\OnlineStore;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * المتجر في الصيانة (TAS-2920): العميل يرى صفحة الصيانة فقط (503) في كل صفحات المتجر، ولا يصل إلى منتجاته ولا يطلب منه.
 * التاجر يرى المتجر كاملًا: الموظف المسجّل في المنشأة نفسها، أو من فتح رابط «معاينة المتجر» الموقّع (الجلسة 12 ساعة).
 * متابعة الطلبات القائمة (/o/{token}) لا تمر من هنا لأنها بلا رابط متجر.
 */
class StoreGate
{
    /** ما يبقى متاحًا في الصيانة: الصور التي تعرضها صفحة الصيانة، و«أبلغني عند الافتتاح»، ورابط المعاينة */
    private const OPEN_ROUTES = ['store.banner', 'store.cat-image', 'store.promo-image', 'store.page-image', 'store.open-alert', 'store.preview'];

    private const PREVIEW_HOURS = 12;

    public function handle(Request $request, Closure $next): Response
    {
        $slug = $request->route('slug');
        if (! is_string($slug) || $request->routeIs(...self::OPEN_ROUTES)) {
            return $next($request);
        }
        $store = OnlineStore::with('establishment')->where('slug', $slug)->first();
        abort_if($store?->payment_only, 404); // حساب الدفع الداخلي (TAS-3233) ليس متجرًا: لا صفحة عامة له
        $page = $request->boolean('maintenance') && $request->routeIs('store.show'); // التاجر يفتح صفحة الصيانة ليرى ما يراه العميل
        if (! $store || (! $store->maintenance && ! $page)) {
            return $next($request);
        }
        $preview = self::previewing($store, $request);
        if ($page && $preview) {
            return self::page($store, true);
        }
        if (! $store->maintenance || $preview) {
            return $next($request);
        }
        if (! $request->isMethod('GET') && ! $request->isMethod('HEAD')) {
            return response()->json(['message' => __('المتجر في الصيانة الآن، ولا يستقبل طلبات.')], 503);
        }

        return self::page($store, false);
    }

    private static function page(OnlineStore $store, bool $preview): Response
    {
        return response()->view('store.maintenance', ['store' => $store, 'est' => $store->establishment, 'preview' => $preview], $preview ? 200 : 503)
            ->header('Retry-After', (string) max(60, min(86400, (int) ($store->returnAt()?->diffInSeconds(now(), true) ?? 3600))));
    }

    /** هل الزائر هو التاجر: موظف المنشأة المسجّل، أو جلسة فتحها رابط المعاينة */
    public static function previewing(OnlineStore $store, ?Request $request = null): bool
    {
        $request ??= request();
        if (($user = $request->user()) && (int) $user->establishment_id === (int) $store->establishment_id) {
            return true;
        }
        $until = $request->hasSession() ? ($request->session()->get('store_preview', [])[$store->id] ?? 0) : 0;

        // أو معاينة المحرر المرئي برمز موقّع (TAS-3757)، ولو على نطاق المتجر الخاص بلا جلسة
        return $until > now()->getTimestamp() || ($request->query->has('editor') && \App\Services\StoreThemes::verify($store, $request->query('editor')));
    }

    /** يفتح المعاينة في هذه الجلسة (بعد التحقق من توقيع الرابط) */
    public static function startPreview(OnlineStore $store, Request $request): void
    {
        $all = array_filter((array) $request->session()->get('store_preview', []), fn ($t) => $t > now()->getTimestamp());
        $all[$store->id] = now()->addHours(self::PREVIEW_HOURS)->getTimestamp();
        $request->session()->put('store_preview', $all);
    }

    /** رابط «معاينة المتجر» للتاجر: موقّع لساعة، ويُبنى بنطاق المتجر لأن الجلسة تُفتح عليه */
    public static function previewUrl(OnlineStore $store, bool $maintenance = false): string
    {
        return \App\Support\StoreDomain::signedRoute('store.preview', ['slug' => $store->slug] + ($maintenance ? ['to' => 'maintenance'] : []), $store->establishment, now()->addHour());
    }
}
