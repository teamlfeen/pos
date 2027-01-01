<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Support\Iban;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * طلب تحقق يدوي من الآيبان في لوحة المنصة بعد فشل التحقق الآلي مرتين (TAS-3629): pending → approved | rejected.
 * الاعتماد يوثّق الآيبان يدويًا ويعتمد حساب التسوية، والرفض يعيده إلى التاجر بالسبب ويفتح له محاولة جديدة.
 */
class IbanManualReview extends Model
{
    use HasPublicId;

    /** محاولات التحقق الآلي الفاشلة للآيبان نفسه التي تفتح الطلب */
    public const FAILURES = 2;

    public const STATUSES = ['pending' => ['بانتظار التحقق اليدوي', 'badge-warn'], 'approved' => ['موثّق يدويًا', 'badge-good'], 'rejected' => ['مرفوض', 'badge-bad'], 'cancelled' => ['أُلغي بتغيير الآيبان', 'badge']];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(IbanVerificationAttempt::class)->orderBy('id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(PlatformAdmin::class, 'decided_by');
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function statusLabel(): string
    {
        return __(self::STATUSES[$this->status][0] ?? $this->status);
    }

    public function statusBadge(): string
    {
        return self::STATUSES[$this->status][1] ?? 'badge';
    }

    public function ibanFormatted(): string
    {
        return Iban::format($this->iban);
    }
}
