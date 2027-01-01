<?php

namespace App\Marketing;

use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * التقارير التسويقية للمتجر (TAS-4162): المبيعات والطلبات لكل قناة، والإنفاق الإعلاني، والعائد على الإنفاق (ROAS)،
 * وأعلى الحملات، وآخر الطلبات بمصدرها ورحلتها. الطلبات الملغاة وغير المدفوعة لا تُحتسب.
 */
class MarketingReport
{
    /** منصات الإنفاق الإعلاني (قنوات مدفوعة) */
    public const PLATFORMS = ['google' => 'Google Ads', 'meta' => 'Meta', 'tiktok' => 'TikTok', 'snap' => 'Snapchat', 'x' => 'X', 'microsoft' => 'Microsoft Ads', 'yandex' => 'Yandex', 'influencer' => 'المؤثرون', 'other' => 'أخرى'];

    public static function for(OnlineStore $store, ?string $from, ?string $to, ?string $platform): array
    {
        $tz = config('app.display_timezone');
        $toD = self::date($to) ?? now($tz)->toDateString();
        $fromD = self::date($from) ?? Carbon::parse($toD)->subDays(29)->toDateString();
        if ($fromD > $toD) {
            [$fromD, $toD] = [$toD, $fromD];
        }
        $platform = array_key_exists((string) $platform, self::PLATFORMS) ? $platform : null;
        // حدود اليوم بتوقيت العرض، محوّلة إلى توقيت التطبيق الذي تُحفظ به created_at (لا إلى UTC، وإلا سقطت آخر ساعات اليوم)
        $start = Carbon::parse($fromD, $tz)->startOfDay()->setTimezone(config('app.timezone'));
        $end = Carbon::parse($toD, $tz)->endOfDay()->setTimezone(config('app.timezone'));

        $orders = OnlineOrder::query()->where('online_store_id', $store->id)->whereBetween('created_at', [$start, $end])
            ->whereNotIn('status', [...OnlineOrder::UNPAID, 'cancelled'])
            ->when($platform, fn ($q, $p) => $p === 'other' ? $q->whereNotIn('channel', array_keys(self::PLATFORMS)) : $q->where('channel', $p));
        $byChannel = (clone $orders)->reorder()->groupBy('channel')->selectRaw('channel, COUNT(*) as n, SUM(total) as sales')->get()
            ->mapWithKeys(fn ($r) => [$r->channel ?: 'unknown' => ['orders' => (int) $r->n, 'sales' => (float) $r->sales]]);
        $spend = DB::table('store_ad_spends')->where('online_store_id', $store->id)->whereBetween('day', [$fromD, $toD])
            ->when($platform, fn ($q, $p) => $q->where('platform', $p))->groupBy('platform')->selectRaw('platform, SUM(amount) as total')->pluck('total', 'platform')->map(fn ($v) => (float) $v);

        $rows = collect(array_unique([...$byChannel->keys()->all(), ...$spend->keys()->all()]))->map(function ($ch) use ($byChannel, $spend) {
            $o = $byChannel[$ch] ?? ['orders' => 0, 'sales' => 0.0];
            $s = (float) ($spend[$ch] ?? 0);

            return ['channel' => $ch, 'label' => self::label($ch), 'orders' => $o['orders'], 'sales' => $o['sales'], 'aov' => $o['orders'] ? $o['sales'] / $o['orders'] : 0,
                'spend' => $s, 'roas' => $s > 0 ? $o['sales'] / $s : null];
        })->sortByDesc('sales')->values();

        $paidSales = $rows->filter(fn ($r) => isset(self::PLATFORMS[$r['channel']]))->sum('sales');
        $totalSpend = (float) $spend->sum();
        $campaigns = (clone $orders)->reorder()->whereNotNull('attribution')->latest('id')->limit(2000)->get(['id', 'channel', 'total', 'attribution'])
            ->groupBy(fn ($o) => ($o->attribution['last']['campaign'] ?? null) ?: null)->forget('')
            ->map(fn ($g, $name) => ['campaign' => $name, 'channel' => self::label((string) $g->first()->channel), 'orders' => $g->count(), 'sales' => (float) $g->sum('total')])
            ->sortByDesc('sales')->take(10)->values();

        return [
            'from' => $fromD, 'to' => $toD, 'platform' => $platform,
            'rows' => $rows,
            'totals' => ['orders' => $rows->sum('orders'), 'sales' => (float) $rows->sum('sales'), 'spend' => $totalSpend, 'roas' => $totalSpend > 0 ? $paidSales / $totalSpend : null, 'paid_sales' => $paidSales],
            'campaigns' => $campaigns,
            'recent' => (clone $orders)->reorder()->latest('id')->limit(15)->get(['id', 'public_id', 'number', 'total', 'channel', 'attribution', 'created_at']),
        ];
    }

    public static function label(string $channel): string
    {
        return __(Attribution::CHANNELS[$channel] ?? self::PLATFORMS[$channel] ?? 'غير محدد');
    }

    /** وصف لمسة واحدة في رحلة العميل: القناة والمصدر والحملة */
    public static function touchText(array $t): string
    {
        return collect([self::label((string) ($t['ch'] ?? '')), $t['source'] ?? $t['ref'] ?? null, $t['campaign'] ?? null])->filter()->unique()->implode(' · ');
    }

    private static function date(?string $v): ?string
    {
        return $v && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;
    }
}
