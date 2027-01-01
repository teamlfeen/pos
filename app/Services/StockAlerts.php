<?php

namespace App\Services;

use App\Jobs\NotifyStockAlerts;
use App\Mail\BackInStock;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\Product;
use App\Models\StockAlert;
use App\Support\StoreDomain;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * «نبّهني عند التوفر» (TAS-2781): العميل يسجّل جواله أو بريده على صنف نافد في المتجر، وحين يعود متاحًا
 * في مصدر مخزون المتجر يصله تنبيه واحد فيه رابط المنتج (عبر الطابور). الصنف: متغير محدد، أو قالب
 * المتغيرات (أي خيار منه)، أو صنف مفرد أو طقم.
 */
class StockAlerts
{
    /** أقصى طلبات معلّقة لوسيلة اتصال واحدة في المتجر */
    public const MAX_PER_CONTACT = 50;

    /** أقصى طلبات الزائر من عنوان واحد في الساعة */
    public const MAX_PER_IP_HOUR = 20;

    /** يسجّل الطلب (أو يعيد تفعيله بعد تنبيه سابق)، ويرجع الطلب */
    public static function subscribe(OnlineStore $store, string $publicId, ?Party $party, ?string $phone, ?string $email, ?string $ip = null): StockAlert
    {
        $product = Product::withTemplates()->where('establishment_id', $store->establishment_id)->where('public_id', $publicId)->first();
        if (! $product || ! self::sellable($store, $product)) {
            throw ValidationException::withMessages(['product' => __('المنتج غير موجود في المتجر.')]);
        }
        if (self::available($store, $product) > 0) {
            throw ValidationException::withMessages(['product' => __('المنتج متوفر الآن — أضفه إلى السلة.')]);
        }

        $phone = $phone !== null && $phone !== '' ? OnlineOrderService::phone($phone) ?? throw ValidationException::withMessages(['phone' => \App\Support\Countries::invalidMessage()]) : null;
        $email = $email !== null && $email !== '' ? mb_strtolower(trim($email)) : null;
        if ($party && ! $phone && ! $email) {
            $phone = $party->phone ? OnlineOrderService::phone($party->phone) : null;
            $email = $phone ? null : ($party->email ? mb_strtolower($party->email) : null);
        }
        if (! $phone && ! $email) {
            throw ValidationException::withMessages(['phone' => __('اكتب رقم جوالك أو بريدك لنرسل لك التنبيه.')]);
        }
        $contact = $phone ? 'p:'.$phone : 'e:'.$email;

        return DB::transaction(function () use ($store, $product, $party, $phone, $email, $contact, $ip) {
            $alert = StockAlert::where('online_store_id', $store->id)->where('product_id', $product->id)->where('contact', $contact)->lockForUpdate()->first();
            if ($alert && ! $alert->notified_at) {
                return $alert;
            }
            if (StockAlert::where('online_store_id', $store->id)->where('contact', $contact)->whereNull('notified_at')->count() >= self::MAX_PER_CONTACT) {
                throw ValidationException::withMessages(['product' => __('لديك طلبات تنبيه كثيرة في هذا المتجر.')]);
            }
            if (! $party && $ip && StockAlert::where('ip', $ip)->where('created_at', '>=', now()->subHour())->count() >= self::MAX_PER_IP_HOUR) {
                throw ValidationException::withMessages(['product' => __('طلبات كثيرة — حاول بعد ساعة.')]);
            }
            $data = ['party_id' => $party?->id, 'phone' => $phone, 'email' => $email, 'locale' => app()->getLocale() === 'en' ? 'en' : 'ar', 'ip' => $ip, 'notified_at' => null];
            if ($alert) {
                $alert->forceFill($data + ['created_at' => now()])->save();

                return $alert;
            }

            return StockAlert::create($data + ['online_store_id' => $store->id, 'product_id' => $product->id, 'contact' => $contact]);
        });
    }

    /** المعرّفات العامة للأصناف التي ينتظر العميل توفرها في المتجر */
    public static function ids(OnlineStore $store, Party $party): array
    {
        return StockAlert::where('online_store_id', $store->id)->where('party_id', $party->id)->whereNull('notified_at')
            ->join('products', 'products.id', '=', 'stock_alerts.product_id')->pluck('products.public_id')->all();
    }

    /** المتاح من الصنف في مصدر مخزون المتجر (القالب: مجموع خياراته، والخدمة بلا حد) */
    public static function available(OnlineStore $store, Product $product): float
    {
        if ($product->has_variants) {
            $ids = OnlineOrderService::catalogQuery($store)->where('parent_id', $product->id)->pluck('id')->all();
            $items = Product::whereIn('id', $ids)->get();
            if ($items->contains(fn (Product $p) => ! $p->isStocked() && ! $p->isBundle())) {
                return INF;
            }

            return array_sum(array_map(fn (Product $p) => self::available($store, $p), $items->all()));
        }
        if ($product->isBundle()) {
            $product->loadMissing('components');
            $levels = DB::table('stock_levels')->whereIn('location_id', $store->stockLocationIds())->whereIn('product_id', $product->components->pluck('id'))
                ->get(['location_id', 'product_id', 'quantity'])->groupBy('location_id')->map(fn ($g) => $g->pluck('quantity', 'product_id'));

            return (float) $levels->sum(fn ($l) => $product->bundleAvailable($l));
        }
        if (! $product->isStocked()) {
            return INF;
        }

        return max(0.0, $store->stockAvailable([$product->id])[$product->id] ?? 0);
    }

    /** بعد دخول كمية لأصناف: يجدول الفحص إن كان عليها (أو على قوالبها أو أطقمها) طلبات معلّقة */
    public static function touched(array $productIds): void
    {
        $ids = self::related($productIds);
        if ($ids && StockAlert::whereNull('notified_at')->whereIn('product_id', $ids)->exists()) {
            NotifyStockAlerts::dispatch($ids)->afterCommit();
        }
    }

    /** يرسل تنبيهًا واحدًا لكل طلب معلّق صار صنفه متاحًا في متجره، ويرجع عدد المرسَل */
    public static function notify(?array $productIds = null): int
    {
        $sent = 0;
        $pending = StockAlert::whereNull('notified_at')->when($productIds !== null, fn ($q) => $q->whereIn('product_id', $productIds))
            ->with('store.establishment', 'product.parent')->get()->groupBy(fn (StockAlert $a) => $a->online_store_id.':'.$a->product_id);
        foreach ($pending as $group) {
            $first = $group->first();
            if (! $first->store || ! $first->product || ! $first->store->is_active || self::available($first->store, $first->product) <= 0) {
                continue;
            }
            foreach ($group as $alert) {
                // تنبيه الجوال ينتظر شحن رصيد الرسائل، ولا يُعلَّم مرسَلًا
                if ($alert->phone && ! Outbox::canSend($first->store->establishment_id, 'back_in_stock')) {
                    continue;
                }
                // مرة واحدة: من يحجز الطلب أولًا يرسله
                if (StockAlert::whereKey($alert->id)->whereNull('notified_at')->update(['notified_at' => now()])) {
                    self::send($alert);
                    $sent++;
                }
            }
        }

        return $sent;
    }

    /** رابط المنتج في المتجر: المتغير يُفتح مختارًا */
    public static function url(StockAlert $alert): string
    {
        $p = $alert->product;
        $head = $p->parent ?? $p;

        return StoreDomain::route('store.product', [$alert->store->slug, $head->public_id], true, $alert->store->establishment).($p->parent_id ? '?v='.$p->public_id : '');
    }

    private static function send(StockAlert $alert): void
    {
        $before = app()->getLocale();
        app()->setLocale($alert->locale ?: 'ar');
        try {
            $name = $alert->product->parent_id ? ($alert->product->parent?->label() ?? $alert->product->label()).' — '.$alert->product->variantLabel() : $alert->product->label();
            $url = self::url($alert);
            if ($alert->phone) {
                $vars = ['product' => $name, 'store' => $alert->store->name, 'url' => $url];
                $text = \App\Support\MessageTexts::apply($alert->store->establishment, 'back_in_stock', __('عاد «:product» متوفرًا في :store: :url', $vars), $vars);
                rescue(fn () => Outbox::send($alert->store->establishment_id, $alert->phone, $text, 'back_in_stock'));
            } elseif ($alert->email && ! \App\Platform\Sandbox::on($alert->store->establishment_id)) {
                rescue(fn () => Mail::to($alert->email)->send((new BackInStock($alert->store->name, $name, $url, $alert->store->establishment))
                    ->withSymfonyMessage(fn ($m) => \App\Support\MailSenders::tag($m, 'orders', $alert->store->title(), \App\Support\MailSenders::storeReplyTo($alert->store)))));
            }
        } finally {
            app()->setLocale($before);
        }
    }

    /** الأصناف وقوالبها والأطقم التي تحتويها */
    private static function related(array $productIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $productIds)));
        if (! $ids) {
            return [];
        }
        $parents = Product::withTemplates()->whereIn('id', $ids)->whereNotNull('parent_id')->pluck('parent_id')->all();
        $bundles = DB::table('product_components')->whereIn('component_id', $ids)->pluck('product_id')->all();

        return array_values(array_unique(array_map('intval', [...$ids, ...$parents, ...$bundles])));
    }

    /** الصنف معروض في المتجر (القالب: له خيار معروض) */
    private static function sellable(OnlineStore $store, Product $product): bool
    {
        return $product->has_variants
            ? OnlineOrderService::catalogQuery($store)->where('parent_id', $product->id)->exists()
            : OnlineOrderService::catalogQuery($store)->whereKey($product->id)->exists();
    }
}
