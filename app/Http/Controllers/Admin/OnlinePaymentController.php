<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OnlinePayment;
use App\Payments\HyperPay;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** سجل المدفوعات الإلكترونية لكل المتاجر، مع حالة الربط بـ HyperPay */
class OnlinePaymentController extends Controller
{
    public function index(Request $request, HyperPay $gateway): View
    {
        $status = $request->query('status');
        $q = trim((string) $request->query('q'));
        $payments = OnlinePayment::query()->where('purpose', '!=', 'store_order')->with('establishment', 'plan')
            ->when(isset(OnlinePayment::STATUSES[$status]), fn ($b) => $b->where('status', $status))
            ->when($request->query('source') === 'renewal', fn ($b) => $b->where('recurring', true))
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->where('merchant_reference', 'like', "%{$q}%")->orWhere('gateway_id', 'like', "%{$q}%")
                ->orWhereHas('establishment', fn ($e) => $e->where('name', 'like', "%{$q}%"))))
            ->latest('id')->paginate(30)->withQueryString();
        $today = now()->startOfMonth();

        return view('admin.payments', [
            'payments' => $payments, 'status' => $status, 'q' => $q,
            'gateway' => ['mode' => $gateway->mode(), 'enabled' => $gateway->enabled(), 'methods' => $gateway->methods(), 'webhook' => filled(\App\Payments\HyperPaySettings::value('webhook_secret'))],
            'month' => [
                'paid' => (float) OnlinePayment::query()->where('purpose', '!=', 'store_order')->where('status', 'paid')->where('paid_at', '>=', $today)->sum('amount'),
                'count' => OnlinePayment::query()->where('purpose', '!=', 'store_order')->where('status', 'paid')->where('paid_at', '>=', $today)->count(),
                'failed' => OnlinePayment::query()->where('purpose', '!=', 'store_order')->where('status', 'failed')->where('created_at', '>=', $today)->count(),
            ],
        ]);
    }

    public function invoice(OnlinePayment $payment): View
    {
        abort_unless($payment->status === 'paid' && $payment->purpose !== 'store_order', 404);

        return view('billing.invoice', ['p' => $payment->load('plan', 'establishment'), 'back' => url()->previous(route('admin.payments.index'))]);
    }
}
