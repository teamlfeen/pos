<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * إضافة المنشأة (TAS-2882): مجانية فعّلتها، أو اشترتها مرة واحدة (بلا انتهاء)، أو اشتراك شهري/سنوي يتجدد،
 * أو تجربة مجانية محددة المدة. مدتها وتجديدها مستقلان عن الاشتراك الأساسي.
 */
class AddonSubscription extends Model
{
    protected $guarded = ['id'];

    public const CYCLES = ['monthly' => 'شهري', 'yearly' => 'سنوي', 'once' => 'شراء لمرة واحدة', 'free' => 'مجانية', 'trial' => 'تجربة مجانية'];

    /** الحالة => [التسمية، الشارة] */
    public const STATES = [
        'active' => ['فعّالة', 'badge-good'],
        'owned' => ['مملوكة', 'badge-good'],
        'trial' => ['تجربة', 'badge-warn'],
        'overdue' => ['متأخرة السداد', 'badge-bad'],
        'expired' => ['منتهية', 'badge'],
        'cancelled' => ['ملغاة', 'badge'],
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'started_at' => 'datetime',
            'ends_at' => 'datetime',
            'trial_ends_at' => 'datetime',
            'auto_renew' => 'boolean',
            'cancelled_at' => 'datetime',
            'next_renew_at' => 'datetime',
            'reminded_for' => 'datetime',
        ];
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function recurring(): bool
    {
        return in_array($this->cycle, ['monthly', 'yearly'], true);
    }

    /**
     * فعّالة: المشتراة مرة واحدة والمجانية دائمًا (ما لم تُلغَ)، والتجربة حتى نهايتها، والاشتراك حتى نهاية الفترة المدفوعة
     * ثم مهلة السداد نفسها التي للاشتراك الأساسي (بعدها تُوقف لعدم الدفع).
     */
    public function isActive(?\Carbon\CarbonInterface $at = null): bool
    {
        $at ??= now();

        return match ($this->cycle) {
            'once', 'free' => $this->cancelled_at === null,
            'trial' => $this->ends_at !== null && $this->ends_at->gt($at),
            default => $this->ends_at !== null && $this->ends_at->copy()->addDays((int) config('platform.grace_days'))->gt($at),
        };
    }

    public function state(): string
    {
        return match (true) {
            $this->cancelled_at !== null && in_array($this->cycle, ['once', 'free'], true) => 'cancelled',
            ! $this->isActive() => 'expired',
            $this->cycle === 'once' => 'owned',
            $this->cycle === 'trial' => 'trial',
            $this->recurring() && $this->ends_at->isPast() => 'overdue',
            default => 'active',
        };
    }

    public function stateLabel(): string
    {
        return __(self::STATES[$this->state()][0]);
    }

    public function stateBadge(): string
    {
        return self::STATES[$this->state()][1];
    }

    public function cycleLabel(): string
    {
        return __(self::CYCLES[$this->cycle] ?? $this->cycle);
    }
}
