<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * تطبيق خارجي يتصل بالمنشآت عبر OAuth (TAS-3371، المرحلة 5). يسجّله المطوّر من منشأته، والسر يُعرض مرة واحدة ويُحفظ ببصمته.
 * كل منشأة توافق عليه يصير لها مفتاح (ApiKey بـ api_app_id) بالنطاقات التي وافقت عليها.
 */
class ApiApp extends Model
{
    use HasPublicId;

    public const CLIENT_PREFIX = 'lf_app_';

    public const SECRET_PREFIX = 'lf_sec_';

    protected $guarded = ['id'];

    protected $hidden = ['secret_hash'];

    protected function casts(): array
    {
        return ['redirect_uris' => 'array', 'scopes' => 'array'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    /** الربط بالمنشآت (مفاتيحها) */
    public function connections(): HasMany
    {
        return $this->hasMany(ApiKey::class);
    }

    public static function newClientId(): string
    {
        return self::CLIENT_PREFIX.Str::lower(Str::random(24));
    }

    /** سر جديد يُحفظ ببصمته، ويرجع النص الكامل (لا يُحفظ في أي مكان) */
    public function issueSecret(): string
    {
        $secret = self::SECRET_PREFIX.Str::random(40);
        $this->forceFill(['secret_hash' => hash('sha256', $secret), 'secret_hint' => substr($secret, 0, 8).'…'.substr($secret, -4)])->save();

        return $secret;
    }

    public function checkSecret(?string $secret): bool
    {
        return is_string($secret) && $secret !== '' && hash_equals($this->secret_hash, hash('sha256', $secret));
    }

    public function allowsRedirect(?string $uri): bool
    {
        return is_string($uri) && in_array($uri, $this->redirect_uris ?? [], true);
    }
}
