<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockAlert extends Model
{
    protected $fillable = ['online_store_id', 'product_id', 'party_id', 'phone', 'email', 'contact', 'locale', 'ip', 'notified_at'];

    protected function casts(): array
    {
        return ['notified_at' => 'datetime'];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(OnlineStore::class, 'online_store_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withoutGlobalScope('templates');
    }
}
