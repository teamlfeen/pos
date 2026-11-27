<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseRequestItem extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['quantity' => 'float', 'approved_quantity' => 'float', 'unit_factor' => 'float'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** الكمية اللي تنطلب من المورد */
    public function finalQuantity(): float
    {
        return $this->approved_quantity ?? $this->quantity;
    }
}
