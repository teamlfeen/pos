<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\DiningTable;
use App\Models\Invoice;
use App\Models\KitchenTicket;
use App\Models\OnlineOrder;
use App\Models\RegisterSession;
use App\Models\RestaurantOrder;
use App\Models\StorePayout;
use App\Models\TableRequest;
use App\Models\User;
use App\Support\BusinessDay;
use Illuminate\Support\Collection;

/**
 * بطاقات لوحة التحكم حسب قنوات البيع (TAS-3921، القرار ب في خطة TAS-3919): لكل قناة فعّلتها المنشأة في فروعها
 * أرقامها الحية، فالمتجر الإلكتروني طلباته ومستحقاته وشحناته، والمنيو طلباته وقسم التجهيز والطاولات،
 * والمحل وردياته وصناديقه والكاشير. ولا تظهر قناة لم تُفعَّل.
 */
class ChannelCards
{
    /** أسماء الأقسام في اللوحة بترتيب العرض */
    public const TITLES = ['store' => 'المتجر الإلكتروني', 'menu' => 'المنيو الإلكتروني', 'shop' => 'المحل ونقطة البيع'];

    /**
     * @param  Collection<int,int>  $branchIds  فروع المستخدم (أو الفرع المختار في الفلتر)
     * @return array<string, list<array{label:string, value:string|int|float, money?:bool, tone?:?string, href?:?string, hint?:?string}>>
     */
    public static function for(User $user, Collection $branchIds): array
    {
        $est = $user->establishment;
        if (! $est) {
            return [];
        }
        $channels = BranchChannels::forEstablishment($est);
        $cards = [];
        foreach (array_keys(self::TITLES) as $channel) {
            if (! in_array($channel, $channels, true)) {
                continue;
            }
            $list = match ($channel) {
                'store' => $user->can('sell') ? self::store($user, $branchIds) : [],
                'menu' => $user->can('sell') || $user->can('kitchen') ? self::menu($user, $branchIds) : [],
                'shop' => $user->can('manage-cash') || $user->can('sell') ? self::shop($user, $branchIds) : [],
            };
            if ($list) {
                $cards[$channel] = $list;
            }
        }

        return $cards;
    }

    /** المتجر الإلكتروني: الجديدة، وقيد التجهيز، ومع المندوب أو شركة الشحن، والمستحقات من الدفع الإلكتروني */
    private static function store(User $user, Collection $branchIds): array
    {
        $count = fn (array $statuses) => OnlineOrder::query()->where('establishment_id', $user->establishment_id)
            ->whereIn('branch_id', $branchIds)->whereIn('status', $statuses)->count();
        $new = $count(['new']);
        $due = (float) StorePayout::query()->where('establishment_id', $user->establishment_id)->where('status', 'pending')->sum('net');

        return [
            ['label' => __('طلبات جديدة'), 'value' => $new, 'tone' => $new ? 'warn' : null, 'href' => route('online-orders.index', ['tab' => 'new'])],
            ['label' => __('قيد التجهيز'), 'value' => $count(['accepted', 'ready']), 'href' => route('online-orders.index', ['tab' => 'accepted'])],
            ['label' => __('مع المندوب أو شركة الشحن'), 'value' => $count(['out_for_delivery']), 'href' => route('online-orders.index', ['tab' => 'out_for_delivery'])],
            ['label' => __('مستحقات الدفع الإلكتروني'), 'value' => $due, 'money' => true, 'hint' => __('تُحوّل إلى حسابك البنكي'), 'href' => $user->can('settings') ? route('online-payments.index') : null],
        ];
    }

    /**
     * المنيو: للمطعم الطلبات المفتوحة وقسم التجهيز والطاولات المشغولة. ومنيو التجزئة تصل طلباته طلبات متجر،
     * فبطاقته الطلبات الجديدة وقيد التجهيز (شاشة التجهيز لغير المطعم في TAS-3925).
     */
    private static function menu(User $user, Collection $branchIds): array
    {
        if (! in_array('restaurant', Activity::activeModes($user->establishment), true)) {
            $menuBranches = Branch::query()->whereIn('id', $branchIds)->get()->filter(fn (Branch $b) => $b->hasChannel('menu'))->modelKeys();
            $count = OnlineOrder::query()->where('establishment_id', $user->establishment_id)->whereIn('branch_id', $menuBranches)->whereIn('status', ['new', 'accepted', 'ready'])->count();

            return $user->can('sell') ? [['label' => __('طلبات مفتوحة'), 'value' => $count, 'tone' => $count ? 'warn' : null, 'href' => route('online-orders.index')]] : [];
        }
        $open = RestaurantOrder::query()->where('establishment_id', $user->establishment_id)->whereIn('branch_id', $branchIds)->where('status', 'open');
        $orders = (clone $open)->count();
        $tickets = KitchenTicket::query()->where('establishment_id', $user->establishment_id)->whereIn('branch_id', $branchIds)
            ->whereIn('status', ['new', 'preparing'])->count();
        $tables = DiningTable::query()->where('establishment_id', $user->establishment_id)->whereIn('branch_id', $branchIds)->where('is_active', true)->where('open_seating', false)->count(); // المناطق بلا ترقيم لا تُشغل (TAS-3937)
        // الطلبات تُفتح من صفحة طلبات المنيو (TAS-3924)، وطلبات المنيو التي تنتظر القبول بطاقة مستقلة
        $desk = $user->can('sell') && \Illuminate\Support\Facades\Route::has('menu-orders.index');
        $pending = TableRequest::query()->whereIn('branch_id', $branchIds)->where(['kind' => 'order', 'status' => 'pending'])->count();
        $cards = [
            ...($pending ? [['label' => __('طلبات منيو بانتظار القبول'), 'value' => $pending, 'tone' => 'warn', 'href' => $desk ? route('menu-orders.index', ['tab' => 'pending']) : null]] : []),
            ['label' => __('طلبات مفتوحة'), 'value' => $orders, 'hint' => __('من المنيو والطاولات والسفري'), 'href' => $desk ? route('menu-orders.index') : null],
            ['label' => __('بانتظار التجهيز'), 'value' => $tickets, 'tone' => $tickets ? 'warn' : null, 'href' => $user->can('kitchen') ? route('kitchen.index') : null],
        ];
        if ($tables) {
            $busy = (clone $open)->whereIn('dining_table_id', DiningTable::query()->select('id')->where('open_seating', false))->distinct()->count('dining_table_id');
            $cards[] = ['label' => __('الطاولات المشغولة'), 'value' => $busy.' / '.$tables, 'href' => $user->can('settings') ? route('restaurant.tables.index') : null];
        }

        return $cards;
    }

    /** المحل: الورديات المفتوحة، والصناديق، والكاشير الذين باعوا اليوم */
    private static function shop(User $user, Collection $branchIds): array
    {
        $est = $user->establishment;
        $sessions = RegisterSession::query()->whereNull('closed_at')->whereHas('cashRegister', fn ($q) => $q->whereIn('branch_id', $branchIds))->count();
        $registers = CashRegister::query()->whereIn('branch_id', $branchIds)->where('is_active', true)->count();
        $cashiers = Invoice::query()->where('establishment_id', $est->id)->whereIn('branch_id', $branchIds)->where('kind', 'sale')
            ->whereNull('online_order_id')->where('created_at', '>=', BusinessDay::start(BusinessDay::hour($est)))->distinct()->count('user_id');

        return [
            ['label' => __('الورديات المفتوحة'), 'value' => $sessions, 'href' => $user->can('manage-cash') ? route('sessions.index') : null],
            ['label' => __('الصناديق'), 'value' => $registers, 'href' => $user->can('settings') ? route('registers') : null],
            ['label' => __('الكاشير الذين باعوا اليوم'), 'value' => $cashiers],
        ];
    }
}
