<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** إحالة متجر لمتجر (TAS-3951): الحالة المعروضة state() تُشتق من status ومن انتهاء مدة الضمان */
class StoreReferral extends Model
{
    public const REWARDS = ['month' => 'شهر مجاني على اشتراكك', 'cash' => 'مبلغ نقدي إلى حسابك البنكي'];

    public const STATES = [
        'signed' => 'سجّل ولم يدفع', 'pending' => 'دفع، في مدة الضمان', 'due' => 'مكافأة مستحقة',
        'granted' => 'أُضيف الشهر', 'paid' => 'صُرف المبلغ', 'cancelled' => 'ملغاة باسترداد الاشتراك',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2', 'months' => 'integer', 'earned_at' => 'datetime', 'available_at' => 'datetime', 'granted_at' => 'datetime',
            'granted_until' => 'datetime', 'paid_at' => 'datetime', 'cancelled_at' => 'datetime',
        ];
    }

    public function referrer(): BelongsTo
    {
        return $this->belongsTo(Establishment::class, 'referrer_id');
    }

    public function referred(): BelongsTo
    {
        return $this->belongsTo(Establishment::class, 'referred_id');
    }

    public function state(): string
    {
        return $this->status === 'pending' ? ($this->available_at && $this->available_at->isPast() ? 'due' : 'pending') : $this->status;
    }
}
