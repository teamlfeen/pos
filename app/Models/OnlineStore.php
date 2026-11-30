<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Support\StoreDomain;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

/** متجر إلكتروني لفرع: كتالوج عام بالرابط /s/{slug}، والطلبات تتجهز من موقعه */
class OnlineStore extends Model
{
    use HasPublicId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean', 'pickup' => 'boolean', 'delivery' => 'boolean',
            'delivery_fee' => 'decimal:2', 'free_delivery_over' => 'decimal:2', 'min_order' => 'decimal:2',
            'design' => 'array', 'require_login' => 'boolean',
        ];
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
