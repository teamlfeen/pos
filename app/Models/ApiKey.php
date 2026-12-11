<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * مفتاح الواجهة البرمجية العامة للمنشأة (TAS-3371): يُحفظ ببصمته sha256 فقط ويُعرض مرة واحدة عند إنشائه،
 * وله نطاقات وحد طلبات بالدقيقة وعناوين IP مسموحة، ويُلغى أو يُدوَّر (التدوير يمنح القديم مهلة اختيارية).
 */
class ApiKey extends Model
{
    use HasPublicId;

    public const PREFIX = ['live' => 'lf_live_', 'test' => 'lf_test_'];

    /** حدود الطلبات المتاحة في الدقيقة */
    public const LIMITS = [60, 120, 300, 600];

    /** مهلة المفتاح القديم عند التدوير بالساعات (0 = يتوقف فورًا) */
    public const GRACE = [0 => 'فورًا', 1 => 'بعد ساعة', 24 => 'بعد يوم', 168 => 'بعد أسبوع'];

    protected $guarded = ['id'];

    protected $hidden = ['key_hash'];

    protected function casts(): array
    {
        return ['scopes' => 'array', 'allowed_ips' => 'array', 'rate_limit' => 'integer',
            'last_used_at' => 'datetime', 'expires_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** التطبيق الخارجي إن كان المفتاح ربط OAuth (TAS-3371، المرحلة 5) */
    public function app(): BelongsTo
    {
        return $this->belongsTo(ApiApp::class, 'api_app_id');
    }

    public function requests(): HasMany
    {
        return $this->hasMany(ApiRequest::class);
    }

    /** ينشئ قيمة جديدة للمفتاح ويحفظ بصمتها، ويرجع النص الكامل (لا يُحفظ في أي مكان) */
    public function issue(): string
    {
        $key = self::PREFIX[$this->mode ?: 'live'].Str::random(40);
        $this->forceFill(['key_hash' => self::hash($key), 'key_hint' => substr($key, 0, 8).'…'.substr($key, -4)])->save();

        return $key;
    }

    public static function hash(string $key): string
    {
        return hash('sha256', $key);
    }

    /** المفتاح الصالح بقيمته: غير ملغى ولا منتهٍ */
    public static function findActive(?string $key): ?self
    {
        if (! $key || ! preg_match('/^lf_(live|test)_[A-Za-z0-9]{40}$/', $key)) {
            return null;
        }
        $row = static::query()->where('key_hash', self::hash($key))->first();

        return $row?->isActive() ? $row : null;
    }

    public function isActive(): bool
    {
        return ! $this->revoked_at && (! $this->expires_at || $this->expires_at->isFuture());
    }

    public function status(): string
    {
        return $this->revoked_at ? 'revoked' : ($this->expires_at && ! $this->expires_at->isFuture() ? 'expired' : ($this->expires_at ? 'expiring' : 'active'));
    }

    public function allows(string $scope): bool
    {
        return in_array($scope, $this->scopes ?? [], true);
    }

    public function allowsIp(?string $ip): bool
    {
        return ! $this->allowed_ips || ($ip && IpUtils::checkIp($ip, $this->allowed_ips));
    }
}
