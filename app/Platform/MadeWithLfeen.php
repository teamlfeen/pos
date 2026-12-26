<?php

namespace App\Platform;

use App\Models\Establishment;
use App\Support\Brand;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

/**
 * شارة «صُنع بحب في لفين» أسفل كل متجر ومنيو وصفحة عامة (TAS-3191، طلب حسن 07/12).
 * - الرابط يفتح صفحة المنصة ‎/made-with-lfeen?from={id}&type=retail|restaurant على نطاق اللوحة،
 *   لا على نطاق المتجر الخاص (المتجر قد يكون على نطاق التاجر).
 * - أول نقرة من كل زائر لمتجر تُحسب في establishments.badge_clicks، ويُحفظ المتجر في كوكي لمدة الإحالة.
 * - من يسجّل بعدها يُنسب إلى ذلك المتجر (referred_by_establishment_id)، فيرى الأدمن من أين جاء.
 */
class MadeWithLfeen
{
    public const COOKIE = 'lfbadge';

    public const DAYS = 60;

    /** رابط الشارة لمتجر، ونوعه يختار فئة النشاط في التسجيل */
    public static function url(?Establishment $est, string $type = 'retail'): string
    {
        $root = Brand::root('pos') ?? rtrim((string) config('app.url'), '/');
        $q = array_filter(['from' => $est && ! $est->is_demo ? $est->id : null, 'type' => $type === 'restaurant' ? 'restaurant' : null]);
        $path = app()->getLocale() === 'en' ? '/en/made-with-lfeen' : '/made-with-lfeen';

        return $root.$path.($q ? '?'.http_build_query($q) : '');
    }

    /** تذييل الشارة في البريد الذي يصل عملاء المتجر: أنماط مضمّنة ونص بدل الشعار (برامج البريد لا تعرض SVG) */
    public static function mailFooter(?Establishment $est): string
    {
        return '<div style="border-top:1px solid #e2e8f0;margin-top:20px;padding-top:12px;text-align:center;font-size:12px;color:#64748b">'
            .'<a href="'.e(self::url($est)).'" style="color:#64748b;text-decoration:none">♥ '.e(__('صُنع بحب عبر لفين'))
            .' · <strong style="color:#0f172a">'.e(__('ابدأ مع لفين')).'</strong></a></div>';
    }

    /** المتجر الذي جاء منه الزائر: يُحسب مرة لكل زائر ويُحفظ في الكوكي */
    public static function visit(Request $request): ?Establishment
    {
        $id = (int) $request->query('from');
        $est = $id > 0 ? Establishment::query()->whereKey($id)->where('is_demo', false)->first() : null;
        if (! $est) {
            return self::fromCookie($request);
        }
        if ((int) $request->cookie(self::COOKIE) !== $est->id) {
            Establishment::query()->whereKey($est->id)->increment('badge_clicks');
            Cookie::queue(self::COOKIE, (string) $est->id, self::DAYS * 24 * 60);
        }

        return $est;
    }

    public static function fromCookie(Request $request): ?Establishment
    {
        $id = (int) $request->cookie(self::COOKIE);

        return $id > 0 ? Establishment::query()->whereKey($id)->where('is_demo', false)->first() : null;
    }

    /** يُنسب المتجر الجديد إلى المتجر الذي جاء منه صاحبه (لا يُنسب المتجر إلى نفسه) */
    public static function attach(Establishment $new, Request $request): void
    {
        $from = self::fromCookie($request);
        if ($from && $from->id !== $new->id && ! $new->referred_by_establishment_id) {
            $new->forceFill(['referred_by_establishment_id' => $from->id])->save();
        }
        Cookie::queue(Cookie::forget(self::COOKIE));
    }
}
