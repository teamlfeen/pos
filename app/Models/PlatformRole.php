<?php

namespace App\Models;

use App\Platform\AdminAccess;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * دور في فريق المنصة (TAS-3177): مستوى لكل مجال في permissions ({area: view|manage})، أو full_access لكل شيء.
 * دور النظام («مدير المنصة») لا يُحذف ولا تُنزع صلاحياته الكاملة.
 */
class PlatformRole extends Model
{
    protected $fillable = ['name', 'description', 'department_id', 'full_access', 'permissions'];

    protected function casts(): array
    {
        return ['permissions' => 'array', 'full_access' => 'boolean', 'is_system' => 'boolean'];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(PlatformDepartment::class, 'department_id');
    }

    public function members(): HasMany
    {
        return $this->hasMany(PlatformAdmin::class, 'role_id');
    }

    /** مستوى الدور في المجال: manage أو view أو null */
    public function level(string $area): ?string
    {
        return $this->full_access ? 'manage' : (($this->permissions ?? [])[$area] ?? null);
    }

    public function allows(string $area, string $level = 'view'): bool
    {
        $has = $this->level($area);

        return $has === 'manage' || ($has === 'view' && $level === 'view');
    }

    /** هل يملك هذا الدور كل ما يملكه دور آخر؟ (لا يمنح المشرف غيره أكثر مما عنده) */
    public function covers(self $other): bool
    {
        if ($this->full_access) {
            return true;
        }
        if ($other->full_access) {
            return false;
        }

        return collect($other->permissions ?? [])->every(fn ($level, $area) => $this->allows($area, $level));
    }

    /** ملخص قصير: «كل الصلاحيات» أو أسماء المجالات بمستوياتها */
    public function summary(): array
    {
        if ($this->full_access) {
            return [[__('كل الصلاحيات'), 'manage']];
        }
        $areas = AdminAccess::areas();

        return collect($this->permissions ?? [])->filter(fn ($l, $a) => isset($areas[$a]))
            ->sortBy(fn ($l, $a) => array_search($a, array_keys($areas), true))
            ->map(fn ($l, $a) => [__($areas[$a][0]), $l])->values()->all();
    }
}
