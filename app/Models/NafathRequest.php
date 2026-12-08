<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** طلب نفاذ للتحقق من هوية المالك أو المفوض عند طلب التوثيق (TAS-2961) */
class NafathRequest extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['polled_at' => 'datetime', 'completed_at' => 'datetime', 'consent_at' => 'datetime'];
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    /** ثوانٍ متبقية قبل انتهاء الطلب في تطبيق نفاذ */
    public function secondsLeft(): int
    {
        return max(0, (int) config('nafath.expires', 180) - (int) $this->created_at->diffInSeconds(now()));
    }
}
