<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StoreFavorite extends Model
{
    protected $fillable = ['online_store_id', 'party_id', 'product_id', 'out_seen_at'];

    protected function casts(): array
    {
        return ['out_seen_at' => 'datetime'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withoutGlobalScope('templates');
    }
}
