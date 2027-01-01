<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Platform\StoreScope;
use App\Models\OnlinePayment;
use App\Payments\Billing;
use App\Payments\Bnpl;
use App\Payments\HyperPay;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** سجل المدفوعات الإلكترونية لكل المتاجر، مع حالة الربط بـ HyperPay */
class OnlinePaymentController extends Controller
{
    public function index(Request $request, HyperPay $gateway): View
    {
        $status = $request->query('status');
        $q = trim((string) $request->query('q'));
        $payments = StoreScope::apply(OnlinePayment::query(), 'establishment')->where('purpose', '!=', 'store_order')->with('establishment', 'plan')
            ->when(isset(OnlinePayment::STATUSES[$status]), fn ($b) => $b->where('status', $status))
            ->when($request->query('source') === 'renewal', fn ($b) => $b->where('recurring', true))
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->where('merchant_reference', 'like', "%{$q}%")->orWhere('gateway_id', 'like', "%{$q}%")
                ->orWhereHas('establishment', fn ($e) => $e->where('name', 'like', "%{$q}%"))))
            ->latest('id')->paginate(30)->withQueryString();
        $today = now()->startOfMonth();

        return view('admin.payments', [
            'payments' => $payments, 'status' => $status, 'q' => $q, 'canRefund' => (bool) $request->user('platform')?->allows('billing', 'manage'),
            'gateway' => ['mode' => $gateway->mode(), 'enabled' => $gateway->enabled(), 'methods' => $gateway->methods(), 'webhook' => filled(\App\Payments\HyperPaySettings::value('webhook_secret'))],
            'month' => [
                'paid' => (float) StoreScope::apply(OnlinePayment::query(), 'establishment')->where('purpose', '!=', 'store_order')->where('status', 'paid')->where('paid_at', '>=', $today)->sum('amount'),
                'count' => StoreScope::apply(OnlinePayment::query(), 'establishment')->where('purpose', '!=', 'store_order')->where('status', 'paid')->where('paid_at', '>=', $today)->count(),
                'failed' => StoreScope::apply(OnlinePayment::query(), 'establishment')->where('purpose', '!=', 'store_order')->where('status', 'failed')->where('created_at', '>=', $today)->count(),
            ],
        ]);
    }

    /** استرداد دفعة تابي أو تمارا للمنصة كلها أو بعضها (TAS-3178)؛ أثرها على الاشتراك يُدار من صفحة المتجر */
    public function refund(Request $request, OnlinePayment $payment, Billing $billing): RedirectResponse
    {
        $left = round((float) $payment->amount - (float) $payment->refunded_amount, 2);
        abort_unless($payment->purpose !== 'store_order' && $payment->status === 'paid' && in_array($payment->provider, Billing::BNPL, true) && $left > 0, 404);
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:'.$left],
            'reason' => ['required', 'string', 'max:200'],
        ], [], ['amount' => __('مبلغ الاسترداد'), 'reason' => __('السبب')]);

        return $billing->refund($payment, (float) $data['amount'], $data['reason'])
            ? back()->with('status', __('تم الاسترداد عبر :provider.', ['provider' => __(Bnpl::NAMES[$payment->provider])]))
            : back()->with('error', __('رفضت :provider الاسترداد أو تعذّر الاتصال. حاول بعد قليل أو استرد من لوحتها.', ['provider' => __(Bnpl::NAMES[$payment->provider])]));
    }

    public function invoice(OnlinePayment $payment): View
    {
        abort_unless($payment->status === 'paid' && $payment->purpose !== 'store_order', 404);

        return view('billing.invoice', ['p' => $payment->load('plan', 'establishment'), 'back' => url()->previous(route('admin.payments.index'))]);
    }
}
