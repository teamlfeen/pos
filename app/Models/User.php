<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['establishment_id', 'name', 'email', 'phone', 'role', 'role_id', 'all_branches', 'is_active', 'password', 'custody_limit', 'pos_pin', 'cash_register_ids'])]
#[Hidden(['password', 'remember_token', 'pos_pin', 'two_factor_secret', 'two_factor_recovery'])]
class User extends Authenticatable
{
    use HasPublicId;

    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    public const ROLES = [
        'owner' => 'مالك',
        'manager' => 'مدير فرع',
        'cashier' => 'كاشير',
        'storekeeper' => 'أمين مستودع',
        'employee' => 'موظف',
    ];

    public const LEGACY_ROLES = ['manager' => 'مدير فرع', 'cashier' => 'كاشير', 'employee' => 'موظف صالة', 'storekeeper' => 'أمين مستودع'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    /** النقد اللي في عهدته الآن (رصيد حساب العهدة: تحصيلات التوصيل + التحصيلات الميدانية) */
    public function custodyBalance(): float
    {
        return round((float) (FinancialAccount::where('custodian_id', $this->id)->value('balance') ?? 0), 2);
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'password' => 'hashed',
            'ui_prefs' => 'array',
            'all_branches' => 'boolean',
            'pos_pin' => 'hashed',
            'is_active' => 'boolean',
            'custody_limit' => 'decimal:2',
            'last_login_at' => 'datetime',
            'cash_register_ids' => 'array',
            'password_set_at' => 'datetime',
            'invited_at' => 'datetime',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // من يُنشأ بكلمة مرور (التسجيل، والسيدر) كلمته معيّنة؛ والمدعو يمرّر password_set_at = null صراحة
        static::creating(function (User $user) {
            if (! array_key_exists('password_set_at', $user->getAttributes())) {
                $user->password_set_at = now();
            }
        });
        // المستخدم الموقوف يخرج من تطبيق الموظف على كل أجهزته (TAS-3066)، ومن جلسات المتصفح و«تذكرني» (BUG-4574)
        static::updated(function (User $user) {
            if ($user->wasChanged('is_active') && ! $user->is_active) {
                \App\Services\ApiSessions::revokeAll($user, 'deactivated');
                \Illuminate\Support\Facades\DB::table('sessions')->where('user_id', $user->id)->delete();
                static::whereKey($user->id)->update(['remember_token' => \Illuminate\Support\Str::random(60)]);
            }
            // بطاقة الموظف في المحفظة (TAS-3938): تظهر موقوفة عند الإيقاف، وتتبع تغيّر الدور
            if ($user->wasChanged(['is_active', 'role', 'role_id', 'establishment_id'])) {
                \App\Wallet\StaffPass::forUser($user);
            }
        });
        // وعند الحذف تبقى البطاقة بلا صاحب (user_id = null) فتظهر موقوفة
        static::deleting(fn (User $user) => \App\Wallet\StaffPass::forUser($user));
    }

    public function apiSessions(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ApiSession::class);
    }

    /** مدة بقاء الإشعار في الجرس بعد فتحه (TAS-3235) */
    public const BELL_READ_HOURS = 24;

    /** إشعارات الجرس: غير المقروء أولًا، ثم ما فُتح خلال آخر 24 ساعة، والأحدث أولًا */
    public function bellNotifications(int $limit = 8): \Illuminate\Support\Collection
    {
        return $this->notifications()->reorder()
            ->where(fn ($q) => $q->whereNull('read_at')->orWhere('read_at', '>=', now()->subHours(self::BELL_READ_HOURS)))
            ->orderByRaw('CASE WHEN read_at IS NULL THEN 0 ELSE 1 END')->latest()->limit($limit)->get();
    }

    /** مدعو لم يعيّن كلمة مروره بعد */
    public function isPendingInvite(): bool
    {
        return $this->password_set_at === null;
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    /** ملف الموظف المرتبط بالحساب (جنسيته تحدد لغة الواجهة الإضافية) */
    public function employee(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Employee::class);
    }

    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class)->withPivot('role');
    }

    public function isOwner(): bool
    {
        return $this->role === 'owner';
    }

    public function roleModel(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    public function roleName(): string
    {
        return $this->isOwner() ? __('مالك') : ($this->roleModel?->name ?? __(self::ROLES[$this->role] ?? $this->role));
    }

    /** المالك له كل شي، والباقي حسب الدور */
    public function hasPermission(string $permission): bool
    {
        if (! ($this->is_active ?? true)) {
            return false;
        }

        if ($this->isOwner()) {
            return true;
        }
        // مستخدم قديم بدون دور مخصص: صلاحيات الدور الجاهز المقابل
        $permissions = $this->roleModel?->permissions
            ?? Role::expand(Role::DEFAULTS[self::LEGACY_ROLES[$this->role] ?? ''] ?? []);
        // الصلاحية الفرعية تحتاج صلاحية قسمها أيضًا
        $parent = Role::parentOf($permission);

        return in_array($permission, $permissions, true) && ($parent === null || in_array($parent, $permissions, true));
    }

    /** إجراء من سجل الصلاحيات (invoices.print): المالك له كل شي، والدور القديم يُوسَّع إلى إجراءات صفحاته */
    public function canAction(string $key): bool
    {
        if (! ($this->is_active ?? true)) {
            return false;
        }
        if ($this->isOwner()) {
            return true;
        }

        return in_array($key, \App\Support\Permissions::normalize($this->roleModel?->permissions
            ?? Role::expand(Role::DEFAULTS[self::LEGACY_ROLES[$this->role] ?? ''] ?? [])), true);
    }

    /** هل يفتح المسار؟ (المسارات المفتوحة وغير المسجلة في السجل تمر) */
    public function canRoute(string $route, string $method = 'GET'): bool
    {
        $key = \App\Support\Permissions::keyFor($route, $method);

        return $key === null || $this->canAction($key);
    }

    /** على كل فروع المنشأة: المالك، ومن اختير له «كل الفروع» (TAS-4274) */
    public function onAllBranches(): bool
    {
        return $this->isOwner() || (bool) $this->all_branches;
    }

    /** الفروع اللي يشتغل عليها: المالك ومن له «كل الفروع» كل فروع المنشأة، والباقي حسب الربط */
    public function branchIds(): Collection
    {
        $load = fn () => $this->onAllBranches()
            ? Branch::where('establishment_id', $this->establishment_id)->pluck('id')
            : $this->branches()->pluck('branches.id');

        // تُستدعى مرات في الطلب الواحد (القائمة، والتنبيهات، والصفحة): استعلام واحد لكل طلب
        return \App\Support\RequestMemo::remember('branch_ids:'.$this->getKey(), $load);
    }

    /** الصناديق المسموحة له إن حُددت (null = كل صناديق فروعه، والمالك بلا قيد) @return list<int>|null */
    public function allowedRegisterIds(): ?array
    {
        return ! $this->isOwner() && ! empty($this->cash_register_ids) ? array_map('intval', $this->cash_register_ids) : null;
    }

    /** يبيع من الصندوق ويفتح ورديته: صندوق في فروعه، ومن المسموحة له إن حُددت */
    public function canUseRegister(CashRegister $register): bool
    {
        $ids = $this->allowedRegisterIds();

        return $this->canAccessBranch($register->branch_id) && ($ids === null || in_array((int) $register->id, $ids, true));
    }

    public function canAccessBranch(?int $branchId): bool
    {
        return $branchId !== null && $this->branchIds()->contains($branchId);
    }

    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new \App\Notifications\ResetPassword($token));
    }
}
