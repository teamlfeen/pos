<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** محاولة تحقق آلي من آيبان حساب التسوية عند البنك (TAS-3629): النتيجة وملاحظة المزوّد، وطلب التحقق اليدوي الذي دخلت فيه */
class IbanVerificationAttempt extends Model
{
    protected $guarded = ['id'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** سبب الفشل للمراجع: نتيجة التحقق وملاحظة المزوّد */
    public function reason(): string
    {
        return __(StorePayoutAccount::VERIFY[$this->status][1] ?? $this->status).($this->note ? ' — '.$this->note : '');
    }
}
