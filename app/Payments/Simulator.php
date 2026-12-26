<?php

namespace App\Payments;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * محاكي HyperPay للتجربة المحلية قبل وصول المفاتيح (HYPERPAY_MODE=simulator، في local وtesting فقط).
 * يرد على نفس مسارات Open Payment Platform بنفس شكل الردود، ويحفظ الحالة في الكاش.
 * بطاقات التجربة: 4111111111111111 تنجح، و4000000000000002 تُرفض، و5105105105105100 تنجح أول مرة ويُرفض تجديدها (الرصيد غير كافٍ).
 */
class Simulator
{
    public const CARDS = [
        '4111111111111111' => ['VISA', 'ok'],
        '4464040000000007' => ['MADA', 'ok'],
        '5105105105105100' => ['MASTER', 'renew_declines'],
        '4000000000000002' => ['VISA', 'declined'],
    ];

    public function handle(Request $request): ?array
    {
        $path = parse_url($request->url(), PHP_URL_PATH) ?: '';
        if ($request->method() === 'POST' && $path === '/v1/checkouts') {
            $id = 'SIM'.strtoupper(Str::random(29));
            Cache::put('hpsim:checkout:'.$id, ['params' => $request->data()], now()->addDay());
            Cache::put('hpsim:ref:'.($request->data()['merchantTransactionId'] ?? ''), $id, now()->addDay());

            return ['id' => $id, 'result' => ['code' => '000.200.100', 'description' => 'successfully created checkout'], 'integrity' => null];
        }
        if ($request->method() === 'GET' && preg_match('#^/v1/checkouts/([^/]+)/payment$#', $path, $m)) {
            return $this->checkoutResult($m[1]);
        }
        if ($request->method() === 'GET' && $path === '/v1/query') {
            return $this->query((string) ($request->data()['merchantTransactionId'] ?? ''));
        }
        if ($request->method() === 'POST' && preg_match('#^/v1/registrations/([^/]+)/payments$#', $path, $m)) {
            $reg = Cache::get('hpsim:reg:'.$m[1]);
            $data = $request->data();
            if (! $reg || $reg['behaviour'] === 'renew_declines') {
                return ['id' => 'SIMP'.strtoupper(Str::random(16)), 'result' => ['code' => '800.100.155', 'description' => 'transaction declined (amount exceeds credit)'], 'merchantTransactionId' => $data['merchantTransactionId'] ?? null];
            }

            return [
                'id' => 'SIMP'.strtoupper(Str::random(16)), 'paymentType' => 'DB', 'paymentBrand' => $reg['brand'],
                'amount' => $data['amount'] ?? null, 'currency' => $data['currency'] ?? 'SAR', 'merchantTransactionId' => $data['merchantTransactionId'] ?? null,
                'result' => ['code' => '000.100.110', 'description' => "Request successfully processed in 'Merchant in Integrator Test Mode'"],
                'card' => ['last4Digits' => $reg['last4'], 'expiryMonth' => $reg['month'], 'expiryYear' => $reg['year']],
            ];
        }
        if ($request->method() === 'POST' && preg_match('#^/v1/payments/([^/]+)$#', $path, $m)) {
            return ['id' => 'SIMR'.strtoupper(Str::random(16)), 'referencedId' => $m[1], 'paymentType' => 'RF', 'amount' => $request->data()['amount'] ?? null,
                'result' => ['code' => '000.100.110', 'description' => 'Request successfully processed']];
        }
        if ($request->method() === 'DELETE' && preg_match('#^/v1/registrations/([^/]+)$#', $path, $m)) {
            Cache::forget('hpsim:reg:'.$m[1]);

            return ['result' => ['code' => '000.100.110', 'description' => 'deleted']];
        }

        return null;
    }

    /** يحفظ ما أدخله المستخدم في صفحة الدفع المحاكية */
    /** جلسة أنشأها المحاكي: صفحاته تعمل لها وحدها خارج البيئة المحلية (المنشأة التجريبية، TAS-3043) */
    public static function known(string $checkoutId): bool
    {
        return Cache::has('hpsim:checkout:'.$checkoutId);
    }

    public function submit(string $checkoutId, string $number, string $month, string $year, string $holder, string $return = ''): bool
    {
        $state = Cache::get('hpsim:checkout:'.$checkoutId);
        if (! $state) {
            return false;
        }
        $state['card'] = ['number' => preg_replace('/\D/', '', $number), 'month' => $month, 'year' => $year, 'holder' => $holder];
        if ($return !== '') {
            // نموذج المحاكي المضمّن يمر بصفحة التحقق كالنموذج المباشر (TAS-3036)
            $state['tds'] = 'waiting';
            $state['otp'] = self::otp();
            $state['return'] = $return;
        }
        Cache::put('hpsim:checkout:'.$checkoutId, $state, now()->addDay());

        return true;
    }

    /**
     * مثل POST /v1/checkouts/{id}/payment لدى HyperPay (TAS-3015): يستقبل البطاقة من المتصفح، ويرد بتحويل إلى صفحة 3DS
     * المحاكية التي تعود إلى shopperResultUrl. العلامة يجب أن تطابق Entity الـ checkout (مدى مع مدى، وفيزا/ماستركارد مع البطاقات).
     */
    public function pay(string $checkoutId, array $data): array
    {
        $state = Cache::get('hpsim:checkout:'.$checkoutId);
        if (! $state) {
            return ['result' => ['code' => '200.300.404', 'description' => 'invalid or missing parameter']];
        }
        if (isset($state['card'])) {
            return ['result' => ['code' => '200.300.404', 'description' => 'checkout already used']];
        }
        // PHP يحوّل النقطة في أسماء حقول النموذج إلى _ (card.number → card_number)
        $data = array_combine(array_map(fn ($k) => preg_replace('/^(card|customParameters)_/', '$1.', (string) $k), array_keys($data)), $data);
        $number = preg_replace('/\D/', '', (string) ($data['card.number'] ?? ''));
        $brand = strtoupper((string) ($data['paymentBrand'] ?? ''));
        $entity = (string) ($state['params']['entityId'] ?? '');
        $mada = str_starts_with($entity, 'sim-mada') || $entity === (string) HyperPaySettings::value('entities.mada');
        if ($number === '' || ! in_array($brand, ['MADA', 'VISA', 'MASTER'], true) || ($brand === 'MADA') !== $mada) {
            // كالبوابة: المحاولة المرفوضة تُسجَّل على الـ checkout فتظهر في payment-status
            $state['card'] = ['number' => $number, 'month' => '', 'year' => '', 'holder' => ''];
            $state['payment'] = ['id' => 'SIMP'.strtoupper(Str::random(16)), 'paymentType' => 'DB', 'merchantTransactionId' => $state['params']['merchantTransactionId'] ?? null,
                'result' => ['code' => '100.100.101', 'description' => 'invalid creditcard, bank account number or bank name']];
            Cache::put('hpsim:checkout:'.$checkoutId, $state, now()->addDay());

            return ['result' => $state['payment']['result']];
        }
        $state['card'] = ['number' => $number, 'month' => (string) ($data['card.expiryMonth'] ?? ''), 'year' => (string) ($data['card.expiryYear'] ?? ''), 'holder' => (string) ($data['card.holder'] ?? '')];
        $state['tds'] = 'waiting';
        $state['otp'] = self::otp();
        $state['return'] = (string) ($data['shopperResultUrl'] ?? '');
        Cache::put('hpsim:checkout:'.$checkoutId, $state, now()->addDay());

        return ['id' => 'SIMP'.strtoupper(Str::random(16)), 'paymentBrand' => $brand, 'result' => ['code' => '000.200.000', 'description' => 'transaction pending'],
            'redirect' => ['url' => route('payments.simulator.3ds', ['checkoutId' => $checkoutId]), 'method' => 'GET', 'parameters' => []]];
    }

    /**
     * قرار صفحة التحقق (TAS-3036): الرمز الصحيح يعتمد الدفعة، والخاطئ يرفضها (100.380.401)، والإلغاء 100.396.101
     * فيعود الدافع إلى صفحة الدفع. عنوان الرجوع محفوظ مع الـ checkout (لا من الطلب، فلا تحويل مفتوح).
     */
    public function decide3ds(string $checkoutId, string $action, ?string $code = null): ?string
    {
        $state = Cache::get('hpsim:checkout:'.$checkoutId);
        if (! $state || ($state['tds'] ?? null) !== 'waiting') {
            return null;
        }
        $state['tds'] = match (true) {
            $action === 'cancel' => 'cancelled',
            hash_equals((string) ($state['otp'] ?? ''), (string) $code) => 'done',
            default => 'failed',
        };
        Cache::put('hpsim:checkout:'.$checkoutId, $state, now()->addDay());

        return $state['return'] ?: null;
    }

    /** ما تعرضه صفحة التحقق: المبلغ والمرجع وآخر 4 أرقام والعلامة ورمز التجربة، أو null إن لم تعد تنتظر */
    public function threeDs(string $checkoutId): ?array
    {
        $state = Cache::get('hpsim:checkout:'.$checkoutId);
        if (! $state || ($state['tds'] ?? null) !== 'waiting') {
            return null;
        }
        $number = (string) ($state['card']['number'] ?? '');

        return [
            'amount' => (float) ($state['params']['amount'] ?? 0), 'reference' => (string) ($state['params']['merchantTransactionId'] ?? ''),
            'last4' => substr($number, -4) ?: null, 'brand' => (self::CARDS[$number][0] ?? null) ?: (in_array(substr($number, 0, 6), HyperPay::madaBins(), true) ? 'MADA' : null),
            'code' => (string) $state['otp'],
        ];
    }

    /** رمز تحقق من 6 أرقام */
    public static function otp(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    /** البحث بمرجعنا: العملية إن أُدخلت بطاقة في صفحة الدفع، وإلا 700.400.580 */
    private function query(string $reference): array
    {
        $id = Cache::get('hpsim:ref:'.$reference);
        $state = $id ? Cache::get('hpsim:checkout:'.$id) : null;
        if (! $state || empty($state['card'])) {
            return ['result' => ['code' => '700.400.580', 'description' => 'cannot find transaction']];
        }

        return ['result' => ['code' => '000.000.100', 'description' => 'successful request'], 'payments' => [$this->checkoutResult($id)]];
    }

    private function checkoutResult(string $id): array
    {
        $state = Cache::get('hpsim:checkout:'.$id);
        if (! $state) {
            return ['result' => ['code' => '200.300.404', 'description' => 'invalid or missing parameter']];
        }
        $params = $state['params'];
        if (empty($state['card'])) {
            return ['result' => ['code' => '000.200.000', 'description' => 'transaction pending'], 'ndc' => $id];
        }
        if (isset($state['payment'])) {
            return $state['payment'];
        }
        if (($state['tds'] ?? null) === 'waiting') {
            return ['result' => ['code' => '000.200.000', 'description' => 'transaction pending'], 'ndc' => $id];
        }
        $card = $state['card'];
        [$brand, $behaviour] = self::CARDS[$card['number']] ?? ['VISA', 'declined'];
        if (str_starts_with((string) ($params['entityId'] ?? ''), 'sim-applepay')) {
            $brand = 'APPLEPAY';
        }
        $payment = [
            'id' => 'SIMP'.strtoupper(Str::random(16)), 'paymentType' => 'DB', 'paymentBrand' => $brand,
            'amount' => $params['amount'] ?? null, 'currency' => $params['currency'] ?? 'SAR', 'merchantTransactionId' => $params['merchantTransactionId'] ?? null,
            'ndc' => $id,
            'card' => ['bin' => substr($card['number'], 0, 6), 'last4Digits' => substr($card['number'], -4), 'holder' => $card['holder'], 'expiryMonth' => $card['month'], 'expiryYear' => $card['year']],
            'result' => match (true) {
                ($state['tds'] ?? null) === 'cancelled' => ['code' => '100.396.101', 'description' => 'Cancelled by user'],
                ($state['tds'] ?? null) === 'failed' => ['code' => '100.380.401', 'description' => 'User Authentication Failed'],
                $behaviour === 'declined' => ['code' => '800.100.151', 'description' => 'transaction declined (invalid card)'],
                default => ['code' => '000.100.110', 'description' => "Request successfully processed in 'Merchant in Integrator Test Mode'"],
            },
        ];
        if (HyperPay::classify($payment['result']['code']) === 'paid' && ($params['createRegistration'] ?? null) === 'true') {
            $payment['registrationId'] = 'SIMR'.strtoupper(Str::random(28));
            $payment['standingInstruction'] = ['initialTransactionId' => 'SIMT'.Str::random(12)];
            Cache::put('hpsim:reg:'.$payment['registrationId'], ['brand' => $brand, 'behaviour' => $behaviour, 'last4' => substr($card['number'], -4), 'month' => $card['month'], 'year' => $card['year']], now()->addYears(3));
        }
        $state['payment'] = $payment;
        Cache::put('hpsim:checkout:'.$id, $state, now()->addDay());

        return $payment;
    }
}
