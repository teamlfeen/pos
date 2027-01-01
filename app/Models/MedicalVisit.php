<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** زيارة مريض (TAS-2979): الاستقبال ← عند الطبيب ← انتهت ← فُوترت، وبنود الخدمات والموافقات */
class MedicalVisit extends Model
{
    use HasPublicId;

    public const STATUSES = [
        'waiting' => 'في الانتظار', 'in_room' => 'عند الطبيب', 'done' => 'انتهت الزيارة', 'billed' => 'مفوترة', 'cancelled' => 'ملغاة',
    ];

    public const TYPES = ['consult' => 'كشف طبي', 'followup' => 'متابعة طبية'];

    public const VITALS = ['bp' => 'الضغط', 'pulse' => 'النبض', 'rr' => 'معدل التنفس', 'temp' => 'الحرارة', 'spo2' => 'تشبع الأكسجين', 'weight' => 'الوزن', 'height' => 'طول القامة'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['vitals' => 'array', 'icd' => 'array', 'started_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function clinic(): BelongsTo
    {
        return $this->belongsTo(MedicalClinic::class, 'medical_clinic_id');
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(AppointmentProvider::class, 'appointment_provider_id');
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function policy(): BelongsTo
    {
        return $this->belongsTo(PatientPolicy::class, 'patient_policy_id');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(MedicalVisitItem::class);
    }

    /** أدوية الوصفة (TAS-2980) */
    public function drugs(): HasMany
    {
        return $this->hasMany(MedicalVisitDrug::class)->orderBy('id');
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(InsuranceApproval::class);
    }

    public function open(): bool
    {
        return in_array($this->status, ['waiting', 'in_room', 'done'], true);
    }
}
