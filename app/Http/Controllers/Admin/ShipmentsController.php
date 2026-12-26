<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OnlineOrder;
use App\Models\ShippingCarrier;
use App\Models\ServiceWalletEntry;
use App\Models\StoreWalletEntry;
use App\Shipping\BaseRates;
use App\Shipping\Carriers;
use App\Shipping\PlatformTorod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * سجل الشحنات في لوحة التحكم (طلب حسن 21/12): كل بوليصة صدرت لطلب متجر إلكتروني، بشركتها وحالتها،
 * وما خُصم من محفظة المتجر وتكلفتها لدى المزود للشحنات عبر حساب المنصة.
 */
class ShipmentsController extends Controller
{
    /** مراحل الشحنة للفلتر والإحصاءات */
    public const STAGES = ['awaiting' => 'بانتظار الاستلام', 'transit' => 'في الطريق', 'delivered' => 'تم التوصيل', 'problem' => 'مرتجعة أو تعذّر التسليم'];

    private const KINDS = ['shipping', 'ship_void'];

    public function index(Request $request): View
    {
        $platformIds = ShippingCarrier::query()->get(['id', 'code', 'settings'])
            ->filter(fn ($c) => $c->code === PlatformTorod::CODE || $c->viaPlatform())->pluck('id')->all();
        $base = fn () => OnlineOrder::query()->whereNotNull('awb')->whereNotNull('shipping_carrier_id');
        $month = now()->startOfMonth();

        $q = trim((string) $request->query('q', ''));
        $stage = (string) $request->query('stage', '');
        $via = (string) $request->query('via', '');
        $code = (string) $request->query('carrier', '');
        $from = $request->date('from');
        $to = $request->date('to');

        $list = $base()
            ->when($q !== '', fn ($w) => $w->where(fn ($w) => $w->where('number', 'like', "%{$q}%")->orWhere('awb', 'like', "%{$q}%")
                ->orWhereHas('store', fn ($s) => $s->where('name', 'like', "%{$q}%"))))
            ->when(isset(self::STAGES[$stage]), fn ($w) => self::stage($w, $stage))
            ->when($via === 'platform', fn ($w) => $w->whereIn('shipping_carrier_id', $platformIds))
            ->when($via === 'own', fn ($w) => $w->whereNotIn('shipping_carrier_id', $platformIds))
            ->when(isset(Carriers::LIST[$code]), fn ($w) => $w->where('shipping_company', $code))
            ->when(isset(Carriers::PROVIDERS[$via]), fn ($w) => $w->where('shipping_provider', $via)->whereIn('shipping_carrier_id', $platformIds))
            ->when($from, fn ($w) => $w->where('shipped_at', '>=', $from->startOfDay()))
            ->when($to, fn ($w) => $w->where('shipped_at', '<=', $to->endOfDay()))
            ->with('store:id,name', 'carrier:id,code,label,settings')
            ->latest('shipped_at')->latest('id')
            ->paginate(25)->withQueryString();

        // ما خُصم من محفظة كل متجر عن شحنته (الشحن ناقص الرد)
        $charged = StoreWalletEntry::query()->whereIn('online_order_id', $list->pluck('id'))->whereIn('kind', self::KINDS)
            ->groupBy('online_order_id')->selectRaw('online_order_id, SUM(amount) AS total')->pluck('total', 'online_order_id');
        // وما خُصم من رصيد خدماته (TAS-3762)
        ServiceWalletEntry::query()->whereIn('online_order_id', $list->pluck('id'))->whereIn('type', ['shipment', 'refund'])
            ->groupBy('online_order_id')->selectRaw('online_order_id, SUM(amount) AS total')->pluck('total', 'online_order_id')
            ->each(function ($t, $id) use ($charged) {
                $charged[$id] = (float) ($charged[$id] ?? 0) + (float) $t;
            });

        $stats = ['total' => $base()->count(), 'month' => $base()->where('shipped_at', '>=', $month)->count()];
        foreach (array_keys(self::STAGES) as $s) {
            $stats[$s] = self::stage($base(), $s)->count();
        }
        $stats['charged'] = round(-(float) StoreWalletEntry::whereIn('kind', self::KINDS)->where('created_at', '>=', $month)->sum('amount')
            - (float) ServiceWalletEntry::whereNotNull('online_order_id')->whereIn('type', ['shipment', 'refund'])->where('created_at', '>=', $month)->sum('amount'), 2);

        return view('admin.shipments', [
            'list' => $list, 'charged' => $charged, 'stats' => $stats, 'platformIds' => array_flip($platformIds), 'logos' => BaseRates::logos(),
            'carriers' => collect(Carriers::companies())->except(PlatformTorod::CODE)->map(fn ($c, $k) => __(Carriers::name($k)))->sort(),
            'filters' => compact('q', 'stage', 'via', 'code') + ['from' => $from?->toDateString(), 'to' => $to?->toDateString()],
        ]);
    }

    /** مرحلة الشحنة: الاستلام من picked_at، والتوصيل من delivered_at أو حالة الشركة (BUG-4592) */
    public static function stage(Builder $w, string $stage): Builder
    {
        return match ($stage) {
            'problem' => $w->whereIn('shipment_status', ['returned', 'failed']),
            'delivered' => $w->where(fn ($w) => $w->whereNotNull('delivered_at')->orWhere('shipment_status', 'delivered')),
            'transit' => $w->whereNotNull('picked_at')->whereNull('delivered_at')->where(fn ($w) => $w->whereNull('shipment_status')->orWhereNotIn('shipment_status', ['delivered', 'returned', 'failed'])),
            default => $w->whereNull('picked_at')->whereNull('delivered_at')->where(fn ($w) => $w->whereNull('shipment_status')->orWhereNotIn('shipment_status', ['delivered', 'returned', 'failed'])),
        };
    }

    /** مفتاح مرحلة شحنة واحدة للعرض */
    public static function stageOf(OnlineOrder $o): string
    {
        return match (true) {
            in_array($o->shipment_status, ['returned', 'failed'], true) => 'problem',
            $o->delivered_at !== null || $o->shipment_status === 'delivered' => 'delivered',
            $o->picked_at !== null => 'transit',
            default => 'awaiting',
        };
    }
}
