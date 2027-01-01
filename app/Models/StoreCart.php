<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** سلة عميل المتجر في الخادم (TAS-2754): المفتوحة بلا طلب، والمتروكة لها abandoned_at، والمستعادة لها طلب */
class StoreCart extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'items' => 'array', 'lines' => 'array', 'item_count' => 'decimal:3', 'total' => 'decimal:2', 'recovered_total' => 'decimal:2',
            'last_activity_at' => 'datetime', 'abandoned_at' => 'datetime', 'last_reminded_at' => 'datetime', 'restored_at' => 'datetime', 'recovered_at' => 'datetime',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(OnlineStore::class, 'online_store_id');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(OnlineOrder::class, 'online_order_id');
    }
}
