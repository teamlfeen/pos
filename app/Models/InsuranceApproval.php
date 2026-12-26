<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** طلب موافقة مسبقة من شركة التأمين لبنود الزيارة التي تتجاوز حد الفئة */
class InsuranceApproval extends Model
{
    public const STATUSES = [
        'pending' => ['بانتظار الرد', 'badge badge-warn'], 'approved' => ['موافق عليها', 'badge badge-good'],
        'partial' => ['موافقة جزئية', 'badge badge-warn'], 'rejected' => ['مرفوضة', 'badge badge-bad'],
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['requested' => 'decimal:2', 'approved' => 'decimal:2', 'decided_at' => 'datetime'];
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(MedicalVisit::class, 'medical_visit_id');
    }

    public function policy(): BelongsTo
    {
        return $this->belongsTo(PatientPolicy::class, 'patient_policy_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(MedicalVisitItem::class);
    }
}
