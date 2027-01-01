<?php

namespace App\Services;

use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\StorePage;
use App\Models\StoreSubscriber;
use App\Support\StoreDomain;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * صفحات الهبوط (TAS-2977): الرابط القصير لكل صفحة (/l/{code}) وربطه بمؤثر، والإحصاءات اليومية
 * (الزيارة مرة لكل جلسة في اليوم، والنقرات على الأزرار والمنتجات، والاشتراكات)، والطلب يُسند لآخر صفحة زارها العميل خلال أسبوع.
 */
class StoreLanding
{
    public const EVENTS = ['click', 'convert'];

    public const COOKIE_DAYS = 7;

    /** رمز قصير فريد في المتجر: أحرف صغيرة وأرقام بلا الملتبسة (0 o 1 l i) */
    public static function newCode(OnlineStore $store): string
    {
        do {
            $code = substr(str_shuffle(str_repeat('abcdefghjkmnpqrstuvwxyz23456789', 3)), 0, 6);
        } while ($store->pages()->where('code', $code)->exists());

        return $code;
    }

    public static function shortUrl(OnlineStore $store, StorePage $page): ?string
    {
        return $page->code ? StoreDomain::route('store.page-short', [$store->slug, $page->code]) : null;
    }

    private static function cookieName(OnlineStore $store): string
    {
        return 'spg_'.$store->id;
    }

    /** زيارة صفحة منشورة: تُعد مرة في اليوم لكل جلسة، وتُحفظ الصفحة في كوكي المتجر لإسناد الطلب */
    public static function visit(Request $request, OnlineStore $store, StorePage $page): void
    {
        Cookie::queue(self::cookieName($store), (string) $page->id, self::COOKIE_DAYS * 24 * 60);
        $key = 'spg_seen.'.$page->id.'.'.now('Asia/Riyadh')->toDateString();
        if ($request->hasSession()) {
            if ($request->session()->get($key)) {
                return;
            }
            $request->session()->put($key, true);
        }
        self::bump($page, 'views');
    }

    /** حدث من الصفحة: نقرة على زر أو منتج، أو اشتراك */
    public static function record(StorePage $page, string $event): void
    {
        if (in_array($event, self::EVENTS, true)) {
            self::bump($page, ['click' => 'clicks', 'convert' => 'converts'][$event]);
        }
    }

    private static function bump(StorePage $page, string $column): void
    {
        $key = ['store_page_id' => $page->id, 'day' => now('Asia/Riyadh')->toDateString()];
        DB::table('store_page_stats')->insertOrIgnore($key);
        DB::table('store_page_stats')->where($key)->increment($column);
    }

    /** صفحة الهبوط المحفوظة في كوكي المتجر (إن كانت ما زالت في المتجر نفسه) */
    public static function fromCookie(Request $request, OnlineStore $store): ?int
    {
        $id = (int) $request->cookie(self::cookieName($store));

        return $id ? $store->pages()->whereKey($id)->value('id') : null;
    }

    /**
     * إحصاءات صفحات المتجر في آخر $days يومًا: [page_id => {views, clicks, converts, orders, sales}]
     */
    public static function stats(OnlineStore $store, int $days = 30): array
    {
        $from = now('Asia/Riyadh')->subDays($days - 1)->toDateString();
        $rows = DB::table('store_page_stats')->join('store_pages', 'store_pages.id', '=', 'store_page_stats.store_page_id')
            ->where('store_pages.online_store_id', $store->id)->where('store_page_stats.day', '>=', $from)
            ->groupBy('store_page_stats.store_page_id')
            ->selectRaw('store_page_stats.store_page_id AS page, SUM(views) AS views, SUM(clicks) AS clicks, SUM(converts) AS converts')->get()->keyBy('page');
        $orders = DB::table('online_orders')->where('online_store_id', $store->id)->whereNotNull('store_page_id')->where('created_at', '>=', now()->subDays($days))
            ->whereNotIn('status', ['cancelled', 'pending_payment'])
            ->groupBy('store_page_id')->selectRaw('store_page_id AS page, COUNT(*) AS orders, SUM(total) AS sales')->get()->keyBy('page');
        $out = [];
        foreach ($store->pages()->pluck('id') as $id) {
            $r = $rows[$id] ?? null;
            $o = $orders[$id] ?? null;
            $out[$id] = ['views' => (int) ($r->views ?? 0), 'clicks' => (int) ($r->clicks ?? 0), 'converts' => (int) ($r->converts ?? 0),
                'orders' => (int) ($o->orders ?? 0), 'sales' => round((float) ($o->sales ?? 0), 2)];
        }

        return $out;
    }

    /**
     * اشتراك من قسم «اشتراك بالجوال» في صفحة منشورة: المصدر في قائمة المشتركين اسم الصفحة
     *
     * @return array{0: StoreSubscriber, 1: bool}
     */
    public static function subscribe(OnlineStore $store, StorePage $page, string $rawPhone, ?Party $customer = null, ?string $ip = null): array
    {
        if (! $page->is_active || ! in_array('subscribe', array_column($page->sections(), 'type'), true)) {
            throw ValidationException::withMessages(['phone' => __('هذا الاشتراك لم يعد متاحًا.')]);
        }
        $result = StorePopups::addSubscriber($store, 'pg'.$page->id, Str::limit($page->title, 120, ''), $rawPhone, $customer, $ip);
        self::record($page, 'convert');

        return $result;
    }
}
