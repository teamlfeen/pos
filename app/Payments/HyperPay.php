<?php

namespace App\Payments;

use App\Models\OnlinePayment;
use App\Models\PaymentCard;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * عميل HyperPay (Open Payment Platform، واجهة COPYandPAY):
 * تهيئة صفحة الدفع، وقراءة النتيجة من الخادم، والخصم من البطاقة المحفوظة، وحذفها، وفك تشفير الـ webhook.
 * الوثائق: https://wordpresshyperpay.docs.oppwa.com/integrations/widget
 */
class HyperPay
{
    /** وسيلة الدفع → العلامات التي يعرضها الـ widget */
    public const BRANDS = ['mada' => 'MADA', 'card' => 'VISA MASTER', 'applepay' => 'APPLEPAY'];

    /** حساب خاص (متجر يربط حسابه لدى HyperPay): token وentities وwebhook_secret وlive، وإلا إعداد المنصة */
    private ?array $own = null;

    /** وصف رفض HyperPay لآخر استرداد (result.description) */
    public ?string $refundError = null;

    /** نسخة تعمل بحساب المتجر الخاص @param array{token?:string, entities?:array, webhook_secret?:string, live?:bool} $creds */
    public function using(array $creds): static
    {
        $clone = clone $this;
        $clone->own = $creds;

        return $clone;
    }

    private function cfg(string $key): mixed
    {
        return $this->own === null ? HyperPaySettings::value($key) : data_get($this->own, $key);
    }

    public function mode(): string
    {
        if (! empty($this->own['simulator'])) {
            return 'simulator'; // المنشأة التجريبية (TAS-3043) على أي خادم
        }
        $mode = $this->own !== null ? (! empty($this->own['live']) ? 'live' : 'test') : (string) HyperPaySettings::value('mode');
        if ($mode === 'live' && config('platform.sandbox')) {
            return 'test'; // بيئة التجربة لا تصل إلى HyperPay الحقيقي
        }

        return $mode === 'simulator' && ! (app()->environment('local', 'testing') || config('platform.sandbox')) ? 'test' : $mode;
    }

    public function baseUrl(): string
    {
        return rtrim((string) config('hyperpay.urls.'.$this->mode(), config('hyperpay.urls.test')), '/');
    }

    public function isLive(): bool
    {
        return $this->mode() === 'live';
    }

    /** الدفع الإلكتروني مفعّل: في المحاكي دائمًا، وإلا بالتوكن وEntity واحد على الأقل */
    public function enabled(): bool
    {
        return $this->mode() === 'simulator' || (filled($this->cfg('token')) && $this->methods() !== []);
    }

    /** الوسائل المفعّلة (لها Entity ID)، وكلها في المحاكي @return list<string> */
    public function methods(): array
    {
        if ($this->mode() === 'simulator') {
            return array_keys(self::BRANDS);
        }

        return array_values(array_filter(array_keys(self::BRANDS), fn ($m) => filled($this->entityFor($m))));
    }

    /** تحفظ البطاقة للخصم المتكرر (Apple Pay لا يعطي رمزًا صالحًا للتجديد هنا) */
    public static function canSave(string $method): bool
    {
        return in_array($method, ['mada', 'card'], true);
    }

    /** Entity الوسيلة، وفيزا وماستركارد تستخدم Entity العام (default، نموذج متعدد العلامات) إن لم يكن لها خاص، كما في إقامتك */
    private function entityFor(string $method): ?string
    {
        return $this->cfg('entities.'.$method) ?: ($method === 'card' ? $this->cfg('entities.default') : null);
    }

    public function entity(string $method, bool $recurring = false): string
    {
        $id = ($recurring ? $this->cfg('recurring_entities.'.$method) : null) ?: $this->entityFor($method);
        if (! $id && $this->mode() === 'simulator') {
            $id = 'sim-'.$method;
        }
        if (! $id) {
            throw new RuntimeException('HyperPay entity is not configured for '.$method);
        }

        return (string) $id;
    }

    /**
     * تهيئة الدفع (POST /v1/checkouts) → {id, integrity?, entity}. يُحفظ الـ entity مع الدفعة ويُسأل به عن نتيجتها. حفظ البطاقة = تسجيلها مع أول دفعة (CIT) لتُخصم منها التجديدات لاحقًا (MIT).
     *
     * @param  array{email:string, given:string, surname:string, street:string, city:string, state:string, postcode:string, ip?:string}  $customer
     */
    public function prepareCheckout(OnlinePayment $p, array $customer): array
    {
        $entity = $this->entity($p->method);
        $params = [
            'entityId' => $entity,
            'amount' => number_format((float) $p->amount, 2, '.', ''),
            'currency' => $p->currency,
            'paymentType' => 'DB',
            'merchantTransactionId' => $p->merchant_reference,
            'customer.email' => $customer['email'],
            'customer.givenName' => $customer['given'],
            'customer.surname' => $customer['surname'],
            'billing.street1' => $customer['street'],
            'billing.city' => $customer['city'],
            'billing.state' => $customer['state'],
            'billing.country' => 'SA',
            'billing.postcode' => $customer['postcode'],
        ];
        if (! empty($customer['ip'])) {
            $params['customer.ip'] = $customer['ip'];
        }
        if ($p->save_card && self::canSave($p->method)) {
            $params += [
                'createRegistration' => 'true',
                'standingInstruction.mode' => 'INITIAL',
                'standingInstruction.source' => 'CIT',
                'standingInstruction.type' => config('hyperpay.standing_instruction_type'),
            ];
        }
        $params += $this->testParams($p->method);

        $res = $this->client()->asForm()->post($this->baseUrl().'/v1/checkouts', $params);
        $data = $res->json() ?? [];
        if (! $res->successful() || empty($data['id']) || self::classify($data['result']['code'] ?? '') === 'failed') {
            throw new GatewayException($data['result']['description'] ?? ('HTTP '.$res->status()), $data['result']['code'] ?? null);
        }

        return ['id' => $data['id'], 'integrity' => $data['integrity'] ?? null, 'entity' => $entity];
    }

    /**
     * فحص المفاتيح (زر «تحقق» في لوحة المنصة): ينشئ صفحة دفع بريال واحد بمعرّف الوسيلة دون أن يدفع أحد،
     * فنجاح الإنشاء (000.200.*) يعني أن الرمز والمعرّف صحيحان في هذه البيئة. الصفحة تنتهي وحدها بعد 30 دقيقة.
     *
     * @return array{ok: bool, code: ?string, message: string}
     */
    public function probe(string $method): array
    {
        try {
            $res = $this->client()->asForm()->post($this->baseUrl().'/v1/checkouts', [
                'entityId' => $this->entity($method), 'amount' => '1.00', 'currency' => config('hyperpay.currency'), 'paymentType' => 'DB',
                'merchantTransactionId' => 'probe-'.$method.'-'.now()->format('YmdHis'),
            ] + $this->testParams($method));
        } catch (ConnectionException) {
            return ['ok' => false, 'code' => null, 'message' => 'تعذّر الوصول إلى HyperPay.'];
        }
        $code = $res->json('result.code');
        $ok = $res->successful() && filled($res->json('id')) && self::classify($code) !== 'failed';

        return ['ok' => $ok, 'code' => $code, 'message' => (string) ($res->json('result.description') ?? 'HTTP '.$res->status())];
    }

    /** نتيجة الدفع من الخادم (لا يُعتمد على ما يعود في رابط المتصفح)، بالـ entity الذي أُنشئت به الصفحة */
    public function checkoutStatus(OnlinePayment $p): array
    {
        $res = $this->client()->get($this->baseUrl().'/v1/checkouts/'.rawurlencode((string) $p->checkout_id).'/payment', ['entityId' => $p->entity_id ?: $this->entity($p->method)]);

        return $res->json() ?? ['result' => ['code' => 'HTTP'.$res->status(), 'description' => 'HTTP '.$res->status()]];
    }

    /**
     * البحث عن العملية بمرجعنا (GET /v1/query?merchantTransactionId) بعد أن تنتهي صفحة الدفع:
     * صفحة الدفع المنتهية ترد 200.300.404 حتى لو دُفعت، فهذا هو المصدر الموثوق للدفعات المتروكة.
     * يرجع آخر عملية (الناجحة أولًا)، أو رمز 700.400.580 إن لم تُجرَ أي عملية، أو null إن لم ترد HyperPay.
     */
    public function findCharge(OnlinePayment $p): ?array
    {
        try {
            $res = $this->client()->get($this->baseUrl().'/v1/query', ['entityId' => $p->entity_id ?: $this->entity($p->method), 'merchantTransactionId' => $p->merchant_reference]);
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
        $data = $res->json();
        if (! is_array($data) || ! isset($data['result']['code'])) {
            return null;
        }
        $payments = array_values(array_filter((array) ($data['payments'] ?? []), fn ($x) => is_array($x) && ($x['paymentType'] ?? 'DB') === 'DB'));
        if ($payments === []) {
            return str_starts_with($data['result']['code'], '700.400.580') ? ['result' => $data['result']] : null;
        }
        usort($payments, fn ($a, $b) => [self::classify($b['result']['code'] ?? '') === 'paid', $b['timestamp'] ?? ''] <=> [self::classify($a['result']['code'] ?? '') === 'paid', $a['timestamp'] ?? '']);

        return $payments[0];
    }

    /** خصم متكرر من البطاقة المحفوظة (MIT) */
    public function chargeCard(PaymentCard $card, OnlinePayment $p): array
    {
        $params = [
            'entityId' => $this->entity($card->method, true),
            'amount' => number_format((float) $p->amount, 2, '.', ''),
            'currency' => $p->currency,
            'paymentType' => 'DB',
            'merchantTransactionId' => $p->merchant_reference,
            'standingInstruction.mode' => 'REPEATED',
            'standingInstruction.source' => 'MIT',
            'standingInstruction.type' => config('hyperpay.standing_instruction_type'),
        ];
        if ($card->initial_transaction_id) {
            $params['standingInstruction.initialTransactionId'] = $card->initial_transaction_id;
        }
        $params += $this->testParams($card->method, false);
        $res = $this->client()->asForm()->post($this->baseUrl().'/v1/registrations/'.rawurlencode($card->registration_id).'/payments', $params);

        return $res->json() ?? ['result' => ['code' => 'HTTP'.$res->status(), 'description' => 'HTTP '.$res->status()]];
    }

    /** استرداد دفعة (RF) بمبلغها أو جزء منه، بالـ entity الذي دُفعت به */
    public function refund(OnlinePayment $p, float $amount): bool
    {
        $this->refundError = null;
        if (! $p->gateway_id) {
            return false;
        }
        $res = $this->client()->asForm()->post($this->baseUrl().'/v1/payments/'.rawurlencode($p->gateway_id), [
            'entityId' => $p->entity_id ?: $this->entity($p->method), 'amount' => number_format($amount, 2, '.', ''),
            'currency' => $p->currency, 'paymentType' => 'RF',
        ]);
        $ok = $res->successful() && self::classify(data_get($res->json(), 'result.code')) === 'paid';
        $this->refundError = $ok ? null : (data_get($res->json(), 'result.description') ?: null);

        return $ok;
    }

    /** حذف البطاقة لدى HyperPay (لا يوقف الحذف المحلي إن فشل) */
    public function deleteCard(PaymentCard $card): bool
    {
        try {
            return $this->client()->delete($this->baseUrl().'/v1/registrations/'.rawurlencode($card->registration_id).'?entityId='.rawurlencode($this->entity($card->method)))->successful();
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    /** رابط سكربت الـ widget */
    public function widgetUrl(string $checkoutId): string
    {
        return $this->mode() === 'simulator'
            ? route('payments.simulator.widget', ['checkoutId' => $checkoutId])
            : $this->baseUrl().'/v1/paymentWidgets.js?checkoutId='.rawurlencode($checkoutId);
    }

    /**
     * عنوان تنفيذ الدفع على الـ checkout نفسه (POST /v1/checkouts/{id}/payment) كما يفعل تطبيق العميل (TAS-3015):
     * يرسله المتصفح مباشرة ببيانات البطاقة (لا تمر بخادمنا)، ويعود بتحويل 3DS إن لزم ثم إلى shopperResultUrl.
     */
    public function paymentUrl(string $checkoutId): string
    {
        return $this->mode() === 'simulator'
            ? route('payments.simulator.pay', ['checkoutId' => $checkoutId])
            : $this->baseUrl().'/v1/checkouts/'.rawurlencode($checkoutId).'/payment';
    }

    /**
     * جلسة البطاقة للمتصفح بعد «تأكيد ودفع الآن»: عنوان التنفيذ، وصفحة النتيجة، ونموذج البوابة الاحتياطي
     * إن رفض المتصفح الاتصال المباشر (يكمل العميل على الـ checkout نفسه).
     *
     * @return array{pay: string, result: string, fallback: string}
     */
    public function cardSession(OnlinePayment $p, string $resultUrl, string $fallbackUrl): array
    {
        return ['pay' => $this->paymentUrl((string) $p->checkout_id), 'result' => $resultUrl, 'fallback' => $fallbackUrl];
    }

    /**
     * Apple Pay في الصفحة نفسها (BUG-3266): أداة البوابة بعلامة APPLEPAY تُحمَّل تحت الخيار فيضغط العميل زر Apple Pay مباشرة،
     * بدل التحويل إلى صفحة ثانية. widget = سكربت الأداة على الـ checkout، وresult = صفحة النتيجة (action نموذج الأداة).
     */
    public function widgetSession(OnlinePayment $p, string $resultUrl): array
    {
        return ['widget' => $this->widgetUrl((string) $p->checkout_id), 'integrity' => $p->integrity, 'brands' => self::BRANDS[$p->method] ?? 'APPLEPAY', 'result' => $resultUrl];
    }

    /** بادئات مدى للتعرف على البطاقة في المتصفح @return list<string> */
    public static function madaBins(): array
    {
        return array_values(array_unique(array_map('strval', (array) config('hyperpay.mada_bins'))));
    }

    /**
     * تصنيف رمز النتيجة حسب جدول HyperPay: paid | pending | failed.
     * الناجح: 000.000.*، 000.100.1*، 000.3*، 000.6*، والناجح الذي يُراجع يدويًا 000.400.0x (عدا 03) و000.400.100.
     * المعلّق: 000.200.*، 800.400.5*، 100.400.500.
     */
    public static function classify(?string $code): string
    {
        $code = (string) $code;
        if (preg_match('/^(000\.000\.|000\.100\.1|000\.[36])/', $code) || preg_match('/^(000\.400\.0[^3]|000\.400\.100)/', $code)) {
            return 'paid';
        }
        if (preg_match('/^(000\.200)/', $code) || preg_match('/^(800\.400\.5|100\.400\.500)/', $code)) {
            return 'pending';
        }

        return 'failed';
    }

    /** سبب الرفض بلغة المالك (الرمز الكامل يبقى في السجل) */
    public static function message(?string $code): ?string
    {
        $code = (string) $code;

        return match (true) {
            $code === '' || self::classify($code) === 'paid' => null,
            self::classify($code) === 'pending' => __('العملية قيد التأكيد من البنك.'),
            str_starts_with($code, '100.396.101') || str_starts_with($code, '100.396.104') => __('أُلغيت العملية قبل إتمامها.'),
            str_starts_with($code, '100.380.401') => __('رمز التحقق غير صحيح، فلم يعتمد البنك العملية.'),
            str_starts_with($code, '100.390') || str_starts_with($code, '800.400.1') => __('لم يكتمل التحقق من البطاقة (رمز التحقق من البنك).'),
            in_array($code, ['800.100.155', '800.100.162'], true) => __('رفض البنك العملية: الرصيد أو الحد غير كافٍ.'),
            str_starts_with($code, '800.100.') => __('رفض البنك البطاقة. جرّب بطاقة أخرى أو تواصل مع البنك.'),
            str_starts_with($code, '100.100.') || str_starts_with($code, '100.700.') => __('بيانات البطاقة غير صحيحة.'),
            str_starts_with($code, '200.300.404') || str_starts_with($code, '700.400.580') => __('انتهت صفحة الدفع دون إتمام العملية. ابدأ الدفع من جديد.'),
            $code === 'NETWORK' => __('تعذّر الوصول إلى بوابة الدفع.'),
            default => __('لم تكتمل عملية الدفع.'),
        };
    }

    /**
     * فك تشفير إشعار الـ webhook (AES-256-GCM): الجسم والـ IV والوسم بصيغة hex، والمفتاح Secret من لوحة HyperPay.
     * يرجع null إن لم يتطابق الوسم (إشعار مزوّر أو مفتاح خاطئ).
     */
    public static function decryptWebhook(string $body, ?string $iv, ?string $tag, ?string $secret = null): ?array
    {
        $secret ??= (string) HyperPaySettings::value('webhook_secret');
        if ($secret === '' || ! $iv || ! $tag || ! ctype_xdigit($secret.$iv.$tag) || ! ctype_xdigit(trim($body))) {
            return null;
        }
        $plain = openssl_decrypt(hex2bin(trim($body)), 'aes-256-gcm', hex2bin($secret), OPENSSL_RAW_DATA, hex2bin($iv), hex2bin($tag));
        if ($plain === false) {
            return null;
        }
        $data = json_decode($plain, true);

        return is_array($data) ? $data : null;
    }

    /** للاختبارات والمحاكي: يشفّر كما تفعل HyperPay → [body, iv, tag] */
    public static function encryptWebhook(array $payload, string $secret): array
    {
        $iv = random_bytes(12);
        $cipher = openssl_encrypt(json_encode($payload), 'aes-256-gcm', hex2bin($secret), OPENSSL_RAW_DATA, $iv, $tag);

        return [strtoupper(bin2hex($cipher)), strtoupper(bin2hex($iv)), strtoupper(bin2hex($tag))];
    }

    /**
     * معاملات بيئة الاختبار فقط (كما في إقامتك): testMode=INTERNAL لكل الوسائل يوجّه 3DS إلى محاكي HyperPay
     * (EXTERNAL صار يوجّهها إلى MIGS لدى Mastercard، وهو متوقف، فتظهر صفحة فارغة ويُرفض الدفع)،
     * ومحاكاة 3DS2 للبطاقات فقط (Apple Pay يتحقق على الجهاز).
     */
    private function testParams(string $method, bool $checkout = true): array
    {
        if ($this->isLive()) {
            return [];
        }
        $out = [];
        if (filled(config('hyperpay.test_mode'))) {
            $out['testMode'] = config('hyperpay.test_mode');
        }
        if ($checkout && $method !== 'applepay') {
            $out['customParameters[3DS2_enrolled]'] = 'true';
        }

        return $out;
    }

    private function client(): PendingRequest
    {
        $client = Http::withToken((string) $this->cfg('token'))->acceptJson()->timeout(30)->connectTimeout(10);

        return $this->mode() === 'simulator' ? $client->stub([fn ($request) => app(Simulator::class)->handle($request)]) : $client;
    }
}
