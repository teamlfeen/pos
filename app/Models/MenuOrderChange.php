<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** تعديل طلب مجدول من المنيو (TAS-3403): عرض من التاجر أو طلب من العميل، ينتظر قرار الطرف الآخر */
class MenuOrderChange extends Model
{
    public const STATUSES = [
        'pending' => 'بانتظار الموافقة', 'awaiting_payment' => 'بانتظار دفع الفرق', 'accepted' => 'مقبول',
        'rejected' => 'مرفوض', 'expired' => 'انتهت مهلته', 'cancelled' => 'سُحب',
    ];

    /** ما زال ينتظر قرارًا أو دفعًا */
    public const OPEN = ['pending', 'awaiting_payment'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['before' => 'array', 'after' => 'array', 'diff' => 'decimal:2', 'refunded' => 'decimal:2', 'expires_at' => 'datetime', 'decided_at' => 'datetime'];
    }

    public function tableRequest(): BelongsTo
    {
        return $this->belongsTo(TableRequest::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function payRequest(): BelongsTo
    {
        return $this->belongsTo(PayRequest::class);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }

    public function statusLabel(): string
    {
        return __(self::STATUSES[$this->status] ?? $this->status);
    }
}
