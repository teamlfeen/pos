<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** ربط مساعد ذكي بمنشأة: من وافق عليه، والصلاحيات، وهل تحتاج التعديلات موافقة التاجر (TAS-2839) */
class McpGrant extends Model
{
    use HasPublicId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['scopes' => 'array', 'needs_approval' => 'boolean', 'last_used_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(McpClient::class, 'mcp_client_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function tokens(): HasMany
    {
        return $this->hasMany(McpToken::class);
    }

    public function allows(string $scope): bool
    {
        return in_array($scope, $this->scopes ?? [], true);
    }

    /** إلغاء الربط: الرموز كلها تتوقف فورًا */
    public function revoke(): void
    {
        $this->forceFill(['revoked_at' => now()])->save();
        $this->tokens()->whereNull('revoked_at')->update(['revoked_at' => now()]);
    }
}
