<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** نسخة مثبتة من تطبيق سطح المكتب (TAS-3110): ترخيصها فعّال ما دام revoked_at فارغًا */
class DesktopDevice extends Model
{
    use HasPublicId;

    protected $guarded = ['id'];

    protected $hidden = ['token_hash'];

    public const PLATFORMS = ['win32' => 'ويندوز', 'darwin' => 'ماك'];

    public const REASONS = [
        'subscription_cancelled' => 'أُلغي الاشتراك',
        'merchant' => 'أبطله التاجر',
        'platform' => 'أبطله مشرف المنصة',
        'replaced' => 'رُبط الجهاز من جديد',
    ];

    /** يُعد الجهاز متصلًا إن تحقق خلال هذه الدقائق (يتحقق كل 30 دقيقة وعند كل تشغيل) */
    public const ONLINE_MINUTES = 45;

    protected function casts(): array
    {
        return ['last_seen_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->whereNull('revoked_at');
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    public function isOnline(): bool
    {
        return ! $this->isRevoked() && $this->last_seen_at?->gt(now()->subMinutes(self::ONLINE_MINUTES));
    }

    public function platformLabel(): string
    {
        return __(self::PLATFORMS[$this->platform] ?? $this->platform);
    }

    public function reasonLabel(): string
    {
        return __(self::REASONS[$this->revoked_reason] ?? (string) $this->revoked_reason);
    }
}
