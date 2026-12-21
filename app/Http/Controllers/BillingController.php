<?php

namespace App\Http\Controllers;

use App\Http\Middleware\StoreLocale;
use App\Models\AddonSubscription;
use App\Models\OnlinePayment;
use App\Models\PaymentCard;
use App\Models\Plan;
use App\Models\ServiceOrder;
use App\Models\Subscription;
use App\Payments\Billing;
use App\Payments\Bnpl;
use App\Payments\GatewayException;
use App\Payments\HyperPay;
use App\Payments\LfeenPayments\Payments as LfeenPayments;
use App\Payments\Simulator;
use App\Platform\InsufficientBalance;
use App\Services\MessageCredits;
use App\Services\StorePayments;
use App\Support\AddonFit;
use App\Support\AddonPolicy;
use App\Support\Addons;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** الدفع الإلكتروني للمالك (HyperPay): الاشتراك والإضافات المدفوعة، والتجديد التلقائي والبطاقة المحفوظة، والـ webhook */
class BillingController extends Controller
{
    /** حدّا مبلغ شحن رصيد الخدمات بالبطاقة (TAS-3762) */
    public const TOPUP_MIN = 10;

    public const TOPUP_MAX = 50000;

    public function __construct(private HyperPay $gateway, private Billing $billing) {}

    /** يبدأ الدفع؛ والبطاقة البنكية من نموذج الدفع الواحد تطلب JSON بجلسة البطاقة للمتصفح (TAS-3015) */
    public function pay(Request $request): RedirectResponse|JsonResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        abort_unless($this->billing->methods() !== [], 404);
        $checked = $this->checked($request, false);
        if (! is_array($checked)) {
            return $checked;
        }
        [$data, $est, $plan, $order] = $checked;
        $fail = fn (string $message, int $status = 422) => $request->wantsJson() ? response()->json(['message' => $message], $status) : back()->with('error', $message);

        try {
            $credits = $data['purpose'] === 'credits';
            $once = $credits || $order !== null || $data['purpose'] === 'wallet';
            $payment = $this->billing->start($est, $request->user(), $data['purpose'], $data['cycle'], $data['method'], ! $once && $request->boolean('save_card'), $plan, $data['addon'] ?? null, $request->ip(),
                $this->pack($data), $order);
        } catch (GatewayException $e) {
            // حد المبلغ أو رفض تابي/تمارا أو رقم جوال ناقص: رسالته كما هي (TAS-3178)
            return in_array($e->resultCode, ['LIMIT', 'REJECTED', 'PHONE'], true)
                ? $fail($e->getMessage())
                : $fail(__('تعذّر بدء الدفع الآن. حاول بعد قليل أو استخدم التحويل البنكي.'), 502);
        }
        // عبر بوابة دفع لفين (TAS-3042) أو تابي وتمارا (TAS-3178): التحويل إلى صفحة المزود
        if ($payment->gateway === 'lfeen' || $payment->redirect_url) {
            // لفين: ورقتها داخل صفحتنا إن أمكن (TAS-3193)، وإلا صفحتها
            $url = LfeenPayments::embedScript($payment) ? route('subscription.checkout', $payment) : LfeenPayments::checkoutUrl($payment);

            return $request->wantsJson() ? response()->json(['redirect' => $url]) : redirect()->away($url);
        }
        if ($request->wantsJson()) {
            return response()->json($this->gateway->cardSession($payment, route('subscription.result', $payment), route('subscription.checkout', $payment)));
        }

        return redirect()->route('subscription.checkout', $payment);
    }

    /** الدفع من رصيد الخدمات (TAS-3762): النموذج نفسه بزر «ادفع من الرصيد»، فيُنفّذ فورًا أو يُرفض بالنقص */
    public function payWallet(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $checked = $this->checked($request, true);
        if (! is_array($checked)) {
            return $checked;
        }
        [$data, $est, $plan, $order] = $checked;
        try {
            $payment = $this->billing->payFromWallet($est, $request->user(), $data['purpose'], $data['cycle'], $plan, $data['addon'] ?? null, $this->pack($data), $order);
        } catch (InsufficientBalance $e) {
            return back()->with('error', $e->getMessage());
        } catch (GatewayException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('subscription.result', $payment);
    }

    private function pack(array $data): ?array
    {
        return match ($data['purpose']) {
            'credits' => $data['pack'] === 'custom' ? MessageCredits::customPack((float) $data['credit_amount']) : MessageCredits::settings()['packs'][(int) $data['pack']],
            'wallet' => ['amount' => round((float) $data['wallet_amount'], 2)],
            default => null,
        };
    }

    /**
     * تحقق طلب الدفع المشترك بين البطاقة والرصيد: [البيانات، المنشأة، الباقة، طلب الخدمة] أو رد الخطأ.
     *
     * @return array{0: array, 1: \App\Models\Establishment, 2: ?Plan, 3: ?ServiceOrder}|RedirectResponse|JsonResponse
     */
    private function checked(Request $request, bool $fromWallet): array|RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'purpose' => ['required', Rule::in($fromWallet ? ['subscription', 'addon', 'credits', 'service'] : ['subscription', 'addon', 'credits', 'service', 'wallet'])],
            // شحن رصيد الخدمات (TAS-3762)
            'wallet_amount' => ['required_if:purpose,wallet', 'nullable', 'numeric', 'min:'.self::TOPUP_MIN, 'max:'.self::TOPUP_MAX],
            'service_order' => ['required_if:purpose,service', 'nullable', 'string', 'max:30'],
            'plan_id' => ['required_if:purpose,subscription', 'nullable', Rule::exists('plans', 'id')->where('is_active', true)],
            'addon' => ['required_if:purpose,addon', 'nullable', Rule::in(array_keys(Addons::catalog()))],
            'pack' => ['required_if:purpose,credits', 'nullable', Rule::in([...array_map('strval', array_keys(MessageCredits::settings()['packs'])), 'custom'])],
            // مبلغ يختاره التاجر (TAS-3143) بين حدّي المنصة
            'credit_amount' => ['required_if:pack,custom', 'nullable', 'numeric', 'min:'.MessageCredits::settings()['custom_min'], 'max:'.MessageCredits::settings()['custom_max']],
            'cycle' => ['required', Rule::in([...array_keys(Subscription::CYCLES), 'once'])],
            'method' => $fromWallet ? ['nullable'] : ['required', Rule::in($this->billing->methods())],
            'save_card' => ['nullable', 'boolean'],
        ], [
            'wallet_amount.required_if' => __('اكتب مبلغ الشحن.'),
            'wallet_amount.min' => __('أقل مبلغ للشحن :min ريال.', ['min' => self::TOPUP_MIN]),
            'wallet_amount.max' => __('أعلى مبلغ للشحن :max ريال.', ['max' => number_format(self::TOPUP_MAX)]),
            'method.required' => __('اختر وسيلة الدفع.'),
            'credit_amount.required_if' => __('اكتب مبلغ الشحن.'),
            'credit_amount.min' => __('أقل مبلغ للشحن :min ريال.', ['min' => MessageCredits::money(MessageCredits::settings()['custom_min'])]),
            'credit_amount.max' => __('أعلى مبلغ للشحن :max ريال.', ['max' => MessageCredits::money(MessageCredits::settings()['custom_max'])]),
        ], ['method' => __('وسيلة الدفع'), 'cycle' => __('المدة'), 'credit_amount' => __('مبلغ الشحن'), 'wallet_amount' => __('مبلغ الشحن')]);
        $est = $request->user()->establishment;
        $plan = $data['purpose'] === 'subscription' ? Plan::query()->findOrFail($data['plan_id']) : null;
        $available = match (true) {
            // الاشتراك بالخدمات (TAS-3498) شهري أو سنوي
            $plan !== null => \App\Models\Subscription::query()->where('establishment_id', $est->id)->value('services') ? \App\Platform\ServicePricing::CYCLES : $plan->cycles(),
            in_array($data['purpose'], ['credits', 'service', 'wallet'], true) => ['once'],
            default => Addons::cycles((string) $data['addon']),
        };
        $fail = fn (string $message, int $status = 422) => $request->wantsJson() ? response()->json(['message' => $message], $status) : back()->with('error', $message);
        if ($data['purpose'] === 'addon' && ! AddonPolicy::offered($est, (string) $data['addon'])) { // سياسة المنصة (TAS-3074)
            return $fail(__('«:name» غير متاحة لمنشأتك الآن.', ['name' => __(Addons::name((string) $data['addon']))]));
        }
        if ($data['purpose'] === 'addon' && ! AddonFit::allowed($est, (string) $data['addon'])) {
            return $fail(__('«:name» لا تخص أنشطة منشأتك. أضف النشاط المناسب لها أولًا.', ['name' => __(Addons::name((string) $data['addon']))]));
        }
        // طلب خدمة من المنصة (TAS-3147): طلب المنشأة نفسها بانتظار الدفع فقط
        $order = $data['purpose'] === 'service'
            ? ServiceOrder::query()->where('establishment_id', $est->id)->where('public_id', $data['service_order'])->where('status', 'awaiting_payment')->first()
            : null;
        if ($data['purpose'] === 'service' && ! $order) {
            return $fail(__('هذا الطلب لا يُدفع.'));
        }
        if (! in_array($data['cycle'], $available, true)) {
            return $request->wantsJson() ? $fail(__('هذه المدة غير متاحة.')) : back()->withErrors(['cycle' => __('هذه المدة غير متاحة.')]);
        }
        if ($plan && Subscription::query()->where('establishment_id', $est->id)->where('status', 'suspended')->exists()) {
            return $fail(__('تم إيقاف حساب المتجر. تواصل مع الدعم الفني.'));
        }
        // تابي وتمارا لا تشحن رصيدًا
        if ($data['purpose'] === 'wallet' && in_array($data['method'], Billing::BNPL, true)) {
            return $fail(__('اشحن الرصيد ببطاقة أو Apple Pay.'));
        }

        return [$data, $est, $plan, $order];
    }

    /** صفحة الدفع: نموذج HyperPay (COPYandPAY) داخل صفحتنا */
    public function checkout(Request $request, OnlinePayment $payment): View|RedirectResponse
    {
        $this->authorizePayment($request, $payment);
        if ($payment->gateway === 'lfeen') {
            if ($payment->status === 'initiated' && ($script = LfeenPayments::embedScript($payment))) {
                return view('billing.lfeen-sheet', ['payment' => $payment, 'script' => $script, 'method' => LfeenPayments::embedMethod($payment),
                    'returnUrl' => route('subscription.result', $payment), 'cancelUrl' => route('subscription.show')]);
            }

            return ! $payment->isFinal() && $payment->redirect_url ? redirect()->away(LfeenPayments::checkoutUrl($payment)) : redirect()->route('subscription.result', $payment);
        }
        if ($payment->isFinal() || $payment->status === 'pending' || ! $payment->checkout_id) {
            return redirect()->route('subscription.result', $payment);
        }

        return view('billing.checkout', [
            'payment' => $payment->load('plan'),
            'widget' => $this->gateway->widgetUrl($payment->checkout_id),
            'brands' => HyperPay::BRANDS[$payment->method],
            'simulator' => $this->gateway->mode() === 'simulator',
            'live' => $this->gateway->isLive(),
        ]);
    }

    /** صفحة النتيجة (shopperResultUrl): النتيجة من الخادم لا من رابط المتصفح */
    public function result(Request $request, OnlinePayment $payment): View
    {
        $this->authorizePayment($request, $payment);
        $payment = $this->billing->verify($payment)->load('plan', 'card');

        return view('billing.result', [
            'payment' => $payment,
            'reason' => in_array($payment->provider, Billing::BNPL, true) ? self::bnplReason($payment) : HyperPay::message($payment->result_code),
            'sub' => Subscription::query()->where('establishment_id', $payment->establishment_id)->first(),
            'addonSub' => $payment->purpose === 'addon' ? AddonSubscription::query()->where('establishment_id', $payment->establishment_id)->where('addon_key', $payment->addon_key)->first() : null,
        ]);
    }

    /** سبب فشل دفعة تابي أو تمارا بلغة المالك */
    private static function bnplReason(OnlinePayment $p): ?string
    {
        $name = __(Bnpl::NAMES[$p->provider]);

        return match (true) {
            $p->status !== 'failed' && $p->status !== 'expired' => null,
            $p->result_code === 'REJECTED' => $p->result_message,
            $p->result_message === 'cancelled' => __('ألغيت الدفع في صفحة :provider.', ['provider' => $name]),
            default => __('لم تعتمد :provider الدفع.', ['provider' => $name]),
        };
    }

    /** الرجوع من تابي أو تمارا (success | cancel | failure): النتيجة تُسأل من المزود، والملغاة تُغلق */
    public function back(Request $request, OnlinePayment $payment, string $outcome): RedirectResponse
    {
        $this->authorizePayment($request, $payment);
        abort_unless(in_array($payment->provider, Billing::BNPL, true), 404);
        $payment = $this->billing->verify($payment, $request->query('payment_id') ?: $request->query('orderId'));
        if ($outcome !== 'success' && ! $payment->isFinal()) {
            $payment->update(['status' => 'failed', 'result_message' => $outcome === 'cancel' ? 'cancelled' : 'failure']);
        } elseif ($outcome === 'success' && $payment->status === 'initiated') {
            $payment->update(['status' => 'pending']); // ينتظر إشعار المزود
        }

        return redirect()->route('subscription.result', $payment);
    }

    /** تشغيل التجديد التلقائي أو إيقافه (للاشتراك أو لإضافة) */
    public function autoRenew(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $data = $request->validate(['on' => ['required', 'boolean'], 'addon' => ['nullable', Rule::in(array_keys(Addons::catalog()))]]);
        $estId = $request->user()->establishment_id;
        $on = (bool) $data['on'];
        if ($on && ! Billing::renewable($estId)) {
            return back()->with('error', __('اشحن رصيد الخدمات أو احفظ بطاقة أولًا: ادفع مرة واحدة واختر «احفظ البطاقة للتجديد التلقائي».'));
        }
        $target = ! empty($data['addon'])
            ? AddonSubscription::query()->where('establishment_id', $estId)->where('addon_key', $data['addon'])->firstOrFail()
            : Subscription::query()->where('establishment_id', $estId)->firstOrFail();
        // التشغيل من جديد يبدأ المحاولات من الصفر
        $target->forceFill(['auto_renew' => $on] + ($on ? ['renew_attempts' => 0, 'next_renew_at' => null, 'renew_error' => null] : []))->save();

        return back()->with('status', $on ? __('شُغّل التجديد التلقائي.') : __('أُوقف التجديد التلقائي. يبقى ما دفعته فعالًا حتى نهاية مدته.'));
    }

    public function removeCard(Request $request, PaymentCard $card): RedirectResponse
    {
        abort_unless($request->user()->isOwner() && $card->establishment_id === $request->user()->establishment_id, 404);
        $this->billing->removeCard($card);

        return back()->with('status', __('حُذفت البطاقة وأُوقف التجديد التلقائي.'));
    }

    /**
     * إشعار HyperPay (مشفّر AES-256-GCM): يكمّل الدفعة حتى لو أغلق المالك الصفحة قبل العودة.
     * يرد 200 لكل إشعار صحيح (حتى غير المعروف) كي لا تعيد HyperPay الإرسال، و400 لغير الصحيح.
     */
    public function webhook(Request $request): Response
    {
        $data = HyperPay::decryptWebhook($request->getContent(), $request->header('X-Initialization-Vector'), $request->header('X-Authentication-Tag'));
        if ($data === null) {
            Log::warning('HyperPay webhook rejected', ['ip' => $request->ip()]);

            return response('invalid', 400);
        }
        $payload = (array) ($data['payload'] ?? []);
        if (($data['type'] ?? null) === 'PAYMENT' && ($ref = $payload['merchantTransactionId'] ?? null)) {
            $payment = OnlinePayment::query()->where('merchant_reference', $ref)->first();
            if ($payment?->purpose === 'store_order') {
                // طلب متجر بحساب المنصة (TAS-2771)
                app(StorePayments::class)->completeCard($payment, $payload);
            } elseif ($payment) {
                $this->billing->complete($payment, $payload);
            }
        }

        return response('ok', 200);
    }

    /** المحاكي المحلي: سكربت يحل محل paymentWidgets.js */
    public function simulatorWidget(string $checkoutId): Response
    {
        abort_unless($this->gateway->mode() === 'simulator' || Simulator::known($checkoutId), 404);

        return response()->view('billing.simulator-widget', ['checkoutId' => $checkoutId])->header('Content-Type', 'application/javascript; charset=UTF-8');
    }

    public function simulatorSubmit(Request $request, Simulator $simulator, string $checkoutId): JsonResponse
    {
        abort_unless($this->gateway->mode() === 'simulator' || Simulator::known($checkoutId), 404);
        $data = $request->validate(['number' => ['required', 'string', 'max:25'], 'month' => ['required', 'digits:2'], 'year' => ['required', 'digits:4'], 'holder' => ['nullable', 'string', 'max:120']]);
        $return = (string) $request->input('return', '');
        // عنوان الرجوع من موقعنا فقط
        $return = $return !== '' && parse_url($return, PHP_URL_HOST) === $request->getHost() ? $return : '';
        abort_unless($simulator->submit($checkoutId, $data['number'], $data['month'], $data['year'], (string) ($data['holder'] ?? ''), $return), 404);

        return response()->json(['ok' => true] + ($return !== '' ? ['redirect' => route('payments.simulator.3ds', $checkoutId)] : []));
    }

    /** مثل POST /v1/checkouts/{id}/payment لدى HyperPay: بلا جلسة ولا CSRF كالبوابة الحقيقية (TAS-3015) */
    public function simulatorPay(Request $request, Simulator $simulator, string $checkoutId): JsonResponse|RedirectResponse
    {
        abort_unless($this->gateway->mode() === 'simulator' || Simulator::known($checkoutId), 404);
        $out = $simulator->pay($checkoutId, $request->post());
        if ($request->wantsJson()) {
            return response()->json($out);
        }
        // كالبوابة مع نموذج المتصفح (TAS-3091): تحويل إلى 3DS، أو إلى صفحة النتيجة إن رُفضت البطاقة (على نطاقنا فقط)
        $back = (string) $request->post('shopperResultUrl', '');
        $url = $out['redirect']['url'] ?? (parse_url($back, PHP_URL_HOST) === $request->getHost() ? $back : null);

        return $url ? redirect()->away($url) : abort(400);
    }

    /** صفحة التحقق (3-D Secure) المحاكية بعد إرسال البطاقة: الجهة، والمبلغ، وآخر 4 أرقام، ورمز التجربة (TAS-3036) */
    public function simulator3ds(Request $request, Simulator $simulator, string $checkoutId): View
    {
        abort_unless($this->gateway->mode() === 'simulator' || Simulator::known($checkoutId), 404);
        $tds = $simulator->threeDs($checkoutId) ?? abort(404);
        $p = $tds['reference'] !== '' ? OnlinePayment::query()->where('merchant_reference', $tds['reference'])->first() : null;
        $merchant = ($p && $p->purpose === 'store_order' ? StorePayments::storeOf($p)?->title() : null) ?? config('app.name');
        if ($p && $p->purpose === 'store_order') {
            app()->setLocale(StoreLocale::current($request)); // عميل المتجر بلغة المتجر التي اختارها
        }

        return view('payments.verify', [
            'action' => route('payments.simulator.3ds.decide', $checkoutId), 'merchant' => $merchant, 'amount' => $tds['amount'],
            'last4' => $tds['last4'], 'brand' => ['MADA' => __('مدى'), 'VISA' => 'Visa', 'MASTER' => 'Mastercard'][$tds['brand']] ?? null, 'code' => $tds['code'],
        ]);
    }

    public function simulator3dsDecide(Request $request, Simulator $simulator, string $checkoutId): RedirectResponse
    {
        abort_unless($this->gateway->mode() === 'simulator' || Simulator::known($checkoutId), 404);
        $data = $request->validate(['action' => ['required', 'in:verify,cancel'], 'code' => ['nullable', 'string', 'max:10']]);
        $to = $simulator->decide3ds($checkoutId, $data['action'], $data['code'] ?? null) ?? abort(404);

        return redirect()->away($to);
    }

    /** فاتورة المنصة لدفعة مدفوعة (TAS-2882) */
    public function invoice(Request $request, OnlinePayment $payment): View
    {
        $this->authorizePayment($request, $payment);
        abort_unless($payment->status === 'paid' && $payment->purpose !== 'store_order', 404);

        return view('billing.invoice', ['p' => $payment->load('plan', 'establishment'), 'back' => url()->previous(route('subscription.show'))]);
    }

    private function authorizePayment(Request $request, OnlinePayment $payment): void
    {
        abort_unless($payment->establishment_id === $request->user()->establishment_id && $request->user()->isOwner(), 404);
    }
}
