<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** رمز دخول (ساعة) أو تجديد (60 يومًا) لربط MCP؛ يُحفظ بصمته فقط (TAS-2839) */
class McpToken extends Model
{
    protected $guarded = ['id'];

    public const ACCESS_TTL = 3600;

    public const REFRESH_DAYS = 60;

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function grant(): BelongsTo
    {
        return $this->belongsTo(McpGrant::class, 'mcp_grant_id');
    }

    /** يصدر رمزًا جديدًا ويعيد نصه (لا يُعرض مرة أخرى) */
    public static function issue(McpGrant $grant, string $type): string
    {
        $plain = ($type === 'access' ? 'mcp_at_' : 'mcp_rt_').Str::random(48);
        self::create(['mcp_grant_id' => $grant->id, 'type' => $type, 'token_hash' => hash('sha256', $plain),
            'expires_at' => $type === 'access' ? now()->addSeconds(self::ACCESS_TTL) : now()->addDays(self::REFRESH_DAYS)]);

        return $plain;
    }

    /** الرمز الساري من نوعه، وربطه غير ملغى */
    public static function findValid(?string $plain, string $type): ?self
    {
        if (! $plain) {
            return null;
        }
        $t = self::with('grant.user', 'grant.establishment')->where('token_hash', hash('sha256', $plain))->where('type', $type)->first();

        return $t && ! $t->revoked_at && $t->expires_at->isFuture() && $t->grant && ! $t->grant->revoked_at ? $t : null;
    }
}
