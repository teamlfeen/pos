<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Models\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** عضوية مشترك في النادي (TAS-3615). الحالة محسوبة من التواريخ: قادمة، نشطة، مجمّدة، منتهية، مستنفدة، ملغاة */
class GymMembership extends Model
{
    use HasPublicId;

    public const STATES = ['upcoming' => 'لم تبدأ بعد', 'active' => 'نشطة', 'frozen' => 'مجمّدة', 'expired' => 'منتهية', 'exhausted' => 'استُنفدت الزيارات', 'cancelled' => 'ملغاة'];

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'active', 'source' => 'manual', 'freeze_days_used' => 0, 'freezes_used' => 0, 'visits_used' => 0, 'pt_sessions_left' => 0,
        'freeze_days_total' => 0, 'freeze_times_total' => 0];

    protected function casts(): array
    {
        return ['starts_on' => DateOnly::class, 'ends_on' => DateOnly::class, 'frozen_from' => DateOnly::class, 'frozen_until' => DateOnly::class, 'cancelled_at' => 'datetime', 'last_checkin_at' => 'datetime',
            'visits_total' => 'integer', 'visits_used' => 'integer', 'freeze_days_total' => 'integer', 'freeze_times_total' => 'integer', 'freeze_days_used' => 'integer', 'freezes_used' => 'integer', 'pt_sessions_left' => 'integer', 'perks' => 'array'];
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(GymPlan::class, 'gym_plan_id');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(GymMembershipLog::class)->latest('id');
    }

    public function checkins(): HasMany
    {
        return $this->hasMany(GymCheckin::class)->latest()->latest('id');
    }

    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now(config('app.display_timezone'))->startOfDay();
    }

    public function state(?CarbonImmutable $on = null): string
    {
        $d = ($on ?? self::today())->toDateString();
        if ($this->status === 'cancelled') {
            return 'cancelled';
        }
        if ($d < $this->starts_on->toDateString()) {
            return 'upcoming';
        }
        if ($d > $this->ends_on->toDateString()) {
            return 'expired';
        }
        if ($this->isFrozenOn($d)) {
            return 'frozen';
        }
        if ($this->visits_total !== null && $this->visits_used >= $this->visits_total) {
            return 'exhausted';
        }

        return 'active';
    }

    public function isFrozenOn(string $date): bool
    {
        return $this->frozen_from && $this->frozen_until && $date >= $this->frozen_from->toDateString() && $date <= $this->frozen_until->toDateString();
    }

    /** تجميد قائم أو قادم */
    public function hasFreeze(): bool
    {
        return $this->frozen_until && $this->frozen_until->toDateString() >= self::today()->toDateString();
    }

    public function stateLabel(): string
    {
        return __(self::STATES[$this->state()]);
    }

    /** الأيام المتبقية حتى النهاية (شاملة اليوم) */
    public function daysLeft(): int
    {
        $today = self::today();
        $from = $this->starts_on->greaterThan($today) ? CarbonImmutable::parse($this->starts_on->toDateString()) : $today;

        return max(0, (int) $from->diffInDays(CarbonImmutable::parse($this->ends_on->toDateString()), false) + 1);
    }

    /** «بقي 12 يومًا» أو «تنتهي اليوم» */
    public static function daysLabel(int $days): string
    {
        return $days < 1 ? __('منتهية') : ($days === 1 ? __('آخر يوم') : __('بقي :d', ['d' => GymPlan::countLabel($days, 'day')]));
    }

    public function freezeDaysLeft(): int
    {
        return max(0, $this->freeze_days_total - $this->freeze_days_used);
    }

    public function freezesLeft(): int
    {
        return max(0, $this->freeze_times_total - $this->freezes_used);
    }

    public function visitsLeft(): ?int
    {
        return $this->visits_total !== null ? max(0, $this->visits_total - $this->visits_used) : null;
    }

    public function holderName(): string
    {
        return $this->party?->name ?? __('مشترك');
    }
}
