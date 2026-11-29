<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** منطقة توصيل لمتجر: رسوم وحد أدنى ومجاني فوق ومدة خاصة بها */
class OnlineStoreZone extends Model
{
    use HasPublicId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'fee' => 'decimal:2', 'min_order' => 'decimal:2', 'free_over' => 'decimal:2'];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(OnlineStore::class, 'online_store_id');
    }

    /** الحد المطبّق للمنطقة (حدها ثم حد المتجر) */
    public function freeOver(): ?float
    {
        $v = $this->free_over ?? $this->store->free_delivery_over;

        return $v !== null ? (float) $v : null;
    }

    public function minOrder(): float
    {
        return max((float) $this->store->min_order, (float) ($this->min_order ?? 0));
    }

    public function payload(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'areas' => $this->areas, 'fee' => (float) $this->fee, 'min_order' => $this->minOrder(), 'free_over' => $this->freeOver(), 'eta' => $this->eta_minutes];
    }
}
