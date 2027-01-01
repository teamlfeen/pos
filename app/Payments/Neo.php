<?php

namespace App\Payments;

use App\Models\OnlinePayment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * NEO BNPL من البنك الأهلي السعودي (TAS-3613): بوابة تجارها merchant-bnpl.neo.sa مبنية على منصة Spotii المرخّصة من ساما،
 * وواجهتها واجهة Spotii نفسها (https://docs.spotii.me، ونسخة منها في notes/ref/neo) على api-bnpl.neo.sa:
 * POST merchant/authentication بالمفتاحين العام والخاص → رمز صالح 5 دقائق، ثم POST /checkouts/ → checkout_url،
 * ويعود العميل إلى confirm_callback_url أو reject_callback_url. الطلب لا يوجد إلا بعد اعتماد الدفع:
 * GET /orders/{reference}/ ‏(OPENED معتمد لم يُحصَّل، وCOMPLETED محصَّل) → POST /orders/{reference}/capture/،
 * والاسترداد POST /orders/{reference}/refund/ في أي وقت. لا توقيع على إشعارات Spotii، فالحالة تُسأل من الخادم دائمًا،
 * ورابط إشعارات الحساب الخاص يحمل سرّ المتجر.
 */
class Neo extends Bnpl
{
    public const URLS = [
        'live' => ['api' => 'https://api-bnpl.neo.sa/api/v1.0', 'auth' => 'https://api-bnpl.neo.sa/auth/api/v1.0'],
        'test' => ['api' => 'https://api.sandbox.spotii.me/api/v1.0', 'auth' => 'https://auth.sandbox.spotii.me/api/v1.0'],
    ];

    public function key(): string
    {
        return 'neo';
    }

    public static function fields(): array
    {
        return ['public_key', 'private_key'];
    }

    public static function plain(): array
    {
        return ['public_key'];
    }

    public static function ownWebhookSecret(): bool
    {
        return true;
    }

    public static function hookUrl(string $url, ?string $secret): string
    {
        return $secret ? $url.(str_contains($url, '?') ? '&' : '?').'key='.rawurlencode($secret) : $url;
    }

    /** الطلب عند Spotii يُعرف بمرجعنا (reference) */
    public static function notified(Request $request): ?array
    {
        $ref = (string) ($request->input('reference') ?: $request->input('order.reference') ?: $request->input('data.reference'));

        return $ref !== '' ? ['merchant_reference', $ref] : null;
    }

    public static function refundNotice(Request $request): bool
    {
        return in_array((string) ($request->input('event') ?: $request->input('type')), ['order/refunded'], true);
    }

    public function start(OnlinePayment $p, array $order): array
    {
        $name = preg_split('/\s+/u', trim((string) $order['name'])) ?: ['-'];
        $first = $name[0] ?: '-';
        $last = count($name) > 1 ? implode(' ', array_slice($name, 1)) : $first;
        $phone = '+'.self::intlPhone((string) $order['phone']);
        $cur = $p->currency;
        $lines = array_map(function ($i) use ($cur) {
            $whole = abs($i['quantity'] - round($i['quantity'])) < 0.0005 && $i['quantity'] >= 1;
            $qty = $whole ? (int) round($i['quantity']) : 1;
            $total = (float) ($i['total'] ?? $i['price'] * $i['quantity']);

            return ['sku' => Str::limit((string) $i['sku'], 64, ''), 'reference' => Str::limit((string) $i['sku'], 64, ''), 'title' => Str::limit($i['name'], 200, ''),
                'quantity' => $qty, 'price' => self::money($total / $qty), 'currency' => $cur];
        }, $order['items']);
        $address = ['first_name' => Str::limit($first, 50, ''), 'last_name' => Str::limit($last, 50, ''), 'line1' => Str::limit((string) ($order['address'] ?: '-'), 200, ''),
            'line4' => (string) ($order['city'] ?: '-'), 'country' => 'SA', 'phone' => $phone];
        $res = $this->http($this->token())->post($this->api().'/checkouts/', [
            'reference' => $p->merchant_reference,
            'display_reference' => (string) ($order['number'] ?? $p->merchant_reference),
            'description' => Str::limit((string) ($order['description'] ?? 'Order #'.($order['number'] ?? $p->merchant_reference)), 255, ''),
            'total' => self::money((float) $p->amount),
            'currency' => $cur,
            'confirm_callback_url' => $order['success'],
            'reject_callback_url' => $order['failure'],
            'order' => [
                'tax_amount' => null, 'discount' => null,
                'shipping_amount' => ($order['shipping'] ?? 0) > 0 ? self::money((float) $order['shipping']) : null,
                'customer' => array_filter(['first_name' => $first, 'last_name' => $last, 'email' => $order['email'] ?? null, 'phone' => $phone]),
                'billing_address' => $address, 'shipping_address' => $address,
                'lines' => $lines,
            ],
        ]);
        $url = $res->json('checkout_url');
        if (! $res->successful() || ! $url) {
            throw new GatewayException((string) ($res->json('detail') ?: $res->json('message') ?: 'HTTP '.$res->status()), in_array($res->status(), [401, 403], true) ? 'AUTH' : 'neo');
        }

        return [$p->merchant_reference, (string) $url];
    }

    public function confirm(OnlinePayment $p, ?string $id = null): array
    {
        $ref = $p->merchant_reference;
        $data = $this->order($ref);
        if ($data === false) { // لا طلب قبل اعتماد العميل
            return ['status' => 'pending', 'id' => $ref, 'message' => 'NOT_AUTHORIZED', 'amount' => null];
        }
        if (! $data || (string) ($data['reference'] ?? '') !== $ref) {
            return ['status' => 'pending', 'id' => $ref, 'message' => null, 'amount' => null];
        }
        $status = strtoupper((string) ($data['status'] ?? ''));
        $amount = (float) ($data['total'] ?? 0);
        if (abs($amount - (float) $p->amount) > 0.005) {
            return ['status' => 'failed', 'id' => $ref, 'message' => 'Amount mismatch', 'amount' => null];
        }
        if ($status === 'OPENED') { // معتمد: يُحصَّل فورًا كما في تابي وتمارا
            $cap = $this->http($this->token())->post($this->api().'/orders/'.rawurlencode($ref).'/capture/');
            $status = $cap->successful() && strtoupper((string) $cap->json('status')) === 'SUCCESS' ? 'COMPLETED' : 'OPENED';
        }

        return match ($status) {
            'COMPLETED', 'COMPLETE' => ['status' => 'paid', 'id' => $ref, 'message' => null, 'amount' => $amount],
            'VOIDED', 'CANCELED', 'CANCELLED', 'REJECTED', 'EXPIRED' => ['status' => 'failed', 'id' => $ref, 'message' => strtolower($status), 'amount' => null],
            default => ['status' => 'pending', 'id' => $ref, 'message' => $status, 'amount' => null],
        };
    }

    /** الطلب لدى NEO، أو false إن لم يوجد (لم يُعتمد)، أو null عند تعذّر الاتصال */
    public function order(string $reference): array|false|null
    {
        $res = $this->http($this->token())->get($this->api().'/orders/'.rawurlencode($reference).'/');
        if ($res->status() === 404) {
            return false;
        }

        return $res->successful() ? ($res->json() ?? null) : null;
    }

    public function refunded(OnlinePayment $p): ?float
    {
        $data = $this->order($p->merchant_reference);

        return is_array($data) && (string) ($data['reference'] ?? '') === $p->merchant_reference ? (float) ($data['total_refund'] ?? 0) : null;
    }

    public function refund(OnlinePayment $p, float $amount, string $reason): bool
    {
        $res = $this->http($this->token())->post($this->api().'/orders/'.rawurlencode($p->merchant_reference).'/refund/', ['total' => self::money($amount), 'currency' => $p->currency]);

        return $res->successful() && strtoupper((string) $res->json('status')) === 'SUCCESS';
    }

    /** «تحقق من المفاتيح»: NEO تعطي رمزًا مؤقتًا بالمفتاحين. رابط الإشعارات يُضاف في بوابة تجار NEO (الإعدادات ← التكامل) */
    public function check(string $webhookUrl, ?string $webhookSecret): array
    {
        $res = $this->authenticate();
        if (in_array($res->status(), [400, 401, 403], true)) {
            return ['ok' => false, 'message' => __('رفضت :provider المفتاح العام أو الخاص في بيئة :env. انسخهما من بوابة تجار :provider (الإعدادات ← التكامل).', ['provider' => 'NEO', 'env' => empty($this->creds['live']) ? __('التجربة') : __('الإنتاج')])];
        }
        if (! $res->successful() || ! $res->json('token')) {
            return ['ok' => false, 'message' => __('تعذّر الاتصال بـ:provider (:code). حاول بعد قليل.', ['provider' => 'NEO', 'code' => $res->status()])];
        }
        Cache::put($this->cacheKey(), (string) $res->json('token'), now()->addMinutes(4));

        return ['ok' => true, 'message' => null];
    }

    /** إشعار الحساب الخاص يحمل سرّ المتجر في رابطه (key)، ثم تُسأل NEO عن الحالة */
    public function authentic(Request $request): bool
    {
        $secret = (string) ($this->creds['webhook_secret'] ?? '');

        return $secret !== '' && hash_equals($secret, (string) $request->query('key'));
    }

    private function authenticate(): \Illuminate\Http\Client\Response
    {
        $client = \Illuminate\Support\Facades\Http::acceptJson()->asJson()->timeout(30)->connectTimeout(10);
        $client = $this->simulated() ? $client->stub([fn ($request) => app(BnplSimulator::class)->handle($request)]) : $client;

        return $client->post($this->urls()['auth'].'/merchant/authentication/', ['public_key' => (string) ($this->creds['public_key'] ?? 'sim'), 'private_key' => (string) ($this->creds['private_key'] ?? 'sim')]);
    }

    /** الرمز المؤقت (5 دقائق)، محفوظ 4 دقائق */
    private function token(): string
    {
        return (string) Cache::remember($this->cacheKey(), now()->addMinutes(4), fn () => $this->authenticate()->json('token') ?: null);
    }

    private function cacheKey(): string
    {
        return 'neo:token:'.md5(($this->creds['public_key'] ?? 'sim').'|'.($this->creds['private_key'] ?? 'sim').'|'.$this->api());
    }

    private function urls(): array
    {
        return self::URLS[! empty($this->creds['live']) ? 'live' : 'test'];
    }

    private function api(): string
    {
        return $this->urls()['api'];
    }
}
