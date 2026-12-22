<?php

namespace App\Http\Controllers;

use App\Models\OnlineOrder;
use App\Models\OnlinePayment;
use App\Models\PayRequest;
use App\Payments\GatewayException;
use App\Payments\HyperPay;
use App\Payments\LfeenPayments\Payments;
use App\Services\LfeenPay;
use App\Services\StorePayments;
use App\Support\Currency;
use App\Support\StoreDomain;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * LFEEN Pay (TAS-2824): صفحة الدافع العامة /lp/{token} (الطلب بصوره وإجماليه وطرق الدفع المسموحة، بلا تسجيل دخول)،
 * وإنشاء الرابط وإلغاؤه من صفحة طلب العميل ومن صفحة الطلب لدى المتجر.
 */
class LfeenPayController extends Controller
{
    public function __construct(private readonly LfeenPay $lfeen) {}

    public function short(string $code): RedirectResponse
    {
        $req = PayRequest::where('short_code', $code)->first() ?? abort(404);

        return redirect(StoreDomain::route('store.lfeen', $req->token));
    }

    public function show(string $token): View|RedirectResponse
    {
        $req = LfeenPay::byToken($token) ?? abort(404);
        if ($req->forInvoice()) { // رابط فاتورة نقطة البيع (TAS-3003)
            return app(InvoicePayController::class)->show($req);
        }
        if (! $req->opened_at) {
            $req->forceFill(['opened_at' => now()])->save();
        }
        if ($url = $this->direct($req)) {
            return redirect()->away($url);
        }
        $order = $req->order;
        $store = $order->store;
        $open = $req->state() === 'open';

        return view('store.lfeen-pay', [
            'req' => $req, 'order' => $order, 'store' => $store, 'est' => $store->establishment,
            'cur' => Currency::symbol($store->establishment->currency),
            'tree' => $open ? $this->lfeen->tree($store) : [],
            'closed' => $open ? null : $this->lfeen->closedMessage($req),
            'simulator' => ($gw = app(StorePayments::class)->gateway($store))->mode() === 'simulator', 'live' => $gw->isLive(),
        ]);
    }

    /**
     * رابط المشاركة يفتح بوابة لفين مباشرة (TAS-3813، كرابط فاتورة نقطة البيع في TAS-3362) حين تكون طرقه كلها بطاقات تمر عبر لفين،
     * فيختار الدافع البطاقة أو Apple Pay هناك مرة واحدة. تبقى صفحتنا عند الرجوع برسالة (إلغاء أو فشل)، وعند ‎?choose=1، وحين يتيح التاجر التقسيط.
     */
    private function direct(PayRequest $req): ?string
    {
        if ($req->state() !== 'open' || request()->boolean('choose') || session()->has('error') || session()->has('status')) {
            return null;
        }
        $store = $req->order->store;
        $payments = app(StorePayments::class);
        $keys = array_merge([], ...array_map(fn ($g) => array_map(fn ($c) => $c['brand'] ?? $c['method'], $g['children']), $this->lfeen->tree($store)));
        if (! $keys || array_diff($keys, array_keys(HyperPay::BRANDS)) || array_filter($keys, fn ($k) => ! $payments->viaLfeen($store, $k))) {
            return null;
        }
        // دفعة لفين لم تنتهِ مهلتها تُفتح كما هي، فلا يُنشأ طلب دفع جديد عند كل فتح للرابط (ومعاينة الروابط في واتساب)
        $open = OnlinePayment::where('online_order_id', $req->online_order_id)->where('gateway', 'lfeen')->where('status', 'initiated')->whereNotNull('redirect_url')
            ->where('link_expires_at', '>', now()->addMinutes(5))->latest('id')->first();
        if ($open && ($open = $payments->verify($open))->status === 'initiated') {
            session()->put('lfeen_pay.'.$req->online_order_id, $req->token);

            return Payments::checkoutUrl($open);
        }
        if ($open && $req->refresh()->state() !== 'open') {
            return null; // دُفع للتو: صفحتنا تعرض النتيجة
        }
        try {
            $p = $this->lfeen->start($req, 'card', in_array('card', $keys, true) ? 'card' : $keys[0], request()->ip());
        } catch (ValidationException|GatewayException) {
            return null; // صفحتنا تعرض الطرق، ورسالة الخطأ عند اختيار إحداها
        }
        // نتيجة الدفع تعود إلى صفحة الدافع لا إلى صفحة طلب المرسل
        session()->put('lfeen_pay.'.$req->online_order_id, $req->token);
        Log::info('LFEEN Pay: payer sent straight to the gateway page', ['request' => $req->id, 'payment' => $p->id]);

        return $p->gateway === 'lfeen' ? Payments::checkoutUrl($p) : null;
    }

    /** الدافع يختار الطريقة: البطاقة إلى رابط الدفع الموحّد، ومزود التقسيط إلى صفحته */
    public function start(Request $request, string $token): RedirectResponse
    {
        $req = LfeenPay::byToken($token) ?? abort(404);
        // الطرق التي تعرضها صفحة الدافع، ويحصرها بعد ذلك إعداد الرابط (LFEEN Pay بطاقات فقط، ورابط نقطة البيع حسب إعداده)
        $data = $request->validate(['method' => ['required', Rule::in(['card', ...\App\Payments\Bnpl::keys()])], 'brand' => ['nullable', Rule::in(array_keys(HyperPay::BRANDS))]]);
        if ($req->forInvoice()) {
            return app(InvoicePayController::class)->start($request, $req, $data);
        }
        try {
            $p = $this->lfeen->start($req, $data['method'], $data['brand'] ?? null, $request->ip());
        } catch (ValidationException $e) {
            return redirect(StoreDomain::route('store.lfeen', $token))->with('error', collect($e->errors())->flatten()->first());
        } catch (GatewayException) {
            return redirect(StoreDomain::route('store.lfeen', $token))->with('error', __('تعذّر بدء الدفع الآن. جرّب طريقة أخرى أو حاول بعد قليل.'));
        }
        // نتيجة الدفع تعود إلى صفحة الدافع لا إلى صفحة طلب المرسل
        session()->put('lfeen_pay.'.$req->online_order_id, $token);
        Log::info('LFEEN Pay: payer started', ['request' => $req->id, 'method' => $p->method]);

        return $p->redirect_url ? redirect()->away(LfeenPaymentController::payUrl($p)) : redirect(StoreDomain::route('store.link', $p->link_token));
    }

    /** «تأكيد ودفع الآن» بالبطاقة البنكية (TAS-3015): الـ checkout يُنشأ الآن بـ Entity العلامة، ورقم البطاقة لا يصل إلى هنا */
    public function card(Request $request, string $token): JsonResponse
    {
        $req = LfeenPay::byToken($token) ?? abort(404);
        $brand = $request->validate(['brand' => ['required', Rule::in(['mada', 'card', 'applepay'])]])['brand'];
        if ($req->forInvoice()) {
            return app(InvoicePayController::class)->cardStart($request, $req, $brand);
        }
        try {
            $p = $this->lfeen->start($req, 'card', $brand, $request->ip());
        } catch (ValidationException $e) {
            return response()->json(['message' => collect($e->errors())->flatten()->first()], 422);
        } catch (GatewayException) {
            return response()->json(['message' => __('تعذّر بدء الدفع الآن. جرّب طريقة أخرى أو حاول بعد قليل.')], 502);
        }
        session()->put('lfeen_pay.'.$req->online_order_id, $token);
        Log::info('LFEEN Pay: payer started', ['request' => $req->id, 'method' => $p->method]);

        $gw = app(StorePayments::class)->gateway($req->order->store);

        return response()->json($brand === 'applepay' ? $gw->widgetSession($p, StoreDomain::route('store.link.result', $p->link_token))
            : $gw->cardSession($p, StoreDomain::route('store.link.result', $p->link_token), StoreDomain::route('store.link', $p->link_token)));
    }

    /** العميل يرسل رابط الدفع من صفحة طلبه */
    public function send(Request $request, string $token): RedirectResponse
    {
        $order = OnlineOrder::with('store')->where('public_token', $token)->firstOrFail();
        $data = $request->validate(['message' => ['nullable', 'string', 'max:300']]);
        try {
            $this->lfeen->create($order, 'customer', null, $data['message'] ?? null);
        } catch (ValidationException $e) {
            return redirect(StoreDomain::route('store.track', $token))->with('error', collect($e->errors())->flatten()->first());
        }

        return redirect(StoreDomain::route('store.track', $token).'#lfeen-pay')->with('status', __('رابط الدفع جاهز. أرسله لمن سيدفع عنك.'));
    }

    /** العميل يلغي رابطه (يبقى الطلب بانتظار الدفع ليدفعه بنفسه أو يرسل رابطًا جديدًا) */
    public function cancel(string $token): RedirectResponse
    {
        $order = OnlineOrder::where('public_token', $token)->firstOrFail();
        if ($req = LfeenPay::openFor($order)) {
            $this->lfeen->cancel($req);
        }

        return redirect(StoreDomain::route('store.track', $token).'#lfeen-pay')->with('status', __('أُلغي رابط الدفع.'));
    }

    /** المتجر ينشئ الرابط من صفحة الطلب */
    public function merchantSend(Request $request, OnlineOrder $order): RedirectResponse
    {
        $this->authorizeOrder($request, $order);
        $data = $request->validate(['message' => ['nullable', 'string', 'max:300']]);
        try {
            $this->lfeen->create($order, 'merchant', $request->user(), $data['message'] ?? null);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return redirect()->to(route('online-orders.show', $order).'#lfeen-pay')->with('status', __('رابط الدفع جاهز. أرسله للعميل أو لمن سيدفع عنه.'));
    }

    public function merchantCancel(Request $request, OnlineOrder $order, PayRequest $payRequest): RedirectResponse
    {
        $this->authorizeOrder($request, $order);
        abort_unless($payRequest->online_order_id === $order->id, 404);
        $this->lfeen->cancel($payRequest);

        return redirect()->to(route('online-orders.show', $order).'#lfeen-pay')->with('status', __('أُلغي رابط الدفع.'));
    }

    private function authorizeOrder(Request $request, OnlineOrder $order): void
    {
        $u = $request->user();
        abort_unless($u->can('sell') && $order->establishment_id === $u->establishment_id && $u->canAccessBranch($order->branch_id), 403);
    }

    /** صلاحية الرابط للعرض بتوقيت المنشأة */
    public static function expiresText(PayRequest $req): string
    {
        return $req->expires_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i');
    }
}
