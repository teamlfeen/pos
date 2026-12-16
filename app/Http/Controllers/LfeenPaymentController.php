<?php

namespace App\Http\Controllers;

use App\Models\LfeenPayEvent;
use App\Models\LfeenPayRefund;
use App\Models\OnlinePayment;
use App\Payments\Billing;
use App\Payments\LfeenPayments\Merchants;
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
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * بوابة دفع لفين للدافع (TAS-2851 المرحلة 3): الرجوع من صفحة لفين ثم «جارٍ التأكيد» حتى يحسم لفين الدفعة،
 * ثم صفحة النتيجة المعتادة (الطلب أو رابط الفاتورة). والإشعارات من لفين، ومحاكاة صفحة الدفع في وضع المحاكي.
 */
class LfeenPaymentController extends Controller
{
    public function __construct(private readonly StorePayments $payments) {}

    /**
     * إلى صفحة الدفع لدى لفين: ورقتها داخل صفحتنا إن أمكن (TAS-3193)، وإلا التحويل إليها. ما لا يمر بلفين يبقى رابطه كما هو.
     */
    public static function payUrl(OnlinePayment $p): ?string
    {
        return $p->gateway === 'lfeen' && $p->purpose === 'store_order' && Payments::embedScript($p)
            ? StoreDomain::route('store.lfp.pay', $p->public_id) : Payments::checkoutUrl($p);
    }

    /**
     * ورقة دفع لفين داخل صفحتنا (TAS-3193). رسالة الإغلاق ليست إثبات دفع: كل نتيجة غير «أغلقها بلا دفع» تذهب إلى الرجوع،
     * وهو يسأل لفين (GET /payment_intents/{id}) ثم يعرض النتيجة أو «جارٍ التأكيد» حتى يحسمها البنك أو الإشعار الموقّع.
     */
    public function sheet(string $payment): View|RedirectResponse
    {
        $p = $this->find($payment);
        $back = StoreDomain::route('store.lfp.return', $p->public_id);
        if ($p->status !== 'initiated') {
            return redirect($back);
        }
        $script = Payments::embedScript($p);
        if (! $script) {
            return redirect()->away(Payments::checkoutUrl($p) ?: $back);
        }

        return view('store.lfeen-sheet', [
            'p' => $p, 'store' => StorePayments::storeOf($p), 'script' => $script, 'method' => Payments::embedMethod($p),
            'returnUrl' => $back, 'cancelUrl' => StoreDomain::route('store.lfp.return', ['payment' => $p->public_id, 'cancel' => 1]),
        ]);
    }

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
     * إشعار لفين: يُقبل بتوقيع صحيح فقط، ومرة واحدة لكل Lfeen-Event-Id (المعاد يُرد بـ 200 بلا معالجة).
     * - payment_intent.* (ومنها requires_payment وrefunded وpartially_refunded وlate_payment_refunded): يحدد الدفعة
     *   ثم تُسأل حالتها من لفين، فلا يُعتمد على جسمه.
     * - refund.succeeded / refund.failed: يحسم الاسترداد المعلّق المحفوظ محليًا.
     * - merchant.updated (TAS-3546): قرار لفين على المنشأة (تفعيل أو تقييد أو إيقاف أو مستند) تُقرأ حالته من لفين فيراه التاجر فورًا.
     * - webhook.ping: الإشعار التجريبي من اللوحة.
     * الأحداث غير المعروفة أو لدفعات ليست عندنا تُقبل بـ 200 فلا يعيدها لفين، والفشل أثناء المعالجة يُرد بـ 500 ليعيدها.
     */
    public function webhook(Request $request): Response
    {
        if (! Payments::validSignature($request->getContent(), $request->header('Lfeen-Signature'))) {
            Log::warning('Lfeen Payments webhook rejected', ['ip' => $request->ip()]);

            return response('invalid signature', 400);
        }
        $event = (array) json_decode($request->getContent(), true);
        $eventId = Str::limit((string) ($request->header('Lfeen-Event-Id') ?: ($event['id'] ?? '')), 80, '');
        $type = (string) ($event['type'] ?? '');
        if ($eventId !== '' && LfeenPayEvent::where('event_id', $eventId)->exists()) {
            return response('duplicate');
        }
        if (($event['livemode'] ?? null) === false && Settings::mode() === 'live' && app()->isProduction()) {
            Log::warning('Lfeen Payments test event received in production', ['event' => $eventId, 'type' => $type]);
        }
        $obj = (array) data_get($event, 'data.object', []);
        if (str_starts_with($type, 'payment_intent.') && is_string($obj['id'] ?? null)) {
            $p = OnlinePayment::where('gateway', 'lfeen')->where('gateway_id', $obj['id'])->first();
            if ($p && ! $p->isFinal()) {
                // دفع الاشتراك والإضافات (TAS-3042) يُكمَّل في Billing، وطلبات المتاجر وروابط نقطة البيع في StorePayments
                in_array($p->purpose, ['subscription', 'addon'], true) ? app(Billing::class)->verify($p) : $this->payments->verify($p);
            }
        } elseif (in_array($type, ['refund.succeeded', 'refund.failed'], true) && ($refund = $this->refundOf($obj))) {
            $this->payments->settleLfeenRefund($refund, $type === 'refund.succeeded', $obj['failure_message'] ?? $obj['failure_reason'] ?? null);
        } elseif (str_starts_with($type, 'merchant.') && is_string($id = $obj['id'] ?? $obj['merchant'] ?? null)) {
            app(Merchants::class)->refreshFromEvent($id);
        }
        if ($eventId !== '') {
            LfeenPayEvent::firstOrCreate(['event_id' => $eventId], ['type' => Str::limit($type, 60, ''), 'livemode' => (bool) ($event['livemode'] ?? false)]);
        }

        return response('ok');
    }

    /** الاسترداد المحلي لحدث refund.*: بمعرّفه، أو المعلّق بلا معرّف لنية الدفع نفسها بالمبلغ نفسه (انقطع رد الإنشاء) */
    private function refundOf(array $obj): ?LfeenPayRefund
    {
        $id = $obj['id'] ?? null;
        $refund = is_string($id) ? LfeenPayRefund::where('refund_id', $id)->first() : null;
        if ($refund || ! is_string($obj['payment_intent'] ?? null)) {
            return $refund;
        }
        $p = OnlinePayment::where('gateway', 'lfeen')->where('gateway_id', $obj['payment_intent'])->first();
        $refund = $p ? LfeenPayRefund::where('online_payment_id', $p->id)->where('status', 'pending')->whereNull('refund_id')->first() : null;
        if ($refund && (int) round((float) $refund->amount * 100) === (int) ($obj['amount'] ?? -1)) {
            $refund->update(['refund_id' => $id]);

            return $refund;
        }

        return null;
    }

    /** صفحة الدفع المحاكية لدى لفين (وضع المحاكي فقط) */
    public function mock(string $id): View
    {
        abort_unless(Settings::mode() === 'mock' && ($pay = MockPayments::get($id)), 404);
        $p = OnlinePayment::where('gateway', 'lfeen')->where('gateway_id', $id)->first();

        return view('store.lfeen-mock-checkout', ['pay' => $pay, 'payee' => self::payee($p), 'billing' => in_array($p?->purpose, ['subscription', 'addon'], true), 'open' => $pay['status'] === 'requires_payment']);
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
            'action' => route('store.lfp.mock.decide', $id, false), 'merchant' => self::payee($p) ?? __('المتجر'),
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

    /** المستفيد الظاهر في صفحة لفين المحاكية: المنصة لدفع الاشتراك والإضافات (TAS-3042)، وإلا المتجر */
    private static function payee(?OnlinePayment $p): ?string
    {
        return match (true) {
            $p === null => null,
            in_array($p->purpose, ['subscription', 'addon'], true) => config('app.name'),
            default => StorePayments::storeOf($p)?->title(),
        };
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
