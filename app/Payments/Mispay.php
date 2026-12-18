<?php

namespace App\Payments;

use App\Models\OnlinePayment;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * MISpay (TAS-3613، الواجهة الرسمية v1.2: https://doc.mispay.co، ونسخة منها في notes/ref/mispay):
 * GET /token بـ x-app-id وx-app-secret → رمز مشفّر AES-256-GCM بالسر (يُفك فيعطي JWT صالحًا 8 ساعات)،
 * ثم POST /start-checkout → result.url وresult.trackId، ويعود العميل إلى callbackUri، والحكم من GET /track-checkout/{trackId}
 * (success | canceled | error | pending | in-progress). الاسترداد POST /refund برقم الشراء (checkoutId)، جزئيًا أو كاملًا.
 * الإشعار (webhook) يُسجَّل لدى فريق MISpay يدويًا، ويحمل orderId وcode (MP00 نجاح، MP03 استرداد) وappId من عناوين MISpay المعلنة.
 * لا خطوة تحصيل في الواجهة: الشراء الناجح نهائي. وMISpay تقيّد الوصول بعنوان IP خادم التاجر.
 */
class Mispay extends Bnpl
{
    public const URLS = ['live' => 'https://api.mispay.co/v1/api', 'test' => 'https://api-sandbox.mispay.dev/v1/api'];

    /** عناوين خوادم MISpay التي ترسل الإشعارات (صفحة Webhook في الوثائق) */
    public const WEBHOOK_IPS = [
        'live' => ['34.166.244.41', '34.166.229.134', '34.166.83.56'],
        'test' => ['34.166.87.228', '34.18.98.212', '34.1.37.179'],
    ];

    public function key(): string
    {
        return 'mispay';
    }

    public static function fields(): array
    {
        return ['app_id', 'app_secret'];
    }

    public static function plain(): array
    {
        return ['app_id'];
    }

    /** الإشعار يحمل orderId (مرجع الدفعة عندنا) لا رقم التتبع */
    public static function notified(Request $request): ?array
    {
        $ref = (string) $request->input('orderId');

        return $ref !== '' ? ['merchant_reference', $ref] : null;
    }

    public static function refundNotice(Request $request): bool
    {
        return $request->input('code') === 'MP03';
    }

    /** فك تشفير ردود MISpay كما في حزمتها الرسمية: base64(salt16 + nonce12 + النص + tag16)، والمفتاح PBKDF2-SHA256 بـ 40000 دورة */
    public static function decrypt(string $value, string $secret): ?string
    {
        $raw = base64_decode($value, true);
        if ($raw === false || strlen($raw) < 45) {
            return null;
        }
        $key = hash_pbkdf2('sha256', $secret, substr($raw, 0, 16), 40000, 32, true);
        $plain = openssl_decrypt(substr($raw, 28, -16), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($raw, 16, 12), substr($raw, -16));

        return $plain === false ? null : $plain;
    }

    public static function encrypt(string $plain, string $secret): string
    {
        $salt = random_bytes(16);
        $nonce = random_bytes(12);
        $key = hash_pbkdf2('sha256', $secret, $salt, 40000, 32, true);
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag);

        return base64_encode($salt.$nonce.$cipher.$tag);
    }

    public function start(OnlinePayment $p, array $order): array
    {
        $name = preg_split('/\s+/u', trim((string) $order['name'])) ?: [];
        $shipping = (float) ($order['shipping'] ?? 0);
        $items = array_map(function ($i) {
            // الكمية الكسرية (الوزن) سطر بكمية 1 وسعره إجمالي السطر
            $whole = abs($i['quantity'] - round($i['quantity'])) < 0.0005 && $i['quantity'] >= 1;
            $qty = $whole ? (int) round($i['quantity']) : 1;
            $total = (float) ($i['total'] ?? $i['price'] * $i['quantity']);

            return ['sku' => Str::limit((string) $i['sku'], 64, ''), 'nameArabic' => Str::limit($i['name'], 200, ''), 'quantity' => (string) $qty, 'unitPrice' => self::money($total / $qty)];
        }, $order['items']);
        // الأسعار شاملة الضريبة: totalPrice + shippingAmount + vat - discount = purchaseAmount
        $res = $this->call('POST', '/start-checkout', array_filter([
            'orderId' => $p->merchant_reference,
            'invoiceId' => isset($order['number']) ? (string) $order['number'] : null,
            'totalPrice' => self::money((float) $p->amount - $shipping),
            'shippingAmount' => self::money($shipping),
            'vat' => '0',
            'purchaseAmount' => self::money((float) $p->amount),
            'purchaseCurrency' => $p->currency,
            'lang' => app()->getLocale() === 'en' ? 'en' : 'ar',
            'version' => 'v1.2',
            'customerDetails' => array_filter(['firstName' => $name[0] ?? null, 'lastName' => count($name) > 1 ? implode(' ', array_slice($name, 1)) : null,
                'mobileNumber' => '+'.self::intlPhone((string) $order['phone']), 'email' => $order['email'] ?? null]),
            'orderDetails' => ['items' => $items],
            'shippingDetails' => filled($order['address'] ?? null) ? array_filter(['countryCode' => 'SA', 'city' => $order['city'] ?? null, 'line1' => Str::limit((string) $order['address'], 200, '')]) : null,
            'isMobile' => (bool) ($order['mobile'] ?? false),
            'callbackUri' => $order['success'],
        ], fn ($v) => $v !== null));
        $url = $res->json('result.url');
        $track = $res->json('result.trackId');
        if (! $res->successful() || $res->json('status') !== 'success' || ! $url || ! $track) {
            $code = self::code($res->json('result'));

            throw new GatewayException($code ?: 'HTTP '.$res->status(), in_array($code, ['ME03', 'ME10', 'ME11'], true) || in_array($res->status(), [401, 403], true) ? 'AUTH' : 'mispay');
        }

        return [(string) $track, (string) $url];
    }

    public function confirm(OnlinePayment $p, ?string $id = null): array
    {
        $id = $p->gateway_id; // رقم التتبع محفوظ من الجلسة، فلا يُقبل غيره من رابط المتصفح
        if (! $id) {
            return ['status' => 'pending', 'id' => null, 'message' => null, 'amount' => null];
        }
        $data = $this->track($id);
        if (! $data || (string) ($data['orderId'] ?? '') !== $p->merchant_reference) {
            return ['status' => $data === false ? 'failed' : 'pending', 'id' => $id, 'message' => 'Checkout not found', 'amount' => null];
        }
        $status = strtolower((string) ($data['status'] ?? ''));
        $amount = (float) ($data['purchaseAmount'] ?? 0);
        if ($status === 'success' && abs($amount - (float) $p->amount) > 0.005) {
            return ['status' => 'failed', 'id' => $id, 'message' => 'Amount mismatch', 'amount' => null];
        }

        return match ($status) {
            'success' => ['status' => 'paid', 'id' => $id, 'message' => null, 'amount' => $amount],
            'canceled', 'cancelled', 'error' => ['status' => 'failed', 'id' => $id, 'message' => $status, 'amount' => null],
            default => ['status' => 'pending', 'id' => $id, 'message' => $status, 'amount' => null],
        };
    }

    /** حالة الشراء لدى MISpay (orderId، وpurchaseAmount، وstatus، وcheckoutId بعد النجاح)، أو false إن لم يوجد، أو null عند تعذّر الاتصال */
    public function track(string $trackId): array|false|null
    {
        $res = $this->call('GET', '/track-checkout/'.rawurlencode($trackId));
        if (self::code($res->json('result')) === 'ME05') {
            return false;
        }
        if (! $res->successful()) {
            return null;
        }
        $data = $res->json();

        return is_array($data) ? (is_array($data['result'] ?? null) ? $data['result'] : $data) : null;
    }

    /** الاسترداد عبر MISpay برقم الشراء (checkoutId من التتبع) ورقم استرداد فريد يمنع التكرار */
    public function refund(OnlinePayment $p, float $amount, string $reason): bool
    {
        $data = $p->gateway_id ? $this->track($p->gateway_id) : null;
        if (! is_array($data) || blank($data['checkoutId'] ?? null) || (string) ($data['orderId'] ?? '') !== $p->merchant_reference) {
            return false;
        }
        $res = $this->call('POST', '/refund', [
            'purchaseId' => (string) $data['checkoutId'], 'orderId' => $p->merchant_reference, 'currency' => $p->currency,
            'totalAmount' => self::money((float) $p->amount), 'amount' => self::money($amount),
            'merchantRefundId' => Str::limit($p->merchant_reference.'-R'.now()->format('ymdHis'), 64, ''), 'comments' => Str::limit($reason, 250, '') ?: 'Refund',
        ]);

        return $res->successful() && $res->json('status') === 'success';
    }

    /** «تحقق من المفاتيح»: MISpay تعطي رمزًا يُفك بالسر نفسه. رابط الإشعارات يُرسل إلى فريق MISpay ليسجّله (لا واجهة لتسجيله) */
    public function check(string $webhookUrl, ?string $webhookSecret): array
    {
        Cache::forget($this->cacheKey());
        $res = $this->tokenResponse();
        if (! $res->successful() || $res->json('status') !== 'success') {
            $code = self::code($res->json('result'));

            return ['ok' => false, 'message' => in_array($code, ['ME01', 'ME02', 'ME03'], true) || in_array($res->status(), [401, 403], true)
                ? __('رفضت :provider معرّف التطبيق أو سرّه في بيئة :env. انسخهما كما أرسلهما فريق :provider، وتأكد من تسجيل عنوان خادمنا لديهم.', ['provider' => 'MISpay', 'env' => empty($this->creds['live']) ? __('التجربة') : __('الإنتاج')])
                : __('تعذّر الاتصال بـ:provider (:code). حاول بعد قليل.', ['provider' => 'MISpay', 'code' => $code ?: $res->status()])];
        }
        if ($this->token() === null) {
            return ['ok' => false, 'message' => __('وصل رمز :provider، لكن تعذّر فكّه بالسر المحفوظ. انسخ سرّ التطبيق (App Secret) كاملًا.', ['provider' => 'MISpay'])];
        }

        return ['ok' => true, 'message' => null];
    }

    /** إشعار MISpay: من عناوينها المعلنة للبيئة، ويحمل معرّف تطبيق الحساب */
    public function authentic(Request $request): bool
    {
        $app = (string) ($this->creds['app_id'] ?? '');

        return $app !== '' && hash_equals($app, (string) $request->input('appId'))
            && (in_array($request->ip(), self::WEBHOOK_IPS[! empty($this->creds['live']) ? 'live' : 'test'], true) || $this->simulated());
    }

    public function platformAuthentic(Request $request): bool
    {
        return blank($this->creds['app_id'] ?? null) || $this->authentic($request);
    }

    /** طلب بالرمز ومعرّف التطبيق، ويُجدَّد الرمز مرة إن رفضته MISpay لانتهائه (ME10 / ME11) */
    private function call(string $method, string $path, array $body = []): \Illuminate\Http\Client\Response
    {
        $send = fn () => $this->client()->withHeaders(['x-app-id' => $this->appId()])->withToken((string) $this->token())
            ->send($method, $this->url().$path, $body === [] ? [] : ['json' => $body]);
        $res = $send();
        if (in_array(self::code($res->json('result')), ['ME10', 'ME11'], true)) {
            Cache::forget($this->cacheKey());
            $res = $send();
        }

        return $res;
    }

    private function client(): PendingRequest
    {
        $client = Http::acceptJson()->asJson()->timeout(30)->connectTimeout(10);

        return $this->simulated() ? $client->stub([fn ($request) => app(BnplSimulator::class)->handle($request)]) : $client;
    }

    private function tokenResponse(): \Illuminate\Http\Client\Response
    {
        return $this->client()->withHeaders(['x-app-id' => $this->appId(), 'x-app-secret' => $this->secret()])->get($this->url().'/token');
    }

    /** JWT من /token بعد فك تشفيره، محفوظ حتى قبيل انتهائه (8 ساعات) */
    private function token(): ?string
    {
        if ($hit = Cache::get($this->cacheKey())) {
            return $hit;
        }
        $res = $this->tokenResponse();
        $plain = $res->successful() && is_string($enc = $res->json('result.token')) ? self::decrypt($enc, $this->secret()) : null;
        $jwt = $plain !== null ? (json_decode($plain, true)['token'] ?? null) : null;
        if (! is_string($jwt) || $jwt === '') {
            return null;
        }
        Cache::put($this->cacheKey(), $jwt, now()->addHours(7));

        return $jwt;
    }

    private function cacheKey(): string
    {
        return 'mispay:token:'.md5($this->appId().'|'.$this->secret().'|'.$this->url());
    }

    /** رمز الخطأ من الرد: {code, message: "ME10"} أو "ExceptionType.ME05" */
    private static function code(mixed $result): ?string
    {
        $v = is_array($result) ? ($result['message'] ?? null) : $result;

        return is_string($v) && preg_match('/ME\d{2}/', $v, $m) ? $m[0] : null;
    }

    private function appId(): string
    {
        return (string) ($this->creds['app_id'] ?? 'sim');
    }

    private function secret(): string
    {
        return (string) ($this->creds['app_secret'] ?? 'sim');
    }

    private function url(): string
    {
        return self::URLS[! empty($this->creds['live']) ? 'live' : 'test'];
    }
}
