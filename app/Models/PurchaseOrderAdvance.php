<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** حركة على الدفعة المقدمة لأمر شراء: paid صرف للمورد، refunded استرداد منه، credited تحويل الباقي لرصيد المورد */
class PurchaseOrderAdvance extends Model
{
    public const KINDS = ['paid' => 'دفعة مقدمة', 'refunded' => 'استرداد من المورد', 'credited' => 'تحويل لرصيد المورد'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount' => 'float'];
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function movement(): BelongsTo
    {
        return $this->belongsTo(CashMovement::class, 'cash_movement_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
