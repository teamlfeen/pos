<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * رسالة رمز أبشر واحدة (TAS-3220)، وهي سجل العملية أيضًا: المنشأة والمستخدم ورقم الهوية، ونتيجة أبشر (رقم العملية أو الخطأ)،
 * ومحاولات الإدخال والنتيجة. الرمز لا يُحفظ، بل بصمته (HMAC بمفتاح التطبيق). يُحذف بعد 180 يومًا.
 */
class AbsherOtp extends Model
{
    use Prunable;

    public const STATUSES = [
        'sent' => ['أُرسل الرمز', 'badge-warn'],
        'verified' => ['تم التحقق', 'badge-good'],
        'failed' => ['أُقفل بعد محاولات خاطئة', 'badge-bad'],
        'expired' => ['انتهت صلاحية الرمز', 'badge-warn'],
        'error' => ['تعذّر الإرسال', 'badge-bad'],
    ];

    protected $fillable = ['establishment_id', 'user_id', 'national_id', 'code_hash', 'status', 'attempts', 'mode', 'provider_tx', 'error', 'ip', 'expires_at', 'verified_at'];

    protected $hidden = ['code_hash'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'verified_at' => 'datetime', 'attempts' => 'integer'];
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** الرمز ما زال صالحًا للإدخال */
    public function isOpen(): bool
    {
        return $this->status === 'sent' && $this->expires_at?->isFuture();
    }

    public function secondsLeft(): int
    {
        return $this->isOpen() ? max(0, (int) now()->diffInSeconds($this->expires_at, false)) : 0;
    }

    /** رقم الهوية مقنّعًا للعرض في السجلات */
    public function maskedId(): string
    {
        return substr($this->national_id, 0, 2).str_repeat('•', 6).substr($this->national_id, -2);
    }

    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDays(180));
    }
}
