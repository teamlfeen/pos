<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** اشتراك المنشأة في المنصة (صف واحد لكل منشأة) */
class Subscription extends Model
{
    protected $guarded = ['id'];

    public const STATUSES = ['trial' => 'تجربة', 'active' => 'فعال', 'suspended' => 'موقوف', 'cancelled' => 'ملغى'];

    public const CYCLES = ['monthly' => 'شهري', 'yearly' => 'سنوي'];

    /** الحالة الفعلية بعد مقارنة التواريخ */
    public const STATES = [
        'trial' => ['فترة تجربة', 'badge-warn'],
        'active' => ['فعال', 'badge-good'],
        'grace' => ['مهلة السداد', 'badge-warn'],
        'expired' => ['منتهٍ', 'badge-bad'],
        'suspended' => ['موقوف', 'badge-bad'],
        'cancelled' => ['ملغى', 'badge-bad'],
    ];

    protected function casts(): array
    {
        return [
            'trial_ends_at' => 'datetime',
            'ends_at' => 'datetime',
            'reminded_for' => 'datetime',
            'requested_at' => 'datetime',
        ];
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function requestedPlan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'requested_plan_id');
    }

    public function state(?CarbonInterface $at = null): string
    {
        $at ??= now();
        if (in_array($this->status, ['suspended', 'cancelled'], true)) {
            return $this->status;
        }
        if ($this->status === 'trial') {
            return $this->trial_ends_at && $this->trial_ends_at->lte($at) ? 'expired' : 'trial';
        }
        if (! $this->ends_at || $this->ends_at->gt($at)) {
            return 'active';
        }

        return $this->ends_at->copy()->addDays((int) config('platform.grace_days'))->gt($at) ? 'grace' : 'expired';
    }

    public function allowsAccess(): bool
    {
        return in_array($this->state(), ['trial', 'active', 'grace'], true);
    }

    public function stateLabel(): string
    {
        return __(self::STATES[$this->state()][0]);
    }

    public function stateBadge(): string
    {
        return self::STATES[$this->state()][1];
    }

    /** تاريخ النهاية الذي يهم المالك الآن (التجربة أو الفترة المدفوعة) */
    public function endsOn(): ?CarbonInterface
    {
        return $this->status === 'trial' ? $this->trial_ends_at : $this->ends_at;
    }

    /** الأيام المتبقية (null = بلا نهاية) */
    public function daysLeft(): ?int
    {
        $end = $this->endsOn();

        return $end ? max(0, (int) ceil(now()->diffInSeconds($end, false) / 86400)) : null;
    }

    /** المدة المتبقية بصيغة عربية سليمة: يوم واحد، يومان، 3 أيام، 11 يومًا */
    public static function daysText(int $n): string
    {
        return match (true) {
            $n <= 1 => __('يوم واحد'),
            $n === 2 => __('يومان'),
            $n <= 10 => __(':count أيام', ['count' => $n]),
            default => __(':count يومًا', ['count' => $n]),
        };
    }
}
