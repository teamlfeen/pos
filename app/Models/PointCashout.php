<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** تحويل نقاط الإحالة إلى مال: رصيد شراء (credit) فوري، أو سحب نقدي (cash) بانتظار اعتماد التاجر */
class PointCashout extends Model
{
    use HasPublicId;

    public const KINDS = ['credit' => 'رصيد شراء', 'cash' => 'سحب نقدي'];

    public const STATUSES = ['pending' => 'بانتظار الاعتماد', 'paid' => 'مدفوع', 'rejected' => 'مرفوض', 'cancelled' => 'ملغى'];

    public const TONES = ['pending' => 'badge-warn', 'paid' => 'badge-good', 'rejected' => 'badge-bad', 'cancelled' => 'badge'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'unit' => 'decimal:4', 'decided_at' => 'datetime'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function giftCard(): BelongsTo
    {
        return $this->belongsTo(GiftCard::class);
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function statusLabel(): string
    {
        return __(self::STATUSES[$this->status] ?? $this->status);
    }

    public function kindLabel(): string
    {
        return __(self::KINDS[$this->kind] ?? $this->kind);
    }
}
