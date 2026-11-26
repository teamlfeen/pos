<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** تحويل مخزون بين المواقع (معرض ↔ مستودع، أو بين الفروع) */
class StockTransfer extends Model
{
    public const STATUSES = ['draft' => 'مسودة', 'sent' => 'مرسل', 'received' => 'مستلم', 'cancelled' => 'ملغي'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['items' => 'array', 'received_at' => 'datetime'];
    }

    public function fromLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'from_location_id');
    }

    public function toLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'to_location_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
