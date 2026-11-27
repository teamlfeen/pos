<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** متجر إلكتروني لفرع: كتالوج عام بالرابط /s/{slug}، والطلبات تتجهز من موقعه */
class OnlineStore extends Model
{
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

    /** رسوم التوصيل لطلب بقيمة أصناف معيّنة (مجاني فوق حد) */
    public function deliveryFeeFor(float $subtotal): float
    {
        if ($this->free_delivery_over !== null && $subtotal >= (float) $this->free_delivery_over) {
            return 0.0;
        }

        return (float) $this->delivery_fee;
    }

    public function url(): string
    {
        return route('store.show', $this->slug);
    }
}
