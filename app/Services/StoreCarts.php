<?php

namespace App\Services;

use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\Promotion;
use App\Models\StoreCart;
use App\Support\Addons;
use App\Support\StoreDomain;
use Illuminate\Support\Str;

/**
 * السلة المتروكة (TAS-2754): إضافة store_abandoned_cart في متجر إضافات المتجر الإلكتروني.
 * سلة العميل المسجّل تُحفظ في الخادم مع كل تغيير، وتُعدّ متروكة بعد مدة يحددها التاجر بلا نشاط ولا طلب،
 * فيذكّره التاجر من شاشة السلال المتروكة (رسالة نصية أو واتساب) أو تلقائيًا مرة أو مرتين، برابط يستعيد السلة وكود خصم اختياري.
 * والطلب بعد الترك يجعلها «مستعادة» بقيمته.
 */
class StoreCarts
{
    public const ADDON = 'store_abandoned_cart';

    /** delay: دقائق بلا نشاط حتى تُعدّ متروكة، auto: عدد التذكيرات التلقائية (0 أو 1 أو 2)، second: ساعات بين التذكيرين، code: كود خصم في التذكير */
    public const DEFAULTS = ['delay' => 60, 'auto' => 0, 'second' => 24, 'code' => null];

    public const DELAYS = [30, 60, 120, 180, 360, 720, 1440];

    public const MAX_REMINDERS = 5;

    public static function on(OnlineStore $store): bool
    {
        return Addons::storeOn($store, self::ADDON);
    }

    public static function settings(OnlineStore $store): array
    {
        return array_merge(self::DEFAULTS, array_intersect_key($store->cart_recovery ?? [], self::DEFAULTS));
    }

    /** كود الخصم المضبوط ما دام عرضه فعّالًا */
    public static function code(OnlineStore $store): ?string
    {
        $code = self::settings($store)['code'];
        if (! $code || ! Addons::storeOn($store, 'store_coupons')) {
            return null;
        }
        [$promo] = Promotions::byCode($store->establishment_id, (int) $store->branch_id, $code);

        return $promo?->code;
    }

    /** عروض الكود الفعّالة للاختيار في الإعدادات */
    public static function codes(int $establishmentId)
    {
        return Promotion::where('establishment_id', $establishmentId)->where('is_active', true)->whereNotNull('code')->orderBy('name')->get(['id', 'name', 'code']);
    }

    public static function open(OnlineStore $store, Party $customer): ?StoreCart
    {
        return StoreCart::where('online_store_id', $store->id)->where('party_id', $customer->id)->whereNull('online_order_id')->latest('id')->first();
    }

    /**
     * حفظ سلة العميل كما في جهازه. السلة الفارغة تحذف المفتوحة.
     *
     * @param  list<array{product_id:int, quantity:float, key?:string, modifiers?:array, note?:string, label?:string, plus?:float}>  $items
     */
    public static function sync(OnlineStore $store, Party $customer, array $items, ?string $locale = null): ?StoreCart
    {
        if (! self::on($store)) {
            return null;
        }
        $ids = OnlineOrderService::catalogQuery($store)->whereIn('id', array_map(fn ($i) => (int) $i['product_id'], $items))->pluck('id')->all();
        $items = array_values(array_filter($items, fn ($i) => in_array((int) $i['product_id'], $ids, true)));
        $cart = self::open($store, $customer);
        if (! $items) {
            $cart?->delete();

            return null;
        }
        [$lines, $total] = self::price($store, $items);
        $cart ??= new StoreCart(['online_store_id' => $store->id, 'party_id' => $customer->id, 'token' => Str::random(32)]);
        $cart->fill([
            'items' => $items, 'lines' => $lines, 'total' => $total, 'item_count' => array_sum(array_map(fn ($i) => (float) $i['quantity'], $items)),
            'locale' => in_array($locale, ['ar', 'en'], true) ? $locale : app()->getLocale(), 'last_activity_at' => now(),
        ]);
        // عاد قبل أي تذكير: تبدأ مدة الترك من جديد. وبعد التذكير تبقى متروكة حتى يطلب فتُحسب مستعادة
        if ($cart->abandoned_at && ! $cart->reminders) {
            $cart->abandoned_at = null;
        }
        $cart->save();

        return $cart;
    }

    /** أسطر مسعّرة للعرض في شاشة التاجر والرسالة: [[name, variant, mods, qty, total]], الإجمالي */
    private static function price(OnlineStore $store, array $items): array
    {
        $priced = rescue(fn () => app(SaleService::class)->priceLines($store->establishment, array_map(fn ($i) => array_filter(['product_id' => (int) $i['product_id'], 'quantity' => (float) $i['quantity'], 'modifiers' => $i['modifiers'] ?? null]), $items),
            (int) $store->branch_id, PriceLists::forStore($store->establishment_id, (int) $store->branch_id)), [], false);
        $lines = array_map(function ($l) {
            $p = $l['product'];

            return ['product_id' => $l['product_id'], 'name' => $p->parent_id ? ($p->parent?->label() ?? $p->label()) : $p->label(), 'variant' => $p->parent_id ? $p->variantLabel() : null,
                'mods' => Modifiers::text($l['modifiers'] ?? []) ?: null, 'qty' => (float) $l['quantity'], 'total' => round((float) $l['line_total'], 2)];
        }, $priced);

        return [$lines, round(array_sum(array_column($lines, 'total')), 2)];
    }

    /** الطلب من المتجر: السلة المتروكة تصير مستعادة بقيمة الطلب، والمفتوحة غير المتروكة تُحذف */
    public static function converted(OnlineStore $store, ?Party $customer, OnlineOrder $order): void
    {
        $cart = $customer ? self::open($store, $customer) : null;
        if (! $cart) {
            return;
        }
        $cart->abandoned_at
            ? $cart->update(['online_order_id' => $order->id, 'recovered_at' => now(), 'recovered_total' => $order->total])
            : $cart->delete();
    }

    /** تعليم السلال المتروكة ثم التذكير التلقائي: يرجع [متروكة جديدة، تذكيرات] */
    public static function sweep(): array
    {
        $marked = $sent = 0;
        OnlineStore::with('establishment')->whereIn('id', StoreCart::whereNull('online_order_id')->select('online_store_id'))->get()
            ->filter(fn (OnlineStore $s) => self::on($s))->each(function (OnlineStore $store) use (&$marked, &$sent) {
                $set = self::settings($store);
                $idle = now()->subMinutes(max(15, (int) $set['delay']));
                $marked += StoreCart::where('online_store_id', $store->id)->whereNull('online_order_id')->whereNull('abandoned_at')->where('last_activity_at', '<=', $idle)->update(['abandoned_at' => now()]);
                if ((int) $set['auto'] < 1) {
                    return;
                }
                StoreCart::with('party', 'store.establishment')->where('online_store_id', $store->id)->whereNull('online_order_id')->whereNotNull('abandoned_at')
                    ->where('last_activity_at', '<=', $idle)->where('reminders', '<', (int) $set['auto'])
                    ->where(fn ($q) => $q->whereNull('last_reminded_at')->orWhere('last_reminded_at', '<=', now()->subHours(max(1, (int) $set['second']))))
                    ->limit(200)->get()->each(function (StoreCart $cart) use (&$sent) {
                        if (self::remind($cart, 'sms')) {
                            $sent++;
                        }
                    });
            });

        return [$marked, $sent];
    }

    /** رابط يعيد أصناف السلة إلى جهاز العميل */
    public static function url(StoreCart $cart): string
    {
        return StoreDomain::route('store.cart.restore', [$cart->store->slug, $cart->token], true, $cart->store->establishment);
    }

    /** نص التذكير بلغة العميل */
    public static function message(StoreCart $cart): string
    {
        $before = app()->getLocale();
        app()->setLocale($cart->locale ?: 'ar');
        try {
            $store = $cart->store;
            $code = self::code($store);
            $vars = ['name' => Str::of($cart->party->name)->before(' ')->value() ?: $cart->party->name, 'store' => $store->name,
                'total' => number_format((float) $cart->total, 2).' '.\App\Support\Currency::symbol($store->establishment->currency), 'url' => self::url($cart)];
            $own = \App\Support\MessageTexts::saved($store->establishment)['abandoned_cart'] ?? null;
            if ($own) {
                // نص التاجر: الكود في موضع {code}، وإن لم يذكره يُلحق بآخر الرسالة
                $text = \App\Support\MessageTexts::apply($store->establishment, 'abandoned_cart', '', $vars + ['code' => (string) $code]);

                return $code && ! str_contains($own, '{code}') ? $text.' '.__('واستخدم الكود :code للخصم.', ['code' => $code]) : $text;
            }
            $text = __('مرحبًا :name، تركت في سلتك في :store أصنافًا بقيمة :total. أكمل طلبك من هنا: :url', $vars);

            return $code ? $text.' '.__('واستخدم الكود :code للخصم.', ['code' => $code]) : $text;
        } finally {
            app()->setLocale($before);
        }
    }

    /** رابط واتساب برسالة التذكير لجوال العميل */
    public static function whatsapp(StoreCart $cart): ?string
    {
        $phone = OnlineOrderService::phone((string) $cart->party->phone);

        return $phone ? 'https://wa.me/966'.substr($phone, 1).'?text='.rawurlencode(self::message($cart)) : null;
    }

    /** تذكير واحد: الرسالة النصية تُرسل الآن، وواتساب يُسجَّل ويفتحه التاجر من جهازه */
    public static function remind(StoreCart $cart, string $via): bool
    {
        if ($cart->online_order_id || $cart->reminders >= self::MAX_REMINDERS) {
            return false;
        }
        $phone = OnlineOrderService::phone((string) $cart->party?->phone);
        if (! $phone) {
            return false;
        }
        if ($via === 'sms' && ! rescue(fn () => Outbox::send($cart->store->establishment_id, $phone, self::message($cart), 'abandoned_cart'), false)) {
            return false;
        }
        $cart->update(['reminders' => $cart->reminders + 1, 'last_reminded_at' => now(), 'last_reminder_via' => $via, 'abandoned_at' => $cart->abandoned_at ?? now()]);

        return true;
    }

    /** أصناف السلة بصيغة السلة في جهاز العميل: [{مفتاح السطر: الكمية}, {المفتاح: {mods, note, label, plus}}] */
    public static function payload(StoreCart $cart): array
    {
        $cartObj = $extras = [];
        foreach ($cart->items as $i) {
            $key = (string) ($i['key'] ?? $i['product_id']);
            $cartObj[$key] = ($cartObj[$key] ?? 0) + (float) $i['quantity'];
            if ($key !== (string) $i['product_id']) {
                $extras[$key] = ['mods' => array_map('intval', $i['modifiers'] ?? []), 'note' => (string) ($i['note'] ?? ''), 'label' => (string) ($i['label'] ?? ''), 'plus' => (float) ($i['plus'] ?? 0)];
            }
        }

        return [$cartObj, $extras];
    }
}
