<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** دفعة اشتراك يسجلها مشرف المنصة (تحويل بنكي غالبًا)، وتمدد الفترة المدفوعة */
class SubscriptionPayment extends Model
{
    protected $guarded = ['id'];

    public const METHODS = ['transfer' => 'تحويل بنكي', 'card' => 'بطاقة', 'mada' => 'مدى', 'applepay' => 'Apple Pay', 'cash' => 'نقدًا', 'free' => 'مجانًا'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'list_amount' => 'decimal:2',
            'breakdown' => 'array',
            'discount' => 'decimal:2',
            'period_from' => 'datetime',
            'period_to' => 'datetime',
        ];
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(PlatformAdmin::class, 'recorded_by');
    }
}
