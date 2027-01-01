<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * استرداد عبر بوابة دفع لفين (TAS-3040): pending حتى يصل refund.succeeded أو refund.failed، ولا يُنشأ استرداد جديد
 * للدفعة نفسها ما دام لها استرداد معلق. أثره في المحفظة (refunded_amount وقيود الاسترداد) يُسجَّل عند النجاح فقط.
 */
class LfeenPayRefund extends Model
{
    protected $fillable = ['online_payment_id', 'refund_id', 'amount', 'status', 'reason', 'failure_message', 'settled_at'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'settled_at' => 'datetime'];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(OnlinePayment::class, 'online_payment_id');
    }
}
