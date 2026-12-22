<?php

namespace App\Support;

use App\Models\OnlineStore;
use App\Services\OnlineOrderService;
use App\Services\StorePageBlocks;

/**
 * متغيرات نصوص صفحات المتجر (TAS-3771): يكتب التاجر {طرق_الدفع} أو {payment_methods} في أي نص (الأسئلة الشائعة، ومن نحن…)
 * فيُملأ عند العرض من الإعداد الفعلي، فلا يحتاج تغيير الدفع أو الشحن مراجعة النصوص يدويًا.
 */
class StorePageVars
{
    /** المفتاح => [الاسم العربي، الاسم الإنجليزي، الوصف للمحرر] */
    public const VARS = [
        'payment_methods' => ['طرق_الدفع', 'طرق الدفع المفعّلة (مدى، Visa، تمارا…)'],
        'fulfilment' => ['طرق_الاستلام', 'التوصيل وشركاته، والاستلام من الفرع'],
        'carriers' => ['شركات_الشحن', 'شركات الشحن المفعّلة'],
        'free_shipping' => ['الشحن_المجاني', 'حد التوصيل المجاني إن وُجد'],
        'prep_time' => ['مدة_التجهيز', 'مدة تجهيز الطلب للاستلام'],
        'product_count' => ['عدد_المنتجات', 'عدد المنتجات المعروضة في المتجر'],
        'category_count' => ['عدد_التصنيفات', 'عدد التصنيفات التي فيها منتجات'],
        'whatsapp' => ['واتساب', 'رقم واتساب في التذييل'],
        'email' => ['البريد', 'البريد الإلكتروني في التذييل'],
        'phone' => ['الجوال', 'رقم الجوال في التذييل'],
        'store_name' => ['اسم_المتجر', 'اسم المتجر'],
    ];

    /** قيم المتغيرات بلغة الزائر الحالية */
    public static function values(OnlineStore $store): array
    {
        $join = fn ($items) => collect($items)->filter()->unique()->values()->join(__('، '), __(' أو '));
        $c = $store->designed()['footer']['contact'] ?? [];
        $f = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
        $cur = \App\Support\Currency::text($store->establishment?->currency);

        $pay = $join(array_map(fn ($k) => __(OnlineStore::PAY_LOGOS[$k]), $store->livePaymentLogos()));
        $carriers = $join($store->carriers()->map->publicName()->reject(fn ($n) => $n === __('شركة شحن')));
        $ways = [];
        if ($store->delivery) {
            $ways[] = $store->ownDelivery() ? __('التوصيل') : ($carriers !== '' ? __('التوصيل عبر :carriers', ['carriers' => $carriers]) : __('التوصيل بشركة شحن'));
        }
        if ($store->pickup) {
            $ways[] = __('الاستلام من الفرع');
        }
        $free = $store->freeShippingOver();
        $catalog = OnlineOrderService::catalogQuery($store)->whereNull('parent_id');

        return [
            'payment_methods' => $pay,
            // بالإنجليزية: الحرف الكبير أول الجملة فقط (Delivery or branch pickup)
            'fulfilment' => ucfirst(collect($ways)->map(fn ($w) => lcfirst($w))->join(__('، '), __(' أو '))),
            'carriers' => $carriers,
            'free_shipping' => $free === null ? '' : ($free <= 0 ? __('التوصيل مجاني') : __('التوصيل مجاني للطلبات فوق :amount', ['amount' => $f($free).' '.$cur])),
            'prep_time' => $store->prep_minutes !== null ? __(':n دقيقة', ['n' => $store->prep_minutes]) : '',
            'product_count' => (string) (clone $catalog)->count(),
            'category_count' => (string) (clone $catalog)->whereNotNull('category_id')->distinct()->count('category_id'),
            'whatsapp' => (string) ($c['whatsapp'] ?? ''),
            'email' => (string) ($c['email'] ?? ''),
            'phone' => (string) ($c['phone'] ?? ''),
            'store_name' => $store->title(),
        ];
    }

    /** يملأ المتغيرات في نصوص الأقسام (العربية والإنجليزية)، والمتغير المجهول يبقى كما كُتب */
    public static function fill(array $blocks, OnlineStore $store): array
    {
        if (! self::used($blocks)) {
            return $blocks;
        }
        $values = self::values($store);
        $map = [];
        foreach (self::VARS as $key => [$ar]) {
            $map['{'.$key.'}'] = $map['{'.$ar.'}'] = $values[$key];
        }
        // حقول النص التي يكتبها التاجر فقط، لا الروابط ولا المعرّفات
        $keys = array_keys(array_merge(...array_values(StorePageBlocks::TEXTS), ...array_values(StorePageBlocks::ITEM_TEXTS)));
        $walk = function ($v, $k = null) use (&$walk, $map, $keys) {
            if (is_array($v)) {
                foreach ($v as $kk => $vv) {
                    $v[$kk] = $walk($vv, $kk);
                }

                return $v;
            }

            return is_string($v) && is_string($k) && in_array(preg_replace('/_en$/', '', $k), $keys, true) ? strtr($v, $map) : $v;
        };

        return $walk($blocks);
    }

    /** هل في الأقسام متغير واحد على الأقل (لتجنّب حساب القيم بلا داعٍ) */
    public static function used(array $blocks): bool
    {
        return (bool) preg_match('/\{[\p{L}_]+\}/u', json_encode($blocks, JSON_UNESCAPED_UNICODE));
    }

    /**
     * أسماء طرق دفع وشركات شحن مكتوبة نصًا في الصفحة وهي غير مفعّلة الآن (مثل «تابي» بعد إيقافها):
     * تنبيه في قائمة الصفحات بأن النص قديم، مع اقتراح المتغير الذي يتحدث وحده
     *
     * @param  list<string>  $live  شعارات الدفع المفعّلة (OnlineStore::livePaymentLogos)
     * @return list<string>
     */
    public static function stale(array $blocks, array $live): array
    {
        $text = mb_strtolower(json_encode($blocks, JSON_UNESCAPED_UNICODE));
        $names = [];
        foreach (OnlineStore::PAY_LOGOS as $k => $label) {
            if (! in_array($k, $live, true) && mb_strlen($label) > 3 && str_contains($text, mb_strtolower($label))) {
                $names[] = $label;
            }
        }

        return $names;
    }

    /** للمحرر: كل متغير باسمه العربي والإنجليزي ووصفه */
    public static function editorList(): array
    {
        return collect(self::VARS)->map(fn ($v, $k) => ['ar' => '{'.$v[0].'}', 'en' => '{'.$k.'}', 'label' => __($v[1])])->values()->all();
    }
}
