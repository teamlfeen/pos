<?php

namespace App\Models;

use App\Platform\AdminAccess;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;

/**
 * مشرف المنصة: يدير المتاجر والباقات والاشتراكات (حارس platform، منفصل عن مستخدمي المتاجر).
 * له قسم ودور (TAS-3177)، والمشرف الذي يُنشأ بلا دور (السيدر والاختبارات) يأخذ دور الصلاحيات الكاملة.
 */
class PlatformAdmin extends Authenticatable
{
    use Notifiable;

    protected $fillable = ['name', 'email', 'phone', 'password', 'is_active', 'department_id', 'role_id', 'job_title'];

    protected $attributes = ['is_active' => true];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery', 'invite_token'];

    protected static function booted(): void
    {
        static::creating(function (self $admin) {
            if (! $admin->role_id) {
                $role = PlatformRole::query()->where('full_access', true)->orderByDesc('is_system')->orderBy('id')->first();
                $admin->role_id = $role?->id;
                $admin->department_id ??= $role?->department_id;
            }
        });
    }

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
            'invited_at' => 'datetime',
            'password_set_at' => 'datetime',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(PlatformRole::class, 'role_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(PlatformDepartment::class, 'department_id');
    }

    public function hasFullAccess(): bool
    {
        return (bool) $this->role?->full_access;
    }

    /** هل يفتح المجال (view) أو يعدّل فيه (manage)؟ */
    public function allows(string $area, string $level = 'view'): bool
    {
        return (bool) $this->role?->allows($area, $level);
    }

    /** المستوى في المجال للعرض: manage أو view أو null */
    public function levelIn(string $area): ?string
    {
        return $this->role?->level($area);
    }

    /** دعوة لم تُقبل بعد: لم يعيّن كلمة مروره */
    public function isInvited(): bool
    {
        return $this->invite_token !== null && $this->password_set_at === null;
    }

    public function status(): string
    {
        return ! $this->is_active ? 'disabled' : ($this->isInvited() ? 'invited' : 'active');
    }

    /** عدد المشرفين النشطين بصلاحيات كاملة، عدا المذكور (لئلا تبقى المنصة بلا مدير) */
    public static function otherFullAdmins(?self $except = null): int
    {
        return self::query()->where('is_active', true)
            ->when($except, fn ($q) => $q->whereKeyNot($except->id))
            ->whereIn('role_id', DB::table('platform_roles')->where('full_access', true)->select('id'))
            ->count();
    }

    /** مسار القسم في القائمة لا يُعرض لمن لا يفتحه */
    public function canOpenRoute(string $route): bool
    {
        $area = AdminAccess::areaOf($route);

        return $area === '' || ($area === null ? $this->hasFullAccess() : $this->allows($area));
    }
}
