<?php

namespace App\Models;

use App\Mcp\Access;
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
        return ['scopes' => 'array', 'access' => 'array', 'unlocks' => 'array', 'needs_approval' => 'boolean', 'last_used_at' => 'datetime', 'paused_at' => 'datetime', 'revoked_at' => 'datetime'];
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

    /**
     * صلاحية قديمة أو صلاحية قسم (section.read|write). الربط القديم يبقى على صلاحياته الدقيقة،
     * والجديد (TAS-2967) يحسبها من وضع القسم والأقفال المفتوحة.
     */
    public function allows(string $scope): bool
    {
        if ($this->access === null) {
            return in_array($scope, $this->scopes ?? [], true);
        }
        [$section, $level] = Access::SCOPE_MAP[$scope] ?? [strtok($scope, '.'), str_ends_with($scope, '.write') ? 'write' : 'read'];
        if ($scope === 'orders.read' && ! $this->unlocked('customers') || $scope === 'orders.files' && ! $this->unlocked('customer_files')) {
            return false;
        }

        return Access::satisfies($this->mode($section), $level);
    }

    /** وضع القسم: off|read|write|approve */
    public function mode(string $section): string
    {
        $modes = $this->access ?? Access::fromScopes($this->scopes ?? [], (bool) $this->needs_approval);
        if (isset($modes[$section])) {
            return $modes[$section];
        }
        // قسم أُضيف بعد حفظ الصلاحيات (TAS-3628): الربط المحفوظ بقالب يأخذه من القالب نفسه، وبموافقة التاجر إن كان الربط كله بموافقته
        if ($this->access !== null && isset(Access::TEMPLATES[$this->template ?? ''], Access::SECTIONS[$section])) {
            $mode = Access::template($this->template)[$section];

            return $mode === 'write' && in_array('approve', $this->access, true) && ! in_array('write', $this->access, true) ? 'approve' : $mode;
        }

        return 'off';
    }

    public function modes(): array
    {
        return collect(Access::SECTIONS)->map(fn ($s, $k) => $this->mode($k))->all();
    }

    /** القفل مفتوح بإذن المالك (secrets لا يُفتح أبدًا) */
    public function unlocked(string $lock): bool
    {
        if (in_array($lock, Access::FIXED, true)) {
            return false;
        }

        return in_array($lock, $this->unlocks ?? ($this->access === null ? Access::unlocksFromScopes($this->scopes ?? []) : []), true);
    }

    /** تعديلات هذه الأداة تنتظر موافقة المالك */
    public function needsApproval(?string $tool = null): bool
    {
        if ($this->access === null || ! $tool) {
            return $this->access === null ? (bool) $this->needs_approval : in_array('approve', $this->access, true);
        }

        return $this->mode(Access::sectionOf($tool) ?? '') === 'approve';
    }

    /** يحفظ أوضاع الأقسام والأقفال، ويبقي الصلاحيات القديمة مرادفة لها */
    public function setAccess(array $modes, array $unlocks, ?string $template = null): void
    {
        $modes = Access::clean($modes);
        $unlocks = Access::cleanUnlocks($unlocks);
        $this->forceFill(['access' => $modes, 'unlocks' => $unlocks, 'template' => $template, 'scopes' => Access::toScopes($modes, $unlocks),
            'needs_approval' => in_array('approve', $modes, true)])->save();
    }

    public function paused(): bool
    {
        return $this->paused_at !== null || (bool) ($this->establishment?->settings['mcp']['paused'] ?? false);
    }

    /** إلغاء الربط: الرموز كلها تتوقف فورًا */
    public function revoke(): void
    {
        $this->forceFill(['revoked_at' => now()])->save();
        $this->tokens()->whereNull('revoked_at')->update(['revoked_at' => now()]);
    }
}
