<?php

namespace App\Http\Controllers;

use App\Models\OnlinePayment;
use App\Models\PayRequest;
use App\Payments\GatewayException;
use App\Payments\HyperPay;
use App\Payments\LfeenPayments\Payments;
use App\Payments\PaymentLinkException;
use App\Services\Bookings;
use App\Services\MenuPayments;
use App\Services\PosPayLinks;
use App\Services\StorePayments;
use App\Support\Currency;
use App\Support\StoreDomain;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * صفحة العميل لرابط دفع فاتورة نقطة البيع (TAS-3003)، على مسار LFEEN Pay نفسه /lp/{token}:
 * الفاتورة وسطورها والمتبقي، والطرق التي اختارها الكاشير، ونموذج البطاقة داخل الصفحة، والرجوع من تابي وتمارا.
 */
class InvoicePayController extends Controller
{
    public function __construct(private readonly PosPayLinks $links, private readonly StorePayments $payments) {}

    public function show(PayRequest $req, ?OnlinePayment $payment = null): View|RedirectResponse
    {
        if (! $req->opened_at) {
            $req->forceFill(['opened_at' => now()])->save();
        }
        if (! $payment && ($url = $this->direct($req))) {
            return redirect()->away($url);
        }
        $req->loadMissing('invoice.items.product:id,sku', 'invoice.party', 'store.establishment');
        $store = $req->store;
        $open = $req->state() === 'open';
        $card = $payment && $payment->provider === 'hyperpay';
        $gateway = $this->payments->gateway($store);

        return view('store.invoice-pay', [
            'req' => $req, 'invoice' => $req->invoice, 'store' => $store, 'est' => $store->establishment,
            'cur' => Currency::symbol($store->establishment->currency),
            'due' => $open ? $req->due() : (float) $req->amount,
            'tree' => $open ? $this->links->tree($req) : [],
            'off' => $open && ! $card ? app(StorePayments::class)->unavailable($store, $req->due(), $req->phone ?: $req->party?->phone, \App\Payments\Bnpl::keys()) : [],
            'closed' => $open ? null : $this->links->closedMessage($req),
            'payment' => $card ? $payment : null, 'widget' => $card ? $gateway->widgetUrl($payment->checkout_id) : null,
            'widgetBrands' => $card ? HyperPay::BRANDS[$payment->method] ?? 'VISA MASTER' : null,
            'resultUrl' => $card ? StoreDomain::route('store.lfeen.result', [$req->token, $payment->public_id]) : null,
            'simulator' => $gateway->mode() === 'simulator', 'live' => $gateway->isLive(),
        ]);
    }

    /**
     * رابط بطرق بوابة لفين وحدها (TAS-3362): يفتح صفحة الدفع النهائية (pay.lfeen.com) مباشرة، ويختار العميل طريقته هناك مرة واحدة.
     * تبقى صفحتنا عند الرجوع برسالة (إلغاء أو فشل)، وعند ‎?choose=1، وفي غير لفين (تابي وتمارا ونموذج HyperPay).
     */
    private function direct(PayRequest $req): ?string
    {
        if ($req->state() !== 'open' || request()->boolean('choose') || session()->has('error') || session()->has('status')) {
            return null;
        }
        $keys = array_merge([], ...array_map(fn ($g) => array_map(fn ($c) => $c['brand'] ?? $c['method'], $g['children']), $this->links->tree($req)));
        if (! $keys || array_diff($keys, array_keys(HyperPay::BRANDS)) || array_filter($keys, fn ($k) => ! $this->payments->viaLfeen($req->store, $k))) {
            return null;
        }
        // دفعة لفين لم تنتهِ مهلتها تُفتح كما هي، فلا يُنشأ طلب دفع جديد عند كل فتح للرابط (ومعاينة الروابط في واتساب)
        $open = OnlinePayment::where('pay_request_id', $req->id)->where('gateway', 'lfeen')->where('status', 'initiated')->whereNotNull('redirect_url')
            ->where('link_expires_at', '>', now()->addMinutes(5))->latest('id')->first();
        if ($open && ($open = $this->payments->verify($open))->status === 'initiated') {
            return Payments::checkoutUrl($open);
        }
        if ($open && $req->refresh()->state() !== 'open') {
            return null; // دُفعت للتو: صفحتنا تعرض النتيجة
        }
        // رفضها البنك قبل قليل: صفحة لفين تنتهي عندها، فتعرض صفحتنا السبب والطرق ليحاول العميل مرة أخرى (TAS-3361)
        if (($f = PosPayLinks::lastFailure($req)) && ! $f['retrying'] && $f['ts'] >= now()->subMinutes(30)->getTimestamp()) {
            session()->now('error', $f['reason']);

            return null;
        }
        try {
            $p = $this->links->start($req, 'card', in_array('card', $keys, true) ? 'card' : $keys[0], request()->ip());
        } catch (ValidationException|GatewayException) {
            return null; // صفحتنا تعرض الطرق، ورسالة الخطأ عند اختيار إحداها
        }
        Log::info('POS pay link: payer sent straight to the gateway page', ['request' => $req->id, 'payment' => $p->id]);

        return $p->gateway === 'lfeen' ? Payments::checkoutUrl($p) : null;
    }

    /** العميل يختار الطريقة: البطاقة إلى نموذجها في الصفحة، وتابي وتمارا إلى صفحة المزود */
    public function start(Request $request, PayRequest $req, array $data): RedirectResponse
    {
        try {
            $p = $this->links->start($req, $data['method'], $data['brand'] ?? null, $request->ip());
        } catch (ValidationException $e) {
            return redirect(StoreDomain::route('store.lfeen', $req->token))->with('error', collect($e->errors())->flatten()->first());
        } catch (GatewayException) {
            return redirect(StoreDomain::route('store.lfeen', $req->token))->with('error', __('تعذّر بدء الدفع الآن. جرّب طريقة أخرى أو حاول بعد قليل.'));
        }
        Log::info('POS pay link: payer started', ['request' => $req->id, 'method' => $p->method]);

        // صفحة لفين مباشرة بلا ورقة وسيطة على نطاقنا (TAS-3362)
        return $p->redirect_url ? redirect()->away($p->gateway === 'lfeen' ? Payments::checkoutUrl($p) : LfeenPaymentController::payUrl($p)) : redirect(StoreDomain::route('store.lfeen.card', [$req->token, $p->public_id]));
    }

    /** «تأكيد ودفع الآن» بالبطاقة البنكية على رابط فاتورة نقطة البيع (TAS-3015) */
    public function cardStart(Request $request, PayRequest $req, string $brand): JsonResponse
    {
        try {
            $p = $this->links->start($req, 'card', $brand, $request->ip());
        } catch (ValidationException $e) {
            return response()->json(['message' => collect($e->errors())->flatten()->first()], 422);
        } catch (GatewayException) {
            return response()->json(['message' => __('تعذّر بدء الدفع الآن. جرّب طريقة أخرى أو حاول بعد قليل.')], 502);
        }
        Log::info('POS pay link: payer started', ['request' => $req->id, 'method' => $p->method]);

        $gw = $this->payments->gateway($req->store);
        $result = StoreDomain::route('store.lfeen.result', [$req->token, $p->public_id]);

        return response()->json($brand === 'applepay' ? $gw->widgetSession($p, $result) : $gw->cardSession($p, $result, StoreDomain::route('store.lfeen.card', [$req->token, $p->public_id])));
    }

    /** نموذج البطاقة لدفعة بدأت من الرابط (تُعاد الفحوص في كل فتح) */
    public function card(Request $request, string $token, string $payment): View|RedirectResponse
    {
        [$req, $p] = $this->resolve($token, $payment);
        if ($p->provider !== 'hyperpay' || $p->gateway === 'lfeen' || $p->status !== 'initiated') {
            return redirect(StoreDomain::route('store.lfeen', $token));
        }
        try {
            $p = $this->payments->checkout($p, $request->ip());
        } catch (PaymentLinkException $e) {
            return redirect(StoreDomain::route('store.lfeen', $token))->with('error', $e->getMessage());
        }

        return $this->show($req, $p);
    }

    /** الرجوع من نموذج البطاقة: النتيجة من الخادم لا من رابط المتصفح */
    public function result(string $token, string $payment): RedirectResponse
    {
        [$req, $p] = $this->resolve($token, $payment);

        return $this->finish($req, $this->payments->verify($p));
    }

    /** الرجوع من تابي أو تمارا (success | cancel | failure) */
    public function back(Request $request, string $token, string $payment, string $outcome): RedirectResponse
    {
        [$req, $p] = $this->resolve($token, $payment);
        $p = $this->payments->verify($p, $request->query('payment_id') ?: $request->query('orderId'));
        if ($outcome === 'cancel' && ! $p->isFinal()) {
            $p->update(['status' => 'failed', 'result_message' => 'cancelled']);
        }
        StorePayments::awaitConfirmation($p, $outcome);

        return $this->finish($req, $p);
    }

    private function finish(PayRequest $req, OnlinePayment $p): RedirectResponse
    {
        $to = redirect(StoreDomain::route('store.lfeen', $req->token));

        if ($req->appointment_id && $p->status === 'paid') { // عربون موعد (TAS-2981): إلى صفحة الموعد
            return redirect(Bookings::manageUrl($req->appointment))->with('status', __('تم الدفع وحُجز موعدك، شكرًا لك.'));
        }

        if ($req->table_request_id && in_array($p->status, ['paid', 'pending'], true) && ($r = $req->tableRequest)) { // طلب المنيو (TAS-3389): إلى صفحة الطلب وإيصاله
            return redirect(StoreDomain::route('branch.menu.receipt', [$r->branch->menuKey(), $r->public_id]))
                ->with('status', $req->purpose === 'menu_change' // فرق تعديل الطلب المجدول (TAS-3403)
                    ? ($p->status === 'paid' ? __('دُفع الفرق وعُدّل طلبك، شكرًا لك.') : __('الدفع قيد التأكيد. يُعدَّل طلبك فور تأكيده.'))
                    : ($p->status === 'paid' ? __('تم الدفع ووصل طلبك إلى المطعم، شكرًا لك.') : __('الدفع قيد التأكيد. يصل طلبك إلى المطعم فور تأكيده.')));
        }

        // دفع طلب المنيو لم يكتمل (TAS-3389): إلى سلة المنيو نفسها، لا إلى صفحة LFEEN Pay
        if ($req->table_request_id && ! in_array($p->status, ['paid', 'pending'], true) && ($back = app(MenuPayments::class)->abandon($req, $p))) {
            return redirect($back);
        }

        if ($req->isTopup() && $p->status === 'paid' && ($store = $req->store)) { // شحن الرصيد (TAS-3372): إلى «رصيدي ومكافآتي»
            return redirect(StoreDomain::route('store.balance', [$store->slug]))->with('status', __('شُحن رصيدك بـ :amount.', ['amount' => number_format((float) $p->amount, 2)]));
        }

        return match ($p->status) {
            'paid' => $to->with('status', __('تم الدفع، شكرًا لك. سُددت الفاتورة.')),
            'pending' => $to->with('status', __('الدفع قيد التأكيد. تُسدد الفاتورة فور تأكيده.')),
            default => $to->with('error', StorePayments::failure($p) ?? __('لم تكتمل عملية الدفع.')),
        };
    }

    /** @return array{0: PayRequest, 1: OnlinePayment} */
    private function resolve(string $token, string $payment): array
    {
        $req = PayRequest::with('store.establishment', 'invoice')->where('token', $token)->where(fn ($q) => $q->whereNotNull('invoice_id')->orWhereNotNull('cash_register_id')->orWhereNotNull('appointment_id')->orWhereNotNull('table_request_id')->orWhere('purpose', 'topup'))->firstOrFail();
        $p = OnlinePayment::where('public_id', $payment)->where(fn ($q) => $q->where('pay_request_id', $req->id)->when($req->invoice_id, fn ($q) => $q->orWhere('invoice_id', $req->invoice_id)))->firstOrFail();

        return [$req, $p];
    }
}
