<?php

namespace App\Models;

use App\Support\StoreDomain;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** رابط مختصر مخصّص لصفحة في المتجر مع وسوم UTM (TAS-4162): ‎/s/{slug}/go/{code}‎ */
class StoreShortLink extends Model
{
    public const UTM = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'];

    protected $guarded = ['id'];

    public function store()
    {
        return $this->belongsTo(OnlineStore::class, 'online_store_id');
    }

    /** الرابط المختصر الذي يُنشر */
    public function shortUrl(OnlineStore $store): string
    {
        return StoreDomain::route('store.go', [$store->slug, $this->code]);
    }

    /** الوجهة الكاملة بوسوم UTM */
    public function destination(OnlineStore $store): string
    {
        $base = rtrim(StoreDomain::route('store.show', $store->slug), '/');
        $utm = array_filter($this->only(self::UTM), fn ($v) => filled($v));
        [$path, $query] = array_pad(explode('?', $this->target, 2), 2, '');
        parse_str($query, $q);

        return $base.($path === '/' ? '' : $path).(($q + $utm) ? '?'.http_build_query($q + $utm) : '');
    }

    /**
     * مسار داخل المتجر فقط: يُقبل «/products»، أو رابط المتجر الكامل على أي نطاق له، فيُحفظ المسار بعد رابط المتجر.
     * null = رابط من موقع آخر (لا تحويل مفتوح إلى الخارج).
     */
    public static function normalizeTarget(OnlineStore $store, string $target): ?string
    {
        $t = trim($target);
        if (preg_match('~^https?://~i', $t)) {
            $u = parse_url($t);
            $path = $u['path'] ?? '/';
            $roots = collect([StoreDomain::route('store.show', $store->slug), route('store.show', $store->slug)])->map(fn ($r) => parse_url($r));
            $root = $roots->first(fn ($r) => strcasecmp($r['host'] ?? '', $u['host'] ?? '') === 0 && str_starts_with($path.'/', rtrim($r['path'] ?? '', '/').'/'));
            if (! $root) {
                return null;
            }
            $t = substr($path, strlen(rtrim($root['path'] ?? '', '/'))).(isset($u['query']) ? '?'.$u['query'] : '');
        }
        $t = '/'.ltrim($t, '/');

        return str_starts_with($t, '//') || preg_match('~[\s\\\\]~', $t) ? null : mb_substr($t, 0, 500);
    }

    /** اسم مختصر عشوائي غير مستخدم في المتجر */
    public static function freshCode(OnlineStore $store): string
    {
        do {
            $code = Str::lower(Str::random(6));
        } while (! preg_match('/^[a-z0-9]/', $code) || $store->shortLinks()->where('code', $code)->exists());

        return $code;
    }
}
