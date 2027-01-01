<?php

namespace App\Support;

use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Services\OnlineOrderService;
use App\Services\Outbox;

/**
 * رسائل حالة طلب المتجر للعميل (TAS-3280): قبول الطلب، وجاهز للاستلام، وفي الطريق.
 * لكل حالة تشغيل ونص يكتبه التاجر بمتغيرات، وتُرسل SMS من رصيد الرسائل (نوع order_status).
 * الطلب المشحون مع شركة شحن له رسائل الشحنة نفسها، فلا تُرسل له «في الطريق» من هنا.
 */
class OrderUpdates
{
    /** الحالة => [التسمية، الشرح، النص الافتراضي] */
    public const STATUSES = [
        'accepted' => ['قبول الطلب', 'حين يقبل الفرع الطلب ويبدأ تجهيزه', 'مرحبًا {name}، قبل {store} طلبك {number} وبدأ تجهيزه. تابع طلبك: {url}'],
        'ready' => ['جاهز للاستلام', 'لطلبات الاستلام من الفرع حين تجهز', 'طلبك {number} من {store} جاهز للاستلام من الفرع. التفاصيل: {url}'],
        'out_for_delivery' => ['في الطريق', 'حين يخرج الطلب مع مندوب المتجر', 'طلبك {number} من {store} في الطريق إليك مع المندوب. تابع طلبك: {url}'],
    ];

    public const VARIABLES = ['{name}', '{store}', '{number}', '{url}', '{total}'];

    /** @return array<string, array{on: bool, text: string}> */
    public static function settings(OnlineStore $store): array
    {
        $saved = is_array($store->order_updates) ? $store->order_updates : [];

        return collect(self::STATUSES)->map(fn ($s, $k) => [
            'on' => (bool) ($saved[$k]['on'] ?? false),
            'text' => trim((string) ($saved[$k]['text'] ?? '')) ?: __($s[2]),
        ])->all();
    }

    /** يحوّل مدخلات النافذة إلى ما يُحفظ: النص المطابق للافتراضي لا يُحفظ حتى يتبع لغة العميل وتحديثات النص */
    public static function clean(array $input): array
    {
        return collect(self::STATUSES)->map(function ($s, $k) use ($input) {
            $text = trim((string) ($input[$k]['text'] ?? ''));

            return ['on' => (bool) ($input[$k]['on'] ?? false), 'text' => $text === '' || $text === __($s[2]) ? null : $text];
        })->all();
    }

    public static function render(OnlineOrder $order, string $text): string
    {
        $name = trim((string) $order->customer_name);

        return strtr($text, [
            '{name}' => (string) (strtok($name, ' ') ?: $name ?: __('عميلنا')),
            '{store}' => (string) ($order->store?->name ?? ''),
            '{number}' => (string) $order->number,
            '{url}' => StoreDomain::route('store.track', $order->public_token),
            '{total}' => number_format((float) $order->total, 2).' '.Currency::text($order->store?->establishment?->currency),
        ]);
    }

    /** يرسل رسالة الحالة إن فعّلها التاجر، ولا يعطّل تغيير الحالة إن فشل الإرسال */
    public static function notify(OnlineOrder $order, string $status): bool
    {
        if (! isset(self::STATUSES[$status]) || ($status === 'out_for_delivery' && $order->shipping_carrier_id)
            || ($status === 'ready' && $order->fulfilment !== 'pickup') || ! $order->public_token) {
            return false;
        }
        $store = $order->store;
        $conf = $store ? self::settings($store)[$status] : null;
        $phone = OnlineOrderService::phone((string) $order->customer_phone);
        if (! $conf || ! $conf['on'] || ! $phone || ! Outbox::canSend($store->establishment_id, 'order_status')) {
            return false;
        }

        return (bool) rescue(fn () => Outbox::send($store->establishment_id, $phone, self::render($order, $conf['text']), 'order_status'), false);
    }
}
