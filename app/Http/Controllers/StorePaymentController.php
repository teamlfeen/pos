<?php

namespace App\Http\Controllers;

use App\Models\OnlineOrder;
use App\Models\OnlinePayment;
use App\Models\OnlineStore;
use App\Payments\Bnpl;
use App\Payments\BnplSimulator;
use App\Payments\GatewayException;
use App\Payments\HyperPay;
use App\Payments\PaymentLinkException;
use App\Services\StoreCustomers;
use App\Services\StorePayments;
use App\Support\Currency;
use App\Support\StoreDomain;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * الدفع الإلكتروني لطلب المتجر (TAS-2771): صفحة الدفع (البطاقات البنكية أو تابي أو تمارا)، والرجوع من البوابة والتحقق من الخادم،
 * وإشعارات المزودين، ومحاكي تابي وتمارا المحلي.
 */
class StorePaymentController extends Controller
{
    public function __construct(private readonly StorePayments $payments) {}

    /** صفحة الدفع: اختيار الطريقة (شجرة كما في إقامتك)، ونموذج البطاقة (COPYandPAY) لدفعة قديمة بـ ?p= */
    public function page(Request $request, string $token): View|RedirectResponse
    {
        $order = $this->order($token);
        if ($order->status !== 'pending_payment') {
            return redirect(StoreDomain::route('store.track', $token));
        }
        $payment = $request->filled('p') ? OnlinePayment::where('online_order_id', $order->id)->where('public_id', (string) $request->query('p'))->first() : null;
        $payment = $payment && $payment->provider === 'hyperpay' && $payment->status === 'initiated' && $payment->checkout_id ? $payment : null;

        return $this->payView($order, $payment);
    }

    /** رابط الدفع الموحّد /pay/{token} (TAS-2822): البطاقة تفتح نموذجها مباشرة، وتابي وتمارا زر المتابعة إلى المزود */
    public function link(Request $request, string $token): View|RedirectResponse
    {
        $p = StorePayments::byLink($token) ?? abort(404);
        $order = $p->order;
        if ($order->status !== 'pending_payment' || $p->status !== 'initiated') {
            return redirect(StoreDomain::route('store.track', $order->public_token));
        }
        if ($p->provider === 'hyperpay') {
            try {
                $p = $this->payments->checkout($p, $request->ip());
            } catch (PaymentLinkException $e) {
                return redirect(self::choosePage($order))->with('error', $e->getMessage());
            }
            if ($p->gateway === 'lfeen' && $p->redirect_url) { // البطاقة عبر بوابة دفع لفين: صفحتها لا نموذجنا
                return redirect()->away($p->redirect_url);
            }
        } elseif ($p->link_expires_at?->isPast()) {
            return redirect(self::choosePage($order))->with('error', __('انتهت صلاحية رابط الدفع.'));
        }

        return $this->payView($order, $p);
    }

    /** متابعة رابط تابي أو تمارا إلى صفحة المزود */
    public function linkStart(Request $request, string $token): RedirectResponse
    {
        $p = StorePayments::byLink($token) ?? abort(404);
        try {
            $p = $this->payments->checkout($p, $request->ip());
        } catch (PaymentLinkException $e) {
            return redirect(self::choosePage($p->order))->with('error', $e->getMessage());
        }

        return $p->redirect_url ? redirect()->away($p->redirect_url) : redirect(StoreDomain::route('store.link', $token));
    }

    /** الرجوع من نموذج البطاقة على رابط الدفع: النتيجة من الخادم */
    public function linkResult(string $token): RedirectResponse
    {
        $p = StorePayments::byLink($token) ?? abort(404);

        return $this->finish($p->order, $this->payments->verify($p));
    }

    private function payView(OnlineOrder $order, ?OnlinePayment $payment): View
    {
        $store = $order->store;
        $gateway = $this->payments->gateway($store);
        $card = $payment && $payment->provider === 'hyperpay';

        return view('store.pay', [
            'order' => $order, 'store' => $store, 'est' => $store->establishment, 'customer' => StoreCustomers::current($order->establishment_id),
            'cur' => Currency::symbol($store->establishment->currency),
            'methods' => $this->payments->methods($store), 'tree' => $this->payments->methodTree($store),
            'off' => $payment ? [] : $this->payments->unavailable($store, $order->payNow(), $order->customer_phone),
            'brands' => in_array('card', $this->payments->methods($store), true) ? $this->payments->cardBrands($store) : [],
            'choose' => self::choosePage($order), 'lfeen' => (bool) self::lfeenToken($order),
            'payment' => $payment, 'widget' => $card ? $gateway->widgetUrl($payment->checkout_id) : null,
            'widgetBrands' => $card ? HyperPay::BRANDS[$payment->method] ?? 'VISA MASTER' : null,
            'resultUrl' => $card ? ($payment->link_token ? StoreDomain::route('store.link.result', $payment->link_token) : StoreDomain::route('store.pay.result', [$order->public_token, $payment->public_id])) : null,
            'simulator' => $gateway->mode() === 'simulator', 'live' => $gateway->isLive(),
            'expiresAt' => $payment?->link_expires_at && ! $payment->checkout_id ? $payment->link_expires_at : $order->created_at->copy()->addMinutes(StorePayments::EXPIRE_MINUTES),
        ]);
    }

    /** يبدأ الدفع بالطريقة المختارة */
    public function start(Request $request, string $token): RedirectResponse
    {
        $order = $this->order($token);
        $data = $request->validate(['method' => ['required', Rule::in(array_keys(StorePayments::METHODS))], 'brand' => ['nullable', Rule::in(array_keys(HyperPay::BRANDS))]]);
        try {
            $p = $this->payments->start($order, $data['method'], $data['brand'] ?? null, $request->ip());
        } catch (ValidationException $e) {
            return redirect(StoreDomain::route('store.pay', $token))->with('error', collect($e->errors())->flatten()->first());
        } catch (GatewayException) {
            return redirect(StoreDomain::route('store.pay', $token))->with('error', __('تعذّر بدء الدفع الآن. جرّب طريقة أخرى أو حاول بعد قليل.'));
        }

        return $p->redirect_url ? redirect()->away($p->redirect_url) : redirect(StoreDomain::route('store.link', $p->link_token));
    }

    /**
     * «تأكيد ودفع الآن» بالبطاقة البنكية (TAS-3015): الآن فقط تُنشأ الدفعة وصفحة HyperPay بـ Entity العلامة التي عرفها المتصفح من BIN.
     * يُرجع عنوان التنفيذ وصفحة النتيجة ونموذج البوابة الاحتياطي؛ رقم البطاقة لا يصل إلى هنا.
     */
    public function card(Request $request, string $token): JsonResponse
    {
        $order = $this->order($token);
        $data = $request->validate(['brand' => ['required', Rule::in(['mada', 'card', 'applepay'])]]);
        try {
            $p = $this->payments->start($order, 'card', $data['brand'], $request->ip());
        } catch (ValidationException $e) {
            return response()->json(['message' => collect($e->errors())->flatten()->first()], 422);
        } catch (GatewayException) {
            return response()->json(['message' => __('تعذّر بدء الدفع الآن. جرّب طريقة أخرى أو حاول بعد قليل.')], 502);
        }

        $gw = $this->payments->gateway($order->store);

        return response()->json($data['brand'] === 'applepay' ? $gw->widgetSession($p, StoreDomain::route('store.link.result', $p->link_token))
            : $gw->cardSession($p, StoreDomain::route('store.link.result', $p->link_token), StoreDomain::route('store.link', $p->link_token)));
    }

    /** الرجوع من نموذج البطاقة (shopperResultUrl): النتيجة من الخادم لا من رابط المتصفح */
    public function result(string $token, string $payment): RedirectResponse
    {
        $order = $this->order($token);
        $p = OnlinePayment::where('online_order_id', $order->id)->where('public_id', $payment)->firstOrFail();

        return $this->finish($order, $this->payments->verify($p));
    }

    /** الرجوع من تابي أو تمارا (success | cancel | failure) */
    public function back(Request $request, string $token, string $payment, string $outcome): RedirectResponse
    {
        $order = $this->order($token);
        $p = OnlinePayment::where('online_order_id', $order->id)->where('public_id', $payment)->firstOrFail();
        if ($outcome === 'cancel' && ! $p->isFinal()) {
            $p = $this->payments->verify($p, $request->query('payment_id') ?: $request->query('orderId'));
            if (! $p->isFinal()) {
                $p->update(['status' => 'failed', 'result_message' => 'cancelled']);
            }
        } else {
            $p = $this->payments->verify($p, $request->query('payment_id') ?: $request->query('orderId'));
            StorePayments::awaitConfirmation($p, $outcome);
        }

        return $this->finish($order, $p);
    }

    private function finish(OnlineOrder $order, OnlinePayment $p): RedirectResponse
    {
        // دافع LFEEN Pay يعود إلى صفحته، لا إلى صفحة طلب المرسل (TAS-2824)
        if ($lp = self::lfeenToken($order)) {
            $to = redirect(StoreDomain::route('store.lfeen', $lp));

            return match ($p->status) {
                'paid' => $to->with('status', __('تم الدفع، شكرًا لك. وصل الطلب إلى المتجر.')),
                'pending' => $to->with('status', __('الدفع قيد التأكيد. يصل الطلب إلى المتجر فور تأكيده.')),
                default => $to->with('error', ($p->provider === 'hyperpay' || $p->gateway === 'lfeen' ? StorePayments::failure($p) : null) ?? __('لم تكتمل عملية الدفع.')),
            };
        }
        if ($p->status === 'paid') {
            return redirect(StoreDomain::route('store.track', $order->public_token))->with('status', __('تم الدفع، ووصل طلبك إلى المتجر.'));
        }
        if ($p->status === 'pending') {
            return redirect(StoreDomain::route('store.track', $order->public_token))->with('status', __('الدفع قيد التأكيد. يصل طلبك إلى المتجر فور تأكيده.'));
        }
        $reason = StorePayments::failure($p) ?? __('لم تكتمل عملية الدفع.');
        // طلب حسن #56 و#57: العائد دون دفع يعود إلى خطوة الدفع في إتمام الطلب، فيُلغى الطلب المعلّق هناك وتعود سلته (checkout.blade: resume).
        // طلب لم يُنشأ من إتمام الطلب (رابط دفع من الفرع مثلًا) يبقى على صفحة الدفع
        if (! $order->source && $order->store) {
            return redirect(StoreDomain::route('store.checkout', $order->store->slug).'?resume='.$order->public_token)->with('pay_error', $reason);
        }

        return redirect(StoreDomain::route('store.pay', $order->public_token))->with('error', $reason);
    }

    /** إشعار تابي أو تمارا: يُستخدم لتحديد الدفعة فقط، والحالة تُسأل من المزود */
    public function notify(Request $request, string $provider): Response
    {
        // تمارا توقّع إشعاراتها (tamaraToken): يُرفض غير الموقّع متى حُفظ مفتاح الإشعارات للمنصة (TAS-3070)
        $platform = StorePayments::platform()[$provider] ?? [];
        if ($provider === 'tamara' && filled($platform['notification_key'] ?? null) && ! Bnpl::make('tamara', $platform)->authentic($request)) {
            Log::warning('Platform Tamara webhook rejected', ['ip' => $request->ip()]);

            return response('invalid', 401);
        }
        $id = (string) ($provider === 'tabby' ? $request->input('id') : $request->input('order_id'));
        $p = $id !== '' ? OnlinePayment::where('provider', $provider)->where('gateway_id', $id)->first() : null;
        if ($p && $p->purpose !== 'store_order') {
            // دفعة للمنصة (اشتراك أو إضافة أو رسائل أو خدمة، TAS-3178) بحساب المنصة نفسه
            $billing = app(\App\Payments\Billing::class);
            if (! $p->isFinal()) {
                $billing->verify($p);
            } elseif ($p->status === 'paid' && ($provider === 'tamara' ? $request->input('event_type') === 'order_refunded' : $request->has('refunds') && $request->input('refunds') !== [])) {
                $billing->syncRefund($p);
            }

            return response('ok');
        }
        $this->handle($request, $provider, $p);

        return response('ok');
    }

    /** الحالة تُسأل من المزود: الدفعة المفتوحة تُحسم، واسترداد تمارا من بوابة الشركاء يُسجَّل على المدفوعة */
    private function handle(Request $request, string $provider, ?OnlinePayment $p): void
    {
        if (! $p) {
            return;
        }
        if (! $p->isFinal()) {
            $this->payments->verify($p);
        } elseif ($p->status === 'paid' && ($provider === 'tamara' ? $request->input('event_type') === 'order_refunded' : $request->input('refunds') !== [] && $request->has('refunds'))) {
            $this->payments->syncRefund($p);
        }
    }

    /** إشعار تابي أو تمارا لحساب المتجر الخاص (TAS-3011): يُرفض ما لا يحمل سرّ المتجر أو توقيعه، ثم تُسأل البوابة عن الحالة */
    public function storeNotify(Request $request, string $provider, OnlineStore $store): Response
    {
        $s = StorePayments::setting($store, $provider);
        if (($s['mode'] ?? 'platform') !== 'own' || ! Bnpl::make($provider, $s)->authentic($request)) {
            Log::warning('Store BNPL webhook rejected', ['store' => $store->id, 'provider' => $provider, 'ip' => $request->ip()]);

            return response('invalid', 401);
        }
        $id = (string) ($provider === 'tabby' ? $request->input('id') : $request->input('order_id'));
        $p = $id !== '' ? OnlinePayment::where('provider', $provider)->where('mode', 'own')->where('gateway_id', $id)->first() : null;
        if ($p && StorePayments::storeOf($p)?->id === $store->id) {
            $this->handle($request, $provider, $p);
        }

        return response('ok');
    }

        /** إشعار HyperPay لحساب متجر خاص (مفتاح فك التشفير من إعداد المتجر) */
    public function hyperpayWebhook(Request $request, OnlineStore $store): Response
    {
        $secret = (string) (StorePayments::setting($store, 'card')['webhook_secret'] ?? '');
        $data = $secret !== '' ? HyperPay::decryptWebhook($request->getContent(), $request->header('X-Initialization-Vector'), $request->header('X-Authentication-Tag'), $secret) : null;
        if ($data === null) {
            Log::warning('Store HyperPay webhook rejected', ['store' => $store->id, 'ip' => $request->ip()]);

            return response('invalid', 400);
        }
        $payload = (array) ($data['payload'] ?? []);
        if (($data['type'] ?? null) === 'PAYMENT' && ($ref = $payload['merchantTransactionId'] ?? null)) {
            $p = OnlinePayment::where('purpose', 'store_order')->where('merchant_reference', $ref)->first();
            if ($p && StorePayments::storeOf($p)?->id === $store->id) {
                $this->payments->completeCard($p, $payload);
            }
        }

        return response('ok');
    }

    /** محاكي تابي وتمارا (بلا مفاتيح، في local وtesting فقط) */
    public function simulate(string $id): View
    {
        abort_unless((app()->environment('local', 'testing') || config('platform.sandbox')) && ($s = BnplSimulator::find($id)), 404);

        return view('store.pay-simulator', ['id' => $id, 'tabby' => str_starts_with($id, 'sim-tabby-'), 'amount' => (float) $s['amount']]);
    }

    public function decide(Request $request, string $id): RedirectResponse
    {
        abort_unless((app()->environment('local', 'testing') || config('platform.sandbox')), 404);
        abort_unless(BnplSimulator::find($id), 404);
        if ($request->boolean('approve')) {
            BnplSimulator::stage($id) ?? abort(404);

            return redirect()->route('store.pay.simulate.verify', $id);
        }
        $url = BnplSimulator::decide($id, false) ?? abort(404);

        return redirect()->away($url);
    }

    /** صفحة رمز الجوال لدى تابي أو تمارا المحاكية بعد «موافقة» (TAS-3036) */
    public function simulateVerify(string $id): View|RedirectResponse
    {
        abort_unless((app()->environment('local', 'testing') || config('platform.sandbox')) && ($s = BnplSimulator::find($id)), 404);
        if (! isset($s['otp'])) {
            return redirect()->route('store.pay.simulate', $id);
        }
        $p = OnlinePayment::where('gateway_id', $id)->first();

        return view('payments.verify', [
            'action' => route('store.pay.simulate.check', $id), 'merchant' => ($p ? StorePayments::storeOf($p)?->title() : null) ?? __('المتجر'),
            'amount' => (float) $s['amount'], 'bnpl' => true, 'last4' => null, 'brand' => null, 'code' => $s['otp'],
        ]);
    }

    public function simulateCheck(Request $request, string $id): RedirectResponse
    {
        abort_unless((app()->environment('local', 'testing') || config('platform.sandbox')) && BnplSimulator::find($id), 404);
        $data = $request->validate(['action' => ['required', 'in:verify,cancel'], 'code' => ['nullable', 'string', 'max:10']]);
        $url = BnplSimulator::verify($id, $data['action'], $data['code'] ?? null);

        return $url ? redirect()->away($url) : redirect()->route('store.pay.simulate', $id);
    }

    /** رمز رابط LFEEN Pay الذي بدأ منه هذا المتصفح دفع الطلب، أو null */
    private static function lfeenToken(OnlineOrder $order): ?string
    {
        return session('lfeen_pay.'.$order->id);
    }

    /** صفحة اختيار الطريقة: صفحة الدافع لـ LFEEN Pay، وإلا صفحة دفع الطلب */
    private static function choosePage(OnlineOrder $order): string
    {
        return ($lp = self::lfeenToken($order)) ? StoreDomain::route('store.lfeen', $lp) : StoreDomain::route('store.pay', $order->public_token);
    }

    private function order(string $token): OnlineOrder
    {
        return OnlineOrder::with('store.establishment', 'items')->where('public_token', $token)->firstOrFail();
    }
}
