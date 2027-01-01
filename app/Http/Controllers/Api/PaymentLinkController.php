<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Payments\HyperPay;
use App\Payments\LfeenPayments\Payments;
use App\Payments\PaymentLinkException;
use App\Services\StorePayments;
use App\Support\StoreDomain;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * واجهة رابط الدفع العامة (بلا دخول) بشكل باك إقامتك (TAS-2822): api/payments/link|checkout|verify/{token}.
 * الرمز وحده يكفي، فلا يُسجَّل في السجل إلا ببصمته.
 */
class PaymentLinkController extends Controller
{
    public function __construct(private readonly StorePayments $payments) {}

    /** تفاصيل الرابط للقراءة فقط: الرابط المنتهي أو المعالج يرد 200 مع canPay=false، والمجهول 404 */
    public function show(string $token): JsonResponse
    {
        $p = StorePayments::byLink($token) ?? $this->missing();

        return response()->json($this->payments->linkDetails($p));
    }

    /** يفتح جلسة المزود أو يعيد الجلسة نفسها؛ يعيد فحص الصلاحية والحالة والطريقة والمبلغ في كل مرة */
    public function checkout(Request $request, string $token): JsonResponse
    {
        $p = StorePayments::byLink($token) ?? $this->missing();
        try {
            $p = $this->payments->checkout($p, $request->ip());
        } catch (PaymentLinkException $e) {
            return response()->json(['errorCode' => $e->errorCode, 'message' => $e->getMessage()], $e->status);
        }
        $card = $p->provider === 'hyperpay' && $p->gateway !== 'lfeen';

        return response()->json([
            'checkoutId' => $card ? $p->checkout_id : null,
            'checkoutWidgetUrl' => $card ? $this->payments->gateway($p->order->store)->widgetUrl($p->checkout_id) : null,
            'integrity' => $card ? $p->integrity : null,
            'hyperPayBrands' => $card ? (HyperPay::BRANDS[$p->method] ?? 'VISA MASTER') : null,
            'shopperResultUrl' => $card ? StoreDomain::route('store.link.result', $token) : null,
            'checkoutUrl' => $card ? null : Payments::checkoutUrl($p),
            'amount' => round((float) $p->amount, 2), 'currencyCode' => $p->currency, 'orderNumber' => $p->order->number,
            'provider' => $this->payments->linkDetails($p)['provider'],
        ]);
    }

    /** نتيجة الدفع: قابلة للتكرار، والنتيجة النهائية من القاعدة، و«قيد التأكيد» لا يغيّر شيئًا */
    public function verify(string $token): JsonResponse
    {
        $p = StorePayments::byLink($token) ?? $this->missing();
        $p = $this->payments->verify($p);
        $order = $p->order->fresh();

        return response()->json([
            'isSuccessful' => $p->status === 'paid',
            'paymentStatus' => StorePayments::linkStatus($p),
            'method' => $p->method, 'amount' => round((float) $p->amount, 2), 'currencyCode' => $p->currency,
            'orderNumber' => $order->number, 'orderConfirmed' => $p->status === 'paid' && $order->paid_online && (int) $order->online_payment_id === (int) $p->id,
            'errorMessage' => in_array($p->status, ['failed', 'expired'], true) ? ($p->provider === 'hyperpay' || $p->gateway === 'lfeen' ? StorePayments::failure($p) : null) ?? __('لم تكتمل عملية الدفع.') : null,
            'requiresReconciliation' => $p->status === 'pending',
            'orderUrl' => StoreDomain::route('store.track', $order->public_token),
        ]);
    }

    private function missing(): never
    {
        abort(response()->json(['errorCode' => 'LINK_NOT_FOUND', 'message' => __('رابط الدفع غير موجود.')], 404));
    }
}
