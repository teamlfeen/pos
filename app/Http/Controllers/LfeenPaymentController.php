<?php

namespace App\Http\Controllers;

use App\Models\OnlinePayment;
use App\Payments\LfeenPayments\MockPayments;
use App\Payments\LfeenPayments\Payments;
use App\Payments\LfeenPayments\Settings;
use App\Services\PosPayLinks;
use App\Services\StorePayments;
use App\Support\StoreDomain;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

/**
 * بوابة دفع لفين للدافع (TAS-2851 المرحلة 3): الرجوع من صفحة لفين ثم «جارٍ التأكيد» حتى يحسم لفين الدفعة،
 * ثم صفحة النتيجة المعتادة (الطلب أو رابط الفاتورة). والإشعارات من لفين، ومحاكاة صفحة الدفع في وضع المحاكي.
 */
class LfeenPaymentController extends Controller
{
    public function __construct(private readonly StorePayments $payments) {}

    /** الرجوع من صفحة لفين (cancel=1 عند الإلغاء فيها) */
    public function back(Request $request, string $payment): View|RedirectResponse
    {
        $p = $this->find($payment);
        $p = $this->payments->verify($p);
        if ($request->boolean('cancel') && ! $p->isFinal() && $p->status === 'initiated') {
            app(Payments::class)->cancel($p);
            $p->update(['status' => 'failed', 'result_message' => 'cancelled']);
        }
        if ($p->status !== 'pending') {
            return redirect(self::resultUrl($p));
        }

        return view('store.lfeen-confirming', [
            'p' => $p, 'statusUrl' => StoreDomain::route('store.lfp.status', $p->public_id), 'next' => self::resultUrl($p),
            'store' => StorePayments::storeOf($p),
        ]);
    }

    /** متابعة «جارٍ التأكيد»: final = حُسمت، وnext = صفحة النتيجة */
    public function status(string $payment): JsonResponse
    {
        $p = $this->payments->verify($this->find($payment));

        return response()->json(['final' => $p->status !== 'pending', 'status' => $p->status, 'next' => self::resultUrl($p)]);
    }

    /**
     * إشعار لفين: يُقبل بتوقيع صحيح فقط، ويحدد الدفعة ثم تُسأل حالتها من لفين (لا يُعتمد على جسمه).
     * الأحداث غير المعروفة أو لدفعات ليست عندنا تُقبل بـ 200 فلا يعيدها لفين.
     */
    public function webhook(Request $request): Response
    {
        if (! Payments::validSignature($request->getContent(), $request->header('Lfeen-Signature'))) {
            Log::warning('Lfeen Payments webhook rejected', ['ip' => $request->ip()]);

            return response('invalid signature', 400);
        }
        $event = (array) json_decode($request->getContent(), true);
        $obj = (array) data_get($event, 'data.object', []);
        $id = ($obj['object'] ?? null) === 'refund' ? ($obj['payment'] ?? null) : ($obj['id'] ?? null);
        if (is_string($id) && str_starts_with((string) ($event['type'] ?? ''), 'payment.')) {
            $p = OnlinePayment::where('gateway', 'lfeen')->where('gateway_id', $id)->first();
            if ($p && ! $p->isFinal()) {
                $this->payments->verify($p);
            }
        }

        return response('ok');
    }

    /** صفحة الدفع المحاكية لدى لفين (وضع المحاكي فقط) */
    public function mock(string $id): View
    {
        abort_unless(Settings::mode() === 'mock' && ($pay = MockPayments::get($id)), 404);
        $p = OnlinePayment::where('gateway', 'lfeen')->where('gateway_id', $id)->first();

        return view('store.lfeen-mock-checkout', ['pay' => $pay, 'store' => $p ? StorePayments::storeOf($p) : null, 'open' => $pay['status'] === 'requires_action']);
    }

    /** صفحة التحقق لدى لفين المحاكية (3-D Secure أو رمز تابي وتمارا) بعد «ادفع» (TAS-3036) */
    public function mockVerify(string $id): View|RedirectResponse
    {
        abort_unless(Settings::mode() === 'mock' && MockPayments::get($id), 404);
        $v = MockPayments::verification($id);
        if (! $v) {
            return redirect()->route('store.lfp.mock', $id);
        }
        $p = OnlinePayment::where('gateway', 'lfeen')->where('gateway_id', $id)->first();

        return view('payments.verify', [
            'action' => route('store.lfp.mock.decide', $id, false), 'merchant' => ($p ? StorePayments::storeOf($p)?->title() : null) ?? __('المتجر'),
            'amount' => $v['amount'], 'bnpl' => $v['bnpl'], 'last4' => $v['last4'], 'code' => $v['code'],
            'brand' => ['mada' => __('مدى'), 'visa' => 'Visa', 'mastercard' => 'Mastercard'][$v['brand']] ?? null, 'cancel' => 'back',
        ]);
    }

    public function mockDecide(Request $request, string $id): RedirectResponse
    {
        abort_unless(Settings::mode() === 'mock', 404);
        $data = $request->validate(['action' => ['required', 'in:pay,decline,cancel,verify,back'], 'card' => ['nullable', 'string', 'max:23'], 'code' => ['nullable', 'string', 'max:10']]);
        $url = MockPayments::decide($id, $data['action'], $data['card'] ?? null, $data['code'] ?? null) ?? abort(404);

        return redirect()->away($url);
    }

    /** صفحة النتيجة المعتادة: رابط فاتورة نقطة البيع، أو طلب المتجر */
    public static function resultUrl(OnlinePayment $p): string
    {
        if ($p->forPos()) {
            return StoreDomain::route('store.lfeen.result', [PosPayLinks::requestOf($p)->token, $p->public_id]);
        }

        return StoreDomain::route('store.pay.result', [$p->order->public_token, $p->public_id]);
    }

    private function find(string $payment): OnlinePayment
    {
        return OnlinePayment::where('purpose', 'store_order')->where('gateway', 'lfeen')->where('public_id', $payment)->firstOrFail();
    }
}
