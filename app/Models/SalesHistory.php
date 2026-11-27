<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** كمية مباعة لصنف في شهر سابق (مستوردة) — تدخل في تحليل الموسمية */
class SalesHistory extends Model
{
    protected $table = 'sales_history';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
