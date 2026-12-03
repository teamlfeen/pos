<?php

namespace App\Payments;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * محاكي تابي وتمارا للتجربة المحلية والاختبارات بلا مفاتيح: يرد على مسارات الواجهتين بنفس شكل الردود،
 * وصفحة الدفع صفحة عندنا (store.pay.simulate) فيها «موافقة» و«رفض» تعيد العميل إلى رابط النجاح أو الفشل.
 */
class BnplSimulator
{
    public function handle(Request $request): ?array
    {
        $path = parse_url($request->url(), PHP_URL_PATH) ?: '';
        $data = $request->data();

        // «تحقق من المفاتيح» (TAS-3011): تابي تسجّل رابط الإشعارات، وتمارا تعرض طرق الدفع المتاحة
        if (str_ends_with($path, '/api/v1/webhooks') || preg_match('#/api/v1/webhooks/[^/]+$#', $path)) {
            return $request->method() === 'GET' ? [] : ['id' => 'sim-hook-'.substr(md5((string) ($data['url'] ?? '')), 0, 12), 'url' => $data['url'] ?? null, 'is_test' => true, 'header' => $data['header'] ?? null];
        }
        if ($request->method() === 'GET' && $path === '/checkout/payment-types') {
            return [['name' => 'PAY_BY_INSTALMENTS', 'min_limit' => ['amount' => 1], 'max_limit' => ['amount' => 5000]]];
        }

        // تابي
        if ($request->method() === 'POST' && str_ends_with($path, '/api/v2/checkout')) {
            $id = 'sim-tabby-'.Str::lower(Str::random(16));
            Cache::put('bnplsim:'.$id, ['status' => 'CREATED', 'amount' => data_get($data, 'payment.amount'), 'ref' => data_get($data, 'payment.order.reference_id'), 'urls' => $data['merchant_urls'] ?? []], now()->addDay());

            return ['id' => 'sess-'.$id, 'status' => 'created', 'payment' => ['id' => $id, 'status' => 'CREATED'],
                'configuration' => ['available_products' => ['installments' => [['web_url' => route('store.pay.simulate', $id)]]]]];
        }
        if (preg_match('#/api/v2/payments/([^/]+)(/captures|/refunds)?$#', $path, $m)) {
            $s = Cache::get('bnplsim:'.$m[1]);
            if (! $s) {
                return null;
            }
            if (($m[2] ?? '') === '/captures') {
                $s['status'] = $s['status'] === 'AUTHORIZED' ? 'CLOSED' : $s['status'];
                Cache::put('bnplsim:'.$m[1], $s, now()->addDay());
            } elseif (($m[2] ?? '') === '/refunds') {
                return ['id' => $m[1], 'status' => 'CLOSED', 'refunds' => [['amount' => $data['amount'] ?? null]]];
            }

            return ['id' => $m[1], 'status' => $s['status'], 'amount' => $s['amount'], 'currency' => 'SAR', 'order' => ['reference_id' => $s['ref']]];
        }

        // تمارا
        if ($request->method() === 'POST' && $path === '/checkout') {
            $id = 'sim-tamara-'.Str::lower(Str::random(16));
            Cache::put('bnplsim:'.$id, ['status' => 'new', 'amount' => data_get($data, 'total_amount.amount'), 'ref' => $data['order_reference_id'] ?? null, 'urls' => $data['merchant_url'] ?? []], now()->addDay());

            return ['order_id' => $id, 'checkout_id' => 'chk-'.$id, 'checkout_url' => route('store.pay.simulate', $id), 'status' => 'new'];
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

            return ['order_id' => $m[1], 'status' => $s['status'], 'order_reference_id' => $s['ref'], 'total_amount' => ['amount' => (float) $s['amount'], 'currency' => 'SAR']];
        }
        if ($request->method() === 'POST' && preg_match('#^/payments/simple-refund/([^/]+)$#', $path, $m)) {
            return ['order_id' => $m[1], 'status' => 'refunded'];
        }

        return null;
    }

    /** نتيجة صفحة المحاكاة: الموافقة تجعل الدفعة معتمدة لدى «المزود»، والرجوع إلى رابط المتجر بنفس معاملات المزود الحقيقي */
    public static function decide(string $id, bool $approve): ?string
    {
        $s = Cache::get('bnplsim:'.$id);
        if (! $s) {
            return null;
        }
        $tabby = str_starts_with($id, 'sim-tabby-');
        $s['status'] = $approve ? ($tabby ? 'AUTHORIZED' : 'approved') : ($tabby ? 'REJECTED' : 'declined');
        Cache::put('bnplsim:'.$id, $s, now()->addDay());
        $url = (string) ($approve ? ($s['urls']['success'] ?? '') : ($s['urls']['failure'] ?? $s['urls']['cancel'] ?? ''));

        return $url.(str_contains($url, '?') ? '&' : '?').($tabby ? 'payment_id='.$id : 'orderId='.$id.'&paymentStatus='.($approve ? 'approved' : 'declined'));
    }

    /** «موافقة» في صفحة المزود: رمز تحقق يُرسل إلى الجوال قبل الاعتماد (TAS-3036) */
    public static function stage(string $id): ?string
    {
        $s = Cache::get('bnplsim:'.$id);
        if (! $s || ! in_array($s['status'], ['CREATED', 'new'], true)) {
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

    public static function find(string $id): ?array
    {
        return Cache::get('bnplsim:'.$id);
    }
}
