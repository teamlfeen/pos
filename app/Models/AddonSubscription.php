<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** اشتراك منشأة في إضافة مدفوعة: مدته وتجديده التلقائي مستقلان عن الاشتراك الأساسي */
class AddonSubscription extends Model
{
    protected $guarded = ['id'];

    public const CYCLES = ['monthly' => 'شهري', 'yearly' => 'سنوي'];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'ends_at' => 'datetime',
            'auto_renew' => 'boolean',
            'cancelled_at' => 'datetime',
            'next_renew_at' => 'datetime',
        ];
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    /** فعّالة حتى نهاية الفترة المدفوعة ثم مهلة السداد نفسها التي للاشتراك */
    public function isActive(?\Carbon\CarbonInterface $at = null): bool
    {
        return $this->ends_at !== null && $this->ends_at->copy()->addDays((int) config('platform.grace_days'))->gt($at ?? now());
    }
}
