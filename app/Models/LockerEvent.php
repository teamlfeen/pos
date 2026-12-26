<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** سجل الخزانة الذكية (TAS-3370): الإيداع والاستلام والفتح والانتهاء والسحب والرمز الخطأ. لا يُعدَّل */
class LockerEvent extends Model
{
    public const KINDS = ['deposit' => 'إيداع', 'pickup' => 'استلام المستلم', 'open' => 'فتح يدوي', 'expire' => 'انتهت مدة الحفظ',
        'collect' => 'سحب', 'extend' => 'تمديد الحفظ', 'wrong_pin' => 'رمز خطأ', 'device' => 'ربط جهاز'];

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    public function compartment(): BelongsTo
    {
        return $this->belongsTo(LockerCompartment::class);
    }

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
