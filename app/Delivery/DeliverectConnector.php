<?php

namespace App\Delivery;

use App\Models\DeliveryChannel;
use App\Models\DeliveryOrder;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * مجمِّع Deliverect (developers.deliverect.com): يربط هنقرستيشن وجاهز وكيتا وذا شفز وغيرها بنقطة البيع.
 * الطلب يصل webhook موقّعًا (x-server-authorization-hmac-sha256 = HMAC-SHA256 للجسم بالسر، hex)، والمبالغ أعداد صحيحة
 * بمنزلتين عشريتين (decimalDigits)، والإلغاء طلب بالمعرّف نفسه وstatus = 100. الحالات: POST /orderStatus/{orderId}،
 * والإيقاف: POST /updateStoreStatus/{locationId}، ونفاد الأصناف: POST /products/snoozeByPlus، والتوكن OAuth client_credentials.
 *
 * بيانات الحساب: client_id، client_secret، account_id، location_id، hmac_secret، وsandbox (بيئة الاختبار).
 * store_ref = channelLink للمنصة في Deliverect.
 */
class DeliverectConnector implements Connector
{
    public const STATUS = ['accepted' => 20, 'preparing' => 50, 'ready' => 70, 'completed' => 90, 'cancelled' => 110, 'rejected' => 110];

    public const CANCEL = 100;

    public function authentic(Request $request, DeliveryChannel $channel): bool
    {
        // في بيئة الاختبار يوقّع Deliverect بقيمة channelLink نفسها، وفي الإنتاج بسر يُصدر بعد الاعتماد
        $secret = $channel->credential('hmac_secret') ?? $channel->store_ref;
        $sig = (string) $request->header('x-server-authorization-hmac-sha256');

        return $secret !== null && $sig !== '' && hash_equals(hash_hmac('sha256', $request->getContent(), $secret), strtolower($sig));
    }

    public function parse(array $p): array
    {
        $div = 10 ** (int) ($p['decimalDigits'] ?? 2);
        $money = fn ($v) => round(((float) $v) / $div, 2);
        $status = (int) ($p['status'] ?? 0);
        $lines = [];
        foreach ((array) ($p['items'] ?? []) as $i) {
            // الإضافات (subItems) تُضاف إلى سعر الوحدة وتظهر ملاحظة للمطبخ
            [$extra, $mods] = $this->subItems((array) ($i['subItems'] ?? []), $money);
            $lines[] = [
                'external_id' => (string) ($i['plu'] ?? ''), 'name' => (string) ($i['name'] ?? ''), 'quantity' => (float) ($i['quantity'] ?? 1),
                'price' => round($money($i['price'] ?? 0) + $extra, 2),
                'remark' => trim(implode('، ', array_filter([...$mods, $i['remark'] ?? null]))) ?: null,
            ];
        }
        $address = $p['deliveryAddress'] ?? null;
        $restaurantDiscount = array_sum(array_map(fn ($d) => (float) ($d['amountRestaurant'] ?? 0), (array) ($p['discounts'] ?? [])));

        return [
            'event' => $status === self::CANCEL ? 'cancel' : (isset($p['_id']) ? 'order' : 'ignore'),
            'id' => (string) ($p['_id'] ?? ''),
            'display_id' => (string) ($p['channelOrderDisplayId'] ?? $p['channelOrderId'] ?? ''),
            'store_ref' => isset($p['channelLink']) ? (string) $p['channelLink'] : null,
            'customer_name' => $p['customer']['name'] ?? null,
            'customer_phone' => $p['customer']['phoneNumber'] ?? null,
            'address' => is_array($address) ? (trim(implode('، ', array_filter([$address['street'] ?? null, $address['extraAddressInfo'] ?? null, $address['city'] ?? null]))) ?: null) : null,
            'notes' => trim(implode(' — ', array_filter([$p['note'] ?? null, $p['customer']['note'] ?? null]))) ?: null,
            'lines' => $lines,
            'subtotal' => round(array_sum(array_map(fn ($l) => $l['price'] * $l['quantity'], $lines)), 2),
            'discount' => $money($restaurantDiscount),
            'delivery_fee' => $money($p['deliveryCost'] ?? 0),
            'total' => $money($p['payment']['amount'] ?? 0),
            'paid' => (bool) ($p['orderIsAlreadyPaid'] ?? true),
            'pickup_at' => ! empty($p['pickupTime']) ? Carbon::parse($p['pickupTime']) : null,
            'prep_minutes' => isset($p['preparationTime']) ? (int) $p['preparationTime'] : null,
        ];
    }

    /** @return array{0: float, 1: list<string>} */
    private function subItems(array $subs, callable $money): array
    {
        $extra = 0.0;
        $names = [];
        foreach ($subs as $s) {
            $q = (float) ($s['quantity'] ?? 1);
            [$deeper, $deeperNames] = $this->subItems((array) ($s['subItems'] ?? []), $money);
            $extra += ($money($s['price'] ?? 0) + $deeper) * $q;
            $names[] = ($q > 1 ? rtrim(rtrim(number_format($q, 2, '.', ''), '0'), '.').'× ' : '').($s['name'] ?? '');
            array_push($names, ...$deeperNames);
        }

        return [$extra, array_values(array_filter($names))];
    }

    public function status(DeliveryOrder $order, string $status, ?string $reason = null): void
    {
        $channel = $order->channel;
        $body = array_filter([
            'orderId' => $order->external_id, 'receiptId' => (string) ($order->invoice?->number ?? $order->display_id), 'status' => self::STATUS[$status],
            'reason' => $reason, 'timeStamp' => now()->utc()->format('Y-m-d\TH:i:s\Z'),
            'pickupTime' => $status === 'accepted' && $order->pickup_at ? $order->pickup_at->copy()->utc()->format('Y-m-d\TH:i:s\Z') : null,
        ], fn ($v) => $v !== null);
        $this->post($channel, '/orderStatus/'.rawurlencode($order->external_id), $body);
    }

    public function pause(DeliveryChannel $channel, ?CarbonInterface $until): void
    {
        $this->post($channel, '/updateStoreStatus/'.rawurlencode($this->need($channel, 'location_id')), array_filter([
            'isActive' => $until === null, 'channelLinks' => $channel->store_ref ? [$channel->store_ref] : null,
            'disableAt' => $until?->copy()->utc()->format('Y-m-d\TH:i:s\Z'),
        ], fn ($v) => $v !== null));
    }

    public function snooze(DeliveryChannel $channel, array $refs, bool $out, ?CarbonInterface $until = null): void
    {
        if (! $refs) {
            return;
        }
        // الإتاحة من جديد = فترة إيقاف تنتهي الآن
        $this->post($channel, '/products/snoozeByPlus', [
            'account' => $this->need($channel, 'account_id'), 'location' => $this->need($channel, 'location_id'), 'plus' => array_values($refs),
            'snoozeStart' => now()->utc()->format('Y-m-d\TH:i:s\Z'),
            'snoozeEnd' => ($out ? ($until ?? now()->endOfDay()) : now())->copy()->utc()->format('Y-m-d\TH:i:s\Z'),
        ]);
    }

    private function base(DeliveryChannel $channel): string
    {
        return $channel->credential('sandbox') ? 'https://api.staging.deliverect.com' : 'https://api.deliverect.com';
    }

    private function need(DeliveryChannel $channel, string $key): string
    {
        return $channel->credential($key) ?? throw new RuntimeException(__('بيانات الربط ناقصة: :key.', ['key' => $key]));
    }

    private function token(DeliveryChannel $channel): string
    {
        $id = $this->need($channel, 'client_id');
        $base = $this->base($channel);

        return Cache::remember('deliverect-token:'.md5($base.$id), now()->addMinutes(50), function () use ($channel, $id, $base) {
            $r = Http::timeout(10)->acceptJson()->post($base.'/oauth/token', [
                'client_id' => $id, 'client_secret' => $this->need($channel, 'client_secret'), 'audience' => $base, 'grant_type' => 'client_credentials',
            ]);
            if (! $r->successful() || ! $r->json('access_token')) {
                throw new RuntimeException(__('رفض Deliverect بيانات الدخول (:code).', ['code' => $r->status()]));
            }

            return (string) $r->json('access_token');
        });
    }

    private function post(DeliveryChannel $channel, string $path, array $body): void
    {
        $r = Http::timeout(10)->acceptJson()->withToken($this->token($channel))->post($this->base($channel).$path, $body);
        if (! $r->successful()) {
            throw new RuntimeException('Deliverect '.$r->status().': '.mb_substr((string) $r->body(), 0, 200));
        }
    }
}
