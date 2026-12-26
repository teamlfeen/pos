<?php

namespace App\Http\Controllers;

use App\Models\OnlinePayment;
use App\Models\StorePayout;
use App\Models\StoreWalletEntry;
use App\Services\StorePayments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** محفظة مدفوعات المتجر الإلكتروني للمنشأة (TAS-2771): الأرصدة والحركات والتسويات وكشف كل تسوية. حساب التسوية في PayoutAccountController (TAS-2953) */
class StoreWalletController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        if ($request->query('tab') === 'payouts') {
            return redirect()->route('online-stores.payouts'); // التسويات صارت صفحة مستقلة (TAS-3012)
        }
        $estId = $request->user()->establishment_id;

        return view('store-wallet', [
            'balances' => StorePayments::balances($estId),
            'platform' => StorePayments::platform(),
            'entries' => StoreWalletEntry::with('order:id,public_id,number,invoice_id', 'order.invoice.creditNotes', 'payout:id,public_id,number', 'payment:id,provider,mode,invoice_id,pay_request_id,released_at,provider_settled_at,amount,refunded_amount,brand,card_network,last4,fee,fee_vat,purpose', 'payment.invoice.creditNotes')->where('establishment_id', $estId)->latest('id')->paginate(30)->withQueryString(),
            'online' => OnlinePayment::where('establishment_id', $estId)->where('purpose', 'store_order')->where('status', 'paid')
                ->selectRaw('provider, mode, COUNT(*) c, SUM(amount) s')->groupBy('provider', 'mode')->get(),
        ]);
    }

    /** صفحة التسويات (TAS-3012): المتاح والمعلّق، ودورة التسوية، ورسوم التحويل، وحساب الاستلام، وكل تسوية بكشفها */
    public function payouts(Request $request): View
    {
        $est = $request->user()->establishment;
        $balances = StorePayments::balances($est->id);
        $cycle = StorePayments::cycle($est);

        return view('store-payouts', [
            'balances' => $balances,
            'platform' => StorePayments::platform(),
            'cycle' => $cycle,
            'next' => StorePayments::nextRun($cycle),
            'estimate' => $balances['available'] > 0 ? StorePayments::transferFee($balances['available']) : null,
            'pendingPayout' => StorePayout::where('establishment_id', $est->id)->where('status', 'pending')->latest('id')->first(),
            'payouts' => StorePayout::where('establishment_id', $est->id)->latest('id')->paginate(20)->withQueryString(),
        ]);
    }

    public function cycle(Request $request): RedirectResponse
    {
        $data = $request->validate(['cycle' => ['required', Rule::in(array_keys(StorePayments::CYCLES))]], [], ['cycle' => __('دورة التسوية')]);
        $est = $request->user()->establishment;
        $est->update(['settings' => array_merge((array) $est->settings, ['payout_cycle' => $data['cycle']])]);

        return back()->with('status', __('ستُنشأ تسوياتك بدورة :cycle.', ['cycle' => __(StorePayments::CYCLES[$data['cycle']])]));
    }

    /** طلب تسوية الآن (دورة «عند الطلب»، أو قبل موعد الدورة) */
    public function requestPayout(Request $request, StorePayments $payments): RedirectResponse
    {
        $estId = $request->user()->establishment_id;
        if (StorePayout::where('establishment_id', $estId)->where('status', 'pending')->exists()) {
            return back()->with('error', __('لديك تسوية مستحقة لم تُحوَّل بعد. تُضم أرصدتك الجديدة إلى التسوية التالية.'));
        }
        if (! StorePayments::payoutAccount($estId)) {
            return back()->with('error', __('أضف حساب التسوية (الآيبان) وانتظر اعتماده قبل طلب التسوية.'));
        }
        $available = StorePayments::balances($estId)['available'];
        if ($available <= StorePayments::transferFee($available)['total']) {
            return back()->with('error', __('الرصيد المتاح لا يغطي رسوم التحويل.'));
        }

        return $payments->preparePayouts($estId)
            ? back()->with('status', __('طُلبت التسوية، وتحوّلها المنصة إلى حسابك قريبًا.'))
            : back()->with('error', __('تعذّر إنشاء التسوية الآن. حاول مرة أخرى.'));
    }

    /** كشف التسوية (للطباعة) */
    public function payout(Request $request, StorePayout $payout): View
    {
        abort_unless($payout->establishment_id === $request->user()->establishment_id, 404);

        return view('store-payout', ['payout' => $payout->load(StorePayout::STATEMENT, 'establishment'), 'admin' => false, 'platform' => StorePayments::platform()]);
    }
}
