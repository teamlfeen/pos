<?php

namespace App\Integrations\Stores;

use App\Models\DataImport;
use App\Models\OnlineOrder;
use App\Models\Product;
use App\Models\StoreIntegration;
use App\Models\User;
use App\Services\DataImporter;
use App\Services\OnlineOrderService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Throwable;

/** تشغيل ربط المتاجر الخارجية: الربط، واستيراد الطلبات، ودفع المخزون */
class StoreSync
{
    /** @var array<string, class-string<StoreProvider>> */
    public const DRIVERS = ['zid' => ZidClient::class, 'salla' => SallaClient::class];

    public function __construct(private readonly OnlineOrderService $orders) {}

    public function provider(string $name): StoreProvider
    {
        isset(self::DRIVERS[$name]) || throw new InvalidArgumentException("مزود غير معروف: {$name}");

        return app(self::DRIVERS[$name]);
    }

    public static function redirectUrl(string $provider): string
    {
        return route('integrations.callback', $provider);
    }

    public static function webhookUrl(StoreIntegration $integration): string
    {
        return route('integrations.webhook', [$integration->provider, $integration->webhook_token]);
    }

    /** يبدأ الربط: رابط صفحة الموافقة عند المزود */
    public function begin(StoreIntegration $integration): string
    {
        $integration->forceFill(['oauth_state' => Str::random(40)])->save();

        return $this->provider($integration->provider)->authorizeUrl($integration->oauth_state, self::redirectUrl($integration->provider));
    }

    /** يكمل الربط بعد موافقة التاجر: التوكن، وبيانات المتجر، والاشتراك في الطلبات */
    public function complete(StoreIntegration $integration, string $code): StoreIntegration
    {
        $p = $this->provider($integration->provider);
        $token = $p->exchange($code, self::redirectUrl($integration->provider));
        $store = $p->store($token['credentials']);
        $integration->forceFill([
            'credentials' => $token['credentials'], 'token_expires_at' => $token['expires_at'],
            'external_store_id' => $store['id'], 'external_store_name' => $store['name'],
            'status' => 'connected', 'oauth_state' => null, 'last_error' => null,
        ])->save();

        try {
            $p->subscribe($integration, self::webhookUrl($integration));
        } catch (Throwable $e) {
            $integration->forceFill(['last_error' => 'تعذّر الاشتراك في طلبات المتجر: '.Str::limit($e->getMessage(), 300)])->save();
        }

        return $integration;
    }

    /**
     * يجدد التوكن قبل انتهائه (المدة حسب المزود). refresh token يُستخدم مرة واحدة،
     * فالقفل يمنع تجديدين متزامنين (الأمر المجدول والمستخدم معًا) من إبطال الربط.
     */
    public function ensureFresh(StoreIntegration $integration): void
    {
        $p = $this->provider($integration->provider);
        $due = fn () => ! $integration->token_expires_at || $integration->token_expires_at->lte(now()->addDays($p->refreshWithinDays()));
        if (! $due()) {
            return;
        }
        Cache::lock('store-token-'.$integration->id, 30)->block(20, function () use ($integration, $p, $due) {
            $integration->refresh(); // ربما جدده غيرنا أثناء الانتظار
            if (! $due()) {
                return;
            }
            $token = $p->refresh($integration, self::redirectUrl($integration->provider));
            $integration->forceFill(['credentials' => $token['credentials'], 'token_expires_at' => $token['expires_at']])->save();
        });
    }

    /**
     * طلب من الـ webhook: جديد يُنشأ في «طلبات المتجر»، والمكرر يحدّث الدفع أو يلغي.
     * يرجّع الطلب أو null إذا تُجوهل (ملغى قبل وصوله، أو بلا أصناف مطابقة).
     */
    public function importOrder(StoreIntegration $integration, array $payload): ?OnlineOrder
    {
        $o = $this->provider($integration->provider)->order($payload);
        if ($o['id'] === '') {
            return null;
        }
        $existing = OnlineOrder::where('establishment_id', $integration->establishment_id)
            ->where('source', $integration->provider)->where('external_id', $o['id'])->first();

        if ($existing) {
            if ($o['paid'] && ! $existing->paid_online && ! $existing->invoice_id) {
                $existing->update(['paid_online' => true]);
            }
            if ($o['status'] === 'cancelled' && ! $existing->invoice_id && $existing->status !== 'cancelled') {
                $this->orders->cancel($existing, 'أُلغي في '.StoreIntegration::PROVIDERS[$integration->provider], external: true);
            }

            return $existing->fresh();
        }
        if ($o['status'] === 'cancelled' || ! $integration->import_orders) {
            return null;
        }

        $mapped = [];
        $unmapped = [];
        $products = Product::where('establishment_id', $integration->establishment_id)->where('is_active', true)->where('has_variants', false)
            ->whereIn('sku', array_filter(array_column($o['lines'], 'sku')))->get()->keyBy('sku');
        // سطر بلا SKU مطابق: بالاسم إن كان فريدًا (TAS-3771، منتجات سلة بلا رمز)
        $byName = null;
        foreach ($o['lines'] as $l) {
            $product = $products[$l['sku']] ?? null;
            if (! $product && $l['name'] !== '') {
                $byName ??= Product::where('establishment_id', $integration->establishment_id)->where('is_active', true)->where('has_variants', false)->get()
                    ->groupBy(fn ($p) => DataImporter::norm($p->name))->filter(fn ($g) => $g->count() === 1)->map->first();
                $product = $byName[DataImporter::norm($l['name'])] ?? null;
            }
            if ($product && $l['quantity'] > 0) {
                $mapped[] = ['product' => $product, 'quantity' => $l['quantity'], 'price' => $l['price']];
            } else {
                $unmapped[] = $l['name'] ?: $l['sku'];
            }
        }
        if (! $mapped) {
            $this->fail($integration, "طلب #{$o['number']}: لا يوجد صنف بـ SKU أو اسم مطابق في النظام.");

            return null;
        }

        try {
            $order = $this->orders->placeExternal($integration->store, $integration->provider, $o, $mapped, $unmapped);
        } catch (ValidationException $e) {
            $this->fail($integration, "طلب #{$o['number']}: ".collect($e->errors())->flatten()->first());

            return null;
        } catch (UniqueConstraintViolationException) {
            // إشعار مكرر وصل في الوقت نفسه وسبقه إنشاء الطلب
            return OnlineOrder::where('establishment_id', $integration->establishment_id)
                ->where('source', $integration->provider)->where('external_id', $o['id'])->first();
        }
        $integration->forceFill(['last_order_at' => now()] + ($unmapped ? ['last_error' => "طلب #{$o['number']}: أصناف بلا SKU أو اسم مطابق (".implode('، ', $unmapped).')'] : []))->save();

        return $order;
    }

    /** حد صفحات القراءة في الاستيراد الواحد (50 منتجًا في الصفحة) */
    public const MAX_PRODUCT_PAGES = 60;

    public function importsProducts(string $provider): bool
    {
        return isset(self::DRIVERS[$provider]) && is_subclass_of(self::DRIVERS[$provider], ProductSource::class);
    }

    /**
     * منتجات المتجر الخارجي إلى استيراد بمعاينة (TAS-3771): «تحديث الموجود» افتراضيًا، والمطابقة بالرمز ثم الباركود ثم الاسم الفريد،
     * فيراجع التاجر الجديد والمحدَّث قبل التنفيذ، وتُنزَّل الصور وتُضبط الكمية والسعر قبل الخصم كما في استيراد الملف.
     */
    public function importProducts(StoreIntegration $integration, User $user): DataImport
    {
        $p = $this->provider($integration->provider);
        $p instanceof ProductSource || throw new InvalidArgumentException('المزود لا يدعم استيراد المنتجات');
        $this->ensureFresh($integration);
        $rows = [];
        $page = 1;
        do {
            $res = $p->products($integration, $page);
            $rows = array_merge($rows, $res['items']);
        } while (++$page <= min($res['pages'], self::MAX_PRODUCT_PAGES));
        $rows = array_values(array_filter($rows, fn ($r) => $r['name'] !== ''));
        throw_unless($rows, ValidationException::withMessages(['connect' => __('لا توجد منتجات في متجر :provider.', ['provider' => __(StoreIntegration::PROVIDERS[$integration->provider])])]));
        $fields = DataImporter::FIELDS['products'];
        $keys = array_keys($rows[0]);

        return app(DataImporter::class)->fromRows($user, 'products', __('منتجات :provider', ['provider' => __(StoreIntegration::PROVIDERS[$integration->provider])]).' — '.now()->format('Y-m-d H:i'),
            array_map(fn ($k) => $fields[$k][0], $keys), array_map(fn ($r) => array_map(fn ($k) => (string) ($r[$k] ?? ''), $keys), $rows), 'upsert');
    }

    /** يرسل المتوفر في موقع المتجر (بعد حجوزات الطلبات المفتوحة) لكل صنف له SKU. يرجّع عدد الأصناف */
    public function pushStock(StoreIntegration $integration): int
    {
        if (! $integration->connected() || ! $integration->sync_stock) {
            return 0;
        }
        $products = Product::where('establishment_id', $integration->establishment_id)->where('is_active', true)
            ->where('has_variants', false)->where('type', 'stock')->whereNotNull('sku')->where('sku', '!=', '')->get(['id', 'sku']);
        if ($products->isEmpty()) {
            return 0;
        }
        $avail = $integration->store->stockAvailable($products->pluck('id')->all()); // حسب مصدر مخزون المتجر
        $items = $products->map(fn ($p) => ['sku' => $p->sku, 'quantity' => max(0, (float) ($avail[$p->id] ?? 0))])->values()->all();

        try {
            $this->ensureFresh($integration);
            $this->provider($integration->provider)->pushStock($integration, $items);
        } catch (Throwable $e) {
            $this->fail($integration, 'تعذّر إرسال المخزون: '.Str::limit($e->getMessage(), 300), status: 'error');
            throw $e;
        }
        $integration->forceFill(['last_stock_sync_at' => now(), 'status' => 'connected'])->save();

        return count($items);
    }

    private function fail(StoreIntegration $integration, string $message, ?string $status = null): void
    {
        $integration->forceFill(['last_error' => Str::limit($message, 490)] + ($status ? ['status' => $status] : []))->save();
    }
}
