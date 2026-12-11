<?php

namespace App\Models;

use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** حركة كاش باك (TAS-3373): مال مستقل عن النقاط، في دفاتر المتجر وحده */
class CashbackTransaction extends Model
{
    public const TYPES = [
        'earn' => 'كاش باك من فاتورة',
        'redeem' => 'استعمال في فاتورة',
        'reverse' => 'إلغاء كاش باك مرتجع',
        'refund' => 'إرجاع كاش باك مستعمل',
        'expire' => 'انتهاء صلاحية',
        'adjust' => 'تعديل يدوي',
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'remaining' => 'decimal:2', 'balance_after' => 'decimal:2', 'expires_on' => DateOnly::class];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function label(): string
    {
        return __(self::TYPES[$this->type] ?? $this->type);
    }
}
