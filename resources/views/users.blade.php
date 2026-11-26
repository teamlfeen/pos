<x-layouts.app title="المستخدمين والأدوار">
    <div class="mb-6 grid gap-4 sm:grid-cols-4">
        <x-stat label="المستخدمين" :value="$stats['total']" />
        <x-stat label="نشط" :value="$stats['active']" tone="good" />
        <x-stat label="موقوف" :value="$stats['inactive']" :tone="$stats['inactive'] ? 'bad' : null" />
        <x-stat label="الأدوار" :value="$stats['roles']" />
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="xl:col-span-2">
            <div class="card mb-4 flex flex-wrap items-center gap-2">
                <form method="GET" class="flex flex-1 flex-wrap gap-2">
                    <input name="q" value="{{ $q }}" class="input max-w-xs" placeholder="الاسم، البريد، الجوال">
                    <select name="role_id" class="input w-44" onchange="this.form.submit()"><option value="">كل الأدوار</option>@foreach ($roles as $r)<option value="{{ $r->id }}" @selected(request('role_id') == $r->id)>{{ $r->name }}</option>@endforeach</select>
                    <select name="status" class="input w-36" onchange="this.form.submit()"><option value="">كل الحالات</option><option value="inactive" @selected(request('status') === 'inactive')>الموقوفين</option></select>
                </form>
                <button type="button" class="btn btn-primary" onclick='openForm("dlg-user", {is_active: 1})'>+ مستخدم</button>
            </div>
            <div class="card overflow-x-auto">
                <table class="table">
                    <thead><tr><th>المستخدم</th><th>الدور</th><th>الفروع</th><th>الحالة</th><th>آخر دخول</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($users as $u)
                        <tr>
                            <td><div class="font-medium">{{ $u->name }}</div><div class="text-xs text-slate-500" dir="ltr">{{ $u->email }}</div></td>
                            <td><span class="badge bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300">{{ $u->roleName() }}</span></td>
                            <td class="text-sm text-slate-500">{{ $u->isOwner() ? 'كل الفروع' : $u->branches->pluck('code')->join('، ') }}</td>
                            <td>@if ($u->is_active)<span class="badge bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300">نشط</span>@else<span class="badge bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-300">موقوف</span>@endif</td>
                            <td class="text-sm tabular-nums text-slate-500">{{ $u->last_login_at?->diffForHumans() ?? '—' }}</td>
                            <td class="text-end">@if (! $u->isOwner() || auth()->user()->isOwner())<button type="button" class="text-sm text-slate-500 hover:text-brand-600" onclick='openUser({{ json_encode($u->only(["name", "email", "phone", "role_id", "is_active"])) }}, {{ json_encode($u->branches->pluck("id")) }}, "{{ route('users.update', $u) }}")'>تعديل</button>@endif</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div>
            <div class="mb-3 flex items-center justify-between"><h2 class="font-bold">الأدوار</h2><button type="button" class="btn btn-ghost" onclick="openRole()">+ دور مخصص</button></div>
            <div class="space-y-3">
                @foreach ($roles as $r)
                    <div class="card !p-4">
                        <div class="flex items-center justify-between">
                            <div class="font-semibold">{{ $r->name }} <span class="text-xs font-normal text-slate-500">· {{ $r->users_count }} مستخدم</span></div>
                            <button type="button" class="text-sm text-slate-500 hover:text-brand-600" onclick='openRole({{ json_encode(["name" => $r->name]) }}, {{ json_encode($r->permissions) }}, "{{ route('roles.update', $r) }}")'>تعديل</button>
                        </div>
                        <div class="mt-2 flex flex-wrap gap-1">
                            @foreach (\App\Models\Role::PERMISSIONS as $group => $perms)
                                @foreach ($perms as $key => $label)
                                    @if (in_array($key, $r->permissions, true))<span class="badge border border-slate-200 text-slate-600 dark:border-slate-700 dark:text-slate-300">{{ $label }}</span>@endif
                                @endforeach
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <x-form-dialog id="dlg-user" label="مستخدم" :action="route('users.store')" wide>
        <div><label class="label">الاسم</label><input name="name" class="input" required></div>
        <div><label class="label">البريد (اسم الدخول)</label><input name="email" type="email" class="input" required dir="ltr"></div>
        <div><label class="label">الجوال</label><input name="phone" class="input" dir="ltr"></div>
        <div><label class="label">كلمة المرور</label><input name="password" type="password" class="input" dir="ltr" autocomplete="new-password" placeholder="8 أحرف وأرقام — فاضي = بدون تغيير"></div>
        <div><label class="label">الدور</label><select name="role_id" class="input">@foreach ($roles as $r)<option value="{{ $r->id }}">{{ $r->name }}</option>@endforeach</select></div>
        <label class="flex items-center gap-2 pt-6 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked> نشط</label>
        <div class="sm:col-span-2"><label class="label">الفروع</label>
            <div class="flex flex-wrap gap-3">@foreach ($branches as $b)<label class="flex items-center gap-2 rounded-xl border border-slate-200 px-3 py-2 text-sm dark:border-slate-700"><input type="checkbox" name="branches[]" value="{{ $b->id }}"> {{ $b->name }}</label>@endforeach</div>
        </div>
    </x-form-dialog>

    <x-form-dialog id="dlg-role" label="دور" :action="route('roles.store')" wide>
        <div class="sm:col-span-2"><label class="label">اسم الدور</label><input name="name" class="input" required placeholder="مشرف صالة"></div>
        @foreach (\App\Models\Role::PERMISSIONS as $group => $perms)
            <div class="sm:col-span-2">
                <div class="mb-2 text-sm font-semibold text-slate-500">{{ $group }}</div>
                <div class="grid gap-2 sm:grid-cols-2">
                    @foreach ($perms as $key => $label)
                        <label class="flex items-center gap-2 rounded-xl border border-slate-200 px-3 py-2 text-sm dark:border-slate-700"><input type="checkbox" name="permissions[]" value="{{ $key }}"> {{ $label }}</label>
                    @endforeach
                </div>
            </div>
        @endforeach
    </x-form-dialog>

    <script>
        function check(dialogId, name, values) {
            document.querySelectorAll(`#${dialogId} input[name="${name}"]`).forEach(c => c.checked = values.map(String).includes(c.value));
        }
        function openUser(values, branches, action) { openForm('dlg-user', values, action); check('dlg-user', 'branches[]', branches); }
        function openRole(values = null, permissions = [], action = null) { openForm('dlg-role', values, action); check('dlg-role', 'permissions[]', permissions); }
    </script>
</x-layouts.app>
