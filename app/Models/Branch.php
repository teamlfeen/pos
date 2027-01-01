<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Jobs\LocateBranch;
use App\Jobs\RefreshLoyaltyCards;
use App\Models\Concerns\HasPublicId;
use App\Services\BranchChannels;
use App\Services\MenuOrdering;
use App\Support\Letterhead;
use App\Support\MapLink;
use App\Support\MenuDesign;
use App\Support\StockSites;
use App\Support\StoreDomain;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Branch extends Model
{
    use HasPublicId, SoftDeletes;

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::creating(fn (self $b) => $b->menu_token ??= Str::random(32));
        static::replicating(fn (self $m) => [$m->menu_token, $m->menu_slug] = [null, null]); // النسخة تأخذ رمزًا جديدًا بلا امتداد
        // الإحداثيات من رابط الخريطة عند تغييره أو تغيّر العنوان (TAS-2777)، والرابط المختصر أو العنوان وحده في الطابور
        static::saving(function (self $b) {
            // قنوات الفرع (TAS-3866) تطابق نوع مقره: بلا مقر لا يكون «محلًا»
            BranchChannels::sync($b);
            // الفرع السحابي (TAS-2866) بلا عنوان ولا موقع: فواتيره بعنوان المنشأة، ولا يظهر للعملاء موقعًا
            if ($b->isCloud()) {
                $b->address = null;
                $b->map_url = $b->lat = $b->lng = null;

                return;
            }
            if ($b->isDirty(['map_url', 'address']) && ! $b->isDirty(['lat', 'lng'])) {
                [$b->lat, $b->lng] = MapLink::coords($b->map_url) ?? [null, null];
            }
        });
        static::saved(function (self $b) {
            if ($b->lat === null && ($b->wasChanged(['map_url', 'address']) || $b->wasRecentlyCreated) && ($b->map_url || $b->hasOwnAddress())) {
                LocateBranch::dispatch($b->id)->afterCommit();
            }
            // بيانات الفرع في ظهر بطاقات المحفظة (TAS-3218): تتحدث البطاقات المحفوظة بعد تغيّرها
            if ($b->wasRecentlyCreated || $b->wasChanged(self::WALLET_FIELDS)) {
                self::refreshWalletCards($b);
            }
        });
        static::deleted(fn (self $b) => self::refreshWalletCards($b));
        // عدد الفروع الفعلية يحدد ظهور التحويل (TAS-3532)
        static::saved(fn (self $b) => StockSites::forget($b->establishment_id));
        static::deleted(fn (self $b) => StockSites::forget($b->establishment_id));
        // قنوات المنشأة (TAS-3920) تُحسب من جديد بعد أي تغيير في فروعها
        static::saved(fn () => BranchChannels::forget());
        static::deleted(fn () => BranchChannels::forget());
    }

    /** حقول الفرع الظاهرة في ظهر بطاقات المحفظة */
    private const WALLET_FIELDS = ['name', 'phone', 'whatsapp', 'map_url', 'address', 'lat', 'lng', 'is_active', 'site_type', 'menu_layout'];

    private static function refreshWalletCards(self $b): void
    {
        if (WalletPass::where('establishment_id', $b->establishment_id)->exists()) {
            RefreshLoyaltyCards::dispatch($b->establishment_id, null)->afterCommit();
        }
    }

    /** رابط قائمة الفرع العام (عرض فقط، بلا طاولة)، ويُولَّد الرمز للفرع القديم عند أول طلب */
    public function menuUrl(): string
    {
        if (! $this->menu_token) {
            $this->renewMenuToken();
        }

        return StoreDomain::route('branch.menu', $this->menuKey());
    }

    /** مفتاح رابط القائمة: الامتداد الذي اختاره التاجر (TAS-3044)، وإلا الرمز */
    public function menuKey(): ?string
    {
        return $this->menu_slug ?: $this->menu_token;
    }

    public function renewMenuToken(): void
    {
        $this->forceFill(['menu_token' => Str::random(32)])->save();
    }

    protected function casts(): array
    {
        return ['address' => 'array', 'contact_info' => 'array', 'menu_ordering' => 'array', 'channels' => 'array', 'pos_services' => 'array', 'pos_seating' => 'array', 'pos_customer_off' => 'array', 'menu_layout' => 'array', 'menu_design' => 'array', 'customer_screen' => 'array', 'brand' => 'array', 'is_active' => 'boolean', 'lat' => 'float', 'lng' => 'float', 'owned_since' => DateOnly::class, 'property_value' => 'decimal:2'];
    }

    /**
     * نوع الفرع (TAS-2866، وطلب حسن #108): كل الأنواع لها موقع فعلي (محل، معرض، مستودع، مركز صيانة، مكتب إداري، مصنع أو مطبخ مركزي)،
     * إلا السحابي: بلا محل، يبيع إلكترونيًا أو منتجات رقمية. السلوك يفرّق بين السحابي وغيره فقط (isCloud).
     */
    public const SITE_TYPES = [
        'store' => 'محل', 'showroom' => 'معرض', 'warehouse' => 'مستودع', 'service_center' => 'مركز صيانة',
        'office' => 'مكتب إداري', 'factory' => 'مصنع أو مطبخ مركزي', 'cloud' => 'متجر إلكتروني',
    ];

    /**
     * نوعا الفرع (طلب حسن 23/12، TAS-3866): محل له مقر فعلي (بأنواع مقره أعلاه)، أو متجر إلكتروني بلا مقر (site_type = cloud).
     * كل متجر إلكتروني جديد فرع مستقل في المنشأة، ويُحسب في الاشتراك كأي فرع.
     */
    public const KINDS = ['shop' => 'محل', 'online' => 'متجر إلكتروني'];

    public function kind(): string
    {
        return $this->isCloud() ? 'online' : 'shop';
    }

    public function kindLabel(): string
    {
        return __(self::KINDS[$this->kind()]);
    }

    /** قنوات بيع الفرع (TAS-3866): shop وstore وmenu، وللفرع غير المحفوظ قنواته الأولى من نوع مقره */
    public function salesChannels(): array
    {
        return BranchChannels::clean((array) ($this->channels ?? BranchChannels::initial($this)));
    }

    public function hasChannel(string $channel): bool
    {
        return in_array($channel, $this->salesChannels(), true);
    }

    /** نشاط الفرع الفعلي: نشاطه، وإلا أنشطة المنشأة كلها (للأنواع المناسبة، ActivityCatalog::SITE_FOR) */
    public function activityKinds(): array
    {
        $kind = $this->activity?->kind;

        return $kind ? [$kind] : $this->establishment->activities->where('is_active', true)->pluck('kind')->filter()->values()->all();
    }

    public function siteTypeLabel(): string
    {
        return __(self::SITE_TYPES[$this->site_type ?? 'store'] ?? self::SITE_TYPES['store']);
    }

    public function isCloud(): bool
    {
        return $this->site_type === 'cloud';
    }

    /**
     * الفرع الفعلي الجديد يأخذ موقعًا مخزنيًا افتراضيًا (مستودع للمستودع والمصنع، ومعرض لغيرهما)، فيُحسب فورًا
     * في تحويل المخزون (TAS-3532). لا شيء للسحابي والمكتب الإداري، ولا لفرع له مواقع.
     */
    public function ensureStockLocation(): void
    {
        if ($this->isCloud() || $this->site_type === 'office' || $this->locations()->exists()) {
            return;
        }
        $store = ! in_array($this->site_type, ['warehouse', 'factory'], true);
        $food = $this->activity?->mode === 'restaurant';
        $this->locations()->create($store
            ? ['type' => 'showroom', 'code' => 'SR1', 'name' => $food ? 'الصالة' : 'المعرض']
            : ['type' => 'warehouse', 'code' => 'WH1', 'name' => $food ? 'المخزن' : 'المستودع', 'is_sellable' => false]);
    }

    /** ملكية مقر الفرع (TAS-2865) */
    public const OWNERSHIP = ['owned' => 'ملك', 'rented' => 'إيجار'];

    /** نوع فرع النادي (TAS-3623): لمن يستقبل، وnull = مختلط */
    public const CLUB_GENDERS = ['mixed' => 'للجنسين', 'male' => 'رجالي', 'female' => 'نسائي'];

    /** فئة صالة النادي (TAS-3623)، والباقة تُقصر على فئات منها */
    public const CLUB_TIERS = ['economy' => 'اقتصادية', 'standard' => 'قياسية', 'premium' => 'بريميوم'];

    /** الجنس الذي يقتصر عليه فرع النادي، وnull = مختلط */
    public function clubGender(): ?string
    {
        return in_array($this->club_gender, ['male', 'female'], true) ? $this->club_gender : null;
    }

    /** شارات فرع النادي في البوابة: «نسائي»، «بريميوم» */
    /** اسم الفرع بلغة العرض: الإنجليزي من بيانات الترويسة إن وُجد (TAS-3618) */
    public function label(): string
    {
        return app()->getLocale() !== 'ar' && filled($this->contact_info['name_en'] ?? null) ? $this->contact_info['name_en'] : $this->name;
    }

    /** سطر العنوان بلغة العرض: الإنجليزي المكتوب في نافذة الفرع، وإلا العنوان الوطني */
    public function addressLabel(): string
    {
        return app()->getLocale() !== 'ar' && filled($this->contact_info['address_en'] ?? null) ? $this->contact_info['address_en'] : self::addressLine($this->sellerAddress());
    }

    public function clubLabels(): array
    {
        return array_values(array_filter([
            $this->club_gender && isset(self::CLUB_GENDERS[$this->club_gender]) ? __(self::CLUB_GENDERS[$this->club_gender]) : null,
            $this->club_tier && isset(self::CLUB_TIERS[$this->club_tier]) ? __(self::CLUB_TIERS[$this->club_tier]) : null,
        ]));
    }

    public function fixedAsset(): BelongsTo
    {
        return $this->belongsTo(FixedAsset::class);
    }

    public function leases(): HasMany
    {
        return $this->hasMany(BranchLease::class)->orderByDesc('starts_on');
    }

    /** العقد الساري (أحدث عقد نشط) */
    public function currentLease(): ?BranchLease
    {
        return $this->leases->firstWhere('status', 'active');
    }

    public function utilities(): HasMany
    {
        return $this->hasMany(BranchUtility::class)->orderBy('type')->orderBy('id');
    }

    /** حقول العنوان الوطني (المنشأة والفرع) */
    public const ADDRESS_KEYS = ['building_number', 'street', 'district', 'city', 'postal_code', 'additional_number', 'short_address', 'note'];

    /** للفرع عنوانه الخاص (أي حقل من العنوان الوطني مكتوب) */
    public function hasOwnAddress(): bool
    {
        return ! $this->isCloud() && collect(array_diff(self::ADDRESS_KEYS, ['note']))->contains(fn ($k) => filled(($this->address ?? [])[$k] ?? null));
    }

    /**
     * عنوان البائع في الفاتورة والربط الضريبي: عنوان الفرع إن كُتب (كاملًا لا خليطًا)، وإلا عنوان المنشأة.
     * النشاط بالإنجليزية للهيئة يبقى من المنشأة دائمًا.
     */
    public function sellerAddress(): array
    {
        $est = (array) ($this->establishment?->address ?? []);
        if (! $this->hasOwnAddress()) {
            return $est;
        }

        return array_intersect_key((array) $this->address, array_flip(self::ADDRESS_KEYS)) + array_diff_key($est, array_flip(self::ADDRESS_KEYS));
    }

    /**
     * قيم نافذة الفرع (dlg-branch). withSellerAddress: يعبّئ العنوان من عنوان البائع الحالي (عنوان المنشأة إن لم يكن للفرع عنوان)
     * ليُكمل المستخدم الناقص فقط.
     */
    public function formValues(bool $withSellerAddress = false): array
    {
        $a = $withSellerAddress ? $this->sellerAddress() : (array) ($this->address ?? []);
        $p = (array) (($this->menu_ordering ?? [])['point'] ?? []);

        return $this->only(['activity_id', 'code', 'name', 'phone', 'whatsapp', 'is_active', 'map_url', 'ownership', 'property_value', 'deed_number']) + ['club_gender' => $this->club_gender ?? '', 'club_tier' => $this->club_tier ?? '', 'site_type' => $this->site_type ?? 'store', 'channels' => $this->salesChannels(), 'owned_since' => $this->owned_since?->toDateString(), 'lat' => $this->lat ?? '', 'lng' => $this->lng ?? ''] // الخريطة تفتح على موقع الفرع (TAS-3390)
            + collect(self::ADDRESS_KEYS)->mapWithKeys(fn ($k) => ['address['.$k.']' => $a[$k] ?? ''])->all()
            + collect(Letterhead::BRANCH_KEYS)->mapWithKeys(fn ($m, $k) => ['contact_info['.$k.']' => ($this->contact_info ?? [])[$k] ?? ''])->all()
            + collect(['on', 'name', 'address', 'note', 'lat', 'lng'])->mapWithKeys(fn ($k) => ['point['.$k.']' => $k === 'on' ? (int) (bool) ($p[$k] ?? false) : ($p[$k] ?? '')])->all()
            + ['point_logo_url' => MenuDesign::mediaUrl(MenuOrdering::rawPoints($this)[0]['logo'] ?? null) ?? '']; // معاينة شعار النقطة في النافذة (TAS-3776)
    }

    /** رابط الاتجاهات (TAS-2744): الموقع المحفوظ على الخريطة، وإلا بحث في Google Maps باسم المنشأة وعنوان الفرع */
    public function directionsUrl(): ?string
    {
        if ($this->isCloud()) {
            return null;
        }
        if ($this->map_url) {
            return $this->map_url;
        }
        $address = self::addressLine($this->sellerAddress());
        $est = $this->establishment;

        return $address ? 'https://www.google.com/maps/search/?api=1&query='.rawurlencode(trim(($est?->brand_name ?: $est?->name).' '.$address)) : null;
    }

    /** سطر العنوان للطباعة: المبنى والشارع، الحي، المدينة والرمز البريدي، والعنوان المختصر */
    public static function addressLine(array $a): string
    {
        return collect([
            trim(($a['building_number'] ?? '').' '.($a['street'] ?? '')), $a['district'] ?? null,
            trim(($a['city'] ?? '').' '.($a['postal_code'] ?? '')), $a['short_address'] ?? null,
        ])->filter(fn ($v) => filled($v))->implode('، ');
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    public function diningFloors(): HasMany
    {
        return $this->hasMany(DiningFloor::class)->orderBy('sort')->orderBy('id');
    }

    public function diningTables(): HasMany
    {
        return $this->hasMany(DiningTable::class);
    }

    /** مقدمو الخدمة في حجز المواعيد (TAS-2981) */
    public function appointmentProviders(): HasMany
    {
        return $this->hasMany(AppointmentProvider::class);
    }

    public function locations(): HasMany
    {
        return $this->hasMany(Location::class);
    }

    public function departments(): HasMany
    {
        return $this->hasMany(Department::class);
    }

    public function cashRegisters(): HasMany
    {
        return $this->hasMany(CashRegister::class);
    }

    public function paymentTerminals(): HasMany
    {
        return $this->hasMany(PaymentTerminal::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('role');
    }

    /** وحدة الفوترة الإلكترونية (EGS) للفرع */
    public function zatcaEgs(): HasOne
    {
        return $this->hasOne(ZatcaEgsUnit::class);
    }
}
