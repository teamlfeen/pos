<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** عملية طباعة: من جهاز (تُسجَّل بنتيجتها) أو تذكرة قسم تنتظر في الطابور حتى يطبعها جهاز في الفرع */
class PrintJob extends Model
{
    public const STATUSES = [
        'queued' => 'في الطابور', 'printing' => 'جارٍ الطباعة', 'printed' => 'طُبعت', 'sent' => 'أُرسلت للطابعة',
        'preview' => 'معاينة', 'fallback' => 'من نافذة المتصفح', 'failed' => 'فشلت',
    ];

    public const BADGES = ['queued' => 'badge badge-warn', 'printing' => 'badge badge-warn', 'printed' => 'badge badge-good', 'sent' => 'badge badge-good',
        'preview' => 'badge', 'fallback' => 'badge badge-warn', 'failed' => 'badge badge-bad'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['claimed_at' => 'datetime', 'printed_at' => 'datetime', 'copies' => 'integer', 'attempts' => 'integer'];
    }

    public function printer(): BelongsTo
    {
        return $this->belongsTo(Printer::class);
    }

    public function register(): BelongsTo
    {
        return $this->belongsTo(CashRegister::class, 'cash_register_id')->withoutGlobalScope(CashRegister::CHANNEL);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
