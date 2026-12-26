<?php

namespace App\Models;

use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** دفعة من جدول عقد الإيجار؛ عند الدفع تصير مصروفًا مقدمًا (prepaid_expense_id) يُطفأ على أشهر فترتها */
class BranchLeasePayment extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['period_start' => DateOnly::class, 'period_end' => DateOnly::class, 'due_on' => DateOnly::class, 'paid_on' => DateOnly::class, 'amount' => 'decimal:2'];
    }

    public function lease(): BelongsTo
    {
        return $this->belongsTo(BranchLease::class, 'branch_lease_id');
    }

    public function prepaid(): BelongsTo
    {
        return $this->belongsTo(PrepaidExpense::class, 'prepaid_expense_id');
    }

    /** عدد أشهر الفترة (للإطفاء) */
    public function months(): int
    {
        return max(1, (int) round($this->period_start->diffInMonths($this->period_end->copy()->addDay())));
    }

    /** [مفتاح، لون، نص] */
    public function state(): array
    {
        if ($this->status === 'paid') {
            return ['paid', 'good', __('مدفوعة')];
        }
        $left = (int) now(config('app.display_timezone'))->startOfDay()->diffInDays($this->due_on, false);

        return match (true) {
            $left < 0 => ['late', 'bad', __('متأخرة :n يوم', ['n' => -$left])],
            $left <= 15 => ['soon', 'warn', $left === 0 ? __('تستحق اليوم') : __('تستحق بعد :n يوم', ['n' => $left])],
            default => ['due', '', __('قادمة')],
        };
    }
}
