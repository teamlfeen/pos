<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Role;
use App\Support\Permissions;
use App\Models\User;
use App\Platform\PlanLimits;
use App\Services\PosApprovalService;
use App\Services\UserInvitation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** المستخدمين وأدوارهم وفروعهم، والأدوار المخصصة للمنشأة */
class UserController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->can('users'), 403);
        $estId = $request->user()->establishment_id;
        $q = trim((string) $request->query('q'));
        $users = User::with('roleModel', 'branches')->where('establishment_id', $estId)
            ->when($q !== '', fn ($w) => $w->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%")->orWhere('phone', 'like', "%{$q}%")))
            ->when($request->query('role_id'), fn ($w, $v) => $w->where('role_id', $v))
            ->when($request->query('status') === 'inactive', fn ($w) => $w->where('is_active', false))
            ->orderByDesc('role')->orderBy('name')->get();
        $all = User::where('establishment_id', $estId);

        return view('users', [
            'users' => $users,
            // ملف الموظف المربوط بكل مستخدم
            'employees' => \App\Models\Employee::where('establishment_id', $estId)->whereNotNull('user_id')->get(['id', 'public_id', 'user_id', 'code', 'name'])->keyBy('user_id'),
            'roles' => Role::withCount('users')->where('establishment_id', $estId)->orderBy('name')->get(),
            'branches' => Branch::where('establishment_id', $estId)->get(),
            'registers' => \App\Models\CashRegister::query()->whereIn('branch_id', Branch::where('establishment_id', $estId)->pluck('id'))->where('is_active', true)->orderBy('branch_id')->orderBy('name')->get(['id', 'public_id', 'name', 'branch_id']),
            'stats' => [
                'total' => (clone $all)->count(),
                'active' => (clone $all)->where('is_active', true)->count(),
                'inactive' => (clone $all)->where('is_active', false)->count(),
                'roles' => Role::where('establishment_id', $estId)->count(),
            ],
            'q' => $q,
        ]);
    }

    public function roles(Request $request): View
    {
        abort_unless($request->user()->can('users'), 403);

        return view('roles', [
            'roles' => Role::withCount('users')->where('establishment_id', $request->user()->establishment_id)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('users'), 403);
        $data = $this->validated($request);
        if ($data['is_active'] ?? true) {
            app(PlanLimits::class)->assertCanAdd($request->user()->establishment_id, 'users');
        }
        // بلا كلمة مرور: يصله بريد دعوة يعيّن منه كلمة مروره
        $user = DB::transaction(function () use ($request, $data) {
            $user = UserInvitation::create([
                ...collect($data)->except('branches', 'password')->all(),
                'establishment_id' => $request->user()->establishment_id,
                'role' => 'staff',
            ]);
            $user->branches()->sync($data['branches']);

            return $user;
        });
        $link = UserInvitation::send($user, $request->user());

        return back()->with('status', __('تمت إضافة المستخدم «:name»، وأُرسلت إليه دعوة على :email ليعيّن كلمة مروره.', ['name' => $user->name, 'email' => $user->email]))
            ->with('invite_link', ['name' => $user->name, 'url' => $link]);
    }

    /** إعادة إرسال الدعوة (أو رابط تعيين كلمة مرور جديدة لحساب مفعّل) */
    public function invite(Request $request, User $user): RedirectResponse
    {
        $me = $request->user();
        abort_unless($me->can('users') && $user->establishment_id === $me->establishment_id, 403);
        abort_if($user->isOwner() && ! $me->isOwner(), 403);
        abort_unless($user->is_active, 422, __('فعّل المستخدم أولًا.'));
        $link = UserInvitation::send($user, $me);

        return back()->with('status', $user->isPendingInvite()
            ? __('أُعيد إرسال الدعوة إلى :email.', ['email' => $user->email])
            : __('أُرسل رابط تعيين كلمة المرور إلى :email.', ['email' => $user->email]))
            ->with('invite_link', ['name' => $user->name, 'url' => $link]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $me = $request->user();
        abort_unless($me->can('users') && $user->establishment_id === $me->establishment_id, 403);
        abort_if($user->isOwner() && ! $me->isOwner(), 403);
        $data = $this->validated($request, $user);
        if ($user->isOwner()) {
            unset($data['role_id'], $data['is_active']); // المالك ما يتوقف ولا يتغير دوره
        }
        if (! $user->is_active && ($data['is_active'] ?? false)) {
            app(PlanLimits::class)->assertCanAdd($me->establishment_id, 'users', 'is_active');
        }
        if (empty($data['password'])) {
            unset($data['password']);
        }
        if ($user->id === $me->id) {
            unset($data['is_active']);
        }
        DB::transaction(function () use ($user, $data) {
            $user->update(collect($data)->except('branches')->all());
            if (! $user->isOwner()) {
                $user->branches()->sync($data['branches']);
            }
        });

        return back()->with('status', __('تم تحديث المستخدم «:name».', ['name' => $user->name]));
    }

    public function storeRole(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('users'), 403);
        $data = $this->validatedRole($request);
        Role::create($data + ['establishment_id' => $request->user()->establishment_id]);

        return back()->with('status', __('تمت إضافة الدور «:name».', ['name' => $data['name']]));
    }

    public function updateRole(Request $request, Role $role): RedirectResponse
    {
        abort_unless($request->user()->can('users') && $role->establishment_id === $request->user()->establishment_id, 403);
        // الأدوار الأساسية ثابتة: تُنسخ إلى دور خاص بدل تعديلها
        if ($role->is_system) {
            return back()->with('error', __('«:name» دور أساسي لا يُعدَّل — انسخه كدور خاص ثم عدّل النسخة.', ['name' => $role->name]));
        }
        $role->update($this->validatedRole($request, $role));

        return back()->with('status', __('تم تحديث الدور «:name».', ['name' => $role->name]));
    }

    public function destroyRole(Request $request, Role $role): RedirectResponse
    {
        abort_unless($request->user()->can('users') && $role->establishment_id === $request->user()->establishment_id, 403);
        if ($role->is_system) {
            return back()->with('error', __('«:name» دور أساسي لا يُحذف.', ['name' => $role->name]));
        }
        if ($role->users()->exists()) {
            return back()->with('error', __('لا يُحذف الدور «:name» وله مستخدمون — انقلهم إلى دور آخر أولًا.', ['name' => $role->name]));
        }
        $role->delete();

        return back()->with('status', __('تم حذف الدور «:name».', ['name' => $role->name]));
    }

    private function validated(Request $request, ?User $user = null): array
    {
        $estId = $request->user()->establishment_id;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user?->id)],
            'phone' => ['nullable', 'regex:/^(\+?966|0)?5\d{8}$/'],
            'password' => ['nullable', Password::min(8)->letters()->numbers()],
            'role_id' => [$user?->isOwner() ? 'nullable' : 'required', Rule::exists('roles', 'id')->where('establishment_id', $estId)],
            'branches' => [$user?->isOwner() ? 'nullable' : 'required', 'array', 'min:1'],
            'branches.*' => [Rule::exists('branches', 'id')->where('establishment_id', $estId)],
            'is_active' => ['boolean'],
            'custody_limit' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            // ربط الموظف بصناديق محددة (اختياري): من صناديق الفروع المختارة له
            'cash_register_ids' => ['nullable', 'array'],
            'cash_register_ids.*' => ['integer', Rule::exists('cash_registers', 'id')->whereIn('branch_id', array_map('intval', (array) $request->input('branches', [])))],
            'pos_pin' => ['nullable', 'digits_between:4,6'],
            'clear_pin' => ['boolean'],
        ], [
            'pos_pin.digits_between' => __('رمز الموافقة من 4 إلى 6 أرقام.'),
            'branches.required' => __('اختر فرعًا واحدًا على الأقل.'),
            'cash_register_ids.*.exists' => __('اختر الصناديق من فروع الموظف فقط.'),
            'phone.regex' => __('يجب أن يكون رقم الجوال سعوديًا (05xxxxxxxx).'),
        ]);
        $data['is_active'] = $request->boolean('is_active');
        $data['cash_register_ids'] = array_values(array_unique(array_map('intval', $data['cash_register_ids'] ?? []))) ?: null;
        $data['branches'] ??= [];
        // رمز الموافقة: فاضي = بدون تغيير، ولازم يكون مختلف عن رموز باقي المستخدمين (يتعرف المدير من رمزه)
        if (! empty($data['pos_pin']) && PosApprovalService::byPin($estId, $data['pos_pin'], $user?->id)) {
            throw ValidationException::withMessages(['pos_pin' => __('رمز الموافقة مستخدم لمستخدم آخر — اختر رمزًا مختلفًا.')]);
        }
        if ($request->boolean('clear_pin')) {
            $data['pos_pin'] = null;
        } elseif (empty($data['pos_pin'])) {
            unset($data['pos_pin']);
        }
        unset($data['clear_pin']);

        return $data;
    }

    private function validatedRole(Request $request, ?Role $role = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('roles', 'name')->where('establishment_id', $request->user()->establishment_id)->ignore($role?->id)],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => [Rule::in([...Permissions::keys(), ...Role::keys()])],
            'max_discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);
        $data['max_discount_percent'] = $data['max_discount_percent'] ?? null;
        // الإجراءات المختارة + الصلاحيات القديمة المشتقة منها (للكونترولرات وتطبيق الموظف)
        $data['permissions'] = Permissions::compile($data['permissions'] ?? []);

        return $data;
    }
}
