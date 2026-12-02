<?php

namespace App\Http\Controllers;

use App\Models\OnlinePayment;
use App\Models\StorePayout;
use App\Models\StoreWalletEntry;
use App\Services\StorePayments;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** محفظة مدفوعات المتجر الإلكتروني للمنشأة (TAS-2771): الأرصدة والحركات والتسويات وكشف كل تسوية. حساب التسوية في PayoutAccountController (TAS-2953) */
class StoreWalletController extends Controller
{
    public function index(Request $request): View
    {
        $estId = $request->user()->establishment_id;
        $tab = $request->query('tab') === 'payouts' ? 'payouts' : 'entries';

        return view('store-wallet', [
            'tab' => $tab,
            'balances' => StorePayments::balances($estId),
            'platform' => StorePayments::platform(),
            'entries' => $tab === 'entries' ? StoreWalletEntry::with('order:id,public_id,number', 'payout:id,public_id,number')->where('establishment_id', $estId)->latest('id')->paginate(30)->withQueryString() : null,
            'payouts' => $tab === 'payouts' ? StorePayout::where('establishment_id', $estId)->latest('id')->paginate(20)->withQueryString() : null,
            'online' => OnlinePayment::where('establishment_id', $estId)->where('purpose', 'store_order')->where('status', 'paid')
                ->selectRaw('provider, mode, COUNT(*) c, SUM(amount) s')->groupBy('provider', 'mode')->get(),
        ]);
    }

    /** كشف التسوية (للطباعة) */
    public function payout(Request $request, StorePayout $payout): View
    {
        abort_unless($payout->establishment_id === $request->user()->establishment_id, 404);

        return view('store-payout', ['payout' => $payout->load('entries.order:id,public_id,number', 'establishment'), 'admin' => false]);
    }
}
