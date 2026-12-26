<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** رمز وصول أو تجديد لربط تطبيق بمنشأة (TAS-3371، المرحلة 5): يُحفظ ببصمته فقط */
class ApiAppToken extends Model
{
    public const UPDATED_AT = null;

    public const PREFIX = ['access' => 'lf_oat_', 'refresh' => 'lf_ort_'];

    /** مدة رمز الوصول بالثواني، ورمز التجديد بالأيام */
    public const ACCESS_TTL = 3600;

    public const REFRESH_DAYS = 90;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function key(): BelongsTo
    {
        return $this->belongsTo(ApiKey::class, 'api_key_id');
    }

    public static function issue(ApiKey $key, string $kind): string
    {
        $token = self::PREFIX[$kind].Str::random(48);
        self::create(['api_key_id' => $key->id, 'kind' => $kind, 'token_hash' => hash('sha256', $token), 'created_at' => now(),
            'expires_at' => $kind === 'access' ? now()->addSeconds(self::ACCESS_TTL) : now()->addDays(self::REFRESH_DAYS)]);

        return $token;
    }

    /** الرمز الصالح بنوعه: غير ملغى ولا منتهٍ، وربطه قائم */
    public static function findValid(?string $token, string $kind): ?self
    {
        if (! is_string($token) || ! str_starts_with($token, self::PREFIX[$kind]) || strlen($token) !== strlen(self::PREFIX[$kind]) + 48) {
            return null;
        }
        $row = self::query()->where('token_hash', hash('sha256', $token))->where('kind', $kind)->whereNull('revoked_at')->where('expires_at', '>', now())->first();

        return $row && $row->key?->isActive() && $row->key->api_app_id ? $row : null;
    }
}
