<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Support\StockSites;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** تحويل مخزون بين المواقع (معرض ↔ مستودع، أو بين الفروع) */
class StockTransfer extends Model
{
    use HasPublicId;

    public const STATUSES = ['draft' => 'مسودة', 'sent' => 'مرسل', 'received' => 'مستلم', 'cancelled' => 'ملغي'];

    public const REJECT_REASONS = ['damaged' => 'تالف', 'expired' => 'منتهي الصلاحية', 'mismatch' => 'غير مطابق للطلب', 'quality' => 'مشكلة في الجودة', 'other' => 'سبب آخر'];

    public const REJECT_ACTIONS = ['return' => 'يرجع للمرسل', 'waste' => 'إتلاف'];

    /** العجز = المرسل − السليم − المرفوض */
    public static function shortage(array $i): float
    {
        return isset($i['received_quantity']) ? max(0, round($i['quantity'] - $i['received_quantity'] - ($i['rejected_quantity'] ?? 0), 3)) : 0.0;
    }

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        // التحويل المفتوح يُبقي شاشات التحويل ظاهرة (TAS-3532)
        static::saved(fn (self $t) => StockSites::forget($t->establishment_id));
    }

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
            'rejected' => (float) $items->sum(fn ($i) => $i['rejected_quantity'] ?? 0),
            'shortage' => round((float) $items->sum(fn ($i) => self::shortage($i)), 3),
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
