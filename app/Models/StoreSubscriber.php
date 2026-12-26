<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** مشترك في عروض المتجر من نافذة منبثقة (TAS-2833) */
class StoreSubscriber extends Model
{
    protected $fillable = ['online_store_id', 'party_id', 'phone', 'source', 'source_title', 'locale', 'ip', 'unsubscribed_at'];

    protected function casts(): array
    {
        return ['unsubscribed_at' => 'datetime'];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(OnlineStore::class, 'online_store_id');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }
}
