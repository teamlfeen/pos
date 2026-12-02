<?php

namespace App\Models;

use App\Support\Iban;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * حساب التسوية للمدفوعات الإلكترونية (TAS-2953): حساب واحد لكل منشأة، تراجعه المنصة (pending → approved | rejected)
 * وتغييره يعيده إلى المراجعة. لا تُنشأ تسوية إلا لحساب معتمد. financial_account_id هو الحساب البنكي في دفاتر المنشأة.
 */
class StorePayoutAccount extends Model
{
    protected $guarded = ['id'];

    public const STATUSES = ['pending' => ['بانتظار مراجعة المنصة', 'badge-warn'], 'approved' => ['معتمد من المنصة', 'badge-good'], 'rejected' => ['مرفوض', 'badge-bad']];

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime', 'reviewed_at' => 'datetime'];
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function financialAccount(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class);
    }

    public function isApproved(): bool
    {
        return $this->status === 'approved';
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

    /** اسم صاحب الحساب يطابق اسم المنشأة بالعربية أو الإنجليزية (بلا فرق في المسافات وحالة الأحرف) — للمراجع */
    public function holderMatches(): bool
    {
        $norm = fn (?string $s) => mb_strtolower(preg_replace('/\s+/u', ' ', trim((string) $s)));
        $est = $this->establishment;

        return $est && in_array($norm($this->holder), array_filter([$norm($est->name), $norm($est->name_en)]), true);
    }
}
