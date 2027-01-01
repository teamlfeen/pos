<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** حصة شركة التأمين من فاتورة: تنتظر ضمها لمطالبة، ثم تُقبل أو يُرفض جزء منها بسبب */
class InsuranceClaimLine extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['service_date' => 'date', 'gross' => 'decimal:2', 'patient_share' => 'decimal:2', 'amount' => 'decimal:2', 'rejected' => 'decimal:2'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function policy(): BelongsTo
    {
        return $this->belongsTo(PatientPolicy::class, 'patient_policy_id');
    }

    public function claim(): BelongsTo
    {
        return $this->belongsTo(InsuranceClaim::class, 'insurance_claim_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(InsuranceCompany::class, 'insurance_company_id');
    }
}
