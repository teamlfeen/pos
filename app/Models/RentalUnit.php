<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** قطعة إيجار برقمها التسلسلي */
class RentalUnit extends Model
{
    public const STATUSES = ['available' => 'جاهزة', 'maintenance' => 'تحت الصيانة', 'retired' => 'خارج الخدمة'];

    protected $guarded = ['id'];

    public function item(): BelongsTo
    {
        return $this->belongsTo(RentalItem::class, 'rental_item_id');
    }
}
