<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** حدث رقابة في نقطة البيع: صنف انحذف/نقص أو فاتورة انمسحت قبل الإصدار */
class PosVoid extends Model
{
    public const ACTIONS = [
        'line_removed' => 'حذف صنف',
        'qty_reduced' => 'تنقيص كمية',
        'sale_cleared' => 'مسح الفاتورة',
        'parked_deleted' => 'حذف فاتورة معلقة',
    ];

    public const REASONS = ['خطأ إدخال', 'العميل غيّر رأيه', 'السعر غير مقبول', 'الصنف غير متوفر', 'تجربة'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'amount' => 'decimal:2', 'occurred_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function register(): BelongsTo
    {
        return $this->belongsTo(CashRegister::class, 'cash_register_id')->withoutGlobalScope(CashRegister::CHANNEL);
    }
}
