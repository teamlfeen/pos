<x-layouts.app title="المستخدمين">
    <div class="mb-6 grid gap-4 sm:grid-cols-4">
        <x-stat label="المستخدمين" :value="$stats['total']" />
        <x-stat label="نشط" :value="$stats['active']" tone="good" />
        <x-stat label="موقوف" :value="$stats['inactive']" :tone="$stats['inactive'] ? 'bad' : null" />
        <x-stat label="الأدوار" :value="$stats['roles']" />
    </div>

    <div>
        <div>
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
                            <td><span class="badge bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300">{{ $u->roleName() }}</span>@if ($u->pos_pin && $u->hasPermission('approve'))<span class="badge ms-1 border border-slate-200 text-slate-600 dark:border-slate-700 dark:text-slate-300" title="يوافق برمزه على خصم الكاشير الذي يتجاوز حده">🔑 رمز موافقة</span>@endif</td>
                            <td class="text-sm text-slate-500">{{ $u->isOwner() ? 'كل الفروع' : $u->branches->pluck('code')->join('، ') }}</td>
                            <td>@if ($u->is_active)<span class="badge bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300">نشط</span>@else<span class="badge bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-300">موقوف</span>@endif</td>
                            <td class="text-sm tabular-nums text-slate-500">{{ $u->last_login_at?->diffForHumans() ?? '—' }}</td>
                            <td class="text-end">@if (! $u->isOwner() || auth()->user()->isOwner())<button type="button" class="text-sm text-slate-500 hover:text-brand-600" onclick='openUser({{ json_encode($u->only(["name", "email", "phone", "role_id", "is_active", "custody_limit"])) }}, {{ json_encode($u->branches->pluck("id")) }}, "{{ route('users.update', $u) }}")'>تعديل</button>@endif</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>

    </div>

    <x-form-dialog id="dlg-user" label="مستخدم" :action="route('users.store')" wide>
        <div><label class="label">الاسم</label><input name="name" class="input" required></div>
        <div><label class="label">البريد (اسم الدخول)</label><input name="email" type="email" class="input" required dir="ltr"></div>
        <div><label class="label">الجوال</label><input name="phone" class="input" dir="ltr"></div>
        <div><label class="label">كلمة المرور</label><input name="password" type="password" class="input" dir="ltr" autocomplete="new-password" placeholder="8 أحرف وأرقام — اتركه فارغًا لعدم التغيير"></div>
        <div><label class="label">الدور</label><select name="role_id" class="input">@foreach ($roles as $r)<option value="{{ $r->id }}">{{ $r->name }}</option>@endforeach</select></div>
        <div><label class="label">حد العهدة النقدية</label><input name="custody_limit" type="number" step="0.01" min="0" class="input" dir="ltr" placeholder="اتركه فارغًا ليكون بلا حد"><p class="mt-1 text-xs text-slate-500">للمندوب والمحصّل: يُوقَف التحصيل النقدي الميداني حتى يُسلِّم ما لديه إلى الصندوق.</p></div>
        <div><label class="label">رمز الموافقة في نقطة البيع</label><input name="pos_pin" type="password" inputmode="numeric" maxlength="6" class="input" dir="ltr" autocomplete="new-password" placeholder="4–6 أرقام — اتركه فارغًا لعدم التغيير"><p class="mt-1 text-xs text-slate-500">للمدير: يوافق به على خصم الكاشير الذي يتجاوز حد دوره. <label class="inline-flex items-center gap-1"><input type="hidden" name="clear_pin" value="0"><input type="checkbox" name="clear_pin" value="1"> حذف الرمز</label></p></div>
        <label class="flex items-center gap-2 pt-6 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked> نشط</label>
        <div class="sm:col-span-2"><label class="label">الفروع</label>
            <div class="flex flex-wrap gap-3">@foreach ($branches as $b)<label class="flex items-center gap-2 rounded-xl border border-slate-200 px-3 py-2 text-sm dark:border-slate-700"><input type="checkbox" name="branches[]" value="{{ $b->id }}"> {{ $b->name }}</label>@endforeach</div>
        </div>
    </x-form-dialog>


    <script>
        function check(dialogId, name, values) {
            document.querySelectorAll(`#${dialogId} input[name="${name}"]`).forEach(c => c.checked = values.map(String).includes(c.value));
        }
        function openUser(values, branches, action) { openForm('dlg-user', values, action); check('dlg-user', 'branches[]', branches); }
        function openRole(values = null, permissions = [], action = null) { openForm('dlg-role', values, action); check('dlg-role', 'permissions[]', permissions); }
    </script>
</x-layouts.app>
