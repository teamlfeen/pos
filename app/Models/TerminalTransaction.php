<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** عملية أُرسلت لجهاز الشبكة */
class TerminalTransaction extends Model
{
    public const STATUSES = [
        'pending' => 'بانتظار الجهاز',
        'approved' => 'مقبولة',
        'declined' => 'مرفوضة',
        'cancelled' => 'ألغاها العميل',
        'timeout' => 'انتهت المهلة',
        'failed' => 'فشل الاتصال',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'raw' => 'array', 'completed_at' => 'datetime'];
    }

    public function terminal(): BelongsTo
    {
        return $this->belongsTo(PaymentTerminal::class, 'payment_terminal_id');
    }

    public function cashMovement(): BelongsTo
    {
        return $this->belongsTo(CashMovement::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** المرجع المرسل للجهاز (12 حرفًا من المعرّف) */
    public function reference(): string
    {
        return substr(str_replace('-', '', $this->uuid), 0, 12);
    }

    /** التقطتها شاشة عميل وبدأت الدفع عليها (TAS-3614) */
    public function screenClaimed(): bool
    {
        return isset($this->raw['screen']);
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }
}
