<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/** سلفة موظف وأقساط استردادها */
class EmployeeAdvance extends Model
{
    use HasPublicId;

    public const STATUSES = ['active' => 'قائمة', 'settled' => 'مسددة', 'cancelled' => 'ملغاة'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['issued_on' => DateOnly::class, 'amount' => 'decimal:2', 'installment_amount' => 'decimal:2'];
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(AdvanceType::class, 'advance_type_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class, 'financial_account_id')->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function recoveries(): HasMany
    {
        return $this->hasMany(EmployeeAdvanceRecovery::class);
    }

    /** حركة الصرف من الحساب */
    public function disbursement(): MorphOne
    {
        return $this->morphOne(CashMovement::class, 'source')->where('direction', 'out');
    }

    /** المسترد فعلًا: نقدًا + من مسيرات معتمدة/مصروفة */
    public function recovered(): float
    {
        $rows = $this->relationLoaded('recoveries') ? $this->recoveries : $this->recoveries()->with('payrollItem.run')->get();

        return round($rows->filter(fn ($r) => $r->isConfirmed())->sum(fn ($r) => (float) $r->amount), 2);
    }

    /** مجدول في مسير مسودة (لسه ما اعتُمد) */
    public function scheduled(): float
    {
        $rows = $this->relationLoaded('recoveries') ? $this->recoveries : $this->recoveries()->with('payrollItem.run')->get();

        return round($rows->reject(fn ($r) => $r->isConfirmed())->sum(fn ($r) => (float) $r->amount), 2);
    }

    public function remaining(): float
    {
        return max(0, round((float) $this->amount - $this->recovered(), 2));
    }

    public function progress(): int
    {
        return (float) $this->amount > 0 ? (int) min(100, round($this->recovered() / (float) $this->amount * 100)) : 0;
    }

    public function statusBadge(): string
    {
        return match ($this->status) {
            'settled' => 'badge badge-good', 'cancelled' => 'badge badge-bad', default => 'badge',
        };
    }

    public function startMonthLabel(): string
    {
        return PayrollRun::monthName($this->start_month);
    }
}
