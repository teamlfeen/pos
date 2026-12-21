<?php

namespace App\Models;

use App\Platform\DesktopLicenses;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** اشتراك المنشأة في المنصة (صف واحد لكل منشأة) */
class Subscription extends Model
{
    protected $guarded = ['id'];

    public const STATUSES = ['pending' => 'بانتظار الدفع', 'trial' => 'تجربة مجانية', 'active' => 'فعال', 'suspended' => 'موقوف', 'cancelled' => 'ملغى'];

    public const CYCLES = ['monthly' => 'شهري', 'yearly' => 'سنوي', 'biennial' => 'سنتان'];

    /** الحالة الفعلية بعد مقارنة التواريخ */
    public const STATES = [
        'pending' => ['بانتظار الدفع', 'badge-warn'],
        'trial' => ['تجربة مجانية', 'badge-warn'],
        'active' => ['فعال', 'badge-good'],
        'grace' => ['مهلة السداد', 'badge-warn'],
        'expired' => ['منتهٍ', 'badge-bad'],
        'suspended' => ['موقوف', 'badge-bad'],
        'cancelled' => ['ملغى', 'badge-bad'],
    ];

    /** الإلغاء من أي مسار (المالك، أو استرداد المشرف، أو تعديله المباشر) يُبطل نسخ سطح المكتب أولًا ثم يُحفظ (TAS-3110) */
    protected static function booted(): void
    {
        static::saving(function (Subscription $sub) {
            if ($sub->status === 'cancelled' && ($sub->isDirty('status') || ! $sub->exists) && $sub->establishment_id) {
                DesktopLicenses::revokeAll(Establishment::findOrFail($sub->establishment_id), 'subscription_cancelled');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'trial_ends_at' => 'datetime',
            'ends_at' => 'datetime',
            'reminded_for' => 'datetime',
            'last_call_for' => 'datetime',
            'ended_notified_for' => 'datetime',
            'requested_at' => 'datetime',
            'pay_by' => 'datetime',
            'started_at' => 'datetime',
            'cancel_requested_at' => 'datetime',
            'cancel_refund' => 'boolean',
            'refund_amount' => 'decimal:2',
            'refunded_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'auto_renew' => 'boolean',
            'next_renew_at' => 'datetime',
            'price_terms' => 'array',
            'services' => 'array',
            'price_change_at' => 'datetime',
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
        if ($this->status === 'pending') {
            return $this->pay_by && $this->pay_by->lte($at) ? 'expired' : 'pending';
        }
        if ($this->status === 'trial') {
            return $this->trial_ends_at && $this->trial_ends_at->lte($at) ? 'expired' : 'trial';
        }
        if (! $this->ends_at || $this->ends_at->gt($at)) {
            return 'active';
        }
        // من ألغى بلا استرداد يبقى حتى نهاية الفترة المدفوعة ثم يتوقف، بلا مهلة سداد
        if ($this->cancel_requested_at && ! $this->cancel_refund) {
            return 'cancelled';
        }

        return $this->ends_at->copy()->addDays((int) config('platform.grace_days'))->gt($at) ? 'grace' : 'expired';
    }

    public function allowsAccess(): bool
    {
        return in_array($this->state(), ['pending', 'trial', 'active', 'grace'], true);
    }

    public function stateLabel(): string
    {
        return __(self::STATES[$this->state()][0]);
    }

    public function stateBadge(): string
    {
        return self::STATES[$this->state()][1];
    }

    /** تاريخ النهاية الذي يهم المالك الآن (مهلة الدفع الأول، أو المهلة، أو الفترة المدفوعة) */
    public function endsOn(): ?CarbonInterface
    {
        return match ($this->status) {
            'pending' => $this->pay_by,
            'trial' => $this->trial_ends_at,
            default => $this->ends_at,
        };
    }

    /**
     * نهاية ضمان الاسترداد الكامل: يبدأ من أول دفعة ولا يتجاوز الفترة المدفوعة،
     * وحده الأقصى platform.guarantee_days (شهر من أول دفعة، TAS-3179) — طلب حسن #18
     */
    public function guaranteeEndsOn(): ?CarbonInterface
    {
        if (! $this->started_at) {
            return null;
        }
        $max = $this->started_at->copy()->addDays((int) config('platform.guarantee_days'));

        return $this->ends_at && $this->ends_at->lt($max) ? $this->ends_at->copy() : $max;
    }

    /** يحق للمالك استرداد كامل ما دفعه: الضمان ساري، ولم يُستخدم من قبل */
    public function inGuarantee(?CarbonInterface $at = null): bool
    {
        $end = $this->guaranteeEndsOn();

        return $end !== null && $end->gt($at ?? now()) && ! $this->refunded_at;
    }

    /** الأيام المتبقية من الضمان */
    public function guaranteeDaysLeft(): int
    {
        $end = $this->guaranteeEndsOn();

        return $end ? max(0, (int) ceil(now()->diffInSeconds($end, false) / 86400)) : 0;
    }

    /** ما دفعه المالك فعلًا (بلا الدفعات المجانية): هو مبلغ الاسترداد في مدة الضمان */
    public function paidTotal(): float
    {
        return (float) SubscriptionPayment::query()->where('establishment_id', $this->establishment_id)->where('method', '!=', 'free')->sum('amount');
    }

    /** طلب إلغاء قائم لم يُنفَّذ بعد */
    public function hasOpenCancellation(): bool
    {
        return $this->cancel_requested_at !== null && $this->status !== 'cancelled';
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
