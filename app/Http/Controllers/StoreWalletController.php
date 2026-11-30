<?php

namespace App\Http\Controllers;

use App\Models\FinancialAccount;
use App\Models\OnlinePayment;
use App\Models\StorePayout;
use App\Models\StoreWalletEntry;
use App\Services\StorePayments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** محفظة مدفوعات المتجر الإلكتروني للمنشأة (TAS-2771): الأرصدة والحركات والتسويات وكشف كل تسوية، وحساب الاستلام */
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
            'account' => StorePayments::payoutAccount($estId),
            'banks' => FinancialAccount::where('establishment_id', $estId)->where('type', 'bank')->where('is_active', true)->orderBy('name')->get(),
            'entries' => $tab === 'entries' ? StoreWalletEntry::with('order:id,public_id,number', 'payout:id,public_id,number')->where('establishment_id', $estId)->latest('id')->paginate(30)->withQueryString() : null,
            'payouts' => $tab === 'payouts' ? StorePayout::where('establishment_id', $estId)->latest('id')->paginate(20)->withQueryString() : null,
            'online' => OnlinePayment::where('establishment_id', $estId)->where('purpose', 'store_order')->where('status', 'paid')
                ->selectRaw('provider, mode, COUNT(*) c, SUM(amount) s')->groupBy('provider', 'mode')->get(),
        ]);
    }

    /** حساب استلام التسويات: حساب بنكي للمنشأة فيه IBAN */
    public function account(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $estId = $request->user()->establishment_id;
        $data = $request->validate(['account_id' => ['required', Rule::exists('financial_accounts', 'id')->where('establishment_id', $estId)->where('type', 'bank')->where('is_active', true)]],
            [], ['account_id' => __('الحساب البنكي')]);
        $bank = FinancialAccount::find($data['account_id']);
        if (! preg_match('/^SA\d{22}$/', str_replace(' ', '', strtoupper((string) $bank->iban)))) {
            return back()->withErrors(['account_id' => __('أضف رقم الآيبان (SA ثم 22 رقمًا) للحساب «:name» من «الحسابات المالية» أولًا.', ['name' => $bank->name])]);
        }
        $est = $request->user()->establishment;
        $est->update(['settings' => ['store_payout_account_id' => $bank->id] + ($est->settings ?? [])]);

        return back()->with('status', __('تُحوَّل التسويات إلى «:name».', ['name' => $bank->name]));
    }

    /** كشف التسوية (للطباعة) */
    public function payout(Request $request, StorePayout $payout): View
    {
        abort_unless($payout->establishment_id === $request->user()->establishment_id, 404);

        return view('store-payout', ['payout' => $payout->load('entries.order:id,public_id,number', 'establishment'), 'admin' => false]);
    }
}
