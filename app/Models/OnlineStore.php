<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Services\Reservations;
use App\Support\StoreDomain;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

/** متجر إلكتروني لفرع: كتالوج عام بالرابط /s/{slug}، والطلبات تتجهز من موقعه أو من مواقع مصدر مخزونه */
class OnlineStore extends Model
{
    use HasPublicId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean', 'pickup' => 'boolean', 'delivery' => 'boolean',
            'delivery_fee' => 'decimal:2', 'free_delivery_over' => 'decimal:2', 'min_order' => 'decimal:2',
            'design' => 'array', 'require_login' => 'boolean', 'customer_cancel_items' => 'boolean', 'customer_cancel_order' => 'boolean', 'customer_notes' => 'boolean', 'stock_excluded' => 'array', 'addons' => 'array', 'own_delivery' => 'boolean', 'payment_settings' => 'encrypted:array',
            'payments_requested_at' => 'datetime', 'payments_reviewed_at' => 'datetime',
        ];
    }

    /** سجل طلبات اعتماد الدفع الإلكتروني وقرارات المنصة (TAS-2774) */
    public function paymentReviews(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(StorePaymentReview::class);
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /** مصدر المخزون: ما يُعرض للعميل ويُحجز ويُخصم منه */
    public const STOCK_SOURCES = [
        'location' => 'موقع التجهيز فقط',
        'branch' => 'كل مواقع الفرع',
        'all' => 'كل الفروع',
    ];

    /** مواقع المخزون حسب المصدر، وموقع المتجر أولًا (يُفضَّل حين يغطي الطلب). مراكز الصيانة والمواقع المستثناة لا تدخل */
    public function stockLocationIds(): array
    {
        $source = $this->stock_source ?? 'location';
        if ($source === 'location') {
            return [(int) $this->location_id];
        }
        $others = Location::query()->where('is_active', true)->where('type', '!=', 'service_center')
            ->when($source === 'branch', fn ($q) => $q->where('branch_id', $this->branch_id))
            ->when($source === 'all', fn ($q) => $q->whereIn('branch_id', Branch::where('establishment_id', $this->establishment_id)->where('is_active', true)->select('id')))
            ->whereNotIn('id', array_map('intval', $this->stock_excluded ?? []))
            ->orderBy('branch_id')->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();

        return array_values(array_unique([(int) $this->location_id, ...$others]));
    }

    /** المتاح لكل موقع: [location_id => [product_id => available]] (الرصيد − المحجوز لغير الطلب المستثنى) */
    public function stockByLocation(array $productIds, ?int $exceptOrderId = null, ?array $locationIds = null): array
    {
        $out = [];
        foreach ($locationIds ?? $this->stockLocationIds() as $loc) {
            $out[$loc] = array_map(fn ($r) => $r['available'], Reservations::available($loc, $productIds, null, $exceptOrderId));
        }

        return $out;
    }

    /** المتاح في المصدر كله: مجموع المواقع */
    public function stockAvailable(array $productIds, ?int $exceptOrderId = null): array
    {
        $sum = array_fill_keys($productIds, 0.0);
        foreach ($this->stockByLocation($productIds, $exceptOrderId) as $avail) {
            foreach ($avail as $id => $qty) {
                $sum[$id] = round($sum[$id] + $qty, 3);
            }
        }

        return $sum;
    }

    /**
     * فروع الاستلام: فروع مواقع مصدر المخزون، بلا الفروع المخفية عن العميل (فرع المتجر يبقى دائمًا)،
     * والمتاح لكل صنف في كل فرع — [branch_id => [product_id => qty]]، وفرع المتجر أولًا.
     */
    public function pickupStock(array $productIds, ?int $exceptOrderId = null): array
    {
        $ids = $this->stockLocationIds();
        $branchOf = Location::whereIn('id', $ids)->pluck('branch_id', 'id');
        $hidden = array_diff($this->designed()['hidden_branches'], [(int) $this->branch_id]);
        $out = [];
        foreach ($this->stockByLocation($productIds, $exceptOrderId, $ids) as $loc => $avail) {
            $branch = (int) ($branchOf[$loc] ?? 0);
            if (! $branch || in_array($branch, $hidden, true)) {
                continue;
            }
            $out[$branch] ??= array_fill_keys($productIds, 0.0);
            foreach ($avail as $pid => $qty) {
                $out[$branch][$pid] = round($out[$branch][$pid] + max(0, $qty), 3);
            }
        }

        return $out;
    }

    /** فروع الاستلام للعرض: الاسم والمدينة ورابط الاتجاهات والمتاح من كل صنف */
    public function pickupBranches(array $productIds): array
    {
        $stock = $this->pickupStock($productIds);
        $branches = Branch::whereIn('id', array_keys($stock))->where('is_active', true)->get(['id', 'establishment_id', 'name', 'map_url', 'address'])->keyBy('id');

        // الفرع بلا عنوان خاص يأخذ عنوان المنشأة، وهذا يصح لفرع المتجر فقط (وإلا تظهر مدينة غيره واتجاهات خاطئة)
        return collect(array_keys($stock))->filter(fn ($id) => $branches->has($id))->map(function ($id) use ($branches, $stock) {
            $b = $branches[$id];
            $own = $b->hasOwnAddress() || $id === (int) $this->branch_id;

            $addr = $own ? $b->sellerAddress() : [];

            return ['id' => $id, 'name' => $b->name, 'city' => $addr['city'] ?? null,
                'address' => Branch::addressLine(array_intersect_key($addr, array_flip(['building_number', 'street', 'district', 'city']))) ?: null,
                'map' => $own ? $b->directionsUrl() : $b->map_url, 'store' => $id === (int) $this->branch_id, 'qty' => (object) $stock[$id]];
        })->values()->all();
    }

    /**
     * فروع المنشأة الظاهرة للعملاء (TAS-2777)، فرع المتجر أولًا: {id,name,address,phone,map,lat,lng,store}.
     * الفرع بلا عنوان خاص لا يأخذ عنوان المنشأة إلا فرع المتجر (كما في pickupBranches).
     */
    public function locations(): array
    {
        $hidden = array_diff($this->designed()['hidden_branches'], [(int) $this->branch_id]);

        return Branch::with('establishment')->where('establishment_id', $this->establishment_id)->where('is_active', true)->whereNotIn('id', $hidden ?: [0])
            ->get(['id', 'establishment_id', 'name', 'phone', 'map_url', 'address', 'lat', 'lng'])
            ->sortBy(fn (Branch $b) => [$b->id === (int) $this->branch_id ? 0 : 1, $b->name])->values()
            ->map(function (Branch $b) {
                $own = $b->hasOwnAddress() || $b->id === (int) $this->branch_id;
                $addr = $own ? $b->sellerAddress() : [];

                return ['id' => $b->id, 'name' => $b->name, 'address' => Branch::addressLine(array_intersect_key($addr, array_flip(['building_number', 'street', 'district', 'city']))) ?: null,
                    'city' => $addr['city'] ?? null, 'phone' => $b->phone, 'map' => $own ? $b->directionsUrl() : $b->map_url,
                    'lat' => $b->lat, 'lng' => $b->lng, 'store' => $b->id === (int) $this->branch_id];
            })->all();
    }

    public function pooledStock(): bool
    {
        return ($this->stock_source ?? 'location') !== 'location';
    }

    public function orders(): HasMany
    {
        return $this->hasMany(OnlineOrder::class);
    }

    public function zones(): HasMany
    {
        return $this->hasMany(OnlineStoreZone::class)->orderBy('sort')->orderBy('name');
    }

    public function activeZones(): HasMany
    {
        return $this->zones()->where('is_active', true);
    }

    public function shippingCarriers(): HasMany
    {
        return $this->hasMany(ShippingCarrier::class)->orderBy('sort')->orderBy('id');
    }

    /** شركات الشحن المتاحة للعميل: إضافة الشحن مفعّلة والتوصيل مفعّل */
    public function carriers(): \Illuminate\Support\Collection
    {
        if (! $this->delivery || ! \App\Support\Addons::storeOn($this, 'store_shipping')) {
            return collect();
        }

        return once(fn () => $this->shippingCarriers()->where('is_active', true)->get()->each->setRelation('store', $this));
    }

    /** التوصيل بمندوب المتجر (مناطقه ورسومه): مفعّل، أو لا توجد شركة شحن بديلة */
    public function ownDelivery(): bool
    {
        return $this->delivery && ($this->own_delivery || $this->carriers()->isEmpty());
    }

    public function carrierFor(mixed $id): ShippingCarrier
    {
        return $this->carriers()->firstWhere('id', (int) $id)
            ?? throw ValidationException::withMessages(['carrier_id' => __('شركة الشحن غير متاحة — اختر غيرها.')]);
    }

    /** رسوم التوصيل لطلب بقيمة أصناف معيّنة (مجاني فوق حد) — بشروط المنطقة لو مختارة */
    public function deliveryFeeFor(float $subtotal, ?OnlineStoreZone $zone = null): float
    {
        $free = $zone ? $zone->freeOver() : ($this->free_delivery_over !== null ? (float) $this->free_delivery_over : null);
        if ($free !== null && $subtotal >= $free) {
            return 0.0;
        }

        return (float) ($zone ? $zone->fee : $this->delivery_fee);
    }

    /** أقل قيمة طلب (المنطقة ممكن ترفعها) */
    public function minOrderFor(?OnlineStoreZone $zone = null): float
    {
        return $zone ? $zone->minOrder() : (float) $this->min_order;
    }

    /** منطقة مفعّلة من هذا المتجر، وإلزامية للتوصيل لو المتجر له مناطق */
    public function zoneFor(string $fulfilment, mixed $zoneId): ?OnlineStoreZone
    {
        if ($fulfilment !== 'delivery') {
            return null;
        }
        $zones = $this->relationLoaded('activeZones') ? $this->activeZones : $this->activeZones()->get();
        if ($zones->isEmpty()) {
            return null;
        }
        $zone = $zones->firstWhere('id', (int) $zoneId);
        if (! $zone) {
            throw ValidationException::withMessages(['zone_id' => $zoneId ? __('التوصيل لهذه المنطقة متوقف — اختر منطقة أخرى.') : __('اختر منطقة التوصيل.')]);
        }

        return $zone->setRelation('store', $this);
    }

    /** أقسام الرئيسية بالترتيب الافتراضي، والعنوان الافتراضي لكل قسم (التاجر يرتبها ويخفيها ويغيّر عناوينها) */
    public const SECTIONS = [
        'announcement' => 'شريط الإعلان',
        'banners' => 'البنرات',
        'categories' => 'تسوّق حسب التصنيف',
        'featured' => 'أصناف مميزة',
        'best' => 'الأكثر مبيعًا',
        'new' => 'وصل حديثًا',
        'all' => 'كل الأصناف',
    ];

    public const MAX_BANNERS = 5;

    public const MAX_FEATURED = 12;

    /** التصميم بعد التطبيع: كل الأقسام بالترتيب المحفوظ (الجديدة في آخره) وقيمها */
    public function designed(): array
    {
        $d = (array) ($this->design ?? []);
        $saved = collect($d['sections'] ?? [])->filter(fn ($s) => isset(self::SECTIONS[$s['key'] ?? '']))->keyBy('key');
        $order = $saved->keys()->merge(array_keys(self::SECTIONS))->unique()->values();

        return [
            'sections' => $order->map(fn ($k) => [
                'key' => $k,
                'on' => (bool) ($saved[$k]['on'] ?? ! in_array($k, ['announcement', 'featured'], true)),
                'title' => filled($saved[$k]['title'] ?? null) ? $saved[$k]['title'] : __(self::SECTIONS[$k]),
                'default_title' => __(self::SECTIONS[$k]),
            ])->all(),
            'announcement' => ['text' => $d['announcement']['text'] ?? null, 'link' => $d['announcement']['link'] ?? null],
            'banners' => array_values(array_filter($d['banners'] ?? [], fn ($b) => filled($b['image'] ?? null))),
            'featured' => array_values(array_map('intval', $d['featured'] ?? [])),
            'hidden_branches' => array_values(array_map('intval', $d['hidden_branches'] ?? [])), // لا تظهر في «التوفر في الفروع»
        ];
    }

    /** رابط صورة بنر (من القرص، عبر نطاق المتجر) */
    public function bannerUrl(string $path): string
    {
        return StoreDomain::route('store.banner', [$this->slug, basename($path)]);
    }

    /** اسم المتجر للعميل: العلامة التجارية للمنشأة إن وُجدت (بلا اسم المنشأة)، وإلا اسم المتجر — طلب حسن 30/11 */
    public function title(): string
    {
        $est = $this->establishment;

        return $est && filled($est->brand_name) ? $est->displayBrand() : $this->name;
    }

    public function url(): string
    {
        return StoreDomain::route('store.show', $this->slug);
    }
}
