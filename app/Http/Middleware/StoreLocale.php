<?php

namespace App\Http\Middleware;

use App\Support\Locales;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * لغة المتجر الإلكتروني للعميل (TAS-2760): زر اللغة يرسل ‎?lang=ar|en فيُحفظ الاختيار في الجلسة (store_lang)
 * ثم يعود إلى الرابط نفسه بلا المعامل. بلا اختيار: العربية. لا تتأثر بلغة واجهة الموظف المسجّل في المتصفح نفسه.
 */
class StoreLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $pick = $request->query('lang');
        if ($request->isMethod('GET') && in_array($pick, Locales::BASE, true) && $request->hasSession()) {
            $request->session()->put('store_lang', $pick);
            $query = $request->except('lang');

            return redirect($request->url().($query ? '?'.http_build_query($query) : ''));
        }

        app()->setLocale(self::current($request));

        return $next($request);
    }

    public static function current(?Request $request = null): string
    {
        $request ??= request();
        $lang = $request->hasSession() ? $request->session()->get('store_lang') : null;

        return in_array($lang, Locales::BASE, true) ? $lang : 'ar';
    }
}
