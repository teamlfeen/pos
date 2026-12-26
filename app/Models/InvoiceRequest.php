<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** طلب إصدار فاتورة من تطبيق الموظف إلى صندوق */
class InvoiceRequest extends Model
{
    use HasPublicId;

    public const STATUSES = [
        'pending' => 'بانتظار الصندوق',
        'accepted' => 'تم إصدار الفاتورة',
        'rejected' => 'مرفوض',
        'cancelled' => 'ملغي',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['items' => 'array', 'processed_at' => 'datetime'];
    }

    public function cashRegister(): BelongsTo
    {
        return $this->belongsTo(CashRegister::class)->withoutGlobalScope(CashRegister::CHANNEL);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
