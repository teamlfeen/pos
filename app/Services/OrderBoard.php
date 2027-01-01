<?php

namespace App\Services;

use App\Models\KitchenTicket;
use App\Models\RestaurantOrder;
use App\Models\TableRequest;
use Illuminate\Support\Collection;

/**
 * لوحة متابعة الطلبات (TAS-3935): كل طلب حيّ في مرحلته — بانتظار القبول، وفي المطبخ (والمجدول المحجوز حتى موعد تحضيره)،
 * وجاهز، وبانتظار التسليم — ومتى دخلها. والمتأخر عمود مستقل: في المطبخ أطول من مدة التحضير، أو جاهز ولم يُسلَّم بعد مهلة،
 * أو بانتظار القبول أكثر من مهلة القبول. والمدة يعرضها السكربت بوحدتها المناسبة من «since».
 */
class OrderBoard
{
    public const STAGES = ['pending' => 'بانتظار القبول', 'kitchen' => 'في المطبخ', 'ready' => 'جاهز', 'delivery' => 'بانتظار التسليم', 'late' => 'متأخر'];

    /** مهل التأخر بالدقائق: القبول، والتحضير إن لم تُحدد مدة لطريقة الطلب، والجاهز قبل التسليم */
    public const LATE = ['pending' => 5, 'kitchen' => 20, 'ready' => 15];

    /** @return array{stages: array<string, list<array>>, counts: array<string, int>} */
    public static function build(Collection $branches): array
    {
        $ids = $branches->pluck('id');
        $minutesOf = fn (RestaurantOrder $o) => (int) ((MenuOrdering::settings($branches->firstWhere('id', $o->branch_id))[MenuOrdering::SERVICE[$o->menuRequest?->service ?? ''] ?? $o->service] ?? [])['minutes'] ?? 0) ?: self::LATE['kitchen'];
        $now = now();
        $rows = collect();
        foreach (TableRequest::with('diningTable:id,name,open_seating', 'branch:id,name')->whereIn('branch_id', $ids)->where(['kind' => 'order', 'status' => 'pending'])->orderBy('id')->limit(200)->get() as $r) {
            $rows->push(self::row('pending', $r->created_at, $r->created_at->diffInMinutes($now) >= self::LATE['pending'], [
                'ref' => \App\Support\MenuReceipt::ref($r), 'service' => $r->service ? __(MenuOrdering::requestLabel($r)) : __('محلي'), 'place' => $r->diningTable ? TableRequests::where($r) : null,
                'customer' => $r->contact['name'] ?? null, 'channel' => __('المنيو'), 'total' => (float) $r->total, 'paid' => (bool) $r->paid_at, 'branch' => $r->branch?->name,
                'scheduled' => $r->contact['time'] ?? null,
            ]));
        }
        // الطلبات الحية: المفتوحة، والمدفوعة اليوم التي لم تكتمل تذاكرها
        $orders = RestaurantOrder::with('tickets', 'party:id,name', 'diningTable:id,name,open_seating', 'branch:id,name', 'menuRequest', 'prepaidRequest')->whereIn('branch_id', $ids)
            ->where(fn ($q) => $q->where('status', 'open')->orWhere(fn ($w) => $w->where('status', 'paid')->where('closed_at', '>=', $now->copy()->subDay())
                ->whereHas('tickets', fn ($t) => $t->whereIn('status', ['new', 'preparing', 'ready']))))
            ->orderBy('created_at')->limit(300)->get();
        foreach ($orders as $o) {
            $tickets = $o->tickets->reject(fn (KitchenTicket $t) => $t->isVoidSlip() || $t->status === KitchenTicket::CANCELLED);
            if ($o->held && $o->release_at?->isFuture()) {
                [$stage, $since, $late] = ['kitchen', $o->created_at, false];
            } elseif ($tickets->whereIn('status', ['new', 'preparing'])->isNotEmpty()) {
                $since = $tickets->whereIn('status', ['new', 'preparing'])->min('created_at');
                [$stage, $late] = ['kitchen', $since->diffInMinutes($now) >= $minutesOf($o)];
            } elseif ($tickets->where('status', 'ready')->isNotEmpty()) {
                $since = $tickets->max('ready_at') ?? $o->updated_at;
                [$stage, $late] = ['ready', $since->diffInMinutes($now) >= self::LATE['ready']];
            } elseif ($o->status === 'open') {
                $since = $tickets->max('served_at') ?? $o->created_at;
                [$stage, $late] = ['delivery', false];
            } else {
                continue;
            }
            $rows->push(self::row($stage, $since, $late, [
                'number' => $o->number, 'service' => __(RestaurantOrder::SERVICES[$o->service] ?? $o->service), 'place' => $o->place(),
                'customer' => $o->party?->name ?? ($o->delivery['name'] ?? null), 'channel' => $o->sender(null), 'total' => (float) $o->total,
                'paid' => $o->status === 'paid' || $o->prepaidRequest !== null, 'branch' => $o->branch?->name,
                'scheduled' => $o->held && $o->release_at?->isFuture() ? $o->release_at->toIso8601String() : null,
                'timeline' => route('menu-orders.timeline', $o),
            ]));
        }
        $stages = array_fill_keys(array_keys(self::STAGES), []);
        foreach ($rows->sortBy('since') as $r) {
            $stages[$r['late'] ? 'late' : $r['stage']][] = $r;
        }

        return ['stages' => $stages, 'counts' => array_map('count', $stages)];
    }

    private static function row(string $stage, $since, bool $late, array $data): array
    {
        return ['stage' => $stage, 'stage_label' => __(self::STAGES[$stage]), 'since' => $since->toIso8601String(), 'late' => $late] + $data;
    }
}
