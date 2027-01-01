<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** رمز الصنف لدى منصة التوصيل (PLU) مربوطًا بصنف المنيو. بلا ربط يُطابَق الرمز مع SKU الصنف أو باركوده */
class DeliveryItemLink extends Model
{
    protected $guarded = ['id'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
