<?php

namespace App\Payments;

use App\Models\OnlinePayment;
use Illuminate\Support\Facades\Cache;

/**
 * تابي (API v2): POST /checkout → صفحة التقسيط، ثم GET /payments/{id} (AUTHORIZED) والتحصيل POST /payments/{id}/captures.
 * الوثائق: https://docs.tabby.ai — قائمة الفحص (TAS-3071): فحص ما قبل الدفع بالجلسة نفسها، وسجل المشتري وطلباته السابقة،
 * والتحصيل الكامل بعد مطابقة المبلغ (والمخالف يُغلق بلا تحصيل)، والاسترداد الكلي والجزئي برقم مرجعي، والودجت بالمفتاح العام.
 */
class Tabby extends Bnpl
{
    /** نطاق السعودية (api.tabby.sa وcheckout.tabby.sa): التوثيق يشترط نطاق بلد التاجر في كل طلب، فبعض الطلبات لا تُمرَّر بين النطاقين */
    public const URL = 'https://api.tabby.sa/api/v2';

    /** سكربتا الودجت الرسميان: صفحة المنتج (TabbyPromo) وخيار الدفع (TabbyCard) */
    public const PROMO_JS = 'https://checkout.tabby.sa/tabby-promo.js';

    public const CARD_JS = 'https://checkout.tabby.sa/tabby-card.js';

    /** رسائل الرفض المعتمدة من تابي بنصها (rejection_reason)، في فحص ما قبل الدفع وعند إنشاء الجلسة والرجوع برفض */
    public const REJECTIONS = [
        'order_amount_too_high' => 'قيمة الطلب تفوق الحد الأقصى المسموح به حاليًا مع تابي. يُرجى تخفيض قيمة السلة أو استخدام وسيلة دفع أخرى.',
        'order_amount_too_low' => 'قيمة الطلب أقل من الحد الأدنى المطلوب لاستخدام خدمة تابي. يُرجى زيادة قيمة الطلب أو استخدام وسيلة دفع أخرى.',
        'not_available' => 'نأسف، تابي غير قادرة على الموافقة على هذه العملية. الرجاء استخدام طريقة دفع أخرى.',
    ];

    /** رسالة الإلغاء المعتمدة من تابي عند الرجوع من صفحتها */
    public const CANCELLED = 'لقد ألغيت الدفعة. فضلاً حاول مجددًا أو اختر طريقة دفع أخرى.';

    public function key(): string
    {
        return 'tabby';
    }

    public static function fields(): array
    {
        return ['secret_key', 'merchant_code'];
    }

    public static function plain(): array
    {
        return ['public_key', 'merchant_code'];
    }

    public static function ownWebhookSecret(): bool
    {
        return true;
    }

    public static function refundNotice(\Illuminate\Http\Request $request): bool
    {
        return $request->has('refunds') && $request->input('refunds') !== [];
    }

    public static function prescreens(): bool
    {
        return true;
    }

    /**
     * فحص ما قبل الدفع (background pre-scoring): جلسة بالمبلغ والجوال، والرفض يحمل سببه.
     * بلا جوال، أو عند تأخر الرد أو فشله، يُعدّ العميل مؤهلًا. النتيجة الصريحة تُحفظ 10 دقائق لكل جوال ومبلغ.
     */
    public function rejection(float $amount, ?string $phone, string $currency = 'SAR', array $order = []): ?string
    {
        $phone = $phone ? self::intlPhone($phone) : '';
        if ($phone === '') {
            return null;
        }
        $key = 'tabby:prescore:'.md5($this->token().'|'.$phone.'|'.self::money($amount).$currency);
        $say = fn (?string $code) => $code === null ? null : __(self::REJECTIONS[$code] ?? self::REJECTIONS['not_available']);
        if (is_array($hit = Cache::get($key))) {
            return $say($hit['code']); // الرمز يُحفظ لا النص، فتظهر الرسالة بلغة كل زائر
        }
        try {
            $res = $this->http($this->token())->withOptions(['timeout' => 3, 'connect_timeout' => 1.5])->post(self::URL.'/checkout', [
                'payment' => array_filter([
                    'amount' => self::money($amount), 'currency' => $currency,
                    'buyer' => array_filter(['phone' => $phone, 'email' => $order['email'] ?? null, 'name' => $order['name'] ?? null]),
                    'buyer_history' => isset($order['risk']) ? self::buyerHistory($order) : null,
                    'order_history' => isset($order['history']) ? self::orderHistory($order) : null,
                ]),
                'lang' => app()->getLocale() === 'en' ? 'en' : 'ar',
                'merchant_code' => $this->creds['merchant_code'] ?? 'sim',
            ]);
        } catch (\Throwable) {
            return null;
        }
        $data = $res->json() ?? [];
        if (! $res->successful() || ! in_array($data['status'] ?? null, ['created', 'rejected'], true)) {
            return null;
        }
        $code = ($data['status'] === 'rejected') ? (string) (data_get($data, 'configuration.products.installments.rejection_reason') ?: 'not_available') : null;
        Cache::put($key, ['code' => $code], now()->addMinutes(10));

        return $say($code);
    }

    public function eligible(float $amount, ?string $phone, string $currency = 'SAR'): bool
    {
        return $this->rejection($amount, $phone, $currency) === null;
    }

    public function start(OnlinePayment $p, array $order): array
    {
        $data = $this->session($p, $order);

        return [(string) data_get($data, 'payment.id'), (string) data_get($data, 'configuration.available_products.installments.0.web_url')];
    }

    /**
     * «اشترِ الآن وادفع لاحقًا» من نقطة البيع (TAS-3180): جلسة بجوال العميل ورمز الفرع (merchant_code)، ثم send_hpp_link
     * فترسل تابي رابطها هي إلى العميل برسالة نصية. مدة الجلسة لدى تابي (20 دقيقة ما لم يغيّرها مدير حساب التاجر).
     * → [payment_id, session_id]
     *
     * @throws GatewayException
     */
    public function inStore(OnlinePayment $p, array $order, int $minutes): array
    {
        $data = $this->session($p, $order);
        $session = (string) ($data['id'] ?? '');
        if ($session === '') {
            throw new GatewayException('Tabby session id missing', 'tabby');
        }
        $res = $this->http($this->token())->withBody('{}', 'application/json')->post(self::URL.'/checkout/'.rawurlencode($session).'/send_hpp_link');
        if (! $res->successful()) {
            $this->http($this->token())->post(self::URL.'/checkout/'.rawurlencode($session).'/cancel'); // لا جلسة معلّقة بلا رسالة

            throw new GatewayException((string) ($res->json('error') ?: 'HTTP '.$res->status()), in_array($res->status(), [401, 403], true) ? 'AUTH' : 'tabby');
        }

        return [(string) data_get($data, 'payment.id'), $session];
    }

    /** يلغي جلسة الرسالة فلا يدفع العميل منها بعد الإلغاء: 'voided' ألغيت أو انتهت، و'completed' دفع العميل قبلها، وnull تعذّر السؤال */
    public function void(OnlinePayment $p): ?string
    {
        if (! $p->checkout_id || ! $p->gateway_id) {
            return 'voided';
        }
        if ($this->http($this->token())->post(self::URL.'/checkout/'.rawurlencode($p->checkout_id).'/cancel')->successful()) {
            return 'voided';
        }
        // «session is finalized»: الحسم من حالة الدفعة
        $status = strtoupper((string) data_get($this->payment($p->gateway_id), 'status'));

        return match (true) {
            in_array($status, ['REJECTED', 'EXPIRED'], true) => 'voided',
            in_array($status, ['AUTHORIZED', 'CLOSED'], true) => 'completed',
            default => null,
        };
    }

    /** ينشئ جلسة الدفع لدى تابي، والرفض رسالة للعميل (REJECTED) @throws GatewayException */
    private function session(OnlinePayment $p, array $order): array
    {
        $res = $this->http($this->token())->post(self::URL.'/checkout', [
            'payment' => array_filter([
                'amount' => self::money((float) $p->amount),
                'currency' => $p->currency,
                'description' => $p->merchant_reference,
                'buyer' => array_filter(['name' => $order['name'], 'phone' => self::intlPhone($order['phone']), 'email' => $order['email'] ?? null]),
                'shipping_address' => ['city' => $order['city'] ?: '-', 'address' => $order['address'] ?: '-', 'zip' => '00000'],
                'order' => [
                    'reference_id' => $p->merchant_reference,
                    'shipping_amount' => self::money((float) ($order['shipping'] ?? 0)),
                    'items' => array_map(fn ($i) => ['title' => $i['name'], 'reference_id' => $i['sku'], 'quantity' => max(1, (int) ceil($i['quantity'])), 'unit_price' => self::money($i['price']), 'category' => ($i['digital'] ?? false) ? 'digital' : 'general'], $order['items']),
                ],
                'buyer_history' => isset($order['risk']) ? self::buyerHistory($order) : null,
                'order_history' => isset($order['history']) ? self::orderHistory($order) : null,
                'meta' => ['order_id' => (string) ($order['number'] ?? $p->merchant_reference), 'customer' => self::intlPhone((string) $order['phone'])],
            ]),
            'lang' => app()->getLocale() === 'en' ? 'en' : 'ar',
            'merchant_code' => $this->creds['merchant_code'] ?? 'sim',
            'merchant_urls' => ['success' => $order['success'], 'cancel' => $order['cancel'], 'failure' => $order['failure']],
        ]);
        $data = $res->json() ?? [];
        $url = data_get($data, 'configuration.available_products.installments.0.web_url');
        if ($res->successful() && ($data['status'] ?? null) === 'rejected') {
            // الرفض نتيجة عادية لا خطأ: تظهر رسالة تابي بدل التحويل (لا web_url في الرفض)
            $code = (string) (data_get($data, 'configuration.products.installments.rejection_reason') ?: 'not_available');
            throw new GatewayException(__(self::REJECTIONS[$code] ?? self::REJECTIONS['not_available']), 'REJECTED');
        }
        if (! $res->successful() || ($data['status'] ?? null) !== 'created' || ! $url) {
            throw new GatewayException((string) (data_get($data, 'error') ?: 'HTTP '.$res->status()), in_array($res->status(), [401, 403], true) ? 'AUTH' : 'tabby');
        }

        return $data;
    }

    /**
     * الحالة من تابي: AUTHORIZED بمبلغ الدفعة يُحصَّل كاملًا (برقم مرجعي يمنع التحصيل مرتين بين الرجوع والإشعار)،
     * وبمبلغ مختلف يُغلق بلا تحصيل فيُفك الحجز عن العميل. CLOSED مدفوعة فقط إن حُصّل منها شيء، وإلا فهي ملغاة.
     */
    public function confirm(OnlinePayment $p, ?string $id = null): array
    {
        $id = $p->gateway_id ?: $id;
        if (! $id) {
            return ['status' => 'pending', 'id' => null, 'message' => null, 'amount' => null];
        }
        $data = $this->payment($id);
        if (! is_array($data) || data_get($data, 'order.reference_id') !== $p->merchant_reference) {
            return ['status' => $data === false ? 'failed' : 'pending', 'id' => $id, 'message' => 'Payment not found', 'amount' => null];
        }
        $status = strtoupper((string) ($data['status'] ?? ''));
        $amount = (float) ($data['amount'] ?? 0);
        if ($status === 'AUTHORIZED' && abs($amount - (float) $p->amount) > 0.005) {
            $this->http($this->token())->post(self::URL.'/payments/'.rawurlencode($id).'/close');

            return ['status' => 'failed', 'id' => $id, 'message' => 'Amount mismatch', 'amount' => null];
        }
        $captured = array_sum(array_map(fn ($c) => (float) ($c['amount'] ?? 0), (array) ($data['captures'] ?? [])));
        if ($status === 'AUTHORIZED') {
            $cap = $this->http($this->token())->post(self::URL.'/payments/'.rawurlencode($id).'/captures', ['amount' => self::money((float) $p->amount), 'reference_id' => $p->merchant_reference.'-C']);
            $status = $cap->successful() ? strtoupper((string) ($cap->json('status') ?? 'CLOSED')) : 'AUTHORIZED';
            $captured = $cap->successful() ? (float) $p->amount : $captured;
        }

        return match (true) {
            $status === 'CLOSED' && $captured <= 0.004 => ['status' => 'failed', 'id' => $id, 'message' => 'CLOSED', 'amount' => null],
            in_array($status, ['CLOSED', 'CAPTURED'], true) => ['status' => 'paid', 'id' => $id, 'message' => null, 'amount' => $amount],
            in_array($status, ['REJECTED', 'EXPIRED'], true) => ['status' => 'failed', 'id' => $id, 'message' => $status, 'amount' => null],
            default => ['status' => 'pending', 'id' => $id, 'message' => $status, 'amount' => null],
        };
    }

    /** الدفعة لدى تابي، أو false إن لم توجد، أو null عند تعذّر الاتصال */
    public function payment(string $id): array|false|null
    {
        $res = $this->http($this->token())->get(self::URL.'/payments/'.rawurlencode($id));
        if ($res->status() === 404) {
            return false;
        }

        return $res->successful() ? ($res->json() ?? null) : null;
    }

    /** المبلغ المسترد لدى تابي (يشمل ما استُرد من لوحة تابي)، أو null عند تعذّر السؤال */
    public function refunded(OnlinePayment $p): ?float
    {
        $data = $p->gateway_id ? $this->payment($p->gateway_id) : null;

        return is_array($data) && data_get($data, 'order.reference_id') === $p->merchant_reference
            ? array_sum(array_map(fn ($r) => (float) ($r['amount'] ?? 0), (array) ($data['refunds'] ?? []))) : null;
    }

    /** إغلاق دفعة معتمدة لم تُحصَّل (إلغاء الطلب قبل التحصيل): يُفك الحجز عن العميل */
    public function cancel(OnlinePayment $p): bool
    {
        return $p->gateway_id && $this->http($this->token())->post(self::URL.'/payments/'.rawurlencode($p->gateway_id).'/close')->successful();
    }

    /** استرداد كلي أو جزئي من دفعة محصّلة، برقم مرجعي من الطلب لا من الوقت */
    public function refund(OnlinePayment $p, float $amount, string $reason): bool
    {
        if (! $p->gateway_id) {
            return false;
        }

        return $this->http($this->token())->post(self::URL.'/payments/'.rawurlencode($p->gateway_id).'/refunds', [
            'amount' => self::money($amount), 'reason' => \Illuminate\Support\Str::limit($reason, 250, '') ?: 'Refund',
            'reference_id' => self::refundReference($p, $amount),
        ])->successful();
    }

    /**
     * رقم الاسترداد المرجعي: الطلب والمسترد حتى الآن والمبلغ. إعادة المحاولة بعد انقطاع تحمل الرقم نفسه فلا تُكرر تابي الاسترداد،
     * والاسترداد التالي الحقيقي يأتي بعد تسجيل السابق فيأخذ رقمًا جديدًا.
     */
    public static function refundReference(OnlinePayment $p, float $amount): string
    {
        return \Illuminate\Support\Str::limit($p->merchant_reference.'-R'.(int) round((float) $p->refunded_amount * 100).'-'.(int) round($amount * 100), 64, '');
    }

    /** اسم الترويسة التي ترسلها تابي مع كل إشعار بالقيمة السرية المسجّلة للمتجر */
    public const WEBHOOK_HEADER = 'X-Webhook-Secret';

    public const WEBHOOKS_URL = 'https://api.tabby.sa/api/v1/webhooks';

    public function check(string $webhookUrl, ?string $webhookSecret): array
    {
        $http = $this->http($this->token());
        $res = $http->get(self::WEBHOOKS_URL);
        if (in_array($res->status(), [401, 403], true)) {
            return ['ok' => false, 'message' => __('رفضت :provider المفتاح السري أو رمز التاجر.', ['provider' => __('تابي')])];
        }
        if (! $res->successful()) {
            return ['ok' => false, 'message' => __('تعذّر الاتصال بـ:provider (:code). حاول بعد قليل.', ['provider' => __('تابي'), 'code' => $res->status()])];
        }
        // رابط الإشعارات مسجّل بالسر نفسه؟ وإلا يُسجَّل (أو يُحدَّث) ليصل كل تغيير في حالة الدفعة.
        // حساب المنصة يسجّل رابطه بلا سر، وإشعاراته تُتحقق بسؤال تابي عن الدفعة
        $hook = collect((array) $res->json())->first(fn ($h) => ($h['url'] ?? null) === $webhookUrl);
        $body = array_filter(['url' => $webhookUrl, 'is_test' => empty($this->creds['live']), 'header' => $webhookSecret === null ? null : ['title' => self::WEBHOOK_HEADER, 'value' => $webhookSecret]], fn ($v) => $v !== null);
        $saved = $hook && data_get($hook, 'header.value') === $webhookSecret ? $hook
            : ($hook ? $http->put(self::WEBHOOKS_URL.'/'.rawurlencode((string) $hook['id']), $body) : $http->post(self::WEBHOOKS_URL, $body))->json();
        if (empty($saved['id'])) {
            return ['ok' => false, 'message' => __('المفاتيح صحيحة، لكن تعذّر تسجيل رابط الإشعارات لدى :provider.', ['provider' => __('تابي')])];
        }

        return ['ok' => true, 'message' => null, 'webhook_id' => (string) $saved['id']];
    }

    public function authentic(\Illuminate\Http\Request $request): bool
    {
        $secret = (string) ($this->creds['webhook_secret'] ?? '');

        return $secret !== '' && hash_equals($secret, (string) $request->header(self::WEBHOOK_HEADER));
    }

    /** إعداد ودجت تابي للمتصفح (المفتاح العام ورمز التاجر)، أو null بلا مفتاح عام */
    public function widget(): ?array
    {
        $key = trim((string) ($this->creds['public_key'] ?? ''));

        return $key === '' ? null : ['key' => $key, 'merchant' => (string) ($this->creds['merchant_code'] ?? '')];
    }

    /** سجل المشتري في المتجر (buyer_history) */
    private static function buyerHistory(array $order): array
    {
        $risk = $order['risk'];

        return [
            'registered_since' => ($risk['since'] ?? null) ? \Illuminate\Support\Carbon::parse($risk['since'])->toIso8601ZuluString() : now()->toIso8601ZuluString(),
            'loyalty_level' => (int) ($risk['orders'] ?? 0),
            'is_phone_number_verified' => (bool) ($order['phone_verified'] ?? false),
            'is_email_verified' => false,
        ];
    }

    /** آخر الطلبات السابقة للمشتري في المتجر (order_history، 10 بحد أقصى) */
    private static function orderHistory(array $order): array
    {
        return array_map(fn ($h) => [
            'purchased_at' => \Illuminate\Support\Carbon::parse($h['at'])->toIso8601ZuluString(),
            'amount' => self::money((float) $h['amount']),
            'payment_method' => $h['method'],
            'status' => $h['status'],
            'buyer' => array_filter(['name' => $order['name'] ?? null, 'phone' => self::intlPhone((string) $order['phone'])]),
        ], array_slice($order['history'], 0, 10));
    }

    /** رمز التاجر مع كل طلب (كما في تكامل لفين في eqamatik)، لا في فحص الإشعارات وحده */
    protected function http(string $token): \Illuminate\Http\Client\PendingRequest
    {
        return parent::http($token)->withHeaders(['X-Merchant-Code' => (string) ($this->creds['merchant_code'] ?? 'sim')]);
    }

    private function token(): string
    {
        return (string) ($this->creds['secret_key'] ?? 'sim');
    }
}
