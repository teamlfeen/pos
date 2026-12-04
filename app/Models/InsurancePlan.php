<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** فئة بطاقة التأمين: الشبكة، ونسبة التحمل وحدها الأعلى، وحد الموافقة المسبقة، والاستثناءات */
class InsurancePlan extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['copay_percent' => 'decimal:2', 'copay_max' => 'decimal:2', 'approval_over' => 'decimal:2', 'excluded' => 'array', 'is_active' => 'boolean'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(InsuranceCompany::class, 'insurance_company_id');
    }
}
