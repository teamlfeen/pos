<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Laravel\Sanctum\PersonalAccessToken;

/** جلسة تطبيق الموظف على جهاز (TAS-3066): أكسس توكن قصير ورفرش يُستبدل مع كل تجديد، ومدتها ثابتة من أول دخول */
class ApiSession extends Model
{
    use HasPublicId, MassPrunable;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'last_used_at' => 'datetime', 'revoked_at' => 'datetime', 'device' => 'array'];
    }

    /** أقدم محرك ويب تعمل عليه الصفحات بتنسيقها الكامل، والأقدم يأخذ النسخة المتوافقة (BUG-4064). للتشخيص في لوحة المنصة (TAS-3482) */
    public const MIN_WEBVIEW = 111;

    /** الطراز ونظام التشغيل من بيانات الجهاز: «VSTC V2s · Android 11» */
    public function deviceLabel(): ?string
    {
        $d = $this->device ?? [];
        $model = trim(($d['manufacturer'] ?? '').' '.($d['model'] ?? ''));
        $parts = array_filter([$model, isset($d['android']) ? 'Android '.$d['android'] : null]);

        return $parts ? implode(' · ', $parts) : null;
    }

    /** الإصدار الرئيسي لمحرك الويب (97 من 97.0.4692.98) */
    public function webviewMajor(): ?int
    {
        return preg_match('/^(\d+)\./', (string) ($this->device['webview'] ?? ''), $m) ? (int) $m[1] : null;
    }

    public function webviewOld(): bool
    {
        $major = $this->webviewMajor();

        return $major !== null && $major < self::MIN_WEBVIEW;
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function accessTokens(): HasMany
    {
        return $this->hasMany(PersonalAccessToken::class, 'api_session_id');
    }

    public function refreshTokens(): HasMany
    {
        return $this->hasMany(ApiRefreshToken::class, 'api_session_id');
    }

    /** السارية: لم تُلغَ ولم تنتهِ مدتها */
    public function scopeActive(Builder $q): void
    {
        $q->whereNull('revoked_at')->where('expires_at', '>', now());
    }

    public function isActive(): bool
    {
        return $this->revoked_at === null && $this->expires_at->isFuture();
    }

    /** المنتهية والملغاة تُحذف بعد 30 يومًا (ومعها بصمات الرفرش) */
    public function prunable(): Builder
    {
        return static::query()->where(fn ($q) => $q->where('expires_at', '<', now()->subDays(30))->orWhere('revoked_at', '<', now()->subDays(30)));
    }
}
