<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * خيار داخل مجموعة إضافات، بسعر إضافي على سعر الصنف (0 = بلا زيادة، مثل «بدون بصل»)،
 * ومكوّن اختياري: صنف مخزني يُخصم بالكمية quantity (بوحدته الأساسية) عن كل وحدة مبيعة.
 */
class ModifierOption extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['price' => 'decimal:2', 'quantity' => 'decimal:4', 'is_default' => 'boolean', 'is_active' => 'boolean'];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(ModifierGroup::class, 'modifier_group_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
