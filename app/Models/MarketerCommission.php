<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** عمولة مسوّق عن دفعة اشتراك: معلّقة حتى available_at، ثم قابلة للسحب، وتُعكس إن استُرد الاشتراك */
class MarketerCommission extends Model
{
    public const KINDS = ['first' => 'أول اشتراك', 'renewal' => 'تجديد', 'reversal' => 'استرداد اشتراك'];

    public const STATUSES = ['pending' => 'معلّقة', 'available' => 'قابلة للسحب', 'requested' => 'في طلب سحب', 'paid' => 'مصروفة', 'reversed' => 'ملغاة'];

    public const TONES = ['pending' => 'badge-warn', 'available' => 'badge-good', 'requested' => 'badge', 'paid' => 'badge', 'reversed' => 'badge-bad'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['base' => 'decimal:2', 'discount' => 'decimal:2', 'paid' => 'decimal:2', 'amount' => 'decimal:2', 'available_at' => 'datetime', 'reversed_at' => 'datetime'];
    }

    public function marketer(): BelongsTo
    {
        return $this->belongsTo(Marketer::class);
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPayment::class, 'subscription_payment_id');
    }

    /** الحالة كما يراها المسوّق: المعلّقة التي انتهت مدتها «قابلة للسحب»، وما في طلب سحب لم يُصرف «في طلب سحب» */
    public function state(): string
    {
        return match (true) {
            $this->status !== 'pending' => $this->status,
            $this->marketer_payout_id !== null => 'requested',
            $this->available_at->isPast() => 'available',
            default => 'pending',
        };
    }

    /** سبب الحالة في كشف المسوّق (TAS-3127) */
    public function reason(): string
    {
        if ($this->kind === 'reversal') {
            return __('خصم عمولة صُرفت سابقًا لأن المتجر استرد اشتراكه');
        }

        return match ($this->state()) {
            'pending' => __('دفع المتجر، وتُستحق بعد انتهاء مدة الاسترداد'),
            'available' => __('مستحقة: دفع المتجر وانتهت مدة الاسترداد'),
            'requested' => __('في طلب صرف قيد المراجعة'),
            'paid' => $this->reversed_at ? __('صُرفت، ثم استُرد الاشتراك فخُصمت من رصيدك') : __('صُرفت إلى حسابك'),
            'reversed' => __('أُلغيت: استرد المتجر اشتراكه خلال مدة الاسترداد'),
            default => '',
        };
    }

    public function stateLabel(): string
    {
        return __(self::STATUSES[$this->state()]);
    }
}
