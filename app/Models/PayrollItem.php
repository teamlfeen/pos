<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollItem extends Model
{
    use HasPublicId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return array_fill_keys(['basic', 'housing', 'transport', 'other_allowance', 'overtime_amount', 'additions', 'absence_deduction', 'late_deduction', 'gosi_employee', 'gosi_employer', 'other_deductions', 'advance_deduction', 'gross', 'net'], 'decimal:2');
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'payroll_run_id');
    }

    public function advanceRecoveries(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(EmployeeAdvanceRecovery::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function deductions(): float
    {
        return round((float) $this->absence_deduction + (float) $this->late_deduction + (float) $this->gosi_employee + (float) $this->other_deductions + (float) $this->advance_deduction, 2);
    }
}
