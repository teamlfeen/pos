<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OnlineOrder;
use App\Models\PlatformCarrier;
use App\Models\ServiceWalletEntry;
use App\Models\ShippingCarrier;
use App\Models\StoreWalletEntry;
use App\Shipping\BaseRates;
use App\Shipping\Carriers;
use App\Shipping\PlatformOto;
use App\Shipping\PlatformTorod;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * صفحة كل مزود وسيط في لوحة المنصة (TAS-3962، طلب حسن 26/12): حالة حساب المنصة لديه وإعداده، وأرقام شحناته هذا الشهر
 * (العدد، وتكلفته لدى المزود، وما خُصم من المتاجر، والربح)، والشركات المتاحة عبره بتكلفتها وسعرنا والربح، وآخر شحناته.
 * المزود يعمل خلف الكواليس: هذه الصفحة للمنصة وحدها، ولا يرى التاجر ولا العميل إلا الشركة.
 */
class ShippingProvidersController extends Controller
{
    public function show(Request $request, string $provider): View
    {
        abort_unless(isset(Carriers::PROVIDERS[$provider]), 404);
        $torod = $provider === 'torod';
        $s = $torod ? PlatformTorod::settings() : PlatformOto::settings();
        $platformIds = ShippingCarrier::query()->get(['id', 'code', 'settings'])
            ->filter(fn ($c) => $c->code === PlatformTorod::CODE || $c->viaPlatform())->pluck('id')->all();
        $base = fn () => OnlineOrder::query()->whereNotNull('awb')->where('shipping_provider', $provider)->whereIn('shipping_carrier_id', $platformIds);
        $month = now()->startOfMonth();

        // ما خُصم من المتاجر عن شحنات الشهر (محفظة المدفوعات أو رصيد الخدمات، ناقص الرد)، والربح على ما عُرفت تكلفته لدى المزود
        $monthIds = $base()->where('shipped_at', '>=', $month)->pluck('id');
        $charged = StoreWalletEntry::whereIn('online_order_id', $monthIds)->whereIn('kind', ['shipping', 'ship_void'])->groupBy('online_order_id')
            ->selectRaw('online_order_id, SUM(amount) AS total')->pluck('total', 'online_order_id')->map(fn ($v) => -(float) $v)->all();
        foreach (ServiceWalletEntry::whereIn('online_order_id', $monthIds)->whereIn('type', ['shipment', 'refund'])->groupBy('online_order_id')
            ->selectRaw('online_order_id, SUM(amount) AS total')->pluck('total', 'online_order_id') as $id => $t) {
            $charged[$id] = ($charged[$id] ?? 0) - (float) $t;
        }
        $costs = $base()->whereIn('id', $monthIds)->whereNotNull('provider_cost')->pluck('provider_cost', 'id')->map(fn ($v) => (float) $v);
        $stats = [
            'month' => $monthIds->count(), 'total' => $base()->count(),
            'cost' => round($costs->sum(), 2), 'charged' => round(array_sum($charged), 2),
            'profit' => round($costs->keys()->sum(fn ($id) => ($charged[$id] ?? 0) - $costs[$id]), 2),
            'awaiting' => ShipmentsController::stage($base(), 'awaiting')->count(), 'transit' => ShipmentsController::stage($base(), 'transit')->count(),
        ];

        // الشركات عبر المزود: سعره الأساسي (BaseRates)، وسعرنا من قائمة المنصة، والربح، وشحنات الشهر عبره لكل شركة
        $rates = BaseRates::get();
        $mine = $rates['providers'][$provider] ?? collect($rates['rows'] ?? [])->where('provider', $provider)->all();
        $cheapest = collect($rates['rows'] ?? [])->map(fn ($r) => $r['provider'] ?? null)->all();
        $partners = $torod ? collect($s['partners'] ?? [])->map(fn ($p) => BaseRates::codeFor($p['name'].' '.($p['name_ar'] ?? '')))->filter()->unique()->values()->all() : [];
        $board = PlatformCarrier::board()->keyBy('code');
        $perCompany = $base()->where('shipped_at', '>=', $month)->groupBy('shipping_company')->selectRaw('shipping_company, COUNT(*) AS n')->pluck('n', 'shipping_company');
        $companies = collect(array_unique([...array_keys($mine), ...$partners, ...$perCompany->keys()->filter()->all()]))
            ->filter(fn ($code) => isset(Carriers::MATCH[$code]))
            ->map(function ($code) use ($mine, $board, $cheapest, $perCompany, $provider) {
                $pc = $board[$code] ?? null;
                $cost = isset($mine[$code]) ? (float) $mine[$code]['cost'] : null;
                $price = $pc?->exists && $pc->cost !== null ? (float) $pc->cost : null;

                return (object) ['code' => $code, 'name' => __(Carriers::name($code)), 'cost' => $cost, 'per_kg' => $mine[$code]['per_kg'] ?? null, 'eta' => $mine[$code]['eta'] ?? null,
                    'price' => $price, 'profit' => $cost !== null && $price !== null ? round($price - $cost, 2) : null,
                    'active' => (bool) $pc?->is_active, 'cheapest' => ($cheapest[$code] ?? null) === $provider, 'shipments' => (int) ($perCompany[$code] ?? 0)];
            })
            ->sortBy(fn ($c) => [! $c->active, $c->cost === null, $c->cost ?? 0])->values();

        return view('admin.shipping-provider', [
            'provider' => $provider, 'settings' => $s, 'torod' => $torod,
            'enabled' => $torod ? PlatformTorod::enabled() : PlatformOto::enabled(),
            'hasKeys' => $torod ? filled($s['client_id'] ?? null) && filled($s['client_secret'] ?? null) : filled($s['refresh_token'] ?? null),
            'own' => $torod ? PlatformTorod::ownAllowed() : null, 'webhook' => $torod ? ShippingSettingsController::webhookUrl() : null,
            'stats' => $stats, 'companies' => $companies, 'rates' => $rates, 'logos' => BaseRates::logos(),
            'recent' => $base()->with('store:id,name', 'carrier:id,code,label,settings')->latest('shipped_at')->latest('id')->limit(10)->get(), 'charged' => $charged,
        ]);
    }
}
