<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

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
            throw \Illuminate\Validation\ValidationException::withMessages(['zone_id' => $zoneId ? __('التوصيل لهذه المنطقة متوقف — اختر منطقة أخرى.') : __('اختر منطقة التوصيل.')]);
        }

        return $zone->setRelation('store', $this);
    }

    public function url(): string
    {
        return \App\Support\StoreDomain::route('store.show', $this->slug);
    }
}
