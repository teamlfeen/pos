<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** مقدم الخدمة (طبيب، أو مصفف، أو مستشار…) وتقويمه: ساعات العمل لكل يوم، والفاصل بعد كل موعد، والسعة، والإجازات */
class AppointmentProvider extends Model
{
    use HasPublicId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['hours' => 'array', 'is_active' => 'boolean', 'consult_fee' => 'decimal:2', 'followup_fee' => 'decimal:2'];
    }

    public function clinic(): BelongsTo
    {
        return $this->belongsTo(MedicalClinic::class, 'medical_clinic_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function services(): BelongsToMany
    {
        return $this->belongsToMany(BookableService::class, 'appointment_provider_service');
    }

    public function timeOff(): HasMany
    {
        return $this->hasMany(ProviderTimeOff::class);
    }

    public function displayName(): string
    {
        return app()->getLocale() === 'en' && $this->name_en ? $this->name_en : $this->name;
    }

    public function displayTitle(): ?string
    {
        return app()->getLocale() === 'en' && $this->title_en ? $this->title_en : $this->title;
    }

    /** @return list<array{0:string,1:string}> فترات العمل في يوم الأسبوع (0 = الأحد) */
    public function periods(int $dow): array
    {
        return array_values(array_filter((array) ($this->hours[(string) $dow] ?? []), fn ($p) => is_array($p) && count($p) === 2 && $p[0] < $p[1]));
    }

    /** @return list<string> */
    public function modeList(): array
    {
        return $this->modes === 'both' ? ['in_person', 'remote'] : [$this->modes];
    }
}
