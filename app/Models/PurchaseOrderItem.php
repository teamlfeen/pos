<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseOrderItem extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['quantity' => 'float', 'received_quantity' => 'float', 'unit_cost' => 'float', 'unit_factor' => 'float', 'vat_rate' => 'float', 'vat' => 'float', 'line_total' => 'float'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function remaining(): float
    {
        return max(0, round($this->quantity - $this->received_quantity, 3));
    }
}
