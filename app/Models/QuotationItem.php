<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuotationItem extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3', 'delivered_quantity' => 'decimal:3', 'unit_factor' => 'decimal:4', 'list_price' => 'decimal:4', 'unit_price' => 'decimal:4',
            'discount' => 'decimal:2', 'promotion_discount' => 'decimal:2', 'vat_rate' => 'decimal:2', 'vat' => 'decimal:2',
            'net' => 'decimal:2', 'line_total' => 'decimal:2', 'price_locked' => 'boolean',
        ];
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** الكمية الباقية بالوحدة الأساسية (للحجز من المخزون) */
    public function baseQuantity(): float
    {
        return $this->remaining() * (float) $this->unit_factor;
    }

    /** الباقي بدون تسليم (بوحدة السطر) */
    public function remaining(): float
    {
        return round((float) $this->quantity - (float) $this->delivered_quantity, 3);
    }

    public function unitSuffix(): string
    {
        return $this->product_unit_id && $this->unit_name ? ' '.$this->unit_name : '';
    }
}
