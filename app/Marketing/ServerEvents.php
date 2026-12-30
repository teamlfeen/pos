<?php

namespace App\Marketing;

use App\Jobs\SendMarketingEvent;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Services\StoreCustomers;
use App\Support\StoreDomain;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * إرسال الأحداث من الخادم (TAS-4162): الشراء والاسترداد إلى GA4 (بروتوكول القياس)، وMeta Conversions API، وTikTok Events API، وSnapchat Conversions API.
 * معرّف الحدث نفسه في المتصفح والخادم (purchase_<رقم الطلب>)، فتحتسبه المنصة مرة واحدة، والطلب يُرسل مرة واحدة (marketing_events).
 */
class ServerEvents
{
    /** متصفح العميل وقت الطلب: معرّفات المنصات من كوكياتها، والجهاز وعنوان IP لمطابقة التحويل */
    public static function browser(\Illuminate\Http\Request $request): array
    {
        // كوكيات المنصات يكتبها سكربتها بلا تشفير Laravel، فتُقرأ من الترويسة الخام
        parse_str(strtr((string) $request->server('HTTP_COOKIE'), ['; ' => '&', ';' => '&']), $raw);
        $ids = collect(['_ga', '_fbp', '_fbc', '_ttp', '_scid'])->mapWithKeys(fn ($k) => [$k => is_string($raw[$k] ?? null) ? mb_substr($raw[$k], 0, 200) : null])->filter()->all();

        return array_filter(['ids' => $ids ?: null, 'ua' => mb_substr((string) $request->userAgent(), 0, 300) ?: null, 'ip' => $request->ip()]);
    }

    /** حجز حدث للطلب مرة واحدة فقط (true = لم يُرسل من قبل) */
    public static function claim(OnlineOrder $order, string $key): bool
    {
        return DB::transaction(function () use ($order, $key) {
            $row = OnlineOrder::whereKey($order->id)->lockForUpdate()->first(['id', 'marketing_events']);
            $ev = (array) ($row?->marketing_events ?? []);
            if (! $row || isset($ev[$key])) {
                return false;
            }
            $ev[$key] = now()->timestamp;
            $row->forceFill(['marketing_events' => $ev])->saveQuietly();
            $order->setAttribute('marketing_events', $ev);

            return true;
        });
    }

    /** طلب صار شراءً مؤكدًا (الدفع عند الاستلام، أو تأكد الدفع الإلكتروني): يُرسل الشراء من الخادم مرة واحدة */
    public static function purchased(OnlineOrder $order): void
    {
        if (in_array($order->status, [...OnlineOrder::UNPAID, 'cancelled'], true) || ! ($store = $order->store) || ! self::serverTools($store, 'purchase') || StoreCustomers::sandbox($store)) {
            return;
        }
        if (self::claim($order, 'server_purchase')) {
            SendMarketingEvent::dispatch($order->id, 'purchase', (float) $order->total);
        }
    }

    /** استرداد (إلغاء طلب مدفوع أو جزء منه) بعد احتساب الشراء */
    public static function refunded(OnlineOrder $order, float $amount): void
    {
        if ($amount <= 0 || ! isset(((array) $order->marketing_events)['server_purchase']) || ! ($store = $order->store) || ! self::serverTools($store, 'refund')) {
            return;
        }
        SendMarketingEvent::dispatch($order->id, 'refund', $amount);
    }

    /** الأدوات المفعّلة التي ترسل هذا الحدث من الخادم */
    public static function serverTools(OnlineStore $store, string $event): array
    {
        $set = MarketingTools::settings($store);
        if (! $set['server'] || ! in_array($event, $set['events'], true)) {
            return [];
        }

        return collect(MarketingTools::active($store, $set))->keys()
            ->filter(fn ($k) => in_array($k, MarketingTools::SERVER, true) && self::secret($store, $k) && isset(self::NAMES[$k][$event]))->values()->all();
    }

    /** اسم الحدث لدى كل منصة (refund في GA4 فقط، فالمنصات الأخرى لا تستقبله) */
    public const NAMES = [
        'ga4' => ['purchase' => 'purchase', 'refund' => 'refund'],
        'meta_capi' => ['purchase' => 'Purchase'],
        'tiktok_api' => ['purchase' => 'CompletePayment'],
        'snap' => ['purchase' => 'PURCHASE'],
    ];

    /** إرسال حدث الطلب إلى كل أداة خادم مفعّلة، وتسجيل حالة الاتصال لكل منها */
    public function send(OnlineOrder $order, string $event, float $value): void
    {
        $store = $order->store;
        foreach (self::serverTools($store, $event) as $tool) {
            try {
                [$ok, $msg] = $this->post($store, $tool, $this->payload($store, $tool, $order, $event, $value));
            } catch (Throwable $e) {
                [$ok, $msg] = [false, $e->getMessage()];
            }
            MarketingTools::report($store, $tool, $ok, $ok ? null : $msg);
        }
    }

    /** اختبار الربط: حدث اختبار لأدوات الخادم، وفحص المعرّف لدى المنصة لغيرها */
    public function test(OnlineStore $store, string $tool): array
    {
        try {
            if (in_array($tool, MarketingTools::SERVER, true) && self::secret($store, $tool)) {
                return $this->post($store, $tool, $this->testPayload($store, $tool), true);
            }

            return $this->probe($store, $tool);
        } catch (Throwable $e) {
            return [false, __('تعذّر الاتصال بالمنصة: :e', ['e' => mb_substr($e->getMessage(), 0, 120)])];
        }
    }

    private static function secret(OnlineStore $store, string $tool): ?string
    {
        return MarketingTools::value($store, $tool, $tool === 'ga4' ? 'api_secret' : 'token');
    }

    /** فحص المعرّف بسكربت المنصة الرسمي (يرد 404 للمعرّف غير الموجود حيث تدعمه المنصة) */
    private function probe(OnlineStore $store, string $tool): array
    {
        $id = (string) MarketingTools::value($store, $tool, 'id');
        $url = match ($tool) {
            'gtm' => 'https://www.googletagmanager.com/gtm.js?id='.rawurlencode($id),
            'ga4', 'gads' => 'https://www.googletagmanager.com/gtag/js?id='.rawurlencode($id),
            'meta' => 'https://connect.facebook.net/signals/config/'.rawurlencode($id).'?v=2.9.0',
            'clarity' => 'https://www.clarity.ms/tag/'.rawurlencode($id),
            'hotjar' => 'https://static.hotjar.com/c/hotjar-'.rawurlencode($id).'.js?sv=6',
            'contentsquare' => 'https://t.contentsquare.net/uxa/'.rawurlencode($id).'.js',
            'crazyegg' => 'https://script.crazyegg.com/pages/scripts/'.substr($id, 0, 4).'/'.substr($id, 4).'.js',
            default => null,
        };
        if (! $url) {
            return [true, __('المعرّف صحيح الصيغة. تأكد من وصول الأحداث في لوحة المنصة بعد زيارة متجرك.')];
        }
        $r = Http::timeout(8)->get($url);

        return $r->successful() ? [true, __('تم الاتصال: المنصة تعرف هذا المعرّف.')] : [false, __('المنصة لا تعرف هذا المعرّف (:code). راجعه في لوحتها.', ['code' => $r->status()])];
    }

    private function post(OnlineStore $store, string $tool, array $body, bool $testing = false): array
    {
        $id = (string) MarketingTools::value($store, $tool, 'id');
        $secret = (string) self::secret($store, $tool);
        $r = match ($tool) {
            // في الاختبار: خادم التحقق في GA4 يرد بأخطاء الحدث دون أن يحتسبه
            'ga4' => Http::timeout(10)->asJson()->post('https://www.google-analytics.com/'.($testing ? 'debug/' : '').'mp/collect?'.http_build_query(['measurement_id' => $id, 'api_secret' => $secret]), $body),
            'meta_capi' => Http::timeout(10)->asJson()->post('https://graph.facebook.com/v21.0/'.rawurlencode($id).'/events?access_token='.rawurlencode($secret), $body),
            'tiktok_api' => Http::timeout(10)->asJson()->withHeaders(['Access-Token' => $secret])->post('https://business-api.tiktok.com/open_api/v1.3/event/track/', $body),
            'snap' => Http::timeout(10)->asJson()->post('https://tr.snapchat.com/v3/'.rawurlencode($id).'/events'.($testing ? '/validate' : '').'?access_token='.rawurlencode($secret), $body),
        };
        $j = (array) $r->json();
        $err = match ($tool) {
            'ga4' => $r->failed() ? 'HTTP '.$r->status() : (($j['validationMessages'][0]['description'] ?? null)),
            'meta_capi' => $j['error']['message'] ?? ($r->failed() ? 'HTTP '.$r->status() : null),
            'tiktok_api' => (int) ($j['code'] ?? -1) !== 0 ? ($j['message'] ?? 'HTTP '.$r->status()) : null,
            'snap' => $r->failed() || in_array(strtoupper((string) ($j['status'] ?? '')), ['FAILED', 'INVALID'], true) ? ($j['reason'] ?? $j['message'] ?? 'HTTP '.$r->status()) : null,
        };

        return $err ? [false, mb_substr((string) $err, 0, 200)] : [true, $testing ? __('تم الاتصال: وصل حدث الاختبار إلى المنصة.') : __('أُرسل الحدث.')];
    }

    private function testPayload(OnlineStore $store, string $tool): array
    {
        $order = new OnlineOrder(['number' => 'TEST-'.now()->timestamp, 'total' => 1, 'customer_phone' => null]);
        $order->setRelation('items', collect());
        $order->setRelation('store', $store);

        return $this->payload($store, $tool, $order, 'purchase', 1, true);
    }

    private function payload(OnlineStore $store, string $tool, OnlineOrder $order, string $event, float $value, bool $testing = false): array
    {
        $cur = $store->establishment->currency ?? 'SAR';
        $att = (array) ($order->attribution ?? []);
        $b = (array) ($att['browser'] ?? []);
        $ids = (array) ($b['ids'] ?? []);
        $click = (array) ($att['click'] ?? []);
        $eventId = $event.'_'.$order->number;
        $url = StoreDomain::route('store.show', $store->slug);
        // الجوال بالصيغة الدولية بلا رموز ثم SHA-256 كما تطلب المنصات (05xxxxxxxx ← 9665xxxxxxxx)
        $digits = preg_replace('/\D/', '', (string) $order->customer_phone);
        $digits = preg_match('/^05\d{8}$/', $digits) ? '966'.substr($digits, 1) : $digits;
        $phone = strlen($digits) >= 8 ? hash('sha256', $digits) : null;
        $items = $order->items->map(fn ($i) => ['id' => (string) ($i->product?->public_id ?? $i->product_id), 'name' => $i->name, 'qty' => (float) $i->quantity, 'price' => (float) $i->price])->values();
        $time = now()->timestamp;
        $test = MarketingTools::value($store, $tool, 'test_code');

        return match ($tool) {
            'ga4' => [
                'client_id' => preg_match('/^GA\d\.\d\.(\d+\.\d+)$/', (string) ($ids['_ga'] ?? ''), $m) ? $m[1] : 'lfeen.'.crc32($order->number),
                'events' => [['name' => self::NAMES['ga4'][$event], 'params' => ['transaction_id' => $order->number, 'value' => round($value, 2), 'currency' => $cur,
                    'items' => $items->map(fn ($i) => ['item_id' => $i['id'], 'item_name' => $i['name'], 'quantity' => $i['qty'], 'price' => $i['price']])->all()] + ($testing ? ['debug_mode' => true] : [])]],
            ],
            'meta_capi' => array_filter(['data' => [[
                'event_name' => self::NAMES['meta_capi'][$event], 'event_time' => $time, 'event_id' => $eventId, 'action_source' => 'website', 'event_source_url' => $url,
                'user_data' => array_filter(['ph' => $phone ? [$phone] : null, 'client_ip_address' => $b['ip'] ?? null, 'client_user_agent' => $b['ua'] ?? ($testing ? 'LFEEN' : null),
                    'fbp' => $ids['_fbp'] ?? null, 'fbc' => $ids['_fbc'] ?? (isset($click['fbclid']) ? 'fb.1.'.($time * 1000).'.'.$click['fbclid'] : null)]),
                'custom_data' => ['currency' => $cur, 'value' => round($value, 2), 'order_id' => $order->number, 'content_type' => 'product',
                    'contents' => $items->map(fn ($i) => ['id' => $i['id'], 'quantity' => $i['qty'], 'item_price' => $i['price']])->all()],
            ]], 'test_event_code' => $test ?? ($testing ? 'TEST'.substr((string) $time, -5) : null)]),
            'tiktok_api' => array_filter(['event_source' => 'web', 'event_source_id' => MarketingTools::value($store, $tool, 'id'), 'test_event_code' => $test ?? ($testing ? 'TEST'.substr((string) $time, -5) : null),
                'data' => [['event' => self::NAMES['tiktok_api'][$event], 'event_time' => $time, 'event_id' => $eventId,
                    'user' => array_filter(['phone' => $phone, 'ip' => $b['ip'] ?? null, 'user_agent' => $b['ua'] ?? null, 'ttclid' => $click['ttclid'] ?? null, 'ttp' => $ids['_ttp'] ?? null]) ?: (object) [],
                    'page' => ['url' => $url],
                    'properties' => ['currency' => $cur, 'value' => round($value, 2), 'order_id' => $order->number, 'content_type' => 'product',
                        'contents' => $items->map(fn ($i) => ['content_id' => $i['id'], 'content_name' => $i['name'], 'quantity' => $i['qty'], 'price' => $i['price']])->all()]]]]),
            'snap' => ['data' => [[
                'event_name' => self::NAMES['snap'][$event], 'action_source' => 'WEB', 'event_time' => $time, 'event_id' => $eventId, 'event_source_url' => $url,
                'user_data' => array_filter(['ph' => $phone ? [$phone] : null, 'client_ip_address' => $b['ip'] ?? null, 'client_user_agent' => $b['ua'] ?? ($testing ? 'LFEEN' : null), 'sc_click_id' => $click['ScCid'] ?? null, 'sc_cookie1' => $ids['_scid'] ?? null]),
                'custom_data' => ['currency' => $cur, 'value' => round($value, 2), 'order_id' => $order->number, 'num_items' => (int) $items->sum('qty'), 'content_ids' => $items->pluck('id')->all()],
            ]]],
        };
    }
}
