<?php

namespace App\Services;

use App\Models\Establishment;
use App\Models\Influencer;
use App\Models\InfluencerCampaign;
use App\Models\OnlineStore;
use App\Support\Addons;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;

/**
 * المؤثرون والتسويق بالعمولة (TAS-2848).
 * الإسناد: invoices.influencer_id وonline_orders.influencer_id. الكود الخاص بالمؤثر (عرض بكود من «العروض الترويجية») يُسند البيع في نقطة البيع والمتجر،
 * ورابط ‎?ref= يحفظ المؤثر في كوكي المتجر 30 يومًا فيُسند طلب المتجر حتى بلا كود. الكود يغلب الرابط.
 * الأرقام بعد المرتجعات (إشعارات دائنة على الفواتير المسندة)، والمبيعات قبل الضريبة.
 */
class Influencers
{
    public const COOKIE_DAYS = 30;

    public static function on(?Establishment $est): bool
    {
        return Addons::on($est, 'influencers');
    }

    /** المؤثر صاحب الكود (مفعّل)، أو null */
    public static function forCode(int $estId, ?string $code): ?int
    {
        $code = Promotions::normalize($code);
        if (! $code) {
            return null;
        }

        return Influencer::where('influencers.establishment_id', $estId)->where('influencers.is_active', true)
            ->join('promotions', 'promotions.id', '=', 'influencers.promotion_id')->where('promotions.code', $code)
            ->value('influencers.id');
    }

    /** إسناد بيع: الكود أولًا ثم رابط التتبع */
    public static function attribute(Establishment $est, ?string $code, ?int $refId = null): ?int
    {
        if (! self::on($est)) {
            return null;
        }

        return self::forCode($est->id, $code) ?? $refId;
    }

    private static function cookieName(OnlineStore $store): string
    {
        return 'sref_'.$store->id;
    }

    /** زيارة بـ ‎?ref=: تُعد مرة في اليوم لكل جلسة، ويُحفظ المؤثر في كوكي المتجر */
    public static function track(Request $request, OnlineStore $store): void
    {
        $ref = strtolower(trim((string) $request->query('ref')));
        if ($ref === '' || strlen($ref) > 40 || ! self::on($store->establishment)) {
            return;
        }
        $id = Influencer::where('establishment_id', $store->establishment_id)->where('ref', $ref)->where('is_active', true)->value('id');
        if (! $id) {
            return;
        }
        Cookie::queue(self::cookieName($store), (string) $id, self::COOKIE_DAYS * 24 * 60);
        $day = now(config('app.display_timezone'))->toDateString();
        $key = 'sref_seen.'.$id.'.'.$day;
        if ($request->hasSession() && $request->session()->get($key)) {
            return;
        }
        $request->hasSession() && $request->session()->put($key, true);
        $updated = DB::table('influencer_visits')->where('influencer_id', $id)->where('day', $day)->increment('visits');
        if (! $updated) {
            DB::table('influencer_visits')->insertOrIgnore(['influencer_id' => $id, 'day' => $day, 'visits' => 1]);
        }
    }

    /** المؤثر المحفوظ في كوكي المتجر (إن كان ما زال مفعّلًا) */
    public static function fromCookie(Request $request, OnlineStore $store): ?int
    {
        $id = (int) $request->cookie(self::cookieName($store));

        return $id ? Influencer::where('establishment_id', $store->establishment_id)->where('is_active', true)->whereKey($id)->value('id') : null;
    }

    /** [from, to] بتوقيت التطبيق من تاريخين بتوقيت المنشأة */
    public static function window(string $from, string $to): array
    {
        $tz = config('app.display_timezone');

        return [CarbonImmutable::parse($from, $tz)->startOfDay()->timezone(config('app.timezone')), CarbonImmutable::parse($to, $tz)->endOfDay()->timezone(config('app.timezone'))];
    }

    /**
     * أداء المؤثرين في فترة: influencer_id => [visits, orders, sales, total, returns, new_customers, aov, commission, conversion].
     *
     * @param  list<int>  $ids
     */
    public static function stats(int $estId, array $ids, string $from, string $to): array
    {
        $empty = ['visits' => 0, 'orders' => 0, 'sales' => 0.0, 'total' => 0.0, 'returns' => 0.0, 'new_customers' => 0, 'aov' => 0.0, 'commission' => 0.0, 'conversion' => null];
        $out = array_fill_keys($ids, $empty);
        if (! $ids) {
            return $out;
        }
        [$a, $b] = self::window($from, $to);
        $invoices = self::invoices($estId, $ids, $a, $b);
        foreach ($invoices as $r) {
            $s = &$out[$r->influencer_id];
            $net = max(0, (float) $r->subtotal - (float) $r->returned);
            $s['returns'] += (float) $r->returned;
            $s['sales'] += $net;
            $s['total'] += max(0, (float) $r->total - (float) $r->returned_total);
            if ($net > 0.009) {
                $s['orders']++;
            }
            unset($s);
        }
        foreach (self::newCustomers($estId, $ids, $a, $b) as $id => $n) {
            $out[$id]['new_customers'] = $n;
        }
        $visits = DB::table('influencer_visits')->whereIn('influencer_id', $ids)->whereBetween('day', [$from, $to])
            ->groupBy('influencer_id')->selectRaw('influencer_id, SUM(visits) v')->pluck('v', 'influencer_id');
        $rates = Influencer::whereIn('id', $ids)->get(['id', 'commission_type', 'commission_value'])->keyBy('id');
        foreach ($out as $id => &$s) {
            $s['visits'] = (int) ($visits[$id] ?? 0);
            $s['sales'] = round($s['sales'], 2);
            $s['total'] = round($s['total'], 2);
            $s['aov'] = $s['orders'] ? round($s['sales'] / $s['orders'], 2) : 0.0;
            $s['conversion'] = $s['visits'] ? round($s['orders'] / $s['visits'] * 100, 1) : null;
            $s['commission'] = self::commission($rates[$id] ?? null, $s['sales'], $s['orders']);
        }

        return $out;
    }

    public static function commission(?Influencer $i, float $sales, int $orders): float
    {
        if (! $i) {
            return 0.0;
        }

        return round($i->commission_type === 'fixed' ? $i->commission_value * $orders : $sales * $i->commission_value / 100, 2);
    }

    /** فواتير البيع المسندة في الفترة مع ما رُدّ منها (قبل الضريبة وبها) */
    public static function invoices(int $estId, array $ids, $a, $b)
    {
        $returns = DB::table('invoices')->where('kind', 'credit_note')->where('status', 'issued')->whereNotNull('original_invoice_id')
            ->groupBy('original_invoice_id')->selectRaw('original_invoice_id, SUM(subtotal) returned, SUM(total) returned_total');

        return DB::table('invoices')->where('invoices.establishment_id', $estId)->whereIn('invoices.influencer_id', $ids)
            ->where('invoices.kind', 'sale')->where('invoices.status', 'issued')->whereBetween('invoices.issued_at', [$a, $b])
            ->leftJoinSub($returns, 'r', 'r.original_invoice_id', '=', 'invoices.id')
            ->leftJoin('parties', 'parties.id', '=', 'invoices.party_id')
            ->orderBy('invoices.issued_at')
            ->get(['invoices.id', 'invoices.public_id', 'invoices.number', 'invoices.issued_at', 'invoices.influencer_id', 'invoices.party_id', 'invoices.online_order_id',
                'invoices.subtotal', 'invoices.total', 'parties.name as party_name', DB::raw('COALESCE(r.returned, 0) returned'), DB::raw('COALESCE(r.returned_total, 0) returned_total')]);
    }

    /** العملاء الذين كانت أول فاتورة لهم مسندة للمؤثر في الفترة: influencer_id => العدد */
    private static function newCustomers(int $estId, array $ids, $a, $b): array
    {
        return DB::table('invoices as i')->where('i.establishment_id', $estId)->whereIn('i.influencer_id', $ids)
            ->where('i.kind', 'sale')->where('i.status', 'issued')->whereNotNull('i.party_id')->whereBetween('i.issued_at', [$a, $b])
            ->whereNotExists(fn ($q) => $q->from('invoices as p')->whereColumn('p.party_id', 'i.party_id')->where('p.kind', 'sale')->where('p.status', 'issued')->whereColumn('p.id', '<', 'i.id'))
            ->groupBy('i.influencer_id')->selectRaw('i.influencer_id, COUNT(DISTINCT i.party_id) n')->pluck('n', 'influencer_id')->map(fn ($n) => (int) $n)->all();
    }

    /** صافي مبيعات المنشأة كلها قبل الضريبة في فترة (المبيعات − المرتجعات بتاريخها) */
    public static function storeSales(int $estId, string $from, string $to): float
    {
        [$a, $b] = self::window($from, $to);
        $row = DB::table('invoices')->where('establishment_id', $estId)->where('status', 'issued')->whereIn('kind', ['sale', 'credit_note'])
            ->whereBetween('issued_at', [$a, $b])
            ->selectRaw("SUM(CASE WHEN kind = 'sale' THEN subtotal ELSE 0 END) s, SUM(CASE WHEN kind = 'credit_note' THEN subtotal ELSE 0 END) r")->first();

        return round((float) ($row->s ?? 0) - (float) ($row->r ?? 0), 2);
    }

    /**
     * نتيجة الحملة: أداؤها، والعائد على تكلفة الإعلان، والحكم، ومقارنة متوسط اليوم قبلها وأثناءها.
     * الحكم: بتكلفة إعلان → العائد ≥ المطلوب؛ وبلا تكلفة → طلب واحد على الأقل. الحملة الجارية حكمها «حتى الآن».
     */
    public static function campaign(InfluencerCampaign $c): array
    {
        $tz = config('app.display_timezone');
        $today = CarbonImmutable::now($tz)->startOfDay();
        $start = CarbonImmutable::parse($c->starts_on->toDateString(), $tz);
        $end = CarbonImmutable::parse($c->ends_on->toDateString(), $tz);
        $state = $today->lt($start) ? 'scheduled' : ($today->gt($end) ? 'ended' : 'running');
        $until = $state === 'running' ? $today : $end;
        $estId = (int) $c->influencer->establishment_id;
        $s = $state === 'scheduled' ? null : self::stats($estId, [$c->influencer_id], $start->toDateString(), $until->toDateString())[$c->influencer_id];
        $roas = $s && $c->ad_cost > 0 ? round($s['sales'] / $c->ad_cost, 2) : null;
        $verdict = match (true) {
            $s === null => null,
            $c->ad_cost > 0 => $roas >= $c->target_roas,
            default => $s['orders'] > 0,
        };
        $compare = null;
        if ($s) {
            $days = (int) $start->diffInDays($until) + 1;
            $before = [$start->subDays($days)->toDateString(), $start->subDay()->toDateString()];
            $storeBefore = self::storeSales($estId, ...$before) / $days;
            $storeDuring = self::storeSales($estId, $start->toDateString(), $until->toDateString()) / $days;
            $infBefore = self::stats($estId, [$c->influencer_id], ...$before)[$c->influencer_id]['sales'] / $days;
            $compare = [
                'days' => $days, 'before_from' => $before[0], 'before_to' => $before[1],
                'store_before' => round($storeBefore, 2), 'store_during' => round($storeDuring, 2),
                'store_change' => $storeBefore > 0 ? round(($storeDuring - $storeBefore) / $storeBefore * 100, 1) : null,
                'inf_before' => round($infBefore, 2), 'inf_during' => round($s['sales'] / $days, 2),
            ];
        }

        return ['state' => $state, 'stats' => $s, 'roas' => $roas, 'verdict' => $verdict, 'compare' => $compare,
            'profit' => $s ? round($s['sales'] - $s['commission'] - $c->ad_cost, 2) : null];
    }

    /** العمولة المكتسبة منذ البداية والمدفوعة والمستحقة */
    public static function balance(Influencer $i): array
    {
        $first = DB::table('invoices')->where('influencer_id', $i->id)->min('issued_at');
        $earned = $first ? self::stats((int) $i->establishment_id, [$i->id], CarbonImmutable::parse($first)->timezone(config('app.display_timezone'))->toDateString(), now(config('app.display_timezone'))->toDateString())[$i->id]['commission'] : 0.0;
        $paid = round((float) $i->payouts()->sum('amount'), 2);

        return ['earned' => $earned, 'paid' => $paid, 'due' => round($earned - $paid, 2)];
    }
}
