<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OnlineOrderItem extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'unit_factor' => 'decimal:4', 'price' => 'decimal:2', 'discount' => 'decimal:2', 'line_total' => 'decimal:2', 'modifiers' => 'array', 'form' => 'array'];
    }

    /** نص الخيارات والخدمات الإضافية تحت اسم المنتج: «تغليف فاخر، بطاقة إهداء» */
    public function modifiersText(): string
    {
        return \App\Services\Modifiers::text($this->modifiers);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(OnlineOrder::class, 'online_order_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
