<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Payments\Bnpl;
use App\Platform\PosControls;
use App\Services\BranchesPage;
use App\Services\MenuOrdering;
use App\Services\OnlineOrderService;
use App\Services\Reservations;
use App\Services\StoreApproval;
use App\Services\StoreLook;
use App\Services\StorePageBlocks;
use App\Services\StorePayments;
use App\Services\StorePopups;
use App\Services\StoreThemes;
use App\Support\Addons;
use App\Support\FulfilmentWays;
use App\Support\SalesPolicy;
use App\Support\SocialBrand;
use App\Support\StoreDomain;
use App\Support\StoreIcons;
use App\Support\StoreMarks;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** متجر إلكتروني لفرع: كتالوج عام بالرابط /s/{slug}، والطلبات تتجهز من موقعه أو من مواقع مصدر مخزونه */
class OnlineStore extends Model
{
    use HasPublicId;

    protected $guarded = ['id'];

    /** رموز الوصول لأدوات التسويق لا تخرج في أي تحويل إلى JSON (TAS-4162) */
    protected $hidden = ['marketing_secrets'];

    private ?Collection $navPagesCache = null;

    protected static function booted(): void
    {
        // متجر جديد لمنشأة موثّقة يبدأ بالدفع بمدى والبطاقات وApple Pay مفعّلًا (TAS-3772)
        static::created(fn (self $store) => StoreApproval::autoEnableStore($store));
        // المتجر على فرع يجعل «المتجر الإلكتروني» من قنوات الفرع (TAS-3866)، أيًّا كان من أنشأه أو نقله
        static::saved(function (self $store) {
            if ($store->wasRecentlyCreated || $store->wasChanged('payments_status')) {
                \App\Services\StorePayments::forgetWallet($store->establishment_id); // رابط المحفظة في القائمة الجانبية
            }
            if ($store->payment_only || $store->gym_portal || ! ($store->wasRecentlyCreated || $store->wasChanged(['branch_id', 'payment_only']))) {
                return;
            }
            $branch = $store->branch;
            if ($branch && ! $branch->hasChannel('store')) {
                $branch->update(['channels' => [...$branch->salesChannels(), 'store']]);
            }
        });
        // تعديل التصميم الحي من أي مكان يُنسخ إلى الثيم المنشور (TAS-3757)، فلا يضيع بالنشر القادم من المحرر
        static::updated(function (self $store) {
            if ($store->wasChanged('design')) {
                $before = $store->getOriginal('design');
                StoreThemes::mirror($store, is_array($before) ? $before : (array) json_decode((string) $before, true), (array) ($store->design ?? []));
            }
        });
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean', 'maintenance' => 'boolean', 'maintenance_page' => 'array', 'pickup' => 'boolean', 'delivery' => 'boolean',
            'delivery_fee' => 'decimal:2', 'free_delivery_over' => 'decimal:2', 'min_order' => 'decimal:2',
            'design' => 'array', 'tracking' => 'array', 'compare_settings' => 'array', 'require_login' => 'boolean', 'customer_cancel_items' => 'boolean', 'customer_cancel_order' => 'boolean', 'customer_notes' => 'boolean', 'stock_excluded' => 'array', 'addons' => 'array', 'cart_recovery' => 'array', 'order_updates' => 'array', 'reviews' => 'array', 'own_delivery' => 'boolean', 'payment_only' => 'boolean', 'gym_portal' => 'boolean', 'payment_settings' => 'encrypted:array', 'marketing_secrets' => 'encrypted:array',
            'payments_requested_at' => 'datetime', 'payments_reviewed_at' => 'datetime',
        ];
    }

    /** سجل طلبات اعتماد الدفع الإلكتروني وقرارات المنصة (TAS-2774) */
    public function paymentReviews(): HasMany
    {
        return $this->hasMany(StorePaymentReview::class);
    }

    /** صفحات يكتبها التاجر (TAS-2785) */
    /** الروابط المختصرة والإنفاق الإعلاني لأدوات التسويق (TAS-4162) */
    public function shortLinks(): HasMany
    {
        return $this->hasMany(StoreShortLink::class);
    }

    public function adSpends(): HasMany
    {
        return $this->hasMany(StoreAdSpend::class);
    }

    public function pages(): HasMany
    {
        return $this->hasMany(StorePage::class)->orderBy('sort')->orderBy('id');
    }

    /** متاجر التاجر الحقيقية: بلا حساب الدفع الداخلي (TAS-3233) ولا بوابة مشتركي النادي (TAS-3618) */
    public function scopeShops($query)
    {
        return $query->where('payment_only', false)->where('gym_portal', false);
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

    /** متى تُحجز كمية الطلب (والمنصة تستطيع تثبيته لكل المتاجر وإخفاءه عن التاجر: platform_settings.online_reserve.lock) */
    public const RESERVE_ON = [
        'order' => 'عند وصول الطلب',
        'accept' => 'عند قبول الطلب',
    ];

    /** ما ثبّتته المنصة لكل المتاجر (null = يختار التاجر) */
    public static function reserveLock(): ?string
    {
        $lock = PlatformSetting::get('online_reserve')['lock'] ?? null;

        return isset(self::RESERVE_ON[$lock]) ? $lock : null;
    }

    /** ما ثبّتته المنصة لمتاجر منشأة بعينها (ضوابط المنشأة) أو لكل المتاجر — null = يختار التاجر */
    public static function reserveLockFor(?Establishment $est): ?string
    {
        return PosControls::lock($est, 'online_reserve')['value'] ?? self::reserveLock();
    }

    /** وقت الحجز الفعلي لهذا المتجر */
    public function reserveOn(): string
    {
        return self::reserveLockFor($this->establishment) ?? (isset(self::RESERVE_ON[$this->reserve_on]) ? $this->reserve_on : 'order');
    }

    /** مصدر المخزون: ما يُعرض للعميل ويُحجز ويُخصم منه */
    /** حالة المتجر للعملاء (TAS-2920): مفتوح، أو مغلق مؤقتًا (يُعرض ولا يُطلب منه)، أو صيانة (صفحة الصيانة فقط) */
    public const STATES = ['open' => 'مفتوح', 'closed' => 'مغلق مؤقتًا', 'maintenance' => 'صيانة'];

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
            // فرع موقع التجهيز: هو فرع المتجر، إلا المتجر الإلكتروني بلا مقر فيُجهَّز من محل (TAS-3866)
            ->when($source === 'branch', fn ($q) => $q->where('branch_id', Location::whereKey($this->location_id)->value('branch_id') ?? $this->branch_id))
            ->when($source === 'all', fn ($q) => $q->whereIn('branch_id', Branch::where('establishment_id', $this->establishment_id)->where('is_active', true)->select('id')))
            ->whereNotIn('id', array_map('intval', $this->stock_excluded ?? []))
            ->orderBy('branch_id')->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();

        return array_values(array_unique([(int) $this->location_id, ...$others]));
    }

    /**
     * أصناف المتجر التي تظهر «نفدت الكمية» لأن رصيدها في مواقع أخرى (TAS-3771): بمصدر «موقع التجهيز فقط»،
     * لا رصيد لها في موقع التجهيز ولها رصيد في موقع بيع نشط آخر للمنشأة. 0 بأي مصدر آخر.
     */
    public function stockElsewhereCount(): int
    {
        if (($this->stock_source ?? 'location') !== 'location') {
            return 0;
        }
        $loc = (int) $this->location_id;
        $here = DB::table('stock_levels')->where('location_id', $loc)->where('quantity', '>', 0)->select('product_id');

        return DB::table('stock_levels')
            ->join('locations', 'locations.id', '=', 'stock_levels.location_id')
            ->where('stock_levels.location_id', '!=', $loc)->where('stock_levels.quantity', '>', 0)
            ->where('locations.is_active', true)->where('locations.type', '!=', 'service_center')
            ->whereIn('locations.branch_id', Branch::where('establishment_id', $this->establishment_id)->where('is_active', true)->select('id'))
            ->whereIn('stock_levels.product_id', OnlineOrderService::catalogQuery($this)->where('type', 'stock')->select('id'))
            ->whereNotIn('stock_levels.product_id', $here)
            ->distinct()->count('stock_levels.product_id');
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
        $hidden = [...$hidden, ...self::cloudBranchIds($branchOf->all())]; // الفرع السحابي لا استلام منه (TAS-2866)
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

    /** الفروع السحابية (بلا محل) من قائمة الفروع */
    private static function cloudBranchIds(array $branchIds): array
    {
        return $branchIds ? Branch::whereIn('id', array_unique($branchIds))->where('site_type', 'cloud')->pluck('id')->map(fn ($id) => (int) $id)->all() : [];
    }

    /**
     * هل يُعرض «الاستلام من الفرع» (TAS-2866): مفعّل في المتجر ولفرع من فروع مصدر المخزون محل فعلي ظاهر للعميل.
     * المتجر على فرع سحابي بمخزون موقعه فقط لا استلام فيه.
     */
    public function offersPickup(): bool
    {
        if (! $this->pickup) {
            return false;
        }
        if (! $this->branch?->isCloud()) {
            return true;
        }
        $hidden = $this->designed()['hidden_branches'];
        $branches = Location::whereIn('id', $this->stockLocationIds())->pluck('branch_id')->map(fn ($id) => (int) $id)->unique()->diff($hidden);

        return Branch::whereIn('id', $branches->all() ?: [0])->where('site_type', '!=', 'cloud')->where('is_active', true)->exists();
    }

    /** شعار نقطة استلام فرع المتجر (TAS-3776)، وnull = أيقونة متجر */
    public function pickupLogo(): ?string
    {
        return MenuOrdering::pointLogo($this->branch);
    }

    /** فروع الاستلام للعرض: الاسم والمدينة ورابط الاتجاهات والمتاح من كل صنف */
    public function pickupBranches(array $productIds): array
    {
        $stock = $this->pickupStock($productIds);
        $branches = Branch::whereIn('id', array_keys($stock))->where('is_active', true)->get(['id', 'establishment_id', 'name', 'map_url', 'address', 'menu_ordering'])->keyBy('id');

        // الفرع بلا عنوان خاص يأخذ عنوان المنشأة، وهذا يصح لفرع المتجر فقط (وإلا تظهر مدينة غيره واتجاهات خاطئة)
        return collect(array_keys($stock))->filter(fn ($id) => $branches->has($id))->map(function ($id) use ($branches, $stock) {
            $b = $branches[$id];
            $own = $b->hasOwnAddress() || $id === (int) $this->branch_id;

            $addr = $own ? $b->sellerAddress() : [];

            return ['id' => $id, 'name' => $b->name, 'city' => $addr['city'] ?? null,
                'address' => Branch::addressLine(array_intersect_key($addr, array_flip(['building_number', 'street', 'district', 'city']))) ?: null,
                'map' => $own ? $b->directionsUrl() : $b->map_url, 'store' => $id === (int) $this->branch_id, 'qty' => (object) $stock[$id],
                'logo' => MenuOrdering::pointLogo($b)]; // شعار نقطة الاستلام (TAS-3776)
        })->values()->all();
    }

    /**
     * فروع المنشأة الظاهرة للعملاء (TAS-2777)، فرع المتجر أولًا: {id,name,address,phone,map,lat,lng,store}.
     * الفرع بلا عنوان خاص لا يأخذ عنوان المنشأة إلا فرع المتجر (كما في pickupBranches)، والفرع السحابي لا يظهر.
     */
    /**
     * صفحة «مواقع الفروع» وروابطها (طلب حسن 02/12، #72): المتجر السحابي لا يعرضها، إلا إن كان يتيح الاستلام من فرع له محل
     * (فيحتاج العميل موقعه).
     */
    public function showsBranches(): bool
    {
        // السحابي: فروع الاستلام الفعلية، أو نقاط استلام فرعه (TAS-3771)
        return ! $this->branch?->isCloud() || ($this->offersPickup() && $this->locations() !== []) || MenuOrdering::points($this->branch) !== [];
    }

    public function locations(): array
    {
        // جمع الفروع مشترك مع صفحة الفروع العامة (TAS-3204)
        return BranchesPage::locations($this->establishment, $this->designed()['hidden_branches'], $this->designed()['branches_page']['wa_text'], $this->title(), $this->branch_id ? (int) $this->branch_id : null);
    }

    /** الرسالة الجاهزة الافتراضية لزر واتساب الفرع */
    public const BRANCH_WA_TEXT = 'مرحبًا، أتواصل معكم من {store} بخصوص {branch}';

    /** عرض صفحة الفروع: خريطة وقائمة (افتراضي)، أو قائمة فقط، أو خريطة فقط */
    public const BRANCH_VIEWS = ['both' => 'خريطة وقائمة', 'list' => 'قائمة فقط', 'map' => 'خريطة فقط'];

    public static function branchesPageDesign(array $d): array
    {
        $text = trim((string) ($d['wa_text'] ?? ''));

        return ['view' => isset(self::BRANCH_VIEWS[$d['view'] ?? '']) ? $d['view'] : 'both', 'wa_text' => $text !== '' ? mb_substr($text, 0, 300) : null];
    }

    /** رقم واتساب بصيغة wa.me: 05XXXXXXXX ← 9665XXXXXXXX، والرقم الدولي كما هو بلا رموز */
    public static function waNumber(?string $raw): ?string
    {
        $d = preg_replace('/\D/', '', (string) $raw);
        if ($d === '') {
            return null;
        }
        if (str_starts_with($d, '00')) {
            $d = substr($d, 2);
        } elseif (str_starts_with($d, '05') && strlen($d) === 10) {
            $d = '966'.substr($d, 1);
        } elseif (str_starts_with($d, '5') && strlen($d) === 9) {
            $d = '966'.$d;
        }

        return strlen($d) >= 8 && strlen($d) <= 15 ? $d : null;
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

    /** مناطق يوصلها مندوب المتجر برسومها: للاختيار في إتمام الطلب ورسوم التوصيل */
    public function activeZones(): HasMany
    {
        return $this->zones()->where('is_active', true)->where('own_delivery', true);
    }

    /** كل المناطق المفعّلة، ومنها مناطق شركات الشحن وحدها (TAS-3723): لتقييد الشركات بمدنها */
    public function shippingZones(): HasMany
    {
        return $this->zones()->where('is_active', true);
    }

    public function shippingCarriers(): HasMany
    {
        return $this->hasMany(ShippingCarrier::class)->orderBy('sort')->orderBy('id');
    }

    /** شركات الشحن المتاحة للعميل: إضافة الشحن مفعّلة والتوصيل مفعّل */
    public function carriers(): Collection
    {
        if (! $this->delivery || ! Addons::storeOn($this, 'store_shipping')) {
            return collect();
        }

        // ما أوقفته المنصة لا يظهر للعميل (TAS-2858)
        return once(fn () => $this->shippingCarriers()->where('is_active', true)->get()->reject->platformStopped()->values()->each->setRelation('store', $this));
    }

    /** التوصيل بمندوب المتجر (مناطقه ورسومه): مفعّل، أو لا توجد شركة شحن بديلة */
    public function ownDelivery(): bool
    {
        // ومناطق المتجر كلها لشركات الشحن وحدها (TAS-3723): لا مندوب
        return $this->delivery && ($this->own_delivery || $this->carriers()->isEmpty())
            && ! (($zones = $this->relationLoaded('shippingZones') ? $this->shippingZones : $this->shippingZones()->get())->isNotEmpty() && ! $zones->contains('own_delivery', true));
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

    /**
     * حد الشحن المجاني لشارة البطاقة (TAS-2841): المنتج الذي يبلغ سعره الحد يُشحن مجانًا لكل المناطق.
     * null = لا شحن مجاني مضمون (لا توصيل، أو شركات شحن بأسعارها، أو منطقة بلا حد).
     */
    public function freeShippingOver(): ?float
    {
        if (! $this->ownDelivery()) {
            return null;
        }
        $zones = $this->activeZones;
        if ($zones->isEmpty()) {
            return (float) $this->delivery_fee <= 0 ? 0.0 : ($this->free_delivery_over !== null ? (float) $this->free_delivery_over : null);
        }
        $limits = $zones->map(fn (OnlineStoreZone $z) => (float) $z->fee <= 0 ? 0.0 : $z->setRelation('store', $this)->freeOver());

        return $limits->contains(null) ? null : (float) $limits->max();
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
        'promos' => 'البنرات الإعلانية',
        'categories' => 'تسوّق حسب التصنيف',
        'featured' => 'أصناف مميزة',
        'best' => 'الأكثر مبيعًا',
        'new' => 'وصل حديثًا',
        'all' => 'كل الأصناف',
        'payments' => 'طرق دفع متعددة وآمنة', // شعارات طرق الدفع المفعّلة (TAS-2976)، مطفأ افتراضيًا
        'steps' => 'كيف نعمل؟', // خطوات العمل في خط زمني (TAS-3301)، مطفأ افتراضيًا
    ];

    /** الأقسام المطفأة حتى يظهرها التاجر */
    public const SECTIONS_OFF = ['announcement', 'featured', 'payments', 'steps'];

    public const MAX_BANNERS = 5;

    /** مقاس البنر وشكله (TAS-2802): الارتفاع لكل شاشة، و«auto» = النسبة القديمة (16:9 للجوال و21:8 لسطح المكتب) */
    /** «تلقائي» يعرض البنر بنسبة صورته نفسها، فلا قص ولا فراغ (TAS-3765)، والباقي ارتفاع ثابت يملؤه البنر */
    public const HERO_SIZES = ['auto' => 'تلقائي (بنسبة الصورة، بلا قص ولا فراغ)', 'sm' => 'صغير', 'md' => 'متوسط', 'lg' => 'كبير', 'full' => 'ملء الشاشة', 'custom' => 'ارتفاع مخصص'];

    /** الارتفاع بالبكسل لكل مقاس [جوال، سطح مكتب] */
    public const HERO_HEIGHTS = ['sm' => [160, 260], 'md' => [220, 380], 'lg' => [300, 520]];

    public const HERO_LIMITS = ['mobile' => [100, 800], 'desktop' => [120, 1000]];

    public const HERO_FITS = ['cover' => 'ملء مع قص', 'contain' => 'الصورة كاملة بخلفية'];

    public const HERO_POSITIONS = ['top' => 'أعلى الصورة', 'center' => 'وسط الصورة', 'bottom' => 'أسفل الصورة'];

    public const HERO_RADII = ['none' => 'بلا استدارة', 'sm' => 'خفيفة', 'md' => 'متوسطة', 'lg' => 'كبيرة'];

    public const HERO_WIDTHS = ['content' => 'بعرض المحتوى', 'full' => 'بعرض الشاشة'];

    /** نقاط السلايدر وأسهمه (TAS-3771): فوق الصورة، أو تحت البنر، أو مخفية */
    public const HERO_DOTS = ['over' => 'فوق الصورة', 'below' => 'تحت البنر', 'none' => 'مخفية'];

    public const HERO_ARROWS = ['none' => 'مخفية', 'over' => 'على جانبي الصورة', 'below' => 'تحت البنر'];

    /** مدة التبديل التلقائي بالثواني، و0 = بلا تبديل تلقائي */
    public const HERO_INTERVALS = [0, 3, 4, 5, 6, 8, 10, 15];

    /** أشرطة الإعلان (TAS-2802): حتى ثلاثة، تتناوب أو تظهر كلها بالترتيب */
    public const MAX_ANNOUNCEMENTS = 3;

    public const ANNOUNCE_MODES = ['rotate' => 'تتناوب في مكان واحد', 'stack' => 'تظهر كلها بالترتيب'];

    /** صف الأقسام بالصور (TAS-2785): الشكل والحجم */
    /** شكل صورة القسم (TAS-3764): مقاس القص 480×480، والمستطيل الأفقي 720×480 (نسبة 3:2) */
    public const CAT_SHAPES = ['circle' => 'دائرة', 'rounded' => 'مربع بحواف مستديرة', 'square' => 'مربع', 'wide' => 'مستطيل'];

    public const CAT_CROP = ['circle' => '480x480', 'rounded' => '480x480', 'square' => '480x480', 'wide' => '720x480'];

    /** «بطاقات بالاسم فوق الصورة» بطاقة 4:3 تملأها الصورة من الحافة للحافة بعرض كبير (TAS-3771): قص 960×720 بدل المربع الصغير */
    public const CAT_CROP_OVERLAY = '960x720';

    public static function catCrop(string $shape, string $layout): string
    {
        return $layout === 'overlay' ? self::CAT_CROP_OVERLAY : self::CAT_CROP[$shape] ?? self::CAT_CROP['circle'];
    }

    public const CAT_SIZES = ['sm' => 'صغير', 'md' => 'متوسط', 'lg' => 'كبير'];

    /** امتلاء صورة القسم (TAS-2922): تملأ الشكل كله (قص الأطراف)، أو تظهر كاملة بهامش (صور المنتجات المفرّغة) */
    public const CAT_FITS = ['cover' => 'تملأ الشكل كله', 'contain' => 'كاملة بهامش'];

    /** قوالب قسم «الأقسام» في الرئيسية (TAS-2788): صف يمرّ، وشبكة بطاقات، وبطاقات بالاسم فوق الصورة، وشرائح */
    /** محاذاة قسم «الأقسام» (#76): العنوان والبطاقات في البداية أو في الوسط */
    public const CAT_ALIGN = ['start' => 'في البداية', 'center' => 'في الوسط'];

    public const CAT_LAYOUTS = ['row' => 'صف يمرّ أفقيًا', 'grid' => 'شبكة بطاقات', 'overlay' => 'بطاقات بالاسم فوق الصورة', 'chips' => 'شرائح مختصرة'];

    /** لون خلفية بطاقة القسم: بلا لون، وهادئ، ولون الهوية، ولون يختاره التاجر */
    public const CAT_TONES = ['plain' => 'أبيض (السطح)', 'soft' => 'رمادي هادئ', 'brand' => 'لون الهوية', 'custom' => 'لون أختاره', 'none' => 'بلا إطار ولا خلفية'];

    /** مكان زر «الأقسام» في رأس المتجر (#81) */
    public const CAT_NAV = ['start' => 'بجانب الشعار', 'end' => 'في الطرف بجانب البحث', 'hidden' => 'مخفي'];

    /** التنقل بين الأقسام على الشاشات الواسعة (TAS-2756): زر بقائمة منسدلة، أو شريط تحت الرأس يجمع الزائد في «المزيد»، أو قائمة جانبية في صفحات المنتجات */
    public const CAT_MENUS = ['button' => 'زر «الأقسام» بقائمة منسدلة', 'bar' => 'شريط أقسام تحت الرأس', 'sidebar' => 'قائمة جانبية في صفحة الأقسام والبحث'];

    /** صفحة الأقسام والبحث (TAS-2756): الترتيب الافتراضي، وعدد الأعمدة، وعدد المنتجات في الصفحة */
    public const LIST_SORTS = ['name' => 'الاسم', 'new' => 'الأحدث', 'best' => 'الأكثر مبيعًا', 'price_asc' => 'السعر: من الأقل', 'price_desc' => 'السعر: من الأعلى'];

    /** بطاقات الصف على الشاشات الواسعة، وعلى الجوال (TAS-2935: من بطاقة واحدة) */
    public const LIST_COLS = [1, 2, 3, 4, 5, 6];

    public const LIST_COLS_MOBILE = [1, 2, 3];

    /** البطاقة الواحدة في الصف: أقصى عرض، والصورة فوق النص أو بجانبه */
    public const ONE_WIDTHS = ['sm' => 'عرض صغير', 'md' => 'عرض متوسط', 'lg' => 'عرض كبير', 'full' => 'بعرض الصفحة'];

    public const ONE_WIDTH_PX = ['sm' => 480, 'md' => 720, 'lg' => 960, 'full' => null];

    public const ONE_LAYOUTS = ['stack' => 'الصورة فوق النص', 'side' => 'الصورة بجانب النص'];

    public const LIST_PER_PAGE = [12, 24, 36, 48];

    /** الفلاتر التي يظهرها التاجر في صفحة الأقسام والبحث */
    public const LIST_FILTERS = ['price' => 'السعر', 'brand' => 'الماركة', 'stock' => 'التوفر', 'options' => 'خيارات المنتج (اللون، المقاس…)', 'rating' => 'التقييم', 'cats' => 'الأقسام (مع حقل بحث)'];

    /** حدود فلتر التقييم (TAS-2841): 5 نجوم، ثم «4 فأكثر»… */
    public const RATING_STEPS = [5, 4, 3, 2];

    /** مصمم بطاقة المنتج (TAS-2841): ما يظهر فيها وشكلها */
    public const CARD_SHOW = ['rating' => 'التقييم بالنجوم', 'rating_count' => 'عدد التقييمات', 'sold' => 'عدد المبيعات «تم شراؤه N مرة»', 'free_ship' => 'شارة الشحن المجاني', 'from' => '«يبدأ من» للمنتج متعدد الخيارات',
        'badge_new' => 'شارة «جديد»', 'badge_sale' => 'شارة الخصم', 'badge_limited' => '«خصم لفترة محدودة» للعروض التي لها تاريخ انتهاء', 'badge_out' => 'شارة «نفدت الكمية»', 'fav' => 'زر المفضلة على الصورة', 'hover' => 'صورة ثانية عند المرور', 'swatches' => 'الخيارات على البطاقة (الألوان والمقاسات)'];

    public const CARD_SHOW_OFF = ['sold'];

    /** أقل عدد مبيعات يظهر في البطاقة */
    public const CARD_SOLD_MIN = [1, 5, 10, 25, 50, 100];

    /** موضع زر السلة: تحت السعر بعرض البطاقة، أو على أسفل الصورة بعرضها، أو أيقونة بجانب السعر */
    public const CARD_CART = ['below' => 'تحت السعر', 'image' => 'أسفل الصورة بعرضها', 'icon' => 'أيقونة بجانب السعر'];

    public const CARD_ALIGN = ['start' => 'بمحاذاة البداية', 'center' => 'في الوسط'];

    /** مكان زري المفضلة والعرض السريع في البطاقة (TAS-2925): على زاوية الصورة، أو صف صغير بجوار الاسم، أو مخفيان */
    public const CARD_ACTIONS = ['image' => 'على الصورة', 'name' => 'بجوار الاسم', 'off' => 'مخفيان'];

    /** عناصر صفحة المنتج والعرض السريع (TAS-2842): المعرض، والإثبات الاجتماعي، ونقاط الولاء، والتقسيط، وشارة التقييم العائمة */
    public const PDP_SHOW = ['zoom' => 'تكبير الصورة عند مرور المؤشر', 'lightbox' => 'فتح الصور بملء الشاشة مع التنقل والسحب', 'sold' => 'عدد المبيعات «تم شراؤه N مرة»',
        'last_buy' => 'آخر شراء «اشترى ح*** هذا المنتج منذ…» بلا بيانات شخصية', 'stock' => 'حالة المخزون («متوفر»، «بقي N فقط»)', 'loyalty' => 'نقاط الولاء التي يكسبها العميل',
        'installments' => 'التقسيط على 4 دفعات مع تابي وتمارا', 'float_rating' => 'شارة التقييم العائمة'];

    /** طريقة فتح المنتج عند الضغط عليه في المتجر (TAS-2925)، لكل جهاز. الرابط المباشر للمنتج يبقى صفحة كاملة */
    public const PDP_OPEN = ['page' => 'صفحة كاملة', 'right' => 'لوحة جانبية من اليمين', 'left' => 'لوحة جانبية من اليسار', 'modal' => 'نافذة منبثقة في الوسط'];

    /** أسماء شائعة لطرق الفتح يرسلها المساعد الذكي أو التاجر (#78): drawer لوحة جانبية من بداية الصفحة العربية (اليمين) */
    public const PDP_OPEN_ALIASES = ['drawer' => 'right', 'side' => 'right', 'sidebar' => 'right', 'panel' => 'right', 'side_panel' => 'right', 'start' => 'right',
        'drawer_right' => 'right', 'drawer_left' => 'left', 'end' => 'left', 'popup' => 'modal', 'dialog' => 'modal', 'window' => 'modal', 'sheet' => 'modal',
        'center' => 'modal', 'full' => 'page', 'full_page' => 'page'];

    /** طريقة فتح المنتج من القيمة المرسلة أو اسمها البديل، وnull لما لا يُعرف */
    public static function pdpOpen(mixed $v): ?string
    {
        $v = is_string($v) ? strtolower(trim(str_replace('-', '_', $v))) : '';

        return isset(self::PDP_OPEN[$v]) ? $v : (self::PDP_OPEN_ALIASES[$v] ?? null);
    }

    /**
     * أقسام عمود البيانات في صفحة المنتج بترتيب يختاره التاجر (TAS-2925). العنوان أولًا دائمًا، والتوفر وشريط الشراء آخرًا.
     * الافتراضي: الخيارات، ثم تفاصيل الخدمة ونموذج الطلب، ثم الوصف
     */
    public const PDP_SECTIONS = ['options' => 'الخيارات والإضافات', 'of_info' => 'تفاصيل الخدمة (مدة التنفيذ والتعديلات والتسليم)',
        'of_fields' => 'تفاصيل الطلب والمرفقات', 'of_addons' => 'الخدمات الإضافية وموعد التنفيذ', 'desc' => 'الوصف'];

    /** أقدم شراء يظهر في «آخر شراء»، بالأيام */
    public const PDP_LAST_DAYS = [1, 3, 7, 30];

    /** عدد دفعات التقسيط المعروضة لتابي وتمارا */
    public const BNPL_PARTS = 4;

    public const CARD_RADIUS = ['none' => 'حادة', 'md' => 'متوسطة', 'lg' => 'دائرية'];

    /** إطار البطاقة (TAS-2935): خط حولها، أو بلا إطار (الصورة والنص على خلفية الصفحة)، أو ظل ناعم بلا خط */
    public const CARD_FRAMES = ['line' => 'خط', 'none' => 'بلا إطار', 'shadow' => 'ظل ناعم'];

    public const CARD_SHADOW = ['none' => 'بلا ظل', 'hover' => 'ظل عند المرور', 'always' => 'ظل دائم'];

    public const CARD_RATIOS = ['square' => 'مربعة 1:1', 'portrait' => 'طولية 3:4', 'landscape' => 'عرضية 4:3'];

    /**
     * الخيارات على البطاقة (TAS-2936): شكل الدائرة (لون، أو صورة المتغير المصغرة)، وحجمها، وموضعها (تحت الاسم أو على الصورة)،
     * وأقصى عدد ثم «+N»، والتبديل بالضغط أو بمرور المؤشر. لكل جهاز مع باقي تصميم البطاقة
     */
    public const SW_SHAPES = ['dot' => 'دائرة لون', 'thumb' => 'صورة مصغرة'];

    public const SW_SIZES = ['sm' => 'صغير', 'md' => 'متوسط', 'lg' => 'كبير'];

    public const SW_PLACES = ['below' => 'تحت الاسم', 'image' => 'على الصورة'];

    public const SW_MAX = [3, 4, 5, 6, 8];

    public const SW_SWITCH = ['click' => 'بالضغط', 'hover' => 'بمرور المؤشر'];

    /** المنتج «جديد» خلال هذه الأيام من إضافته */
    public const CARD_NEW_DAYS = 14;

    /** عرض المنتجات في صفحة القسم (TAS-2821): شبكة بطاقات أو قائمة بصورة صغيرة جانبية */
    public const LIST_VIEWS = ['grid' => 'عرض الشبكة', 'list' => 'عرض القائمة'];

    /** شكل شريط الأدوات (الترتيب والتصفية والعرض): نص بلا إطار كما في التطبيقات، أو أزرار بإطار */
    public const LIST_TOOLBARS = ['plain' => 'نص بلا إطار', 'boxed' => 'أزرار بإطار'];

    /** طريقة عرض الأقسام (TAS-3059): كل قسم في صفحته وحده، أو كل الأقسام في صفحة واحدة يتنقل الزائر بينها بالتمرير */
    public const CATS_MODES = ['single' => 'فتح القسم وحده', 'scroll' => 'كل الأقسام في صفحة واحدة بالتمرير'];

    /** أقصى عدد للمنتجات في القسم الواحد بطريقة التمرير، وبعده «عرض الكل» يفتح القسم وحده */
    public const SCROLL_SECTION_MAX = 48;

    /** التذييل (TAS-2785): حسابات التواصل الاجتماعي، وشعارات الدفع، وأنواع الروابط */
    public const SOCIALS = ['instagram' => 'إنستغرام', 'x' => 'إكس', 'tiktok' => 'تيك توك', 'snapchat' => 'سناب شات', 'youtube' => 'يوتيوب', 'facebook' => 'فيسبوك', 'linkedin' => 'لينكدإن'];

    public const PAY_LOGOS = ['cod' => 'الدفع عند الاستلام', 'mada' => 'مدى', 'visa' => 'Visa', 'mastercard' => 'Mastercard', 'applepay' => 'Apple Pay', 'tabby' => 'تابي', 'tamara' => 'تمارا', 'mispay' => 'MISpay', 'neo' => 'NEO'];

    public const LINK_KINDS = ['page' => 'صفحة من صفحاتك', 'policies' => 'سياسات المتجر', 'privacy' => 'سياسة الخصوصية', 'terms' => 'الشروط والأحكام', 'branches' => 'مواقع الفروع', 'category' => 'قسم', 'product' => 'منتج', 'url' => 'رابط خارجي'];

    public const MAX_LINK_GROUPS = 4;

    public const MAX_GROUP_LINKS = 10;

    public const MAX_FEATURED = 12;

    /** شريط التنقل السفلي في الجوال (TAS-2804): العناصر بترتيبها الافتراضي وأيقونتها، والظاهر منها افتراضيًا أول خمسة */
    public const NAV_ITEMS = [
        'home' => ['label' => 'الرئيسية', 'icon' => 'home', 'on' => true],
        'categories' => ['label' => 'الأقسام', 'icon' => 'grid', 'on' => true],
        'search' => ['label' => 'البحث', 'icon' => 'search', 'on' => true],
        'cart' => ['label' => 'السلة', 'icon' => 'bag', 'on' => true],
        'account' => ['label' => 'حسابي', 'icon' => 'user', 'on' => true],
        'favorites' => ['label' => 'المفضلة', 'icon' => 'heart', 'on' => false],
        'orders' => ['label' => 'طلباتي', 'icon' => 'receipt', 'on' => false],
        'branches' => ['label' => 'الفروع', 'icon' => 'pin', 'on' => false],
    ];

    /** أيقونات الرأس التي يغيّرها التاجر (TAS-2790): الموضع => [الاسم، الأيقونة الافتراضية] من App\Support\StoreIcons. اللغة تقبل أيضًا علم اللغة flag */
    public const ICON_SLOTS = [
        'menu' => ['القائمة', 'menu'],
        'categories' => ['الأقسام', 'list'],
        'search' => ['البحث', 'search'],
        'theme' => ['الوضع الداكن', 'moon'],
        'lang' => ['اللغة', 'flag'], // العلم أحدث طلب لحسن (01/12)، والترجمة 文A في المكتبة
        'account' => ['الحساب', 'user'],
        'orders' => ['طلباتي', 'bag'],
        'branches' => ['مواقع الفروع', 'pin'],
        'favorites' => ['المفضلة', 'heart'],
        'cart' => ['السلة', 'bag'],
        'cart_empty' => ['السلة الفارغة', 'bag'], // صفحة السلة بلا منتجات (طلب حسن 01/12)؛ بلا اختيار = أيقونة السلة
    ];

    /** عناصر يضيفها التاجر إلى الشريط العلوي: الوجهة (أنواع روابط التذييل مع صفحات المتجر الأساسية) ومكان الظهور */
    public const TOP_LINK_KINDS = ['home' => 'الرئيسية', 'products' => 'كل المنتجات', 'favorites' => 'المفضلة', 'orders' => 'طلباتي'] + self::LINK_KINDS;

    public const TOP_DEVICES = ['all' => 'الجوال وسطح المكتب', 'desktop' => 'سطح المكتب فقط', 'mobile' => 'الجوال فقط'];

    public const MAX_TOP_LINKS = 6;

    /** مكان عنصر الرأس (TAS-2832): في الرأس نفسه، أو في الشريط العلوي الخفيف فوقه */
    public const TOP_PLACES = ['header' => 'في الرأس', 'strip' => 'في الشريط العلوي الخفيف'];

    /** شكل أشرطة الإعلان (TAS-2832) */
    public const ANNOUNCE_SHAPES = ['full' => 'بعرض الشاشة', 'inset' => 'حبة مستديرة بهامش'];

    /** أشكال الشريط (TAS-2804، TAS-2870): notch حافة منحنية حول زر أوسط بارز دائمًا، وisland كبسولة بعرض عناصرها في الوسط */
    public const NAV_STYLES = ['docked' => 'كلاسيكي ملاصق للأسفل', 'floating' => 'عائم بحواف مستديرة', 'glass' => 'زجاجي شفاف', 'notch' => 'منحنٍ حول الزر الأوسط', 'island' => 'كبسولة صغيرة في الوسط'];

    /** إبراز العنصر النشط في شريط التنقل (TAS-2835، TAS-2870): expand = النشط يتمدد بأيقونته واسمه والباقي أيقونات */
    public const NAV_ACTIVE = ['line' => 'خط', 'pill' => 'حبة خلفية', 'dot' => 'نقطة', 'expand' => 'يتمدد بنصه', 'color' => 'اللون فقط'];

    /** محتوى الزر الأوسط (TAS-2870)؛ العنصر الذي فيه لا يتكرر بين العناصر */
    public const NAV_CENTER = ['logo' => 'شعار المتجر', 'cart' => 'السلة', 'search' => 'البحث', 'home' => 'الرئيسية'];

    public const NAV_SHADOWS = ['none' => 'بلا ظل', 'soft' => 'خفيف', 'strong' => 'واضح'];

    public const NAV_ICON_SIZES = ['sm' => 'صغيرة', 'md' => 'متوسطة', 'lg' => 'كبيرة'];

    public const NAV_HEIGHTS = ['compact' => 'منخفض', 'normal' => 'متوسط', 'tall' => 'مرتفع'];

    /** الزر الأوسط في الشريط: بلا، أو في الوسط بين العناصر، أو زر بارز فوق الشريط (المحتوى من NAV_CENTER) */
    public const NAV_LOGO = ['none' => 'بلا زر أوسط', 'center' => 'في الوسط', 'raised' => 'زر بارز في الوسط'];

    /** مكان السلة في الجوال حين يكون الشريط السفلي ظاهرًا (طلب حسن 01/12): الافتراضي في الشريط وحده بلا تكرار في الرأس */
    public const NAV_CART_PLACES = ['bottom' => 'في الشريط السفلي', 'top' => 'في أعلى الصفحة', 'both' => 'في الأعلى والأسفل'];

    /** قائمة الجوال (TAS-3950): لوحة سفلية بمقبض سحب، أو قائمة جانبية */
    public const MENU_STYLES = ['sheet' => 'لوحة سفلية', 'side' => 'قائمة جانبية'];

    public const MAX_NAV_ITEMS = 5;

    /** صفحة إتمام الطلب (TAS-2789): التخطيط ومكان الملخص وطريقة عرض الخطوات */
    public const CO_LAYOUTS = ['split' => 'عمودان: الخطوات والملخص بجانبها', 'stacked' => 'عمود واحد: الملخص في الأعلى'];

    public const CO_SUMMARY = ['end' => 'بعد الخطوات', 'start' => 'قبل الخطوات'];

    public const CO_FLOWS = ['guided' => 'خطوة بعد خطوة (كل خطوة تُفتح بعد تأكيد التي قبلها)', 'open' => 'كل الخطوات ظاهرة معًا'];

    public const CO_TONES = ['info' => 'معلومة', 'warning' => 'تنبيه', 'success' => 'بشرى'];

    /** صفحة السلة (TAS-2756): مكان ملخص الطلب، والتنبيه بنبرات CO_TONES */
    public const CART_LAYOUTS = ['side' => 'الملخص بجانب المنتجات', 'below' => 'الملخص تحت المنتجات'];

    /** أقصى عدد لاقتراحات «قد يعجبك أيضًا» في السلة */
    public const CART_SUGGEST_MAX = 4;

    /** شريط الشراء في صفحة المنتج (TAS-2816): الأزرار بترتيبها الافتراضي، وشكل كل زر ومحتواه، واستدارة الحواف */
    public const BUY_BUTTONS = ['add' => 'أضف للسلة', 'buy' => 'اشترِ الآن', 'applepay' => 'Apple Pay'];

    public const BUY_STYLES = ['fill' => 'ممتلئ باللون', 'outline' => 'بإطار'];

    public const BUY_CONTENTS = ['text' => 'النص', 'icon' => 'الأيقونة', 'both' => 'الأيقونة والنص'];

    public const BUY_RADII = ['none' => 'بلا استدارة', 'sm' => 'خفيفة', 'md' => 'متوسطة', 'full' => 'دائرية'];

    /** قيمة الاستدارة في CSS لكل خيار */
    public const BUY_RADIUS_CSS = ['none' => '0', 'sm' => '.5rem', 'md' => '.875rem', 'full' => '9999px'];

    /** أقسام صفحة التصميم (TAS-2862): لكل جهاز هويته، والمشترك بينهما في «عام» */
    public const DESIGN_DEVICES = ['desktop' => 'سطح المكتب', 'mobile' => 'الجوال'];

    /** مفاتيح التصميم التي يحفظها كل جهاز مستقلة؛ والباقي مشترك (الألوان والتذييل وإتمام الطلب والنوافذ…) */
    public const DEVICE_KEYS = ['sections', 'announcements', 'announce_mode', 'announce_shape', 'announce_close', 'banners', 'hero',
        'catrow', 'listing', 'buybar', 'pdp', 'icons', 'toplinks', 'strip', 'bottomnav', 'menu', 'intro', 'perks', 'header'];

    /**
     * جهاز الزائر في صفحات المتجر: ?device= (للمعاينة) وإلا من المتصفح. خارج المتجر null = الإعدادات المشتركة.
     */
    public static function viewDevice(): ?string
    {
        $r = request();
        if (! $r || ! $r->route()?->named('store.*')) {
            return null;
        }
        $q = $r->query('device');

        if (isset(self::DESIGN_DEVICES[$q])) {
            return $q;
        }
        // مراجعة TAS-3764: تلميح Chromium القياسي Sec-CH-UA-Mobile يحسم الجهاز حين يُرسل، وإلا معرّف المتصفح
        $hint = $r->header('Sec-CH-UA-Mobile');
        if ($hint === '?1' || $hint === '?0') {
            return $hint === '?1' ? 'mobile' : 'desktop';
        }

        return preg_match('/Mobi|Android|iPhone|iPod|Opera Mini|IEMobile/i', (string) $r->userAgent()) ? 'mobile' : 'desktop';
    }

    /** التصميم الخام لجهاز: إعداداته الخاصة فوق المشتركة، ومن لم يغيّر جهازه يأخذ المشتركة (المتاجر القديمة) */
    public function rawDesign(?string $device = null): array
    {
        $d = (array) ($this->design ?? []);
        $own = $device ? (array) ($d['devices'][$device] ?? []) : [];
        unset($d['devices']);

        return array_replace($d, array_intersect_key($own, array_flip(self::DEVICE_KEYS)));
    }

    /**
     * موضع الشعار لكل جهاز (مراجعة TAS-2976): يُرسم الرأس بالموضعين ويختار عرض الشاشة بينهما (الجوال تحت lg)،
     * فلا يتوقف على تعرّف المتصفح (جوال بمتصفح سطح المكتب، أو نافذة ضيقة، أو جهاز لوحي)
     *
     * @return array{mobile: string, desktop: string}
     */
    public function logoPlaces(): array
    {
        return collect(array_keys(self::DESIGN_DEVICES))
            ->mapWithKeys(fn ($d) => [$d => StoreLook::header((array) ($this->rawDesign($d)['header'] ?? []))['logo_at']])->all();
    }

    /** هل للجهاز إعدادات خاصة به */
    public function hasDeviceDesign(string $device): bool
    {
        return ! empty(((array) ($this->design ?? []))['devices'][$device] ?? null);
    }

    /** كل صور التصميم في كل الأجهزة (البنرات وصف الأقسام والنوافذ) */
    public function designImages(?array $design = null): array
    {
        $out = [];
        $design ??= (array) ($this->design ?? []);
        array_walk_recursive($design, function ($v, $k) use (&$out) {
            if (in_array($k, ['image', 'mobile_image', 'logo_image', 'font_file'], true) && is_string($v) && $v !== '') { // ومنها صورة البنر للجوال وملف الخط الخاص (TAS-3771)
                $out[] = $v;
            }
        });

        return array_values(array_unique($out));
    }

    /** التصميم بعد التطبيع: كل الأقسام بالترتيب المحفوظ (الجديدة في آخره) وقيمها. الجهاز الافتراضي جهاز زائر المتجر */
    public function designed(?string $device = null): array
    {
        $d = $this->rawDesign($device ?? self::viewDevice());
        // وأقسام محرر المتجر المضافة (TAS-3757) بمفتاح b:<id> ومحتواها في block
        $saved = collect($d['sections'] ?? [])->filter(fn ($s) => isset(self::SECTIONS[$s['key'] ?? '']) || (str_starts_with((string) ($s['key'] ?? ''), 'b:') && StoreThemes::block($s['block'] ?? null)))->keyBy('key');
        $order = $saved->keys()->merge(array_keys(self::SECTIONS))->unique()->values();
        // البنرات الإعلانية (TAS-2838) تأتي بعد البنرات في الترتيب المحفوظ قبلها
        if ($saved->isNotEmpty() && ! $saved->has('promos')) {
            $rest = $order->reject(fn ($k) => $k === 'promos')->values();
            $at = $rest->search('banners');
            $order = $at === false ? $order : collect($rest->slice(0, $at + 1)->all())->push('promos')->merge($rest->slice($at + 1)->all())->values();
        }

        return [
            // عنوان القسم وعنوانه الفرعي بلغة الصفحة (TAS-2976)، والإنجليزية تعود إلى العربي إن لم تُكتب. title_ar وtitle_en وsubtitle_ar وsubtitle_en نصوص التاجر كما هي
            'sections' => $order->map(function ($k) use ($saved) {
                $s = $saved[$k] ?? [];
                $raw = fn ($f) => filled($s[$f] ?? null) ? trim($s[$f]) : null;
                $en = app()->isLocale('en');
                if (str_starts_with($k, 'b:')) {
                    $block = StoreThemes::block($s['block']);
                    $label = __(StorePageBlocks::TYPES[$block['type']][0]);
                    $title = StorePageBlocks::t($block, 'title');

                    return ['key' => $k, 'on' => (bool) ($s['on'] ?? true), 'title' => $title ?? $label, 'default_title' => $label, 'title_ar' => $block['title'] ?? null, 'title_en' => $block['title_en'] ?? null,
                        'subtitle' => null, 'subtitle_ar' => null, 'subtitle_en' => null, 'block' => $block];
                }

                return [
                    'key' => $k,
                    'on' => ! ($s['removed'] ?? false) && (bool) ($s['on'] ?? ! in_array($k, self::SECTIONS_OFF, true)),
                    'removed' => (bool) ($s['removed'] ?? false),
                    'title' => ($en ? $raw('title_en') : null) ?? $raw('title') ?? __(self::SECTIONS[$k]),
                    'default_title' => __(self::SECTIONS[$k]),
                    'title_ar' => $raw('title'), 'title_en' => $raw('title_en'),
                    'subtitle' => ($en ? $raw('subtitle_en') : null) ?? $raw('subtitle'),
                    'subtitle_ar' => $raw('subtitle'), 'subtitle_en' => $raw('subtitle_en'),
                ];
            })->all(),
            'announcement' => ['text' => $d['announcement']['text'] ?? null, 'link' => $d['announcement']['link'] ?? null],
            'announcements' => $this->announcements($d),
            'announce_mode' => isset(self::ANNOUNCE_MODES[$d['announce_mode'] ?? '']) ? $d['announce_mode'] : 'rotate',
            'announce_shape' => isset(self::ANNOUNCE_SHAPES[$d['announce_shape'] ?? '']) ? $d['announce_shape'] : 'full',
            'announce_close' => (bool) ($d['announce_close'] ?? false),
            'strip' => self::stripDesign((array) ($d['strip'] ?? [])),
            'popups' => StorePopups::all((array) ($d['popups'] ?? [])),
            'banners' => array_values(array_map(fn ($b) => $b + ['starts_at' => null, 'ends_at' => null, 'mobile_image' => null], array_filter($d['banners'] ?? [], fn ($b) => filled($b['image'] ?? null)))),
            'hero' => $this->hero((array) ($d['hero'] ?? [])),
            // الواجهة الرئيسية وعبارات الخدمات والرأس والخلفية والخطوط (TAS-2923)
            'intro' => StoreLook::intro((array) ($d['intro'] ?? [])),
            'perks' => StoreLook::perks((array) ($d['perks'] ?? [])),
            'splash' => StoreLook::splash((array) ($d['splash'] ?? [])), // الشاشة الافتتاحية (TAS-3838)، مشتركة بين الأجهزة
            'steps' => StoreLook::steps((array) ($d['steps'] ?? [])), // «كيف نعمل؟» (TAS-3301)، مشترك بين الأجهزة
            'header' => StoreLook::header((array) ($d['header'] ?? [])),
            'style' => StoreLook::style((array) ($d['style'] ?? [])),
            'featured' => array_values(array_map('intval', $d['featured'] ?? [])),
            'hidden_branches' => array_values(array_map('intval', $d['hidden_branches'] ?? [])), // لا تظهر في «التوفر في الفروع»
            'branches_page' => self::branchesPageDesign((array) ($d['branches_page'] ?? [])), // صفحة مواقع الفروع (TAS-2917)
            'catrow' => $this->catRow((array) ($d['catrow'] ?? [])),
            'footer' => $this->footerDesign((array) ($d['footer'] ?? [])),
            'bottomnav' => $this->bottomNav((array) ($d['bottomnav'] ?? [])),
            'menu' => self::menuDesign((array) ($d['menu'] ?? [])),
            'cart' => $this->cartDesign((array) ($d['cart'] ?? [])),
            'checkout' => $this->checkoutDesign((array) ($d['checkout'] ?? [])),
            'listing' => self::listingDesign((array) ($d['listing'] ?? [])),
            'buybar' => self::buyBarDesign((array) ($d['buybar'] ?? [])),
            'pdp' => self::pdpDesign((array) ($d['pdp'] ?? [])),
            'icons' => self::iconSet((array) ($d['icons'] ?? [])),
            'toplinks' => array_values(array_filter(array_map(fn ($l) => self::topLink((array) $l), (array) ($d['toplinks'] ?? [])))),
            // محرر المتجر (TAS-3757): أقسام صفحات المنتج والقسم والسلة، وخيارات التصميم، وألوان الهوية، والكود الخاص
            'layouts' => StoreThemes::layouts($d),
            'options' => StoreThemes::options($d),
            'brand' => StoreThemes::brand($d),
            'code' => StoreThemes::code($d),
        ];
    }

    /**
     * الشريط العلوي الخفيف فوق الرأس (TAS-2832): ألوانه (null = محايد فاتح/داكن)، واللغة والعملة، ونص تواصل (بريد أو جوال)،
     * ويظهر على سطح المكتب فقط أو على الكل. عناصره هي عناصر الرأس التي مكانها strip.
     */
    public static function stripDesign(array $s): array
    {
        $color = fn ($c) => preg_match('/^#[0-9a-f]{6}$/i', (string) $c) ? strtolower($c) : null;
        $contact = trim((string) ($s['contact'] ?? ''));

        return [
            'bg' => $color($s['bg'] ?? null), 'fg' => $color($s['fg'] ?? null),
            'lang' => (bool) ($s['lang'] ?? false), 'currency' => (bool) ($s['currency'] ?? false),
            // زر اللغة وشارة العملة في الرأس نفسه (TAS-3771): ظاهران افتراضيًا، وإطفاؤهما مع الشريط يخفيهما من المتجر كله
            'head_lang' => (bool) ($s['head_lang'] ?? true), 'head_currency' => (bool) ($s['head_currency'] ?? true),
            'contact' => $contact !== '' ? mb_substr($contact, 0, 80) : null,
            'devices' => in_array($s['devices'] ?? null, ['all', 'desktop'], true) ? $s['devices'] : 'desktop',
        ];
    }

    /** أيقونة لكل موضع في الرأس: اختيار التاجر إن كان في المكتبة، وإلا الافتراضية */
    public static function iconSet(array $saved): array
    {
        $set = collect(self::ICON_SLOTS)->map(function ($slot, $k) use ($saved) {
            $v = $saved[$k] ?? null;

            return StoreIcons::has($v) || ($k === 'lang' && $v === 'flag') ? $v : $slot[1];
        })->all();
        if (! StoreIcons::has($saved['cart_empty'] ?? null)) {
            $set['cart_empty'] = $set['cart'];
        }

        return $set;
    }

    /** عنصر الشريط العلوي بعد التطبيع؛ بلا وجهة صالحة أو بلا أيقونة ولا اسم يسقط */
    public static function topLink(array $l): ?array
    {
        $str = fn ($v) => filled($v) ? trim((string) $v) : null;
        $icon = StoreIcons::has($l['icon'] ?? null) ? $l['icon'] : null;
        $kind = isset(self::TOP_LINK_KINDS[$l['kind'] ?? '']) ? $l['kind'] : null;
        if (! $kind || (! $icon && ! $str($l['label'] ?? null) && in_array($kind, ['url'], true))) {
            return null;
        }

        return [
            'on' => (bool) ($l['on'] ?? true),
            'icon' => $icon,
            'label' => $str($l['label'] ?? null), 'label_en' => $str($l['label_en'] ?? null),
            'text' => $icon ? (bool) ($l['text'] ?? true) : true, // بلا أيقونة يظهر الاسم دائمًا
            'kind' => $kind, 'target' => $str($l['target'] ?? null),
            'devices' => isset(self::TOP_DEVICES[$l['devices'] ?? '']) ? $l['devices'] : 'all',
            'place' => isset(self::TOP_PLACES[$l['place'] ?? '']) ? $l['place'] : 'header',
        ];
    }

    /** عناصر الشريط العلوي الظاهرة جاهزة للعرض: [{icon, label, text, href, external, devices, kind}] */
    public function topBar(?array $design = null): array
    {
        $items = array_values(array_filter(($design ?? $this->designed())['toplinks'], fn ($l) => $l['on']));
        if (! $items) {
            return [];
        }
        $resolved = $this->resolveLinks($items);

        return array_values(array_filter(array_map(fn ($l, $r) => $r ? ['icon' => $l['icon'], 'label' => $r['label'], 'text' => $l['text'], 'href' => $r['href'], 'external' => $r['external'], 'devices' => $l['devices'], 'place' => $l['place'] ?? 'header', 'kind' => $l['kind']] : null, $items, $resolved)));
    }

    /** صفحة إتمام الطلب: الافتراضي عمودان والملخص بعد الخطوات، وخطوة بعد خطوة، والملاحظات وشارات الثقة ظاهرة */
    /** صفحة الأقسام والبحث بعد التطبيع (TAS-2756) */
    public static function listingDesign(array $l): array
    {
        $filters = (array) ($l['filters'] ?? []);

        return [
            'sort' => isset(self::LIST_SORTS[$l['sort'] ?? '']) ? $l['sort'] : 'name',
            'cols' => in_array((int) ($l['cols'] ?? 0), self::LIST_COLS, true) ? (int) $l['cols'] : 5,
            'cols_mobile' => in_array((int) ($l['cols_mobile'] ?? 0), self::LIST_COLS_MOBILE, true) ? (int) $l['cols_mobile'] : 2,
            'one_width' => isset(self::ONE_WIDTHS[$l['one_width'] ?? '']) ? $l['one_width'] : 'md',
            'one_layout' => isset(self::ONE_LAYOUTS[$l['one_layout'] ?? '']) ? $l['one_layout'] : 'stack',
            'per_page' => in_array((int) ($l['per_page'] ?? 0), self::LIST_PER_PAGE, true) ? (int) $l['per_page'] : 24,
            'filters' => collect(self::LIST_FILTERS)->map(fn ($_, $k) => (bool) ($filters[$k] ?? true))->all(),
            'subcats' => (bool) ($l['subcats'] ?? true), // شريط الأقسام الفرعية أعلى الصفحة
            'quick' => (bool) ($l['quick'] ?? true), // زر «!» للعرض السريع في بطاقة المنتج (TAS-2817)
            'search' => (bool) ($l['search'] ?? true), // حقل بحث داخل القسم (TAS-2821)
            'view' => isset(self::LIST_VIEWS[$l['view'] ?? '']) ? $l['view'] : 'grid',
            'view_toggle' => (bool) ($l['view_toggle'] ?? true), // يبدّل الزائر بين الشبكة والقائمة ويُحفظ اختياره
            'toolbar' => isset(self::LIST_TOOLBARS[$l['toolbar'] ?? '']) ? $l['toolbar'] : 'plain',
            'cats_mode' => isset(self::CATS_MODES[$l['cats_mode'] ?? '']) ? $l['cats_mode'] : 'single',
            'card' => self::cardDesign((array) ($l['card'] ?? [])),
        ];
    }

    /** بطاقة المنتج بعد التطبيع (TAS-2841): كل خيار ظاهر افتراضيًا إلا عدد المبيعات */
    public static function cardDesign(array $c): array
    {
        $pick = fn (string $k, array $list, string $def) => isset($list[$c[$k] ?? '']) ? $c[$k] : $def;

        return collect(self::CARD_SHOW)->map(fn ($_, $k) => (bool) ($c[$k] ?? ! in_array($k, self::CARD_SHOW_OFF, true)))->all() + [
            'sold_min' => in_array((int) ($c['sold_min'] ?? 0), self::CARD_SOLD_MIN, true) ? (int) $c['sold_min'] : 10,
            'cart' => $pick('cart', self::CARD_CART, 'below'),
            'align' => $pick('align', self::CARD_ALIGN, 'start'),
            'radius' => $pick('radius', self::CARD_RADIUS, 'lg'),
            'frame' => $pick('frame', self::CARD_FRAMES, 'line'),
            'shadow' => $pick('shadow', self::CARD_SHADOW, 'hover'),
            'ratio' => $pick('ratio', self::CARD_RATIOS, 'square'),
            'actions' => $pick('actions', self::CARD_ACTIONS, 'image'),
            'sw_shape' => $pick('sw_shape', self::SW_SHAPES, 'dot'),
            'sw_size' => $pick('sw_size', self::SW_SIZES, 'md'),
            'sw_place' => $pick('sw_place', self::SW_PLACES, 'below'),
            'sw_max' => in_array((int) ($c['sw_max'] ?? 0), self::SW_MAX, true) ? (int) $c['sw_max'] : 5,
            'sw_switch' => $pick('sw_switch', self::SW_SWITCH, 'click'),
        ] + StoreLook::card($c);
    }

    /**
     * كلاسات شبكة بطاقات المنتجات (TAS-2935): الأعمدة على الجوال (أقل من 640) وعلى الشاشات الواسعة كما اختارها التاجر،
     * وتنقص على المقاسات المتوسطة حتى لا تضيق البطاقة. $aside = عمود جانبي (فلاتر أو شجرة أقسام) بجانب الشبكة.
     * والبطاقة الواحدة في الصف تأخذ أقصى عرض وتخطيطها (store-one-m للجوال وstore-one-d للواسعة، والعرض في --one-w)
     */
    public static function gridClass(array $listing, bool $aside = false): string
    {
        $m = [1 => 'grid-cols-1', 2 => 'grid-cols-2', 3 => 'grid-cols-3 store-m3'][$listing['cols_mobile']];
        $d = $aside
            ? [1 => 'sm:grid-cols-1', 2 => 'sm:grid-cols-2', 3 => 'sm:grid-cols-3', 4 => 'sm:grid-cols-3 xl:grid-cols-4', 5 => 'sm:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-5', 6 => 'sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5 2xl:grid-cols-6'][$listing['cols']]
            : [1 => 'sm:grid-cols-1', 2 => 'sm:grid-cols-2', 3 => 'sm:grid-cols-3', 4 => 'sm:grid-cols-3 lg:grid-cols-4', 5 => 'sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5', 6 => 'sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5 2xl:grid-cols-6'][$listing['cols']];
        $one = ($listing['cols_mobile'] === 1 ? ' store-one-m' : '').($listing['cols'] === 1 ? ' store-one-d' : '');

        return $m.' '.$d.$one.($one && $listing['one_layout'] === 'side' ? ' store-one-side' : '');
    }

    /** أقصى عرض للبطاقة الواحدة في الصف (style للشبكة)، أو null بعرض الصفحة */
    public static function gridStyle(array $listing): ?string
    {
        $px = ($listing['cols_mobile'] === 1 || $listing['cols'] === 1) ? self::ONE_WIDTH_PX[$listing['one_width']] : null;

        return $px ? "--one-w:{$px}px" : null;
    }

    /** عرض البطاقة في الصفوف الأفقية بالرئيسية (المميزة والأكثر مبيعًا والأحدث) حسب عدد البطاقات في الصف */
    public static function rowItemClass(array $listing): string
    {
        $m = [1 => 'w-[82%]', 2 => 'w-44', 3 => 'w-[30%]'][$listing['cols_mobile']];
        // صف أفقي ببطاقة واحدة على الكمبيوتر يملأ الشاشة ويقطع التالية (مراجعة TAS-2935)، فيأخذ أربعًا كالافتراضي، والبطاقة الواحدة للشبكات
        $d = [1 => 'sm:w-56 lg:w-[calc((100%-2.25rem)/4)]', 2 => 'sm:w-[calc((100%-0.75rem)/2)]', 3 => 'sm:w-[calc((100%-1.5rem)/3)]', 4 => 'sm:w-56 lg:w-[calc((100%-2.25rem)/4)]',
            5 => 'sm:w-56 lg:w-[calc((100%-3.75rem)/6)] 2xl:w-[calc((100%-5.25rem)/8)]', 6 => 'sm:w-56 lg:w-[calc((100%-3.75rem)/6)] 2xl:w-[calc((100%-5.25rem)/8)]'][$listing['cols']];

        return $m.' '.$d;
    }

    /** صفحة المنتج بعد التطبيع (TAS-2842): كل العناصر ظاهرة افتراضيًا، والمبيعات بحد أدنى 10، وآخر شراء خلال 7 أيام */
    public static function pdpDesign(array $p): array
    {
        return collect(self::PDP_SHOW)->map(fn ($_, $k) => (bool) ($p[$k] ?? true))->all() + [
            'sold_min' => in_array((int) ($p['sold_min'] ?? 0), self::CARD_SOLD_MIN, true) ? (int) $p['sold_min'] : 10,
            'last_days' => in_array((int) ($p['last_days'] ?? 0), self::PDP_LAST_DAYS, true) ? (int) $p['last_days'] : 7,
            'open' => self::pdpOpen($p['open'] ?? null) ?? 'page',
            // المحفوظ بترتيبه، والأقسام غير المذكورة بعده بالترتيب الافتراضي
            'order' => collect((array) ($p['order'] ?? []))->filter(fn ($k) => is_string($k) && isset(self::PDP_SECTIONS[$k]))->merge(array_keys(self::PDP_SECTIONS))->unique()->values()->all(),
            'trust' => self::trustBar((array) ($p['trust'] ?? [])),
        ];
    }

    /** أيقونات شريط الثقة من مكتبة أيقونات المتجر */
    public const TRUST_ICONS = ['shield', 'truck', 'headset', 'return', 'card', 'clock', 'gift', 'star', 'box', 'wallet'];

    public const TRUST_MAX = 4;

    /**
     * شريط الثقة في صفحة المنتج تحت زر الشراء (TAS-2976): حتى 4 عبارات بأيقونة، مطفأ افتراضيًا.
     * بلا عبارات يظهر الافتراضي: تسوّق آمن، وتوصيل سريع، وخدمة العملاء
     */
    public static function trustBar(array $t): array
    {
        $items = [];
        foreach (array_slice((array) ($t['items'] ?? []), 0, self::TRUST_MAX) as $it) {
            $text = trim((string) ($it['text'] ?? ''));
            if ($text !== '') {
                $items[] = ['icon' => in_array($it['icon'] ?? '', self::TRUST_ICONS, true) ? $it['icon'] : 'shield',
                    'text' => mb_substr($text, 0, 40), 'text_en' => filled($it['text_en'] ?? null) ? mb_substr(trim($it['text_en']), 0, 40) : null];
            }
        }

        return ['on' => (bool) ($t['on'] ?? false), 'items' => $items];
    }

    /** عبارات شريط الثقة الظاهرة بلغة الزائر */
    public static function trustItems(array $trust): array
    {
        $items = $trust['items'] ?: [['icon' => 'shield', 'text' => 'تسوّق آمن', 'text_en' => null], ['icon' => 'truck', 'text' => 'توصيل سريع', 'text_en' => null], ['icon' => 'headset', 'text' => 'خدمة العملاء', 'text_en' => null]];
        $default = ! $trust['items'];

        return array_map(fn ($i) => ['icon' => $i['icon'], 'text' => $default ? __($i['text']) : (app()->isLocale('en') && $i['text_en'] ? $i['text_en'] : $i['text'])], $items);
    }

    /** صفحة المنتج معروضة داخل لوحة المتجر الجانبية أو نافذته (TAS-2925): بلا رأس ولا تذييل، والروابط تفتح في الصفحة الأصلية */
    public static function embedded(): bool
    {
        return (bool) request()?->routeIs('store.product') && request()->boolean('embed');
    }

    /**
     * شريط الشراء بعد التطبيع (TAS-2816): الافتراضي يحافظ على الشكل السابق — «أضف إلى السلة» ممتلئًا ثم «اشترِ الآن» بإطار
     * ثم Apple Pay، بالنص فقط وحواف دائرية، والكمية ظاهرة والشريط ثابت أسفل الجوال. يبقى «أضف» أو «اشترِ» ظاهرًا دائمًا.
     */
    public static function buyBarDesign(array $b): array
    {
        $saved = collect($b['buttons'] ?? [])->filter(fn ($x) => isset(self::BUY_BUTTONS[$x['key'] ?? '']))->keyBy('key');
        $buttons = $saved->keys()->merge(array_keys(self::BUY_BUTTONS))->unique()->map(fn ($k) => [
            'key' => $k,
            'on' => (bool) ($saved[$k]['on'] ?? true),
            'style' => $k === 'applepay' ? 'fill' : (isset(self::BUY_STYLES[$saved[$k]['style'] ?? '']) ? $saved[$k]['style'] : ($k === 'add' ? 'fill' : 'outline')),
            'content' => $k === 'applepay' ? 'icon' : (isset(self::BUY_CONTENTS[$saved[$k]['content'] ?? '']) ? $saved[$k]['content'] : 'text'),
        ])->values()->all();
        if (! collect($buttons)->whereIn('key', ['add', 'buy'])->where('on', true)->count()) {
            $buttons = array_map(fn ($x) => $x['key'] === 'add' ? ['on' => true] + $x : $x, $buttons);
        }

        return [
            'buttons' => $buttons,
            'radius' => isset(self::BUY_RADII[$b['radius'] ?? '']) ? $b['radius'] : 'full',
            'qty' => (bool) ($b['qty'] ?? true),
            'sticky' => (bool) ($b['sticky'] ?? true), // ثابت أسفل الشاشة على الجوال فوق شريط التنقل
        ];
    }

    private function checkoutDesign(array $c): array
    {
        $text = fn ($k) => filled($c[$k] ?? null) ? trim((string) $c[$k]) : null;

        return [
            'layout' => isset(self::CO_LAYOUTS[$c['layout'] ?? '']) ? $c['layout'] : 'split',
            'summary' => isset(self::CO_SUMMARY[$c['summary'] ?? '']) ? $c['summary'] : 'end',
            'flow' => isset(self::CO_FLOWS[$c['flow'] ?? '']) ? $c['flow'] : 'guided',
            'notes' => (bool) ($c['notes'] ?? true),
            'trust' => (bool) ($c['trust'] ?? true),
            'thumbs' => (bool) ($c['thumbs'] ?? true), // صور المنتجات في رأس الملخص
            'notice' => $text('notice'), 'notice_en' => $text('notice_en'),
            'tone' => isset(self::CO_TONES[$c['tone'] ?? '']) ? $c['tone'] : 'info',
            'footnote' => $text('footnote'), 'footnote_en' => $text('footnote_en'), // تحت زر التأكيد
            'ways' => FulfilmentWays::clean((array) ($c['ways'] ?? [])), // أيقونات طرق الاستلام ونصوصها (TAS-3810)
        ];
    }

    /** صفحة السلة (TAS-2756): الافتراضي يُبقي الصفحة كما كانت (الملخص بجانب المنتجات، وكود الخصم، و«متابعة التسوق»، بلا شريط الشحن المجاني ولا اقتراحات ولا تنبيه) */
    private function cartDesign(array $c): array
    {
        $text = fn ($k) => filled($c[$k] ?? null) ? trim((string) $c[$k]) : null;

        return [
            'layout' => isset(self::CART_LAYOUTS[$c['layout'] ?? '']) ? $c['layout'] : 'side',
            'coupon' => (bool) ($c['coupon'] ?? true), // مربع كود الخصم (يبقى في إتمام الطلب دائمًا)
            'continue' => (bool) ($c['continue'] ?? true), // رابط «متابعة التسوق» تحت المنتجات
            'free_bar' => (bool) ($c['free_bar'] ?? false), // شريط التقدم نحو التوصيل المجاني (حين يكون للمتجر حد)
            'suggest' => (bool) ($c['suggest'] ?? false), // «قد يعجبك أيضًا» من الأكثر مبيعًا
            'notice' => $text('notice'), 'notice_en' => $text('notice_en'),
            'tone' => isset(self::CO_TONES[$c['tone'] ?? '']) ? $c['tone'] : 'info',
        ];
    }

    /** نص من تصميم المتجر بلغة الزائر: الإنجليزي إن كتبه التاجر، وإلا العربي */
    public static function localText(array $d, string $key): ?string
    {
        return (app()->getLocale() === 'en' ? ($d[$key.'_en'] ?? null) : null) ?? $d[$key] ?? null;
    }

    /** مقاس البنر وشكله: القيم الافتراضية تُبقي شكل المتاجر القائمة (نسبة تلقائية، وملء مع قص، وحواف كبيرة، وبعرض المحتوى) */
    private function hero(array $h): array
    {
        $px = function ($v, string $screen, int $default) {
            [$min, $max] = self::HERO_LIMITS[$screen];

            return is_numeric($v) ? max($min, min($max, (int) $v)) : $default;
        };

        return [
            'mobile' => isset(self::HERO_SIZES[$h['mobile'] ?? '']) ? $h['mobile'] : 'auto',
            'desktop' => isset(self::HERO_SIZES[$h['desktop'] ?? '']) ? $h['desktop'] : 'auto',
            'mobile_px' => $px($h['mobile_px'] ?? null, 'mobile', 220),
            'desktop_px' => $px($h['desktop_px'] ?? null, 'desktop', 420),
            'fit' => isset(self::HERO_FITS[$h['fit'] ?? '']) ? $h['fit'] : 'cover',
            'position' => isset(self::HERO_POSITIONS[$h['position'] ?? '']) ? $h['position'] : 'center',
            'bg' => preg_match('/^#[0-9a-f]{6}$/i', (string) ($h['bg'] ?? '')) ? strtolower($h['bg']) : null, // خلفية «الصورة كاملة»، وبلا لون = لون السطح
            'radius' => isset(self::HERO_RADII[$h['radius'] ?? '']) ? $h['radius'] : 'lg',
            'width' => isset(self::HERO_WIDTHS[$h['width'] ?? '']) ? $h['width'] : 'content',
            'cols' => in_array($cols = (int) ($h['cols'] ?? 1), StoreLook::BANNER_COLS, true) ? $cols : 1, // بنرات ظاهرة معًا (TAS-2923)
            'dots' => isset(self::HERO_DOTS[$h['dots'] ?? '']) ? $h['dots'] : 'over',
            'arrows' => isset(self::HERO_ARROWS[$h['arrows'] ?? '']) ? $h['arrows'] : 'none',
            'interval' => in_array($sec = (int) ($h['interval'] ?? 5), self::HERO_INTERVALS, true) ? $sec : 5,
        ];
    }

    /** ارتفاع البنر بالبكسل لشاشة (null = تلقائي أو ملء الشاشة) */
    public static function heroPx(array $hero, string $screen): ?int
    {
        $size = $hero[$screen];

        return match ($size) {
            'custom' => $hero[$screen.'_px'],
            'sm', 'md', 'lg' => self::HERO_HEIGHTS[$size][$screen === 'mobile' ? 0 : 1],
            default => null,
        };
    }

    /**
     * أشرطة الإعلان [{text, text_en, link, bg, fg, starts_at, ends_at}]. الشريط القديم الواحد (announcement) يصير أولها.
     * bg/fg = null يعني لون الهوية (والأساسي، أو الثانوي إن كان tone = accent)، والأوقات نصوص «Y-m-d H:i» بتوقيت الرياض (null = دائم).
     */
    private function announcements(array $d): array
    {
        $list = array_key_exists('announcements', $d) ? (array) $d['announcements'] : (filled($d['announcement']['text'] ?? null) ? [$d['announcement']] : []);
        $color = fn ($c) => preg_match('/^#[0-9a-f]{6}$/i', (string) $c) ? strtolower($c) : null;

        return array_values(array_slice(array_map(fn ($a) => [
            'text' => trim((string) $a['text']), 'text_en' => filled($a['text_en'] ?? null) ? trim($a['text_en']) : null, 'link' => filled($a['link'] ?? null) ? $a['link'] : null,
            'bg' => $color($a['bg'] ?? null), 'fg' => $color($a['fg'] ?? null),
            'tone' => ! $color($a['bg'] ?? null) && ($a['tone'] ?? null) === 'accent' ? 'accent' : null,
            'cta' => filled($a['cta'] ?? null) ? trim($a['cta']) : null, 'cta_en' => filled($a['cta_en'] ?? null) ? trim($a['cta_en']) : null,
            'starts_at' => $a['starts_at'] ?? null, 'ends_at' => $a['ends_at'] ?? null,
        ], array_filter($list, fn ($a) => filled($a['text'] ?? null))), 0, self::MAX_ANNOUNCEMENTS));
    }

    /** هل العنصر ظاهر الآن؟ بلا بداية أو نهاية = دائم، والمقارنة بتوقيت الرياض */
    public static function isLive(array $item, ?string $now = null): bool
    {
        $now ??= now('Asia/Riyadh')->format('Y-m-d H:i');

        return (blank($item['starts_at'] ?? null) || $item['starts_at'] <= $now) && (blank($item['ends_at'] ?? null) || $item['ends_at'] > $now);
    }

    /** البنرات وأشرطة الإعلان الظاهرة الآن في المتجر */
    public function liveBanners(?array $design = null): array
    {
        return array_values(array_filter(($design ?? $this->designed())['banners'], fn ($b) => self::isLive($b)));
    }

    public function liveAnnouncements(?array $design = null): array
    {
        return array_values(array_filter(($design ?? $this->designed())['announcements'], fn ($a) => self::isLive($a)));
    }

    /**
     * قائمة الجوال (TAS-3950): الشكل (لوحة سفلية افتراضيًا)، وزر بارز في أعلاها يضبطه التاجر: نصه بالعربية والإنجليزية،
     * ولونه (null = لون المتجر)، ووجهته من وجهات الشريط العلوي (قسم، منتج، صفحة، رابط…)
     */
    public static function menuDesign(array $m): array
    {
        $str = fn ($v, $max) => filled($v) ? mb_substr(trim((string) $v), 0, $max) : null;
        $kind = isset(self::TOP_LINK_KINDS[$m['cta_kind'] ?? '']) ? $m['cta_kind'] : 'products';

        return [
            'style' => isset(self::MENU_STYLES[$m['style'] ?? '']) ? $m['style'] : 'sheet',
            'cta_on' => (bool) ($m['cta_on'] ?? false),
            'cta_label' => $str($m['cta_label'] ?? null, 40), 'cta_label_en' => $str($m['cta_label_en'] ?? null, 40),
            'cta_color' => preg_match('/^#[0-9a-f]{6}$/i', (string) ($m['cta_color'] ?? '')) ? strtolower($m['cta_color']) : null,
            'cta_kind' => $kind, 'cta_target' => $str($m['cta_target'] ?? null, 300),
        ];
    }

    /** الزر البارز في قائمة الجوال جاهزًا للعرض {label, href, external, bg, fg}، أو null إن كان مطفأً أو وجهته غير متاحة */
    public function menuCta(?array $design = null): ?array
    {
        $m = ($design ?? $this->designed())['menu'];
        if (! $m['cta_on']) {
            return null;
        }
        $r = $this->resolveLinks([['kind' => $m['cta_kind'], 'target' => $m['cta_target'], 'label' => $m['cta_label'], 'label_en' => $m['cta_label_en']]])[0];

        return $r ? ['label' => $r['label'], 'href' => $r['href'], 'external' => $r['external'],
            'bg' => $m['cta_color'], 'fg' => $m['cta_color'] ? \App\Support\CustomTheme::onColor($m['cta_color']) : null] : null;
    }

    /** شريط التنقل السفلي: items بترتيب التاجر [{key, on, label, label_en, icon}] والعناصر الجديدة بعدها، ولا يظهر أكثر من MAX_NAV_ITEMS */
    private function bottomNav(array $n): array
    {
        $saved = collect($n['items'] ?? [])->filter(fn ($i) => isset(self::NAV_ITEMS[$i['key'] ?? '']))->keyBy('key');
        $shown = 0;
        $items = $saved->keys()->merge(array_keys(self::NAV_ITEMS))->unique()->map(function ($k) use ($saved, &$shown) {
            $s = $saved[$k] ?? [];
            $on = (bool) ($s['on'] ?? self::NAV_ITEMS[$k]['on']) && $shown < self::MAX_NAV_ITEMS;
            $shown += (int) $on;

            return [
                'key' => $k,
                'on' => $on,
                'label' => filled($s['label'] ?? null) ? trim($s['label']) : null,
                'label_en' => filled($s['label_en'] ?? null) ? trim($s['label_en']) : null,
                'icon' => StoreIcons::has($s['icon'] ?? null) ? $s['icon'] : self::NAV_ITEMS[$k]['icon'],
            ];
        })->values()->all();

        $style = isset(self::NAV_STYLES[$n['style'] ?? '']) ? $n['style'] : 'docked';
        $color = fn ($c) => preg_match('/^#[0-9a-f]{6}$/i', (string) $c) ? strtolower($c) : null;
        $logo = isset(self::NAV_LOGO[$n['logo'] ?? '']) ? $n['logo'] : 'none';

        return [
            'on' => (bool) ($n['on'] ?? true),
            'style' => $style,
            'labels' => (bool) ($n['labels'] ?? true),
            'items' => $items,
            // TAS-2835: إبراز النشط، والألوان (null = ألوان المظهر)، والشفافية %، والارتفاع، والاستدارة px، والشعار
            'active' => isset(self::NAV_ACTIVE[$n['active'] ?? '']) ? $n['active'] : ($style === 'docked' ? 'line' : 'color'),
            'bg' => $color($n['bg'] ?? null),
            // 'secondary' = اللون الثانوي من هوية المتجر (TAS-2864)
            'accent' => ($n['accent'] ?? null) === 'secondary' ? 'secondary' : $color($n['accent'] ?? null),
            'opacity' => isset($n['opacity']) ? max(30, min(100, (int) $n['opacity'])) : ($style === 'glass' ? 60 : 96),
            'height' => isset(self::NAV_HEIGHTS[$n['height'] ?? '']) ? $n['height'] : 'normal',
            'radius' => isset($n['radius']) ? max(0, min(32, (int) $n['radius'])) : 24,
            // الشكل المنحني قائم على الزر البارز
            'logo' => $style === 'notch' ? 'raised' : $logo,
            'cart_place' => isset(self::NAV_CART_PLACES[$n['cart_place'] ?? '']) ? $n['cart_place'] : 'bottom',
            // TAS-2870: محتوى الزر الأوسط، ولون الأيقونات (null = تلقائي)، وحجمها، والظل، والحدود، والمسافة من الحواف px
            'center' => isset(self::NAV_CENTER[$n['center'] ?? '']) ? $n['center'] : 'logo',
            'fg' => $color($n['fg'] ?? null),
            'icon_size' => isset(self::NAV_ICON_SIZES[$n['icon_size'] ?? '']) ? $n['icon_size'] : 'md',
            'shadow' => isset(self::NAV_SHADOWS[$n['shadow'] ?? '']) ? $n['shadow'] : (in_array($style, ['docked', 'notch'], true) ? 'none' : 'soft'),
            'border' => (bool) ($n['border'] ?? true),
            'inset' => isset($n['inset']) ? max(0, min(32, (int) $n['inset'])) : 12,
        ];
    }

    /** عنصر الشريط الذي انتقل إلى الزر الأوسط (cart، search، home) أو null */
    public static function navCenterKey(array $bnav): ?string
    {
        return $bnav['logo'] !== 'none' && $bnav['center'] !== 'logo' ? $bnav['center'] : null;
    }

    /** اسم عنصر الشريط بلغة الزائر: ما كتبه التاجر، وإلا الاسم الافتراضي */
    public static function navLabel(array $item): string
    {
        $en = app()->getLocale() === 'en';

        return ($en ? ($item['label_en'] ?? null) : null) ?? (! $en ? $item['label'] : null) ?? __(self::NAV_ITEMS[$item['key']]['label']);
    }

    /** صف الأقسام: items بالترتيب الذي اختاره التاجر [{cat: public_id, image: مسار|null, on}]، والأقسام الجديدة تظهر بعدها */
    private function catRow(array $c): array
    {
        return [
            'shape' => isset(self::CAT_SHAPES[$c['shape'] ?? '']) ? $c['shape'] : 'circle',
            'size' => isset(self::CAT_SIZES[$c['size'] ?? '']) ? $c['size'] : 'md',
            'fit' => isset(self::CAT_FITS[$c['fit'] ?? '']) ? $c['fit'] : 'cover',
            'count' => (bool) ($c['count'] ?? true),
            'arrows' => (bool) ($c['arrows'] ?? true),
            'layout' => isset(self::CAT_LAYOUTS[$c['layout'] ?? '']) ? $c['layout'] : 'row',
            'align' => isset(self::CAT_ALIGN[$c['align'] ?? '']) ? $c['align'] : 'start',
            'tone' => isset(self::CAT_TONES[$c['tone'] ?? '']) ? $c['tone'] : 'plain',
            'color' => preg_match('/^#[0-9a-f]{6}$/i', (string) ($c['color'] ?? '')) ? strtolower($c['color']) : '#f1f5f9',
            'subs' => (bool) ($c['subs'] ?? false), // الأقسام الفرعية أيضًا، لا الرئيسية فقط
            'nav' => isset(self::CAT_NAV[$c['nav'] ?? '']) ? $c['nav'] : 'start',
            'nav_top' => (bool) ($c['nav_top'] ?? true), // أكثر الأقسام منتجات بجانب الزر على الشاشات الواسعة
            'menu' => isset(self::CAT_MENUS[$c['menu'] ?? '']) ? $c['menu'] : 'button',
            'items' => array_values(array_filter(array_map(fn ($i) => ['cat' => (string) ($i['cat'] ?? ''), 'image' => $i['image'] ?? null, 'on' => (bool) ($i['on'] ?? true)], (array) ($c['items'] ?? [])), fn ($i) => $i['cat'] !== '')),
        ];
    }

    /**
     * شعارات الدفع قبل أن يختارها التاجر في التذييل: الاستلام، ثم ما فعّله فعلًا (بطاقات HyperPay بوسائلها، وتابي وتمارا) (#122)
     *
     * @return list<string>
     */
    public function livePaymentLogos(): array
    {
        $pay = app(StorePayments::class);
        $methods = rescue(fn () => $pay->methods($this), [], false);
        $brands = in_array('card', $methods, true) ? rescue(fn () => $pay->cardBrands($this), [], false) : [];
        $map = ['mada' => ['mada'], 'card' => ['visa', 'mastercard'], 'applepay' => ['applepay']];
        $logos = [...($pay->cod($this) ? ['cod'] : []), ...collect($brands)->flatMap(fn ($b) => $map[$b] ?? [])->all(), ...array_intersect(Bnpl::keys(), $methods)];

        return array_values(array_intersect(array_keys(self::PAY_LOGOS), $logos));
    }

    /** شارات التوثيق الممكنة في التذييل بترتيب العرض (Establishment::legalBadges) */
    public const BADGE_KEYS = ['sbc', 'freelance', 'cr', 'vat'];

    /**
     * شعارات الدفع التي أخفاها التاجر من التذييل. الحفظ القديم كان قائمة المعروض يوم الحفظ، فكانت تابي وتمارا
     * المفعّلتان بعده مخفيتين دائمًا؛ لذلك لا يُعدّ غيابهما منها إخفاءً إلا إذا أفرغ التاجر القائمة كلها
     *
     * @return list<string>
     */
    private function hiddenPayLogos(array $f): array
    {
        $keys = array_keys(self::PAY_LOGOS);
        if (array_key_exists('payments_off', $f)) {
            return array_values(array_intersect($keys, (array) $f['payments_off']));
        }
        if (! array_key_exists('payments', $f)) {
            return [];
        }
        $shown = (array) $f['payments'];

        return array_values(array_diff($keys, $shown, $shown ? Bnpl::keys() : []));
    }

    /** التذييل بعد التطبيع. groups = null حين لم يحفظه التاجر بعد (تظهر «روابط مهمة» الافتراضية) */
    private function footerDesign(array $f): array
    {
        $str = fn ($v) => filled($v) ? trim((string) $v) : null;

        return [
            'saved' => (bool) ($f['saved'] ?? false),
            'about' => $str($f['about'] ?? null),
            'about_en' => $str($f['about_en'] ?? null),
            'logo' => (bool) ($f['logo'] ?? true),
            'social' => collect(self::SOCIALS)->map(fn ($l, $k) => $str($f['social'][$k] ?? null))->all(),
            'contact' => [
                'whatsapp' => $str($f['contact']['whatsapp'] ?? null) ?? (($f['saved'] ?? false) ? null : $this->phone),
                'phone' => $str($f['contact']['phone'] ?? null) ?? (($f['saved'] ?? false) ? null : $this->phone),
                'telegram' => $str($f['contact']['telegram'] ?? null),
                'email' => $str($f['contact']['email'] ?? null),
            ],
            'groups' => isset($f['groups']) ? array_values(array_map(fn ($g) => ['title' => $str($g['title'] ?? null), 'title_en' => $str($g['title_en'] ?? null), 'links' => array_values((array) ($g['links'] ?? []))], (array) $f['groups'])) : null,
            // شارات التوثيق المعتمدة التي يعرضها التاجر (TAS-2787)؛ قيمها من بيانات المنشأة بعد اعتماد المنصة
            'badges' => isset($f['badges']) && array_is_list((array) $f['badges']) ? array_values(array_intersect(self::BADGE_KEYS, (array) $f['badges'])) : self::BADGE_KEYS,
            // الشعارات المسموح بها = كل الطرق إلا ما أخفاه التاجر، والظاهر فعلًا تقاطعها مع المفعّل (livePaymentLogos)
            'payments' => array_values(array_diff(array_keys(self::PAY_LOGOS), $this->hiddenPayLogos($f))),
            'copyright' => $str($f['copyright'] ?? null),
            'whatsapp_float' => (bool) ($f['whatsapp_float'] ?? false),
            // شكل أيقونات التواصل (TAS-3059): بألوان المنصات افتراضيًا، أو بلون واحد كما كانت
            'social_style' => isset(SocialBrand::STYLES[$f['social_style'] ?? '']) ? $f['social_style'] : 'brand',
            // «العلامات التجارية التي نبيعها» (TAS-2962): شريط أو شبكة في الذيل أو الرئيسية أو كليهما
            'brands' => [
                'on' => (bool) ($f['brands']['on'] ?? false),
                'title' => $str($f['brands']['title'] ?? null),
                'title_en' => $str($f['brands']['title_en'] ?? null),
                'layout' => isset(StoreMarks::LAYOUTS[$f['brands']['layout'] ?? '']) ? $f['brands']['layout'] : 'strip',
                'place' => isset(StoreMarks::PLACES[$f['brands']['place'] ?? '']) ? $f['brands']['place'] : 'footer',
            ],
        ];
    }

    /** روابط التذييل جاهزة للعرض: [{title, links: [{label, href, external}]}]. الرابط لصفحة أو قسم أو منتج محذوف يسقط، والمجموعة الفارغة تختفي */
    public function footerGroups(?array $footer = null): array
    {
        $footer ??= $this->designed()['footer'];
        $groups = $footer['groups'] ?? [['title' => __('روابط مهمة'), 'links' => [['kind' => 'policies'], ['kind' => 'privacy'], ['kind' => 'terms']]]];
        $resolved = $this->resolveLinks(collect($groups)->pluck('links')->flatten(1)->all());
        $i = 0;

        return collect($groups)->map(function ($g) use ($resolved, &$i) {
            $out = [];
            foreach ($g['links'] as $l) {
                if ($r = $resolved[$i++]) {
                    $out[] = $r;
                }
            }

            // بلا عنوان إنجليزي يُترجم العربي إن كان من نصوص النظام (مثل «روابط مهمة» الافتراضية، TAS-2785)،
            // وكذلك عنوان «إنجليزي» حُفظ بالعربية (BUG-4407)
            $en = $g['title_en'] ?? null;
            $en = filled($en) && preg_match('/\p{Arabic}/u', $en) ? __($en) : $en;

            return $out ? ['title' => app()->isLocale('en') ? ($en ?: (filled($g['title'] ?? null) ? __($g['title']) : null)) : $g['title'], 'links' => $out] : null;
        })->filter()->values()->all();
    }

    /** الصفحات المنشورة التي اختار التاجر إظهارها في القائمة أو التذييل أو الشريط العلوي (TAS-2837)، مرة لكل طلب */
    public function navPages(string $place): array
    {
        $this->navPagesCache ??= $this->pages()->where('is_active', true)->whereNotNull('show_in')->get();

        return $this->navPagesCache->filter(fn (StorePage $p) => $p->shownIn($place))
            ->map(fn (StorePage $p) => ['label' => $p->label(), 'href' => $p->url($this), 'slug' => $p->slug])->values()->all();
    }

    /** روابط التاجر (التذييل والشريط العلوي) بالترتيب نفسه: {label, href, kind, external} أو null حين تكون الوجهة محذوفة أو غير متاحة */
    public function resolveLinks(array $links): array
    {
        $links = collect($links);
        $want = fn ($kind) => $links->where('kind', $kind)->pluck('target')->filter()->unique()->values()->all();
        $pages = $want('page') ? $this->pages()->where('is_active', true)->whereIn('slug', $want('page'))->get()->keyBy('slug') : collect();
        $cats = $want('category') ? Category::where('establishment_id', $this->establishment_id)->whereIn('public_id', $want('category'))->get()->keyBy('public_id') : collect();
        $products = $want('product') ? OnlineOrderService::catalogQuery($this)->whereIn('public_id', $want('product'))->get()->keyBy('public_id') : collect();
        $policyOn = $links->contains('kind', 'policies') && SalesPolicy::for($this->establishment)['store']['show'];
        $route = fn ($name, $params = []) => StoreDomain::route('store.'.$name, [$this->slug, ...$params]);

        return $links->map(function ($l) use ($pages, $cats, $products, $policyOn, $route) {
            $t = (string) ($l['target'] ?? '');
            [$href, $name] = match ($l['kind'] ?? '') {
                'home' => [$this->url(), __('الرئيسية')],
                'products' => [$route('products'), __('كل المنتجات')],
                'favorites' => [$route('favorites'), __('المفضلة')],
                'orders' => [$route('orders'), __('طلباتي')],
                'page' => isset($pages[$t]) ? [$pages[$t]->url($this), $pages[$t]->label()] : [null, null],
                'policies' => $policyOn ? [$route('policies'), __('سياسات المتجر')] : [null, null],
                'privacy' => [route('privacy'), __('سياسة الخصوصية')],
                'terms' => [route('terms'), __('الشروط والأحكام')],
                'branches' => [$route('branches'), __('مواقع الفروع')],
                'category' => isset($cats[$t]) ? [$route('products', ['c' => $t]), $cats[$t]->label()] : [null, null],
                'product' => isset($products[$t]) ? [$route('product', [$t]), $products[$t]->label()] : [null, null],
                'url' => preg_match('#^https?://#i', $t) ? [$t, $t] : [null, null],
                default => [null, null],
            };
            $label = app()->isLocale('en') && filled($l['label_en'] ?? null) ? $l['label_en'] : ($l['label'] ?? null);

            return $href ? ['label' => filled($label) ? $label : $name, 'href' => $href, 'kind' => $l['kind'], 'external' => $l['kind'] === 'url'] : null;
        })->values()->all();
    }

    /** رابط واتساب لرقم سعودي أو دولي (05… أو 5… أو +966…) */
    public static function waLink(?string $number): ?string
    {
        $d = preg_replace('/\D/', '', (string) $number);
        if ($d === '') {
            return null;
        }
        $d = str_starts_with($d, '05') ? '966'.substr($d, 1) : (strlen($d) === 9 && $d[0] === '5' ? '966'.$d : ltrim($d, '0'));

        return 'https://wa.me/'.$d;
    }

    /** رابط تيليجرام من المعرّف (@name أو name) أو الرابط الكامل */
    public static function telegramLink(?string $v): ?string
    {
        return blank($v) ? null : (str_starts_with($v, 'https://') ? $v : 'https://t.me/'.ltrim($v, '@'));
    }

    /** رابط صورة قسم في صف الأقسام (من القرص، عبر نطاق المتجر) */
    public function catImageUrl(string $path): string
    {
        return StoreDomain::route('store.cat-image', [$this->slug, basename($path)]);
    }

    /** رابط صورة بنر (من القرص، عبر نطاق المتجر) */
    public function bannerUrl(string $path): string
    {
        return StoreDomain::route('store.banner', [$this->slug, basename($path)]);
    }

    /** رابط ملف الخط الخاص (TAS-3771) */
    public function fontUrl(string $path): string
    {
        return StoreDomain::route('store.font', [$this->slug, basename($path)]);
    }

    public function state(): string
    {
        return $this->maintenance ? 'maintenance' : ($this->is_active ? 'open' : 'closed');
    }

    /** الحالة إلى الحقلين: الطلب يتبع is_active وحده (OnlineOrderService)، والصيانة تُغلقه أيضًا */
    public static function stateFields(string $state): array
    {
        return ['is_active' => $state === 'open', 'maintenance' => $state === 'maintenance'];
    }

    /** صفحة الصيانة بقيمها الافتراضية (القالب الجاهز) */
    public function maintenancePage(): array
    {
        $p = (array) ($this->maintenance_page ?? []);

        return [
            'title' => $p['title'] ?? null, 'title_en' => $p['title_en'] ?? null,
            'text' => $p['text'] ?? null, 'text_en' => $p['text_en'] ?? null,
            'image' => $p['image'] ?? null, 'logo' => (bool) ($p['logo'] ?? true),
            'return_at' => $p['return_at'] ?? null, 'countdown' => (bool) ($p['countdown'] ?? true),
            'phone' => $p['phone'] ?? null, 'whatsapp' => $p['whatsapp'] ?? null,
            'notify' => (bool) ($p['notify'] ?? true),
        ];
    }

    /** نص صفحة الصيانة بلغة الزائر، وإلا القالب الافتراضي */
    public function maintenanceText(string $key): string
    {
        $p = $this->maintenancePage();
        $en = app()->isLocale('en');
        $own = $en ? ($p[$key.'_en'] ?: null) : ($p[$key] ?: null);

        return $own ?? ($key === 'title' ? __('نعود قريبًا') : __('نجهّز المتجر لتجربة أفضل. شكرًا لصبرك، وسنعود خلال وقت قصير.'));
    }

    /** موعد العودة إن كان في المستقبل */
    public function returnAt(): ?Carbon
    {
        $at = $this->maintenancePage()['return_at'];
        $at = $at ? rescue(fn () => Carbon::parse($at), null, false) : null;

        return $at?->isFuture() ? $at : null;
    }

    public function openAlerts(): HasMany
    {
        return $this->hasMany(StoreOpenAlert::class);
    }

    /** اسم المتجر للعميل: العلامة التجارية للمنشأة إن وُجدت (بلا اسم المنشأة)، وإلا اسم المتجر — طلب حسن 30/11 */
    /**
     * اسم المتجر بلغة الواجهة (TAS-2748): العلامة التجارية للمنشأة إن وُجدت، وإلا اسم المتجر.
     * وفي الواجهة غير العربية: name_en للمتجر، أو الاسم الإنجليزي للمنشأة حين يكون اسم المتجر هو اسمها.
     */
    public function title(?string $locale = null): string
    {
        $est = $this->establishment;
        if ($est && filled($est->brand_name)) {
            return $est->displayBrand($locale);
        }
        if (($locale ?? app()->getLocale()) === 'ar') {
            return $this->name;
        }

        return trim((string) $this->name_en) ?: ($est && trim((string) $est->name) === trim((string) $this->name) ? $est->displayName($locale) : $this->name);
    }

    public function url(): string
    {
        return StoreDomain::route('store.show', $this->slug);
    }
}
