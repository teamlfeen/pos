<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** بطاقة تأمين المريض: الفئة ورقم العضوية وتاريخ الانتهاء */
class PatientPolicy extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['expires_on' => 'date', 'is_active' => 'boolean'];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(InsurancePlan::class, 'insurance_plan_id');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    /** سارية اليوم (بتوقيت المنشأة) وفئتها وشركتها فعّالتان */
    public function valid(): bool
    {
        return $this->is_active && $this->plan?->is_active && $this->plan->company?->is_active
            && (! $this->expires_on || $this->expires_on->toDateString() >= now(config('app.display_timezone'))->toDateString());
    }

    public function label(): string
    {
        return $this->plan->company->displayName().' — '.$this->plan->name.' ('.$this->member_no.')';
    }
}
