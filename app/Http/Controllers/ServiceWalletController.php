<?php

namespace App\Http\Controllers;

use App\Models\PaymentCard;
use App\Models\ServiceWallet;
use App\Models\ServiceWalletEntry;
use App\Payments\Billing;
use App\Platform\InsufficientBalance;
use App\Platform\ServiceBalance;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * رصيد الخدمات (TAS-3762): الرصيد والشحن بالبطاقة أو Apple Pay، والتحويل من محفظة المدفوعات، وطريقة التجديد التلقائي،
 * وتنبيه الانخفاض والشحن التلقائي، وسجل الحركات بنوعها. الشحن والتحويل والإعدادات للمالك وحده.
 */
class ServiceWalletController extends Controller
{
    public function show(Request $request, Billing $billing): View
    {
        $est = $request->user()->establishment;
        $data = $request->validate(['type' => ['nullable', Rule::in(array_keys(ServiceWalletEntry::TYPES))]]);
        $wallet = ServiceBalance::wallet($est);
        $month = now(config('app.display_timezone'))->startOfMonth()->setTimezone(config('app.timezone'));

        return view('settings.service-wallet', [
            'wallet' => $wallet,
            'storeAvailable' => ServiceBalance::storeAvailable($est),
            'upcoming' => ServiceBalance::upcoming($est->id),
            'spentMonth' => round(-(float) ServiceWalletEntry::query()->where('establishment_id', $est->id)->where('amount', '<', 0)->where('created_at', '>=', $month)->sum('amount'), 2),
            'card' => PaymentCard::query()->where('establishment_id', $est->id)->latest('id')->first(),
            'entries' => ServiceWalletEntry::query()->where('establishment_id', $est->id)->when($data['type'] ?? null, fn ($q, $t) => $q->where('type', $t))
                ->with('user:id,name')->latest('id')->paginate(20)->withQueryString(),
            'methods' => array_values(array_diff($billing->methods(), Billing::BNPL)),
            'isOwner' => $request->user()->isOwner(),
            'type' => $data['type'] ?? null,
        ]);
    }

    /** تحويل من محفظة المدفوعات (المتاح للتسوية) إلى رصيد الخدمات */
    public function transfer(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $est = $request->user()->establishment;
        $data = $request->validate(['amount' => ['required', 'numeric', 'min:1', 'max:1000000']], [], ['amount' => __('المبلغ')]);
        try {
            ServiceBalance::fromStore($est, (float) $data['amount'], $request->user()->id);
        } catch (InsufficientBalance $e) {
            return back()->withErrors(['amount' => __('المتاح في محفظة المدفوعات :amount ريال.', ['amount' => number_format($e->available, 2)])])->withInput();
        }

        return back()->with('status', __('حُوّل :amount ريال إلى رصيد الخدمات.', ['amount' => number_format((float) $data['amount'], 2)]));
    }

    /** طريقة التجديد التلقائي وترتيب المصادر، وحد التنبيه، والشحن التلقائي من البطاقة */
    public function settings(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $est = $request->user()->establishment;
        $data = $request->validate([
            'renew_source' => ['required', Rule::in(array_keys(ServiceWallet::RENEW_SOURCES))],
            'use_store_wallet' => ['nullable', 'boolean'],
            'low_alert' => ['required', 'numeric', 'min:0', 'max:100000'],
            'auto_topup' => ['nullable', 'boolean'],
            'auto_topup_below' => ['required_if_accepted:auto_topup', 'nullable', 'numeric', 'min:0', 'max:100000'],
            'auto_topup_amount' => ['required_if_accepted:auto_topup', 'nullable', 'numeric', 'min:'.BillingController::TOPUP_MIN, 'max:'.BillingController::TOPUP_MAX],
        ], [], [
            'low_alert' => __('حد التنبيه'), 'auto_topup_below' => __('حين يقل الرصيد عن'), 'auto_topup_amount' => __('مبلغ الشحن التلقائي'),
        ]);
        $card = PaymentCard::query()->where('establishment_id', $est->id)->exists();
        if ($data['renew_source'] === 'card' && ! $card) {
            return back()->withErrors(['renew_source' => __('احفظ بطاقة أولًا: ادفع مرة واحدة واختر «احفظ البطاقة للتجديد التلقائي».')])->withInput();
        }
        if ($request->boolean('auto_topup') && ! $card) {
            return back()->withErrors(['auto_topup' => __('الشحن التلقائي يحتاج بطاقة محفوظة.')])->withInput();
        }
        ServiceBalance::wallet($est)->update([
            'renew_source' => $data['renew_source'], 'use_store_wallet' => $request->boolean('use_store_wallet'), 'low_alert' => $data['low_alert'],
            'auto_topup' => $request->boolean('auto_topup'), 'auto_topup_below' => $data['auto_topup_below'] ?? null, 'auto_topup_amount' => $data['auto_topup_amount'] ?? null,
            'auto_topup_error' => null, 'low_notified_at' => null,
        ]);

        return back()->with('status', __('حُفظت إعدادات رصيد الخدمات.'));
    }
}
