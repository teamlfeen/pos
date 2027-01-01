<?php

namespace App\Payments;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * محاكي تابي وتمارا وMISpay وNEO للتجربة المحلية والاختبارات بلا مفاتيح: يرد على مسارات الواجهات بنفس شكل الردود،
 * وصفحة الدفع صفحة عندنا (store.pay.simulate) فيها «موافقة» و«رفض» تعيد العميل إلى رابط النجاح أو الفشل.
 */
class BnplSimulator
{
    /** أرقام تمارا الرسمية لغير المؤهل في فحص الأهلية (السعودية) */
    public const TAMARA_INELIGIBLE = ['966504591298', '966537865333', '966546669166', '966566666621', '966587989909'];

    /** رقم تابي الرسمي للرفض في فحص ما قبل الدفع، وحدود المبلغ (TAS-3071) */
    public const TABBY_REJECTED = '966500000002';

    public const TABBY_LIMITS = [1.0, 5000.0];

    private static function digits(mixed $phone): string
    {
        $d = preg_replace('/\D+/', '', (string) $phone);

        return str_starts_with($d, '05') ? '966'.substr($d, 1) : $d;
    }

    public function handle(Request $request): array|\GuzzleHttp\Promise\PromiseInterface|null
    {
        $path = parse_url($request->url(), PHP_URL_PATH) ?: '';
        $data = $request->data();

        if (str_starts_with($path, '/v1/api/')) {
            return $this->mispay($request, substr($path, 7), $data);
        }
        if (preg_match('#^(?:/auth)?/api/v1\.0(/.*)$#', $path, $m)) { // NEO: الواجهة /api/v1.0، والمصادقة /auth/api/v1.0 (أو نطاق auth في بيئة التجربة)
            return $this->neo($request, $m[1], $data);
        }

        // «تحقق من المفاتيح» (TAS-3011): تابي تسجّل رابط الإشعارات، وتمارا تعرض طرق الدفع المتاحة
        if (str_ends_with($path, '/api/v1/webhooks') || preg_match('#/api/v1/webhooks/[^/]+$#', $path)) {
            return $request->method() === 'GET' ? [] : ['id' => 'sim-hook-'.substr(md5((string) ($data['url'] ?? '')), 0, 12), 'url' => $data['url'] ?? null, 'is_test' => true, 'header' => $data['header'] ?? null];
        }
        if ($request->method() === 'GET' && $path === '/checkout/payment-types') {
            return [['name' => 'PAY_BY_INSTALMENTS', 'min_limit' => ['amount' => 1], 'max_limit' => ['amount' => 5000]]];
        }

        // تابي
        if ($request->method() === 'POST' && str_ends_with($path, '/api/v2/checkout')) {
            $amount = (float) data_get($data, 'payment.amount');
            $reject = match (true) {
                self::digits(data_get($data, 'payment.buyer.phone')) === self::TABBY_REJECTED => 'not_available',
                $amount > self::TABBY_LIMITS[1] => 'order_amount_too_high',
                $amount < self::TABBY_LIMITS[0] => 'order_amount_too_low',
                default => null,
            };
            if ($reject) {
                return ['id' => 'sess-rejected', 'status' => 'rejected', 'configuration' => ['products' => ['installments' => ['rejection_reason' => $reject]], 'available_products' => []]];
            }
            $id = 'sim-tabby-'.Str::lower(Str::random(16));
            Cache::put('bnplsim:'.$id, ['status' => 'CREATED', 'amount' => data_get($data, 'payment.amount'), 'ref' => data_get($data, 'payment.order.reference_id'), 'urls' => $data['merchant_urls'] ?? []], now()->addDay());

            return ['id' => 'sess-'.$id, 'status' => 'created', 'payment' => ['id' => $id, 'status' => 'CREATED'],
                'configuration' => ['available_products' => ['installments' => [['web_url' => route('store.pay.simulate', $id)]]]]];
        }
        // رسالة تابي للعميل من نقطة البيع (TAS-3180)، وإلغاء الجلسة ما لم يحسمها العميل
        if ($request->method() === 'POST' && preg_match('#/api/v2/checkout/sess-([^/]+)/(send_hpp_link|cancel)$#', $path, $m)) {
            $s = Cache::get('bnplsim:'.$m[1]);
            if (! $s) {
                return null;
            }
            if ($m[2] === 'send_hpp_link') {
                Cache::put('bnplsim:'.$m[1], ['sent' => true] + $s, now()->addDay());

                return ['status' => 'ok'];
            }
            if ($s['status'] !== 'CREATED') {
                return \Illuminate\Support\Facades\Http::response(['status' => 'error', 'errorType' => 'bad_data', 'error' => 'session is finalized'], 400);
            }
            Cache::put('bnplsim:'.$m[1], ['status' => 'EXPIRED'] + $s, now()->addDay());

            return ['status' => 'ok'];
        }
        if (preg_match('#/api/v2/payments/([^/]+)(/captures|/refunds|/close)?$#', $path, $m)) {
            $s = Cache::get('bnplsim:'.$m[1]);
            if (! $s) {
                return null;
            }
            $s += ['captures' => [], 'refunds' => []];
            if (($m[2] ?? '') === '/captures' && $s['status'] === 'AUTHORIZED') {
                // التحصيل برقم مرجعي مكرر لا يُحسب مرتين، كما في تابي
                $s['captures'][$data['reference_id'] ?? Str::random(8)] = ['amount' => $data['amount'] ?? $s['amount']];
                $s['status'] = 'CLOSED';
            } elseif (($m[2] ?? '') === '/refunds') {
                $s['refunds'][$data['reference_id'] ?? Str::random(8)] = ['amount' => $data['amount'] ?? null];
            } elseif (($m[2] ?? '') === '/close' && $s['status'] === 'AUTHORIZED') {
                $s['status'] = 'CLOSED';
            }
            Cache::put('bnplsim:'.$m[1], $s, now()->addDay());

            return ['id' => $m[1], 'status' => $s['status'], 'amount' => $s['amount'], 'currency' => 'SAR', 'order' => ['reference_id' => $s['ref']],
                'captures' => array_values($s['captures']), 'refunds' => array_values($s['refunds'])];
        }

        // تمارا: الأهلية بأرقام التجربة الرسمية، وتسجيل رابط الإشعارات
        if ($request->method() === 'POST' && $path === '/pre-checkout/v1/eligibility') {
            return ['is_eligible' => ! in_array(self::digits(data_get($data, 'customer.phone_number')), self::TAMARA_INELIGIBLE, true)];
        }
        if (preg_match('#^/webhooks(?:/([^/]+))?$#', $path, $m)) {
            $id = $m[1] ?? 'sim-tmhook-'.substr(md5((string) ($data['url'] ?? '')), 0, 12);
            $hook = Cache::get('bnplsim:'.$id);
            if ($request->method() === 'GET') {
                return $hook;
            }
            $hook = ['webhook_id' => $id, 'url' => $data['url'] ?? null, 'events' => $data['events'] ?? [], 'type' => $data['type'] ?? 'order'];
            Cache::put('bnplsim:'.$id, $hook, now()->addDay());

            return $hook;
        }
        if ($request->method() === 'POST' && preg_match('#^/orders/([^/]+)/cancel$#', $path, $m)) {
            $s = Cache::get('bnplsim:'.$m[1]);
            if (! $s || $s['status'] !== 'authorised') {
                return null;
            }
            Cache::put('bnplsim:'.$m[1], ['status' => 'canceled'] + $s, now()->addDay());

            return ['order_id' => $m[1], 'status' => 'canceled'];
        }

        // تمارا
        if ($request->method() === 'POST' && $path === '/checkout') {
            $id = 'sim-tamara-'.Str::lower(Str::random(16));
            Cache::put('bnplsim:'.$id, ['status' => 'new', 'amount' => data_get($data, 'total_amount.amount'), 'ref' => $data['order_reference_id'] ?? null, 'urls' => $data['merchant_url'] ?? []], now()->addDay());

            return ['order_id' => $id, 'checkout_id' => 'chk-'.$id, 'checkout_url' => route('store.pay.simulate', $id), 'status' => 'new'];
        }
        // الدفع داخل المتجر (TAS-3180): «ترسل تمارا» رابط صفحة المحاكاة إلى الجوال، والإلغاء يغلق الجلسة ما لم يدفع العميل
        if ($request->method() === 'POST' && $path === '/checkout/in-store-session') {
            $id = 'sim-tamara-'.Str::lower(Str::random(16));
            $back = route('store.pay.simulate', $id);
            Cache::put('bnplsim:'.$id, ['status' => 'new', 'amount' => data_get($data, 'total_amount.amount'), 'ref' => $data['order_reference_id'] ?? null,
                'phone' => $data['phone_number'] ?? null, 'urls' => ['success' => $back, 'failure' => $back]], now()->addDay());

            return ['order_id' => $id, 'checkout_id' => 'chk-'.$id, 'checkout_deeplink' => $back];
        }
        if ($request->method() === 'POST' && preg_match('#^/checkout/chk-([^/]+)/void$#', $path, $m)) {
            $s = Cache::get('bnplsim:'.$m[1]);
            if (! $s) {
                return null;
            }
            if ($s['status'] !== 'new') {
                return ['order_was_voided' => false, 'message' => in_array($s['status'], ['declined', 'canceled', 'expired'], true) ? 'checkout_already_expired' : 'checkout_already_completed'];
            }
            Cache::put('bnplsim:'.$m[1], ['status' => 'canceled'] + $s, now()->addDay());

            return ['order_was_voided' => true, 'message' => 'success'];
        }
        if (preg_match('#^/orders/([^/]+)(/authorise)?$#', $path, $m) || ($request->method() === 'POST' && $path === '/payments/capture' && ($m = [null, (string) ($data['order_id'] ?? ''), '/capture']))) {
            $s = Cache::get('bnplsim:'.$m[1]);
            if (! $s) {
                return null;
            }
            $s['status'] = match ($m[2] ?? '') {
                '/authorise' => $s['status'] === 'approved' ? 'authorised' : $s['status'],
                '/capture' => $s['status'] === 'authorised' ? 'fully_captured' : $s['status'],
                default => $s['status'],
            };
            Cache::put('bnplsim:'.$m[1], $s, now()->addDay());

            return ['order_id' => $m[1], 'status' => $s['status'], 'order_reference_id' => $s['ref'], 'total_amount' => ['amount' => (float) $s['amount'], 'currency' => 'SAR'],
                'refunded_amount' => ['amount' => (float) ($s['refunded'] ?? 0), 'currency' => 'SAR']];
        }
        if ($request->method() === 'POST' && preg_match('#^/payments/simplified-refund/([^/]+)$#', $path, $m)) {
            $s = Cache::get('bnplsim:'.$m[1]);
            if (! $s) {
                return null;
            }
            $s['refunded'] = round((float) ($s['refunded'] ?? 0) + (float) data_get($data, 'total_amount.amount'), 2);
            $s['status'] = $s['refunded'] >= (float) $s['amount'] ? 'fully_refunded' : 'partially_refunded';
            Cache::put('bnplsim:'.$m[1], $s, now()->addDay());

            return ['order_id' => $m[1], 'status' => $s['status'], 'refunded_amount' => ['amount' => $s['refunded'], 'currency' => 'SAR']];
        }

        return null;
    }

    /** MISpay: الرمز مشفّر بالسر المرسل، والجلسة بتتبعها، والاسترداد برقم الشراء */
    private function mispay(Request $request, string $path, array $data): array|\GuzzleHttp\Promise\PromiseInterface|null
    {
        $fail = fn (string $code, int $status = 400) => \Illuminate\Support\Facades\Http::response(['status' => 'error', 'result' => ['code' => $status, 'message' => $code]], $status);
        if ($path === '/token') {
            $secret = $request->header('x-app-secret')[0] ?? '';
            if ($secret === '' || ($request->header('x-app-id')[0] ?? '') === 'wrong') {
                return \Illuminate\Support\Facades\Http::response(['status' => 'error : 400', 'result' => 'ExceptionType.ME03'], 400);
            }

            return ['status' => 'success', 'result' => ['token' => Mispay::encrypt(json_encode(['token' => 'sim-jwt-'.Str::random(12), 'expiration' => now()->addHours(8)->toIso8601ZuluString()]), $secret)]];
        }
        if (! str_starts_with((string) ($request->header('Authorization')[0] ?? ''), 'Bearer sim-jwt-')) {
            return $fail('ME10', 401);
        }
        if ($request->method() === 'POST' && $path === '/start-checkout') {
            $id = 'sim-mispay-'.Str::lower(Str::random(16));
            Cache::put('bnplsim:'.$id, ['status' => 'in-progress', 'amount' => $data['purchaseAmount'] ?? null, 'ref' => $data['orderId'] ?? null,
                'urls' => ['success' => $data['callbackUri'] ?? '', 'failure' => $data['callbackUri'] ?? '']], now()->addDay());

            return ['status' => 'success', 'result' => ['url' => route('store.pay.simulate', $id), 'trackId' => $id]];
        }
        if ($request->method() === 'GET' && preg_match('#^/track-checkout/([^/]+)$#', $path, $m)) {
            $s = Cache::get('bnplsim:'.$m[1]);
            if (! $s) {
                return \Illuminate\Support\Facades\Http::response(['status' => 'error :: 400', 'result' => 'ExceptionType.ME05'], 400);
            }

            return array_filter(['checkoutId' => $s['checkout'] ?? null, 'orderId' => $s['ref'], 'purchaseAmount' => (float) $s['amount'], 'purchaseCurrency' => 'SAR', 'status' => $s['status']], fn ($v) => $v !== null);
        }
        if ($request->method() === 'POST' && $path === '/refund') {
            $id = Cache::get('bnplsim:mispay-checkout:'.($data['purchaseId'] ?? ''));
            $s = $id ? Cache::get('bnplsim:'.$id) : null;
            if (! $s || $s['status'] !== 'success' || ($data['orderId'] ?? null) !== $s['ref']) {
                return $fail('ME05');
            }
            $s['refunded'] = round((float) ($s['refunded'] ?? 0) + (float) ($data['amount'] ?? 0), 2);
            if ($s['refunded'] - (float) $s['amount'] > 0.004) {
                return $fail('ME97');
            }
            Cache::put('bnplsim:'.$id, $s, now()->addDay());

            return ['status' => 'success', 'result' => ['transactionId' => Str::random(24), 'orderId' => $s['ref'], 'newPurchaseAmount' => round((float) $s['amount'] - $s['refunded'], 2), 'moneyRefundToUser' => (float) $data['amount']]];
        }

        return null;
    }

    /** NEO (واجهة Spotii): رمز مؤقت، وجلسة بمرجعنا، والطلب لا يوجد قبل الاعتماد */
    private function neo(Request $request, string $path, array $data): array|\GuzzleHttp\Promise\PromiseInterface|null
    {
        $missing = fn () => \Illuminate\Support\Facades\Http::response(['detail' => 'Not found.'], 404);
        if ($request->method() === 'POST' && $path === '/merchant/authentication/') {
            return ($data['public_key'] ?? '') === 'wrong' ? \Illuminate\Support\Facades\Http::response(['detail' => 'Invalid credentials'], 401) : ['token' => 'sim-neo-token-'.Str::random(8)];
        }
        if (! str_starts_with((string) ($request->header('Authorization')[0] ?? ''), 'Bearer sim-neo-token-')) {
            return \Illuminate\Support\Facades\Http::response(['detail' => 'Authentication credentials were not provided.'], 401);
        }
        if ($request->method() === 'POST' && $path === '/checkouts/') {
            $id = 'sim-neo-'.Str::lower(Str::random(16));
            Cache::put('bnplsim:'.$id, ['status' => 'NEW', 'amount' => $data['total'] ?? null, 'ref' => $data['reference'] ?? null,
                'urls' => ['success' => $data['confirm_callback_url'] ?? '', 'failure' => $data['reject_callback_url'] ?? '']], now()->addDay());
            Cache::put('bnplsim:neo-ref:'.($data['reference'] ?? ''), $id, now()->addDay());

            return $data + ['checkout_url' => route('store.pay.simulate', $id)];
        }
        if (! preg_match('#^/orders/([^/]+)/(capture/|refund/)?$#', $path, $m)) {
            return null;
        }
        $id = Cache::get('bnplsim:neo-ref:'.$m[1]);
        $s = $id ? Cache::get('bnplsim:'.$id) : null;
        if (! $s || ! in_array($s['status'], ['OPENED', 'COMPLETED'], true)) {
            return $missing();
        }
        if (($m[2] ?? '') === 'capture/') {
            if ($s['status'] !== 'OPENED') {
                return \Illuminate\Support\Facades\Http::response(['status' => 'FAILURE'], 406);
            }
            $s['status'] = 'COMPLETED';
            Cache::put('bnplsim:'.$id, $s, now()->addDay());

            return ['status' => 'SUCCESS', 'order_id' => $id, 'amount' => (string) $s['amount'], 'currency' => 'SAR', 'type' => 'CAPTURE'];
        }
        if (($m[2] ?? '') === 'refund/') {
            $total = round((float) ($s['refunded'] ?? 0) + (float) ($data['total'] ?? 0), 2);
            if ($s['status'] !== 'COMPLETED' || $total - (float) $s['amount'] > 0.004) {
                return \Illuminate\Support\Facades\Http::response(['status' => 'FAILURE'], 406);
            }
            $s['refunded'] = $total;
            Cache::put('bnplsim:'.$id, $s, now()->addDay());

            return ['status' => 'SUCCESS', 'order_id' => $id, 'amount' => (string) $data['total'], 'currency' => 'SAR', 'type' => 'REFUND', 'transaction_id' => (string) Str::uuid()];
        }

        return ['order_id' => $id, 'reference' => $s['ref'], 'total' => (string) $s['amount'], 'currency' => 'SAR', 'status' => $s['status'], 'total_refund' => (string) ($s['refunded'] ?? 0)];
    }

    /** نتيجة صفحة المحاكاة: الموافقة تجعل الدفعة معتمدة لدى «المزود»، والرجوع إلى رابط المتجر بنفس معاملات المزود الحقيقي */
    public static function decide(string $id, bool $approve): ?string
    {
        $s = Cache::get('bnplsim:'.$id);
        if (! $s) {
            return null;
        }
        $provider = self::provider($id);
        $s['status'] = match ($provider) {
            'tabby' => $approve ? 'AUTHORIZED' : 'REJECTED',
            'mispay' => $approve ? 'success' : 'canceled',
            'neo' => $approve ? 'OPENED' : 'REJECTED',
            default => $approve ? 'approved' : 'declined',
        };
        if ($provider === 'mispay' && $approve) {
            $s['checkout'] = Str::lower(Str::random(22));
            Cache::put('bnplsim:mispay-checkout:'.$s['checkout'], $id, now()->addDay());
        }
        Cache::put('bnplsim:'.$id, $s, now()->addDay());
        $url = (string) ($approve ? ($s['urls']['success'] ?? '') : ($s['urls']['failure'] ?? $s['urls']['cancel'] ?? ''));
        $query = match ($provider) {
            'tabby' => 'payment_id='.$id,
            // MISpay: «_» نص مشفّر بسر التطبيق (orderId وcode وcheckoutId)، ولا يُعتمد عليه لأن الحكم من track-checkout
            'mispay' => '_='.base64_encode(Mispay::encrypt(json_encode(['orderId' => $s['ref'], 'code' => $approve ? 'MP00' : 'MP02', 'checkoutId' => $s['checkout'] ?? null]), 'sim')),
            'neo' => null,
            default => 'orderId='.$id.'&paymentStatus='.($approve ? 'approved' : 'declined'),
        };

        return $query === null ? $url : $url.(str_contains($url, '?') ? '&' : '?').$query;
    }

    /** «موافقة» في صفحة المزود: رمز تحقق يُرسل إلى الجوال قبل الاعتماد (TAS-3036) */
    public static function stage(string $id): ?string
    {
        $s = Cache::get('bnplsim:'.$id);
        if (! $s || ! in_array($s['status'], ['CREATED', 'new', 'in-progress', 'NEW'], true)) {
            return null;
        }
        $s['otp'] = Simulator::otp();
        Cache::put('bnplsim:'.$id, $s, now()->addDay());

        return $s['otp'];
    }

    /** قرار صفحة الرمز: الصحيح يعتمد، والخاطئ يرفض، والإلغاء يعيد إلى صفحة المزود (null) */
    public static function verify(string $id, string $action, ?string $code): ?string
    {
        $s = Cache::get('bnplsim:'.$id);
        if (! $s || ! isset($s['otp'])) {
            return null;
        }
        $otp = $s['otp'];
        unset($s['otp']);
        Cache::put('bnplsim:'.$id, $s, now()->addDay());

        return $action === 'cancel' ? null : self::decide($id, hash_equals($otp, (string) $code));
    }

    /** المزود من رقم جلسة المحاكي (sim-<provider>-…) */
    public static function provider(string $id): ?string
    {
        return preg_match('/^sim-([a-z]+)-/', $id, $m) && Bnpl::is($m[1]) ? $m[1] : null;
    }

    /** نمط أرقام جلسات المحاكي في المسارات */
    public static function pattern(): string
    {
        return 'sim-('.implode('|', Bnpl::keys()).')-[a-z0-9]{16}';
    }

    public static function find(string $id): ?array
    {
        return Cache::get('bnplsim:'.$id);
    }
}
