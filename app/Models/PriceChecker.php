<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** جهاز معاينة الأسعار للعملاء (TAS-2902): مربوط بفرع، ينتظر الربط (pair_code/pair_token) أو مربوط (secret) */
class PriceChecker extends Model
{
    use HasPublicId;

    protected $guarded = ['id'];

    protected $hidden = ['secret', 'pair_token'];

    /** دقائق صلاحية رمز الربط */
    public const TTL_MINUTES = 15;

    /** يُعد الجهاز متصلًا إن طلب الشاشة خلال هذه الدقائق (الشاشة تنبض كل دقيقة) */
    public const ONLINE_MINUTES = 3;

    protected function casts(): array
    {
        return ['pair_expires_at' => 'datetime', 'paired_at' => 'datetime', 'last_seen_at' => 'datetime'];
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function isPaired(): bool
    {
        return $this->secret !== null && $this->paired_at !== null;
    }

    public function pairOpen(): bool
    {
        return ! $this->isPaired() && $this->pair_token && $this->pair_expires_at?->isFuture();
    }

    public function isOnline(): bool
    {
        return $this->last_seen_at?->gt(now()->subMinutes(self::ONLINE_MINUTES)) ?? false;
    }
}
