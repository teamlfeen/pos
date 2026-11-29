<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/** مصروف مدفوع مقدمًا (1150) يُطفأ شهريًا على حساب المصروف حسب نوعه */
class PrepaidExpense extends Model
{
    use HasPublicId;

    public const STATUSES = ['active' => 'قيد الإطفاء', 'completed' => 'مكتمل', 'closed' => 'أُنهي مبكرًا'];

    public const TONES = ['active' => 'badge-warn', 'completed' => 'badge-good', 'closed' => 'badge'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['paid_on' => DateOnly::class, 'amount' => 'decimal:2', 'amortized_amount' => 'decimal:2'];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function amortizations(): HasMany
    {
        return $this->hasMany(PrepaidAmortization::class)->orderBy('month');
    }

    public function movements(): MorphMany
    {
        return $this->morphMany(CashMovement::class, 'source');
    }

    public function remaining(): float
    {
        return round((float) $this->amount - (float) $this->amortized_amount, 2);
    }

    public function startDate(): Carbon
    {
        return Carbon::createFromFormat('Y-m-d', $this->start_month.'-01', config('app.display_timezone'))->startOfDay();
    }

    public function endMonth(): string
    {
        return $this->startDate()->addMonthsNoOverflow($this->months - 1)->format('Y-m');
    }

    /** قسط الشهر رقم i (من 0): بالتساوي والفرق في آخر شهر */
    public function installment(int $i): float
    {
        $base = floor((float) $this->amount / $this->months * 100) / 100;

        return $i === $this->months - 1 ? round((float) $this->amount - $base * ($this->months - 1), 2) : $base;
    }

    public function typeLabel(): string
    {
        return __(CashMovement::EXPENSE_TYPES[$this->expense_type] ?? $this->expense_type);
    }
}
