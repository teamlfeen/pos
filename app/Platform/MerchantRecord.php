<?php

namespace App\Platform;

use App\Models\ApiSession;
use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\DesktopDevice;
use App\Models\Establishment;
use App\Models\Marketer;
use App\Models\OnlineStore;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Services\BranchMenu;
use App\Services\MenuOrdering;
use App\Services\RestaurantOrders;
use App\Support\Addons;
use App\Support\StoreDomain;
use Illuminate\Support\Facades\DB;

/**
 * سجل التاجر في لوحة المنصة (TAS-3168): قنوات البيع وروابطها (المتجر الإلكتروني، والمنيو لكل فرع، ونقطة البيع والتطبيقات)،
 * والأنشطة وفروعها، والخدمات المطلوبة، والمسوق، وآخر عمليات الدخول. الروابط بنطاق المنشأة الخاص إن وُجد.
 */
class MerchantRecord
{
    public static function for(Establishment $store): array
    {
        $store->loadMissing('domains', 'activities', 'branches.activity');
        $store->branches->each(fn (Branch $b) => $b->setRelation('establishment', $store));

        return StoreDomain::using($store, fn () => [
            'channels' => self::channels($store),
            'activities' => self::activities($store),
            'serviceOrders' => ServiceOrder::query()->where('establishment_id', $store->id)->with('service', 'package')->latest('id')->limit(20)->get(),
            'marketer' => $store->marketer_id ? Marketer::find($store->marketer_id) : null,
            'logins' => User::query()->where('establishment_id', $store->id)->whereNotNull('last_login_at')->latest('last_login_at')->limit(10)->get(['id', 'name', 'email', 'role', 'last_login_at']),
            'appSessions' => ApiSession::query()->whereIn('user_id', User::query()->where('establishment_id', $store->id)->select('id'))
                ->with('user:id,name')->latest('id')->limit(10)->get(),
        ]);
    }

    private static function channels(Establishment $store): array
    {
        $orders = DB::table('online_orders')->where('establishment_id', $store->id)
            ->selectRaw("online_store_id, COUNT(*) AS n, SUM(CASE WHEN status IN ('cancelled', 'pending_payment') THEN 0 ELSE total END) AS sales")
            ->groupBy('online_store_id')->get()->keyBy('online_store_id');
        $menuOrders = DB::table('table_requests')->where('establishment_id', $store->id)->where('kind', 'order')
            ->selectRaw('branch_id, COUNT(*) AS n, MAX(created_at) AS last_at')->groupBy('branch_id')->get()->keyBy('branch_id');
        $now = now();

        $ch = [
            'stores' => OnlineStore::query()->where(['establishment_id' => $store->id, 'payment_only' => false])->with('branch:id,name')->orderBy('id')->get()
                ->map(fn (OnlineStore $s) => [
                    'store' => $s,
                    'url' => StoreDomain::route('store.show', $s->slug, true, $store),
                    'orders' => (int) ($orders[$s->id]->n ?? 0),
                    'sales' => (float) ($orders[$s->id]->sales ?? 0),
                ]),
            'menus' => $store->branches->sortBy('id')->values()->map(fn (Branch $b) => [
                'branch' => $b,
                'on' => $on = BranchMenu::enabled($b),
                'url' => $on ? $b->menuUrl() : null,
                'methods' => $on ? array_map(fn ($m) => MenuOrdering::label($b, $m), MenuOrdering::enabled($b)) : [],
                'restaurant' => RestaurantOrders::branchOn($b),
                'orders' => (int) ($menuOrders[$b->id]->n ?? 0),
                'last_at' => $menuOrders[$b->id]->last_at ?? null,
            ]),
            'domains' => $store->domains->sortBy('id')->values(),
            'registers' => CashRegister::query()->whereIn('branch_id', $store->branches->modelKeys())->count(),
            'desktop' => DesktopDevice::query()->where('establishment_id', $store->id)->whereNull('revoked_at')->count(),
            'app' => ApiSession::query()->whereIn('user_id', User::query()->where('establishment_id', $store->id)->select('id'))
                ->whereNull('revoked_at')->where('expires_at', '>', $now)->count(),
        ];
        // القناة تظهر لمن يبيع بها أو له بيانات فيها (BUG-4209، TAS-3558): لا صناديق ولا سطح مكتب لمتجر إلكتروني وحده،
        // ولا منيو لمتجر بلا إضافته، ولا متجر لمطعم بلا إضافته
        $ch['show'] = [
            'pos' => in_array('pos', PosControls::scopes($store), true) || $ch['desktop'] > 0,
            'stores' => Addons::on($store, 'online_store') || $ch['stores']->isNotEmpty(),
            'menus' => Addons::on($store, 'restaurant') || Addons::on($store, 'digital_menu') || $ch['menus']->where('on', true)->isNotEmpty(),
        ];

        return $ch;
    }

    /** الأنشطة بفروعها، والفروع بلا نشاط في مجموعة أخيرة */
    private static function activities(Establishment $store): array
    {
        $groups = $store->activities->sortBy([['is_primary', 'desc'], ['id', 'asc']])->values()
            ->map(fn ($a) => ['activity' => $a, 'branches' => $store->branches->where('activity_id', $a->id)->sortBy('id')->values()])->all();
        $loose = $store->branches->filter(fn (Branch $b) => ! $b->activity_id)->sortBy('id')->values();
        if ($loose->isNotEmpty()) {
            $groups[] = ['activity' => null, 'branches' => $loose];
        }

        return $groups;
    }
}
