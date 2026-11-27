<?php

namespace App\Models;

use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeAdvanceRecovery extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['recovered_on' => DateOnly::class, 'amount' => 'decimal:2'];
    }

    public function advance(): BelongsTo
    {
        return $this->belongsTo(EmployeeAdvance::class, 'employee_advance_id');
    }

    public function payrollItem(): BelongsTo
    {
        return $this->belongsTo(PayrollItem::class);
    }

    public function movement(): BelongsTo
    {
        return $this->belongsTo(CashMovement::class, 'cash_movement_id');
    }

    public function isConfirmed(): bool
    {
        return in_array($this->kind, ['cash', 'settlement'], true) || in_array($this->payrollItem?->run?->status, ['approved', 'paid'], true);
    }
}
