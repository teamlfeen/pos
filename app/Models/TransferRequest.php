<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Support\StockSites;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** طلب تحويل مخزون بين المواقع/الفروع: الطالب (موقع الوجهة) ← المرسل يصرف بتحويل أو يرفض ← استلام */
class TransferRequest extends Model
{
    use HasPublicId;

    public const STATUSES = ['pending' => 'بانتظار الصرف', 'sent' => 'في الطريق', 'received' => 'مستلم', 'rejected' => 'مرفوض', 'cancelled' => 'ملغي'];

    public const TONES = ['pending' => 'badge-warn', 'sent' => 'badge-warn', 'received' => 'badge-good', 'rejected' => 'badge-bad', 'cancelled' => ''];

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        // التحويل المفتوح يُبقي شاشات التحويل ظاهرة (TAS-3532)
        static::saved(fn (self $t) => StockSites::forget($t->establishment_id));
    }

    protected function casts(): array
    {
        return ['needed_by' => 'date', 'reviewed_at' => 'datetime'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(TransferRequestItem::class)->orderBy('sort');
    }

    public function fromLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'from_location_id');
    }

    public function toLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'to_location_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function transfer(): BelongsTo
    {
        return $this->belongsTo(StockTransfer::class, 'stock_transfer_id');
    }
}
