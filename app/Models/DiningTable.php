<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** طاولة في صالة الفرع (وضع المطعم) */
class DiningTable extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** الطلب المفتوح على الطاولة (الطاولة مشغولة) */
    public function openOrder(): HasOne
    {
        return $this->hasOne(RestaurantOrder::class)->where('status', 'open')->latestOfMany();
    }
}
