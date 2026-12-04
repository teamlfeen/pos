<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** مطالبة شركة التأمين (TAS-2979): دفعة من حصص الفواتير تُرسل، ثم يُبت في كل بند، ثم تُسدد وتُسوّى في الدفاتر */
class InsuranceClaim extends Model
{
    use HasPublicId;

    public const STATUSES = [
        'draft' => ['مسودة', 'badge'], 'submitted' => ['مرسلة', 'badge badge-warn'], 'accepted' => ['مقبولة', 'badge badge-good'],
        'partial' => ['مرفوضة جزئيًا', 'badge badge-warn'], 'rejected' => ['مرفوضة', 'badge badge-bad'], 'paid' => ['مدفوعة', 'badge badge-good'],
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'period_from' => 'date', 'period_to' => 'date', 'claimed' => 'decimal:2', 'accepted' => 'decimal:2', 'rejected' => 'decimal:2', 'paid' => 'decimal:2',
            'submitted_at' => 'datetime', 'responded_at' => 'datetime', 'paid_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(InsuranceCompany::class, 'insurance_company_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(InsuranceClaimLine::class);
    }

    public function movement(): BelongsTo
    {
        return $this->belongsTo(CashMovement::class, 'cash_movement_id');
    }

    /** المتبقي على الشركة بعد الرفض والسداد */
    public function due(): float
    {
        return round((float) $this->claimed - (float) $this->rejected - (float) $this->paid, 2);
    }
}
