<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockCountItem extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['counted_at' => 'datetime'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function counter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'counted_by');
    }

    /** الفرق = المعدود − الدفتري (null لو لم يُعد) */
    public function diff(): ?float
    {
        if ($this->variance !== null) {
            return (float) $this->variance;
        }

        return $this->counted_quantity === null ? null : round((float) $this->counted_quantity - (float) $this->system_quantity, 3);
    }
}
