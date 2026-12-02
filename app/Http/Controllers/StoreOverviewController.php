<?php

namespace App\Http\Controllers;

use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Support\StoreNav;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** نظرة عامة على المتجر الإلكتروني (TAS-2954): حالته، وما ينقص لإطلاقه، وأقسام إعداداته بالترتيب */
class StoreOverviewController extends Controller
{
    public function show(Request $request): View
    {
        $u = $request->user();
        $store = StoreNav::current($u);
        $stores = OnlineStore::where('establishment_id', $u->establishment_id)->orderBy('id')->get(['id', 'public_id', 'name', 'slug', 'is_active', 'maintenance']);
        if (! $store) {
            return view('online-store-overview', ['store' => null, 'stores' => $stores]);
        }
        $ready = StoreNav::readiness($store);
        $required = array_filter($ready, fn ($i) => $i['required']);
        $orders = OnlineOrder::where('online_store_id', $store->id);

        return view('online-store-overview', [
            'store' => $store,
            'stores' => $stores,
            'ready' => $ready,
            'missing' => count(array_filter($required, fn ($i) => ! $i['done'])),
            'score' => (int) round(count(array_filter($ready, fn ($i) => $i['done'])) / max(1, count($ready)) * 100),
            'sections' => StoreNav::sections($store),
            'stats' => [
                'orders' => (clone $orders)->where('created_at', '>=', now()->subDays(30))->count(),
                'open' => (clone $orders)->whereIn('status', ['new', ...OnlineOrder::HOLDING])->count(),
                'all' => (clone $orders)->count(),
            ],
        ]);
    }
}
