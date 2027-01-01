<?php

namespace App\Services;

use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\StoreCart;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * البطاقات الحية للمتجر الإلكتروني في لوحة التحكم (TAS-3769): الزيارات في آخر ساعة لكل متجر، وأحدث الطلبات، وأحدث السلات المتروكة.
 * كل بطاقة تُبنى وحدها حتى يحدّثها زرها دون إعادة تحميل الصفحة.
 */
class StoreLiveCards
{
    public const CARDS = ['visits', 'orders', 'carts'];

    public const LIMIT = 5;

    /** @param  Collection<int, OnlineStore>  $stores  متاجر المنشأة التي تظهر للمستخدم */
    public function __construct(private User $user, private Collection $stores) {}

    public function card(string $card): array
    {
        return match ($card) {
            'visits' => $this->visits(),
            'orders' => $this->orders(),
            'carts' => $this->carts(),
        };
    }

    /** الزيارات في آخر ساعة: كل متجر بعدده ونسبته من أكثرها زيارة، والأكثر أولًا */
    public function visits(): array
    {
        $hits = StoreStats::lastHour($this->stores->pluck('id')->all());
        $max = max(1, ...array_values($hits ?: [0]));
        $rows = $this->stores->map(fn (OnlineStore $s) => ['store' => $s, 'hits' => $hits[$s->id] ?? 0, 'percent' => round(($hits[$s->id] ?? 0) / $max * 100)])
            ->sortByDesc('hits')->values();

        return ['rows' => $rows, 'total' => array_sum($hits)];
    }

    /** أحدث الطلبات في فروع المستخدم، دون الطلبات التي لم يكتمل دفعها (كما في صفحة الطلبات) */
    public function orders(): array
    {
        $orders = OnlineOrder::where('establishment_id', $this->user->establishment_id)->whereIn('branch_id', $this->user->branchIds())
            ->whereIn('online_store_id', $this->stores->pluck('id'))->whereNotIn('status', OnlineOrder::UNPAID)
            ->with('store:id,name')->latest('id')->limit(self::LIMIT)->get();

        return ['orders' => $orders];
    }

    /** أحدث السلات المتروكة التي لم تتحول إلى طلب، ومجموع قيمتها المفتوحة */
    public function carts(): array
    {
        $ids = $this->stores->filter(fn (OnlineStore $s) => StoreCarts::on($s))->pluck('id');
        $base = fn () => StoreCart::whereIn('online_store_id', $ids)->whereNull('online_order_id')->whereNotNull('abandoned_at');

        return [
            'on' => $ids->isNotEmpty(),
            'carts' => $base()->with('party:id,name,phone', 'store:id,name')->orderByDesc('last_activity_at')->limit(self::LIMIT)->get(),
            'count' => $base()->count(),
            'open' => (float) $base()->sum('total'),
        ];
    }
}
