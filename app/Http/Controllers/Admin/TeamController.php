<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\AccountNotice;
use App\Models\PlatformAdmin;
use App\Models\PlatformDepartment;
use App\Models\PlatformRole;
use App\Models\PlatformTeamChange;
use App\Platform\AdminAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * فريق المنصة (TAS-3177): المستخدمون مرتبون حسب أقسامهم، والأدوار بصلاحياتها على مجالات اللوحة، والأقسام، وسجل التغييرات.
 * القواعد: لا يمنح المشرف غيره دورًا أوسع من دوره، ولا يعدّل من دوره أوسع من دوره، ولا يوقف نفسه أو يغيّر دوره،
 * ولا تبقى المنصة بلا مشرف نشط بصلاحيات كاملة، والأدوار يديرها صاحب الصلاحيات الكاملة فقط.
 */
class TeamController extends Controller
{
    public const TABS = ['users' => 'المستخدمون', 'roles' => 'الأدوار والصلاحيات', 'departments' => 'الأقسام', 'log' => 'سجل التغييرات'];

    public function index(Request $request): View
    {
        $tab = isset(self::TABS[$t = (string) $request->query('tab')]) ? $t : 'users';
        $departments = PlatformDepartment::query()->withCount('members', 'roles')->with('head:id,name')->orderBy('sort')->orderBy('id')->get();
        $admins = PlatformAdmin::query()->with('role', 'department:id,name')->orderByDesc('is_active')->orderBy('name')->get();
        $q = trim((string) $request->query('q'));

        return view('admin.team', [
            'tab' => $tab,
            'departments' => $departments,
            'admins' => $admins,
            'shown' => $q === '' ? $admins : $admins->filter(fn ($a) => Str::contains(mb_strtolower($a->name.' '.$a->email.' '.$a->job_title.' '.$a->phone), mb_strtolower($q)))->values(),
            'roles' => PlatformRole::query()->withCount('members')->with('department:id,name')->orderByDesc('full_access')->orderBy('department_id')->orderBy('id')->get(),
            'log' => $tab === 'log' ? PlatformTeamChange::query()->with('actor:id,name')->latest('id')->paginate(40)->withQueryString() : null,
            'me' => $request->user('platform')->load('role'),
            'inviteUrl' => session('invite_url'),
        ]);
    }

    // ── المستخدمون ──

    public function storeAdmin(Request $request): RedirectResponse
    {
        $me = $request->user('platform');
        $data = $this->adminData($request, $me);
        $admin = DB::transaction(function () use ($data, $me) {
            $admin = new PlatformAdmin;
            $admin->forceFill($data + ['password' => Str::random(48), 'is_active' => true, 'created_by' => $me->id])->save();
            PlatformTeamChange::record($me, 'admin', $admin, 'created', $this->describe($admin));

            return $admin;
        });
        $url = $this->invite($admin, $me);

        return back()->with('status', __('أُضيف «:name» وأُرسلت إليه دعوة بالبريد ليعيّن كلمة مروره.', ['name' => $admin->name]))->with('invite_url', [$admin->id, $url]);
    }

    public function updateAdmin(Request $request, PlatformAdmin $admin): RedirectResponse
    {
        $me = $request->user('platform');
        $this->guardTarget($me, $admin);
        $data = $this->adminData($request, $me, $admin);
        $before = $this->describe($admin);
        if ($admin->is($me) && (int) $data['role_id'] !== (int) $admin->role_id) {
            throw ValidationException::withMessages(['role_id' => __('لا يمكنك تغيير دورك بنفسك. اطلب ذلك من مدير آخر.')]);
        }
        $this->keepOneFullAdmin($admin, PlatformRole::query()->find($data['role_id']), true);
        $admin->forceFill($data)->save();
        $diff = $this->diff($before, $this->describe($admin->refresh()));
        $diff && PlatformTeamChange::record($me, 'admin', $admin, 'updated', $diff);

        return back()->with('status', __('حُفظت بيانات «:name».', ['name' => $admin->name]));
    }

    public function toggleAdmin(Request $request, PlatformAdmin $admin): RedirectResponse
    {
        $me = $request->user('platform');
        $this->guardTarget($me, $admin);
        if ($admin->is($me)) {
            return back()->with('error', __('لا يمكنك إيقاف حسابك بنفسك.'));
        }
        $on = ! $admin->is_active;
        $on || $this->keepOneFullAdmin($admin, $admin->role, false);
        $admin->forceFill(['is_active' => $on] + ($on ? [] : ['remember_token' => Str::random(60)]))->save();
        if (! $on) {
            // تذاكره المفتوحة تعود بلا مسؤول ليأخذها غيره
            DB::table('conversations')->where('assigned_admin_id', $admin->id)->where('status', 'open')->update(['assigned_admin_id' => null]);
        }
        PlatformTeamChange::record($me, 'admin', $admin, $on ? 'enabled' : 'disabled');

        return back()->with('status', $on ? __('فُعّل حساب «:name».', ['name' => $admin->name]) : __('أُوقف حساب «:name»، وخرج من اللوحة، وأُعيدت تذاكره المفتوحة بلا مسؤول.', ['name' => $admin->name]));
    }

    /** إعادة إرسال الدعوة لمن لم يقبلها، ويظهر الرابط لنسخه */
    public function resendInvite(Request $request, PlatformAdmin $admin): RedirectResponse
    {
        $me = $request->user('platform');
        $this->guardTarget($me, $admin);
        if (! $admin->is_active || ! $admin->isInvited()) {
            return back()->with('error', __('هذا المستخدم فعّل حسابه، أو حسابه موقوف.'));
        }
        $url = $this->invite($admin, $me);

        return back()->with('status', __('أُرسلت الدعوة من جديد إلى :email.', ['email' => $admin->email]))->with('invite_url', [$admin->id, $url]);
    }

    // ── الأدوار ──

    public function storeRole(Request $request): RedirectResponse
    {
        $me = $this->fullOnly($request);
        $role = PlatformRole::create($this->roleData($request));
        PlatformTeamChange::record($me, 'role', $role, 'created', $this->describeRole($role));

        return redirect()->route('admin.team.index', ['tab' => 'roles'])->with('status', __('أُضيف الدور «:name».', ['name' => $role->name]));
    }

    public function updateRole(Request $request, PlatformRole $role): RedirectResponse
    {
        $me = $this->fullOnly($request);
        $data = $this->roleData($request, $role);
        if ($role->is_system) {
            $data['full_access'] = true; // دور النظام يبقى بكل الصلاحيات
        }
        if ($role->full_access && ! $data['full_access'] && PlatformAdmin::otherFullAdmins() <= $role->members()->where('is_active', true)->count()) {
            throw ValidationException::withMessages(['full_access' => __('لا يمكن نزع الصلاحيات الكاملة من هذا الدور: لن يبقى مشرف نشط بصلاحيات كاملة.')]);
        }
        $before = $this->describeRole($role);
        $role->update($data);
        $diff = $this->diff($before, $this->describeRole($role->refresh()));
        $diff && PlatformTeamChange::record($me, 'role', $role, 'updated', $diff);

        return redirect()->route('admin.team.index', ['tab' => 'roles'])->with('status', __('حُفظ الدور «:name».', ['name' => $role->name]));
    }

    public function destroyRole(Request $request, PlatformRole $role): RedirectResponse
    {
        $me = $this->fullOnly($request);
        if ($role->is_system) {
            return back()->with('error', __('دور مدير المنصة لا يُحذف.'));
        }
        if ($n = $role->members()->count()) {
            return back()->with('error', __('لا يُحذف الدور «:name» وله :n مستخدم. انقلهم إلى دور آخر أولًا.', ['name' => $role->name, 'n' => $n]));
        }
        PlatformTeamChange::record($me, 'role', $role, 'deleted');
        $role->delete();

        return redirect()->route('admin.team.index', ['tab' => 'roles'])->with('status', __('حُذف الدور «:name».', ['name' => $role->name]));
    }

    // ── الأقسام ──

    public function storeDepartment(Request $request): RedirectResponse
    {
        $me = $request->user('platform');
        $dept = PlatformDepartment::create($this->departmentData($request) + ['sort' => (int) PlatformDepartment::max('sort') + 1]);
        PlatformTeamChange::record($me, 'department', $dept, 'created', $this->describeDepartment($dept));

        return redirect()->route('admin.team.index', ['tab' => 'departments'])->with('status', __('أُضيف قسم «:name».', ['name' => $dept->name]));
    }

    public function updateDepartment(Request $request, PlatformDepartment $department): RedirectResponse
    {
        $me = $request->user('platform');
        $before = $this->describeDepartment($department);
        $department->update($this->departmentData($request, $department));
        $diff = $this->diff($before, $this->describeDepartment($department->refresh()));
        $diff && PlatformTeamChange::record($me, 'department', $department, 'updated', $diff);

        return redirect()->route('admin.team.index', ['tab' => 'departments'])->with('status', __('حُفظ قسم «:name».', ['name' => $department->name]));
    }

    public function destroyDepartment(Request $request, PlatformDepartment $department): RedirectResponse
    {
        if ($n = $department->members()->count()) {
            return back()->with('error', __('لا يُحذف قسم «:name» وفيه :n مستخدم. انقلهم إلى قسم آخر أولًا.', ['name' => $department->name, 'n' => $n]));
        }
        PlatformTeamChange::record($request->user('platform'), 'department', $department, 'deleted');
        $department->roles()->update(['department_id' => null]); // أدواره تصير عامة
        $department->delete();

        return redirect()->route('admin.team.index', ['tab' => 'departments'])->with('status', __('حُذف قسم «:name»، وصارت أدواره عامة.', ['name' => $department->name]));
    }

    // ── مساعدات ──

    private function adminData(Request $request, PlatformAdmin $me, ?PlatformAdmin $admin = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('platform_admins', 'email')->ignore($admin?->id)],
            'phone' => ['nullable', 'string', 'max:20', Rule::unique('platform_admins', 'phone')->ignore($admin?->id)],
            'job_title' => ['nullable', 'string', 'max:80'],
            'department_id' => ['required', Rule::exists('platform_departments', 'id')],
            'role_id' => ['required', Rule::exists('platform_roles', 'id')],
        ], [], ['department_id' => __('القسم'), 'role_id' => __('الدور'), 'job_title' => __('المسمى الوظيفي'), 'phone' => __('رقم الجوال')]);
        $role = PlatformRole::query()->findOrFail($data['role_id']);
        if ($role->department_id && (int) $role->department_id !== (int) $data['department_id']) {
            throw ValidationException::withMessages(['role_id' => __('الدور «:role» من قسم «:dept». اختر دورًا من القسم نفسه أو دورًا عامًا.', ['role' => $role->name, 'dept' => $role->department?->name])]);
        }
        if ((int) $role->id !== (int) $admin?->role_id && ! $me->role?->covers($role)) {
            throw ValidationException::withMessages(['role_id' => __('لا يمكنك منح دور صلاحياته أوسع من صلاحياتك.')]);
        }
        $data['email'] = mb_strtolower(trim($data['email']));

        return $data;
    }

    private function roleData(Request $request, ?PlatformRole $role = null): array
    {
        $areas = array_keys(AdminAccess::areas());
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('platform_roles', 'name')->ignore($role?->id)],
            'description' => ['nullable', 'string', 'max:255'],
            'department_id' => ['nullable', Rule::exists('platform_departments', 'id')],
            'full_access' => ['nullable', 'boolean'],
            'perms' => ['nullable', 'array'],
            'perms.*' => ['nullable', Rule::in(['', 'view', 'manage'])],
        ], [], ['department_id' => __('القسم')]);
        $perms = collect($data['perms'] ?? [])->only($areas)->filter()->all();
        $full = (bool) ($data['full_access'] ?? false);
        if (! $full && ! $perms) {
            throw ValidationException::withMessages(['perms' => __('اختر صلاحية واحدة على الأقل، أو الصلاحيات الكاملة.')]);
        }

        return ['name' => $data['name'], 'description' => $data['description'] ?? null, 'department_id' => $data['department_id'] ?? null, 'full_access' => $full, 'permissions' => $full ? [] : $perms];
    }

    private function departmentData(Request $request, ?PlatformDepartment $dept = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('platform_departments', 'name')->ignore($dept?->id)],
            'description' => ['nullable', 'string', 'max:255'],
            'head_id' => ['nullable', Rule::exists('platform_admins', 'id')],
        ], [], ['head_id' => __('رئيس القسم')]);
        if (! empty($data['head_id']) && (int) PlatformAdmin::query()->whereKey($data['head_id'])->value('department_id') !== (int) $dept?->id) {
            throw ValidationException::withMessages(['head_id' => __('رئيس القسم يجب أن يكون من أعضائه.')]);
        }

        return $data;
    }

    /** لا يعدّل المشرف من دوره أوسع من دوره */
    private function guardTarget(PlatformAdmin $me, PlatformAdmin $admin): void
    {
        abort_unless($admin->is($me) || ! $admin->role || $me->role?->covers($admin->role), 403, __('لا يمكنك تعديل مستخدم صلاحياته أوسع من صلاحياتك.'));
    }

    private function fullOnly(Request $request): PlatformAdmin
    {
        $me = $request->user('platform');
        abort_unless($me->hasFullAccess(), 403, __('الأدوار وصلاحياتها يديرها مدير المنصة فقط.'));

        return $me;
    }

    /** آخر مشرف نشط بصلاحيات كاملة لا يُوقف ولا يُنقل إلى دور أضيق */
    private function keepOneFullAdmin(PlatformAdmin $admin, ?PlatformRole $next, bool $changingRole): void
    {
        $losing = $admin->is_active && $admin->hasFullAccess() && (! $changingRole || ! $next?->full_access);
        if ($losing && PlatformAdmin::otherFullAdmins($admin) === 0) {
            throw ValidationException::withMessages(['role_id' => __('«:name» آخر مشرف نشط بصلاحيات كاملة. أضف مديرًا آخر أولًا.', ['name' => $admin->name])]);
        }
    }

    private function invite(PlatformAdmin $admin, PlatformAdmin $by): string
    {
        $token = Str::random(48);
        $admin->forceFill(['invite_token' => hash('sha256', $token), 'invited_at' => now()])->save();
        $url = route('admin.invite.show', ['admin' => $admin->id, 'token' => $token]);
        PlatformTeamChange::record($by, 'admin', $admin, 'invited');
        try {
            Mail::to($admin->email)->send(new AccountNotice(__('دعوة إلى لوحة منصة لفين'), $admin->name, [
                __(':by أضافك إلى فريق منصة لفين في قسم «:dept» بدور «:role».', ['by' => $by->name, 'dept' => $admin->department?->name ?? '—', 'role' => $admin->role?->name ?? '—']),
                __('عيّن كلمة مرورك من الرابط التالي، وهو صالح 7 أيام.'),
            ], url: $url, button: __('تعيين كلمة المرور')));
        } catch (\Throwable $e) {
            report($e); // الرابط يبقى للمدير لينسخه
        }

        return $url;
    }

    private function describe(PlatformAdmin $a): array
    {
        return ['name' => $a->name, 'email' => $a->email, 'phone' => $a->phone, 'job_title' => $a->job_title,
            'department' => $a->department()->value('name'), 'role' => $a->role()->value('name')];
    }

    private function describeRole(PlatformRole $r): array
    {
        $areas = AdminAccess::areas();

        return ['name' => $r->name, 'description' => $r->description, 'department' => $r->department()->value('name'), 'full_access' => $r->full_access ? __('نعم') : __('لا'),
            'permissions' => collect($r->permissions ?? [])->map(fn ($l, $a) => ($areas[$a][0] ?? $a).': '.AdminAccess::LEVELS[$l])->implode('، ')];
    }

    private function describeDepartment(PlatformDepartment $d): array
    {
        return ['name' => $d->name, 'description' => $d->description, 'head' => $d->head()->value('name')];
    }

    /** الحقول التي تغيرت: [الحقل => [قبل، بعد]] */
    private function diff(array $before, array $after): array
    {
        return collect($after)->filter(fn ($v, $k) => (string) ($before[$k] ?? '') !== (string) $v)->map(fn ($v, $k) => [$before[$k] ?? null, $v])->all();
    }
}
