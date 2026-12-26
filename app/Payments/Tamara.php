<?php

namespace App\Payments;

use App\Models\OnlinePayment;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * تمارا (TAS-3070، مطابقة قائمة الفحص الرسمية): فحص الأهلية قبل الدفع → POST /checkout → صفحة التقسيط،
 * ثم GET /orders/{id}: approved → POST /orders/{id}/authorise → authorised (مدفوع) → POST /payments/capture.
 * الإلغاء POST /orders/{id}/cancel (authorised فقط)، والاسترداد POST /payments/simplified-refund/{id}.
 * الإشعارات تُسجَّل مرة عبر POST /webhooks (لا رابط إشعار في الجلسة)، وتحمل tamaraToken موقّعًا بمفتاح الإشعارات.
 * الوثائق: https://docs.tamara.co (نسخة منها في notes/ref/tamara لمن يعمل على المستودع)
 */
class Tamara extends Bnpl
{
    public const URLS = ['live' => 'https://api.tamara.co', 'test' => 'https://api-sandbox.tamara.co'];

    /** سكربت الودجت (widget-v2) لكل بيئة، ويعمل بالمفتاح العام للبيئة نفسها */
    public const WIDGET = ['live' => 'https://cdn.tamara.co/widget-v2/tamara-widget.js', 'test' => 'https://cdn-sandbox.tamara.co/widget-v2/tamara-widget.js'];

    /** أحداث الإشعار السبعة المطلوبة في قائمة الفحص */
    public const EVENTS = ['order_approved', 'order_declined', 'order_authorised', 'order_canceled', 'order_captured', 'order_refunded', 'order_expired'];

    public function key(): string
    {
        return 'tamara';
    }

    public static function fields(): array
    {
        return ['token'];
    }

    public static function secrets(): array
    {
        return ['token', 'notification_key'];
    }

    public static function plain(): array
    {
        return ['public_key'];
    }

    public static function notified(\Illuminate\Http\Request $request): ?array
    {
        $id = (string) $request->input('order_id');

        return $id !== '' ? ['gateway_id', $id] : null;
    }

    public static function refundNotice(\Illuminate\Http\Request $request): bool
    {
        return $request->input('event_type') === 'order_refunded';
    }

    public static function prescreens(): bool
    {
        return true;
    }

    /**
     * فحص الأهلية قبل الدفع: سجل الرفض لدى تمارا لهذا الجوال. بلا جوال، أو عند تأخر الرد أو فشله، يُعدّ العميل مؤهلًا (كما توصي تمارا).
     * المهلة 800ms لا 200ms: أول اتصال في كل عملية PHP يحتاج نحو 350ms للاسم والتشفير فيسقط دائمًا بمهلة 200ms.
     * النتيجة الصريحة تُحفظ 10 دقائق لكل جوال ومبلغ، فلا تتكرر مع كل حساب في إتمام الطلب.
     */
    public function eligible(float $amount, ?string $phone, string $currency = 'SAR'): bool
    {
        $phone = $phone ? self::intlPhone($phone) : '';
        if ($phone === '') {
            return true;
        }
        $key = 'tamara:eligible:'.md5($this->token().'|'.$phone.'|'.self::money($amount).$currency);
        if (is_bool($hit = Cache::get($key))) {
            return $hit;
        }
        try {
            $res = $this->http($this->token())->withOptions(['timeout' => 0.8, 'connect_timeout' => 0.6])
                ->post($this->url().'/pre-checkout/v1/eligibility', ['order' => ['amount' => (float) self::money($amount), 'currency' => $currency], 'customer' => ['phone_number' => $phone]]);
        } catch (\Throwable) {
            return true;
        }
        $ok = $res->successful() ? $res->json('is_eligible') : null;
        if (! is_bool($ok)) {
            return true;
        }
        Cache::put($key, $ok, now()->addMinutes(10));

        return $ok;
    }

    public function start(OnlinePayment $p, array $order): array
    {
        $name = preg_split('/\s+/u', trim((string) $order['name'])) ?: ['-'];
        $first = $name[0] ?: '-';
        $last = count($name) > 1 ? implode(' ', array_slice($name, 1)) : $first;
        $cur = $p->currency;
        $amt = fn (float $v) => ['amount' => (float) self::money($v), 'currency' => $cur];
        $items = array_map(function ($i) use ($amt) {
            // الكمية الكسرية (الوزن) سطر بكمية 1 وسعره إجمالي السطر
            $whole = abs($i['quantity'] - round($i['quantity'])) < 0.0005 && $i['quantity'] >= 1;
            $qty = $whole ? (int) round($i['quantity']) : 1;
            $total = (float) ($i['total'] ?? $i['price'] * $i['quantity']);
            $discount = (float) ($i['discount'] ?? 0);

            return [
                'reference_id' => $i['sku'], 'type' => ! empty($i['digital']) ? 'Digital' : 'Physical', 'name' => Str::limit($i['name'], 255, ''), 'sku' => Str::limit($i['sku'], 128, ''), 'quantity' => $qty,
                'unit_price' => $amt(($total + $discount) / $qty), 'discount_amount' => $amt($discount), 'tax_amount' => $amt(0), 'total_amount' => $amt($total),
            ];
        }, $order['items']);
        $discount = array_sum(array_map(fn ($i) => (float) ($i['discount'] ?? 0), $order['items']));
        $promos = array_values(array_unique(array_filter(array_map(fn ($i) => $i['promotion'] ?? null, $order['items']))));
        $risk = (array) ($order['risk'] ?? []);
        $date = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->format('d-m-Y') : null;
        $address = ['first_name' => Str::limit($first, 50, ''), 'last_name' => Str::limit($last, 50, ''), 'line1' => Str::limit($order['address'] ?: '-', 250, ''), 'city' => $order['city'] ?: '-', 'country_code' => 'SA', 'phone_number' => self::intlPhone((string) $order['phone'])];
        $res = $this->http($this->token())->post($this->url().'/checkout', array_filter([
            'order_reference_id' => $p->merchant_reference,
            'order_number' => $order['number'] ?? $p->merchant_reference,
            'total_amount' => $amt((float) $p->amount),
            'description' => Str::limit($order['description'] ?? $p->merchant_reference, 255, ''),
            'country_code' => 'SA',
            'payment_type' => 'PAY_BY_INSTALMENTS',
            'instalments' => 3,
            'locale' => app()->getLocale() === 'en' ? 'en_US' : 'ar_SA',
            'platform' => 'LFEEN Store',
            'is_mobile' => (bool) ($order['mobile'] ?? false),
            'items' => $items,
            'consumer' => array_filter(['first_name' => Str::limit($first, 50, ''), 'last_name' => Str::limit($last, 50, ''), 'phone_number' => self::intlPhone((string) $order['phone']), 'email' => $order['email'] ?? null]),
            'shipping_address' => $address,
            'billing_address' => $address,
            'tax_amount' => $amt(0),
            'shipping_amount' => $amt((float) ($order['shipping'] ?? 0)),
            // العرض الترويجي: داخل البنود (discount_amount) ومجموعه هنا باسم العروض، والإجمالي = البنود + الشحن
            'discount' => $discount > 0.004 ? ['name' => Str::limit(implode(';', $promos) ?: 'Store offer', 255, ''), 'amount' => $amt($discount)] : null,
            'risk_assessment' => [
                'is_premium_customer' => (bool) ($risk['premium'] ?? false),
                'account_creation_date' => $date($risk['since'] ?? null) ?? now()->format('d-m-Y'),
                'total_order_count' => (int) ($risk['orders'] ?? 0),
                'date_first_paid' => $date($risk['first_paid'] ?? null),
                'date_last_paid' => $date($risk['last_paid'] ?? null),
                'order_count_last_24h' => (int) ($risk['orders_24h'] ?? 0),
                'account_security' => ['is_phone_verified' => (bool) ($risk['phone_verified'] ?? false)],
            ],
            'additional_data' => array_filter(['delivery_method' => $order['delivery_method'] ?? null, 'store_code' => $order['store_code'] ?? null]) ?: null,
            'merchant_url' => ['success' => $order['success'], 'failure' => $order['failure'], 'cancel' => $order['cancel']],
        ], fn ($v) => $v !== null));
        $data = $res->json() ?? [];
        if (! $res->successful() || empty($data['order_id']) || empty($data['checkout_url'])) {
            throw new GatewayException((string) (data_get($data, 'message') ?: 'HTTP '.$res->status()), in_array($res->status(), [401, 403], true) ? 'AUTH' : 'tamara');
        }

        return [(string) $data['order_id'], (string) $data['checkout_url']];
    }

    /**
     * الدفع داخل المتجر برسالة من تمارا (TAS-3180): POST /checkout/in-store-session بجوال العميل، فترسل تمارا إليه رابط الدفع
     * برسالة نصية منها، ولا يرسل المتجر شيئًا. expiry_time تقبله تمارا متى فعّلته للحساب، وإلا فالمدة 15 دقيقة.
     * → [order_id, checkout_id]
     *
     * @throws GatewayException
     */
    public function inStore(OnlinePayment $p, array $order, int $minutes): array
    {
        $cur = $p->currency;
        $amt = fn (float $v) => ['amount' => (float) self::money($v), 'currency' => $cur];
        $items = array_map(function ($i) use ($amt) {
            $whole = abs($i['quantity'] - round($i['quantity'])) < 0.0005 && $i['quantity'] >= 1;
            $qty = $whole ? (int) round($i['quantity']) : 1;
            $total = (float) ($i['total'] ?? $i['price'] * $i['quantity']);

            return ['reference_id' => $i['sku'], 'type' => 'Physical', 'name' => Str::limit($i['name'], 255, ''), 'sku' => Str::limit($i['sku'], 128, ''), 'quantity' => $qty,
                'unit_price' => $amt($total / $qty), 'total_amount' => $amt($total)];
        }, $order['items']);
        $res = $this->http($this->token())->post($this->url().'/checkout/in-store-session', array_filter([
            'total_amount' => $amt((float) $p->amount),
            'phone_number' => self::intlPhone((string) $order['phone']),
            'email' => $order['email'] ?? null,
            'order_reference_id' => $p->merchant_reference,
            'order_number' => $order['number'] ?? $p->merchant_reference,
            'items' => $items,
            'locale' => app()->getLocale() === 'en' ? 'en_US' : 'ar_SA',
            'payment_type' => 'PAY_BY_INSTALMENTS',
            'instalments' => 3,
            'expiry_time' => max(5, min(1440, $minutes)),
            'additional_data' => filled($order['store_code'] ?? null) ? ['store_code' => Str::limit((string) $order['store_code'], 64, '')] : null,
        ], fn ($v) => $v !== null));
        $data = $res->json() ?? [];
        if (! $res->successful() || empty($data['order_id']) || empty($data['checkout_id'])) {
            $code = (string) (data_get($data, 'errors.0.error_code') ?: data_get($data, 'error_code') ?: '');
            $message = (string) (data_get($data, 'message') ?: 'HTTP '.$res->status());

            throw new GatewayException($code !== '' ? $code.': '.$message : $message, in_array($res->status(), [401, 403], true) ? 'AUTH' : ($code === 'in_store_not_enabled' ? 'IN_STORE_OFF' : 'tamara'));
        }

        return [(string) $data['order_id'], (string) $data['checkout_id']];
    }

    /**
     * يلغي جلسة الدفع داخل المتجر فلا يدفع العميل من رسالة تمارا بعدها:
     * 'voided' ألغيت (أو انتهت)، و'completed' دفع العميل قبل الإلغاء، وnull تعذّر السؤال.
     */
    public function void(OnlinePayment $p): ?string
    {
        if (! $p->checkout_id || ! $p->gateway_id) {
            return 'voided';
        }
        $res = $this->http($this->token())->post($this->url().'/checkout/'.rawurlencode($p->checkout_id).'/void?order_id='.rawurlencode($p->gateway_id));
        if (! $res->successful()) {
            return null;
        }

        return match (true) {
            (bool) $res->json('order_was_voided'), $res->json('message') === 'checkout_already_expired' => 'voided',
            $res->json('message') === 'checkout_already_completed' => 'completed',
            default => null,
        };
    }

    public function confirm(OnlinePayment $p, ?string $id = null): array
    {
        $id = $p->gateway_id ?: $id; // رقم الطلب لدى تمارا محفوظ من الجلسة، فلا يُقبل غيره من رابط المتصفح
        if (! $id) {
            return ['status' => 'pending', 'id' => null, 'message' => null, 'amount' => null];
        }
        $data = $this->order($id);
        if (! $data || ($data['order_reference_id'] ?? null) !== $p->merchant_reference) {
            return ['status' => $data === false ? 'failed' : 'pending', 'id' => $id, 'message' => 'Order not found', 'amount' => null];
        }
        $status = strtolower((string) ($data['status'] ?? ''));
        $amount = (float) data_get($data, 'total_amount.amount', 0);
        if (abs($amount - (float) $p->amount) > 0.005 && in_array($status, ['approved', 'authorised', 'authorized'], true)) {
            // مبلغ لا يطابق الدفعة: لا يُعتمد، والمعتمد آليًا يُلغى لدى تمارا فلا يُحصَّل من العميل
            if ($status !== 'approved') {
                $this->cancel($p, $amount);
            }

            return ['status' => 'failed', 'id' => $id, 'message' => 'Amount mismatch', 'amount' => null];
        }
        if ($status === 'approved') { // وصل إشعار Approved أو رجع العميل: يُعتمد الطلب (إن لم تعتمده تمارا آليًا)
            $auth = $this->http($this->token())->post($this->url().'/orders/'.rawurlencode($id).'/authorise');
            $status = $auth->successful() ? strtolower((string) ($auth->json('status') ?? 'authorised')) : 'approved';
        }
        if (in_array($status, ['authorised', 'authorized'], true)) {
            // المعتمد مدفوع (حسب تمارا)، ويُحصَّل فورًا كما طلبت تمارا عند الاعتماد؛ وإن تعذّر التحصيل تحصّله تمارا آليًا بعد 21 يومًا
            $cap = $this->http($this->token())->post($this->url().'/payments/capture', [
                'order_id' => $id, 'total_amount' => ['amount' => (float) self::money((float) $p->amount), 'currency' => $p->currency],
                'shipping_info' => ['shipped_at' => now()->toIso8601String(), 'shipping_company' => 'store'],
            ]);
            if (! $cap->successful()) {
                \Illuminate\Support\Facades\Log::warning('Tamara capture failed', ['payment' => $p->id, 'status' => $cap->status()]);
            }
            $status = $cap->successful() ? strtolower((string) ($cap->json('status') ?? 'fully_captured')) : 'authorised';
        }

        return match ($status) {
            'authorised', 'authorized', 'fully_captured', 'partially_captured' => ['status' => 'paid', 'id' => $id, 'message' => null, 'amount' => $amount],
            'declined', 'expired', 'canceled', 'cancelled' => ['status' => 'failed', 'id' => $id, 'message' => $status, 'amount' => null],
            default => ['status' => 'pending', 'id' => $id, 'message' => $status, 'amount' => null],
        };
    }

    /** تفاصيل الطلب لدى تمارا، أو false إن لم يوجد، أو null عند تعذّر الاتصال */
    public function order(string $id): array|false|null
    {
        $res = $this->http($this->token())->get($this->url().'/orders/'.rawurlencode($id));
        if ($res->status() === 404) {
            return false;
        }

        return $res->successful() ? ($res->json() ?? null) : null;
    }

    /** المبلغ المسترد لدى تمارا (يشمل ما استُرد من بوابة الشركاء)، أو null عند تعذّر السؤال */
    public function refunded(OnlinePayment $p): ?float
    {
        $data = $p->gateway_id ? $this->order($p->gateway_id) : null;

        return is_array($data) && ($data['order_reference_id'] ?? null) === $p->merchant_reference ? (float) data_get($data, 'refunded_amount.amount', 0) : null;
    }

    /** إلغاء طلب معتمد لم يُحصَّل (Cancel API) */
    public function cancel(OnlinePayment $p, ?float $amount = null): bool
    {
        if (! $p->gateway_id) {
            return false;
        }
        $amt = fn (float $v) => ['amount' => (float) self::money($v), 'currency' => $p->currency];

        return $this->http($this->token())->post($this->url().'/orders/'.rawurlencode($p->gateway_id).'/cancel', [
            'total_amount' => $amt($amount ?? (float) $p->amount), 'shipping_amount' => $amt(0), 'tax_amount' => $amt(0), 'discount_amount' => $amt(0),
        ])->successful();
    }

    /** الاسترداد عبر تمارا فقط (لا إلى رصيد المتجر)، برقم استرداد فريد يمنع التكرار */
    public function refund(OnlinePayment $p, float $amount, string $reason): bool
    {
        if (! $p->gateway_id) {
            return false;
        }

        return $this->http($this->token())->post($this->url().'/payments/simplified-refund/'.rawurlencode($p->gateway_id), [
            'total_amount' => ['amount' => (float) self::money($amount), 'currency' => $p->currency], 'comment' => Str::limit($reason, 250, '') ?: 'Refund',
            'merchant_refund_id' => Str::limit($p->merchant_reference.'-R'.now()->format('ymdHis'), 64, ''),
        ])->successful();
    }

    /** «فحص المفاتيح»: الرمز صالح، ومفتاح الإشعارات موجود، ورابط الإشعارات مسجّل لدى تمارا بالأحداث السبعة */
    public function check(string $webhookUrl, ?string $webhookSecret): array
    {
        $res = $this->http($this->token())->get($this->url().'/checkout/payment-types', ['country' => 'SA', 'currency' => 'SAR']);
        if (in_array($res->status(), [401, 403], true)) {
            return ['ok' => false, 'message' => __('رفضت :provider رمز الواجهة في بيئة :env. أنشئ رمزًا جديدًا من بوابة :provider للتجار (الإعدادات ← API) وانسخه كاملًا، أو اطلب من :provider تفعيل وصول حسابك إلى الواجهة البرمجية.', ['provider' => __('تمارا'), 'env' => empty($this->creds['live']) ? __('التجربة') : __('الإنتاج')])];
        }
        if (! $res->successful()) {
            return ['ok' => false, 'message' => __('تعذّر الاتصال بـ:provider (:code). حاول بعد قليل.', ['provider' => __('تمارا'), 'code' => $res->status()])];
        }
        if (blank($this->creds['notification_key'] ?? null)) {
            return ['ok' => false, 'message' => __('الرمز صحيح، وينقص مفتاح الإشعارات (Notification Key) للتحقق من إشعارات :provider.', ['provider' => __('تمارا')])];
        }
        $id = $this->webhook($webhookUrl);
        if (! $id) {
            return ['ok' => false, 'message' => __('المفاتيح صحيحة، لكن تعذّر تسجيل رابط الإشعارات لدى :provider.', ['provider' => __('تمارا')])];
        }

        return ['ok' => true, 'message' => null, 'webhook_id' => $id];
    }

    /** يسجّل رابط الإشعارات (أو يحدّث المسجّل سابقًا) → رقمه لدى تمارا، أو null */
    private function webhook(string $url): ?string
    {
        $http = $this->http($this->token());
        $body = ['type' => 'order', 'events' => self::EVENTS, 'url' => $url];
        if ($id = $this->creds['webhook_id'] ?? null) {
            $hook = $http->get($this->url().'/webhooks/'.rawurlencode($id));
            if ($hook->successful()) {
                if ($hook->json('url') === $url && array_diff(self::EVENTS, (array) $hook->json('events')) === []) {
                    return $id;
                }
                if ($http->put($this->url().'/webhooks/'.rawurlencode($id), $body)->successful()) {
                    return $id;
                }
            }
        }
        $res = $http->post($this->url().'/webhooks', $body);

        return $res->successful() && $res->json('webhook_id') ? (string) $res->json('webhook_id') : null;
    }

    /** إشعار تمارا يحمل tamaraToken (JWT بخوارزمية HS256 موقّع بمفتاح الإشعارات) في الرابط أو في Authorization */
    public function authentic(\Illuminate\Http\Request $request): bool
    {
        $key = (string) ($this->creds['notification_key'] ?? '');
        $jwt = (string) ($request->query('tamaraToken') ?: $request->bearerToken());
        $parts = explode('.', $jwt);
        if ($key === '' || count($parts) !== 3) {
            return false;
        }
        $b64 = fn (string $v) => base64_decode(strtr($v, '-_', '+/').str_repeat('=', (4 - strlen($v) % 4) % 4), true);
        $head = json_decode((string) $b64($parts[0]), true);
        $claims = json_decode((string) $b64($parts[1]), true);
        $sig = $b64($parts[2]);
        if (($head['alg'] ?? null) !== 'HS256' || ! is_array($claims) || $sig === false
            || ! hash_equals(hash_hmac('sha256', $parts[0].'.'.$parts[1], $key, true), $sig)) {
            return false;
        }

        return ! isset($claims['exp']) || (int) $claims['exp'] >= time() - 60;
    }

    public function platformAuthentic(\Illuminate\Http\Request $request): bool
    {
        return blank($this->creds['notification_key'] ?? null) || $this->authentic($request);
    }

    /** إعداد الودجت للمتصفح (المفتاح العام وبيئته)، أو null بلا مفتاح عام */
    public function widget(): ?array
    {
        $key = trim((string) ($this->creds['public_key'] ?? ''));

        return $key === '' ? null : ['key' => $key, 'src' => self::WIDGET[! empty($this->creds['live']) ? 'live' : 'test']];
    }

    private function url(): string
    {
        return self::URLS[! empty($this->creds['live']) ? 'live' : 'test'];
    }

    private function token(): string
    {
        return (string) ($this->creds['token'] ?? 'sim');
    }
}
