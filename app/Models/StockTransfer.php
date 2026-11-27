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
        return ['items' => 'array', 'received_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    public function fromLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'from_location_id');
    }

    public function toLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'to_location_id');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /** إجمالي الكميات المرسلة/المستلمة وقيمتها بالتكلفة */
    public function totals(): array
    {
        $items = collect($this->items);

        return [
            'sent' => (float) $items->sum('quantity'),
            'received' => (float) $items->sum(fn ($i) => $i['received_quantity'] ?? 0),
            'value' => round((float) $items->sum(fn ($i) => ($i['cost'] ?? 0) * $i['quantity']), 2),
            'shortage' => round((float) $items->sum(fn ($i) => isset($i['received_quantity']) ? $i['quantity'] - $i['received_quantity'] : 0), 3),
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
