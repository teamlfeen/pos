<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Services\PaymentMethods;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** مرفق دفعة (إيصال تحويل، صورة شيك…): يُرفع قبل الحفظ ثم يُربط بالحركة */
class PaymentAttachment extends Model
{
    use HasPublicId;

    protected $guarded = ['id'];

    public function movement(): BelongsTo
    {
        return $this->belongsTo(CashMovement::class, 'cash_movement_id');
    }

    public function label(): string
    {
        return __(PaymentMethods::ATTACHMENTS[$this->kind] ?? 'مرفق');
    }

    public function url(): string
    {
        return route('payment-attachments.show', $this);
    }
}
