<?php

namespace App\Services;

use App\Http\Middleware\StoreGate;
use App\Models\OnlineStore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;

/**
 * زيارات المتجر الإلكتروني من الخادم (TAS-2885): تجميع يومي في store_stats (مقياس + بُعد → عدد)، دون أدوات خارجية ودون بيانات شخصية.
 * كوكي واحد لكل متجر (sst_<id>) فيه: يوم أول زيارة، ويوم آخر زيارة، ووقت آخر طلب صفحة، وخطوات القمع في الجلسة. الجلسة تنتهي بعد 30 دقيقة دون نشاط.
 * لا يُعد: الروبوتات، وطلبات HEAD والتحميل المسبق، والتاجر نفسه (موظف المنشأة أو رابط المعاينة).
 */
class StoreStats
{
    public const SESSION_MINUTES = 30;

    /** طول خانة الزيارات الحية بالدقائق (مقياس live، بُعده HH:MM) */
    public const LIVE_MINUTES = 5;

    /** خطوات القمع: بت لكل خطوة، والوصول إلى خطوة يحسب ما قبلها (الإضافة إلى السلة من القائمة عرضٌ للمنتج) */
    public const FUNNEL = ['product' => 1, 'cart' => 2, 'checkout' => 4, 'order' => 8];

    public const SOURCES = ['direct' => 'دخول مباشر', 'search' => 'محركات البحث', 'social' => 'التواصل الاجتماعي', 'campaign' => 'الحملات والمؤثرون', 'referral' => 'مواقع أخرى'];

    public const DEVICES = ['mobile' => 'جوال', 'tablet' => 'جهاز لوحي', 'desktop' => 'كمبيوتر'];

    private const BOTS = '/bot|crawl|spider|slurp|scrape|preview|headless|lighthouse|pagespeed|facebookexternalhit|whatsapp|telegram|discord|skype|curl|wget|python|httpclient|http-client|okhttp|go-http|java\/|axios|node-fetch|postman|monitor|pingdom|uptime|semrush|ahrefs|mj12|dotbot|petal|bytespider|gptbot|claude|perplexity/i';

    private const SEARCH = ['google.', 'bing.', 'yahoo.', 'duckduckgo.', 'yandex.', 'baidu.', 'ecosia.', 'naver.', 'search.brave.', 'qwant.'];

    private const SOCIAL = ['facebook.com', 'fb.com', 'fb.me', 'instagram.com', 't.co', 'twitter.com', 'x.com', 'tiktok.com', 'snapchat.com', 'whatsapp.com', 'wa.me', 'linkedin.com', 'lnkd.in', 'youtube.com', 'youtu.be', 't.me', 'telegram.org', 'pinterest.com', 'reddit.com', 'threads.net'];

    /** زائر حقيقي: طلب GET من متصفح، لا روبوت ولا تحميل مسبق ولا التاجر يتصفح متجره */
    public static function human(Request $request, ?OnlineStore $store = null): bool
    {
        $ua = (string) $request->userAgent();
        if (! $request->isMethod('GET') && ! $request->isMethod('POST') || $ua === '' || preg_match(self::BOTS, $ua)) {
            return false;
        }
        if (str_contains(strtolower($request->headers->get('Sec-Purpose', '').$request->headers->get('Purpose', '').$request->headers->get('X-Moz', '')), 'prefetch')) {
            return false;
        }

        return ! $store || ! StoreGate::previewing($store, $request);
    }

    /** صفحة من المتجر: الزيارة، والزائر اليومي (جديد أو عائد)، والجلسة بمصدرها وجهازها وساعتها، وخطوة القمع، ومشاهدة المنتج */
    public static function track(Request $request, OnlineStore $store, ?string $step = null, ?string $product = null, bool $page = true): void
    {
        $now = now(config('app.display_timezone'));
        $day = $now->toDateString();
        [$first, $last, $at, $bits] = self::read($request, $store);
        $pairs = $page ? [['visits', ''], ['live', self::bucket($now)]] : [];
        $first ??= $day;
        if ($page && $last !== $day) {
            $pairs[] = ['visitors', $first === $day ? 'new' : 'returning'];
            $last = $day;
        }
        if (! $at || $now->timestamp - $at > self::SESSION_MINUTES * 60) {
            $bits = 0;
            $source = self::source($request);
            array_push($pairs, ['sessions', ''], ['source', $source], ['device', self::device((string) $request->userAgent())], ['hour', (string) $now->hour]);
            if ($source !== 'direct' && $source !== 'campaign' && ($host = self::host($request))) {
                $pairs[] = ['referrer', $host];
            }
        }
        $pairs = [...$pairs, ...self::steps($bits, $step)];
        if ($product !== null) {
            $pairs[] = ['pview', $product];
        }
        self::bump($store->id, $pairs, $day);
        self::write($store, $first, $last ?? $day, $now->timestamp, $bits);
    }

    /** خانة الزيارات الحية (TAS-3769): بداية فترة الدقائق الخمس بصيغة HH:MM في يوم الزيارة */
    public static function bucket(\DateTimeInterface $at): string
    {
        $m = (int) $at->format('i');

        return $at->format('H').':'.str_pad((string) ($m - $m % self::LIVE_MINUTES), 2, '0', STR_PAD_LEFT);
    }

    /** الزيارات في آخر ساعة لكل متجر [store_id => عدد]: آخر 12 خانة من خانات الدقائق الخمس، وتعبر منتصف الليل إلى اليوم السابق */
    public static function lastHour(array $storeIds): array
    {
        $now = now(config('app.display_timezone'));
        $slots = collect(range(0, 60 / self::LIVE_MINUTES - 1))->map(fn ($i) => $now->copy()->subMinutes($i * self::LIVE_MINUTES))
            ->map(fn ($t) => $t->toDateString().' '.self::bucket($t))->flip();
        $rows = $storeIds ? DB::table('store_stats')->whereIn('online_store_id', $storeIds)->where('metric', 'live')
            ->whereIn('day', [$now->toDateString(), $now->copy()->subHour()->toDateString()])->get(['online_store_id', 'day', 'dim', 'hits']) : collect();
        $out = array_fill_keys($storeIds, 0);
        foreach ($rows as $r) {
            if ($slots->has(substr((string) $r->day, 0, 10).' '.$r->dim)) {
                $out[$r->online_store_id] += (int) $r->hits;
            }
        }

        return $out;
    }

    /** خانات الزيارات الحية لا تلزم بعد يومين، فتُحذف حتى لا يكبر الجدول بلا فائدة */
    public static function pruneLive(): int
    {
        return DB::table('store_stats')->where('metric', 'live')->where('day', '<', now(config('app.display_timezone'))->subDays(2)->toDateString())->delete();
    }

    /** الطلب تم: آخر خطوة في القمع لهذه الجلسة */
    public static function ordered(Request $request, OnlineStore $store): void
    {
        if (! self::human($request, $store)) {
            return;
        }
        $now = now(config('app.display_timezone'));
        [$first, $last, $at, $bits] = self::read($request, $store);
        if (! $at || $now->timestamp - $at > self::SESSION_MINUTES * 60) {
            $bits = 0;
        }
        self::bump($store->id, self::steps($bits, 'order'), $now->toDateString());
        self::write($store, $first ?? $now->toDateString(), $last ?? $now->toDateString(), $now->timestamp, $bits);
    }

    /** كلمة بحث في صفحة المنتجات (لا البحث الفوري أثناء الكتابة)، و«بلا نتائج» عندما لا يجد شيئًا */
    public static function search(Request $request, OnlineStore $store, string $q, int $results): void
    {
        $q = mb_substr(trim(preg_replace('/\s+/u', ' ', mb_strtolower($q))), 0, 60);
        if (mb_strlen($q) < 2 || $request->integer('page', 1) > 1 || ! self::human($request, $store)) {
            return;
        }
        self::bump($store->id, $results > 0 ? [['search', $q]] : [['search', $q], ['search_none', $q]]);
    }

    /** زيادة عدّادات اليوم: إنشاء الصفوف الناقصة ثم زيادتها بطلب واحد (يعمل على MySQL وSQLite) */
    public static function bump(int $storeId, array $pairs, ?string $day = null): void
    {
        $day ??= now(config('app.display_timezone'))->toDateString();
        $pairs = collect($pairs)->map(fn ($p) => [$p[0], mb_substr((string) $p[1], 0, 120)])->unique(fn ($p) => $p[0]."\0".$p[1])->values();
        if ($pairs->isEmpty()) {
            return;
        }
        DB::table('store_stats')->insertOrIgnore($pairs->map(fn ($p) => ['online_store_id' => $storeId, 'day' => $day, 'metric' => $p[0], 'dim' => $p[1], 'hits' => 0])->all());
        DB::table('store_stats')->where('online_store_id', $storeId)->where('day', $day)
            ->where(fn ($q) => $pairs->each(fn ($p) => $q->orWhere(fn ($w) => $w->where('metric', $p[0])->where('dim', $p[1]))))
            ->increment('hits');
    }

    public static function source(Request $request): string
    {
        if ($request->filled('ref') || $request->filled('r') || $request->filled('utm_source') || $request->filled('utm_campaign')) {
            return 'campaign';
        }
        $host = self::host($request);
        if (! $host) {
            return 'direct';
        }
        $ends = fn (array $list) => collect($list)->contains(fn ($d) => str_ends_with($d, '.') ? str_starts_with($host, $d) || str_contains($host, '.'.$d) : $host === $d || str_ends_with($host, '.'.$d));

        return match (true) {
            $ends(self::SEARCH) => 'search',
            $ends(self::SOCIAL) => 'social',
            default => 'referral',
        };
    }

    public static function device(string $ua): string
    {
        return match (true) {
            (bool) preg_match('/ipad|tablet|kindle|silk|playbook|android(?!.*mobile)/i', $ua) => 'tablet',
            (bool) preg_match('/mobi|iphone|ipod|android|blackberry|opera mini|iemobile/i', $ua) => 'mobile',
            default => 'desktop',
        };
    }

    /** نطاق الصفحة المحيلة إن كان موقعًا آخر */
    private static function host(Request $request): ?string
    {
        $host = strtolower((string) parse_url((string) $request->headers->get('referer'), PHP_URL_HOST));
        $host = preg_replace('/^(www\.|m\.|l\.|lm\.)/', '', $host);

        return $host === '' || $host === preg_replace('/^www\./', '', strtolower($request->getHost())) ? null : $host;
    }

    /** خطوات القمع الجديدة حتى الخطوة المطلوبة (مرة لكل جلسة) */
    private static function steps(int &$bits, ?string $step): array
    {
        if (! isset(self::FUNNEL[$step])) {
            return [];
        }
        $pairs = [];
        foreach (self::FUNNEL as $name => $bit) {
            if ($bit <= self::FUNNEL[$step] && ! ($bits & $bit)) {
                $bits |= $bit;
                $pairs[] = ['funnel_'.$name, ''];
            }
        }

        return $pairs;
    }

    private static function cookie(OnlineStore $store): string
    {
        return 'sst_'.$store->id;
    }

    /** @return array{0: ?string, 1: ?string, 2: ?int, 3: int} */
    private static function read(Request $request, OnlineStore $store): array
    {
        $parts = explode('|', (string) $request->cookie(self::cookie($store)));
        $date = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;

        return [$date($parts[0] ?? null), $date($parts[1] ?? null), ctype_digit($parts[2] ?? '') ? (int) $parts[2] : null, (int) ($parts[3] ?? 0) & 15];
    }

    private static function write(OnlineStore $store, string $first, string $last, int $at, int $bits): void
    {
        Cookie::queue(self::cookie($store), "{$first}|{$last}|{$at}|{$bits}", 60 * 24 * 365);
    }
}
