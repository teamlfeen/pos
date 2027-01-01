<x-layouts.app :title="__('المستخدمين')">
    <div class="mb-6 grid gap-4 sm:grid-cols-4">
        <x-stat :label="__('المستخدمين')" :value="$stats['total']" />
        <x-stat :label="__('نشط')" :value="$stats['active']" tone="good" />
        <x-stat :label="__('موقوف')" :value="$stats['inactive']" :tone="$stats['inactive'] ? 'bad' : null" />
        <x-stat :label="__('الأدوار')" :value="$stats['roles']" />
    </div>

    @if ($invite = session('invite_link'))
        <div class="card mb-4 space-y-2" data-invite-link>
            <div class="text-sm">{{ __('رابط تفعيل «:name» (صالح 7 أيام). إن لم تصله الرسالة فأرسل له الرابط بنفسك:', ['name' => $invite['name']]) }}</div>
            <div class="flex gap-2">
                <input id="inviteLink" readonly value="{{ $invite['url'] }}" class="input text-xs" dir="ltr">
                <button type="button" class="btn btn-ghost" onclick="navigator.clipboard.writeText(document.getElementById('inviteLink').value);this.textContent='✓'">{{ __('نسخ') }}</button>
            </div>
        </div>
    @endif
    <div>
        <div>
            <div class="card mb-4 flex flex-wrap items-center gap-2">
                <form method="GET" class="flex flex-1 flex-wrap gap-2">
                    <input name="q" value="{{ $q }}" class="input max-w-xs" placeholder="{{ __('الاسم، البريد، الجوال') }}">
                    <select name="role_id" class="input w-44" onchange="this.form.submit()"><option value="">{{ __('كل الأدوار') }}</option>@foreach ($roles as $r)<option value="{{ $r->id }}" @selected(request('role_id') == $r->id)>{{ $r->name }}</option>@endforeach</select>
                    <select name="status" class="input w-36" onchange="this.form.submit()"><option value="">{{ __('كل الحالات') }}</option><option value="inactive" @selected(request('status') === 'inactive')>{{ __('الموقوفين') }}</option></select>
                </form>
                <button type="button" class="btn btn-primary" onclick='openUser({is_active: 1}, [])'>+ {{ __('مستخدم') }}</button>
            </div>
            <div class="card overflow-x-auto">
                <table class="table">
                    <thead><tr><th>{{ __('المستخدم') }}</th><th>{{ __('الدور') }}</th><th>{{ __('الفروع') }}</th><th>{{ __('الحالة') }}</th><th>{{ __('آخر دخول') }}</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($users as $u)
                        <tr>
                            <td><div class="font-medium">{{ $u->name }}</div><div class="text-xs text-slate-500" dir="ltr">{{ $u->email ?? $u->phone }}</div>@if ($emp = $employees[$u->id] ?? null)<div class="text-xs text-slate-500">{{ __('الموظف:') }} @can('hr')<a href="{{ route('hr.employees.show', $emp) }}" data-peek="{{ route('hr.employees.show', $emp) }}" class="underline decoration-dotted">{{ $emp->code }} · {{ $emp->name }}</a>@else{{ $emp->code }} · {{ $emp->name }}@endcan</div>@endif</td>
                            <td><span class="badge bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300">{{ __($u->roleName()) }}</span>@if ($u->pos_pin && $u->hasPermission('approve'))<span class="badge ms-1 border border-slate-200 text-slate-600 dark:border-slate-700 dark:text-slate-300" title="{{ __('يوافق برمزه على خصم الكاشير الذي يتجاوز حده') }}">{{ __('🔑 رمز موافقة') }}</span>@endif</td>
                            <td class="text-sm text-slate-500">{{ $u->onAllBranches() ? __('كل الفروع') : $u->branches->pluck('code')->join('، ') }}</td>
                            <td>@if ($u->is_active && $u->email && $u->isPendingInvite())<span class="badge badge-warn" title="{{ __('دُعي :when', ['when' => $u->invited_at?->diffForHumans() ?? '—']) }}">{{ __('بانتظار التفعيل') }}</span>@elseif ($u->is_active)<span class="badge bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300">{{ __('نشط') }}</span>@else<span class="badge bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-300">{{ __('موقوف') }}</span>@endif</td>
                            <td class="text-sm tabular-nums text-slate-500">{{ $u->last_login_at?->diffForHumans() ?? '—' }}</td>
                            <td class="text-end">@if (! $u->isOwner() || auth()->user()->isOwner())<button type="button" class="act" title="{{ __('تعديل') }}" aria-label="{{ __('تعديل') }}" onclick='openUser({{ json_encode($u->only(["name", "email", "phone", "role_id", "all_branches", "is_active", "custody_limit"]) + ['owner' => $u->isOwner()]) }}, {{ json_encode($u->branches->pluck("id")) }}, "{{ route('users.update', $u) }}", {{ json_encode($u->cash_register_ids ?? []) }})'><x-icon name="edit" class="size-4" /></button>@if ($u->is_active && $u->email)<form method="POST" action="{{ route('users.invite', $u) }}" class="inline">@csrf<button class="act" title="{{ $u->isPendingInvite() ? __('إعادة إرسال الدعوة') : __('إرسال رابط تعيين كلمة المرور') }}" aria-label="{{ $u->isPendingInvite() ? __('إعادة إرسال الدعوة') : __('إرسال رابط تعيين كلمة المرور') }}"><x-icon name="mail" class="size-4" /></button></form>@endif @endif</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>

    </div>

    <x-form-dialog id="dlg-user" :label="__('مستخدم')" :action="route('users.store')" wide :tabs="true">
        <div class="fd-sec">{{ __('البيانات') }}</div>
        @include('partials.extra-charge-note', ['kind' => 'users'])
        <div><label class="label">{{ __('الاسم') }}</label><input name="name" class="input" required></div>
        <div><label class="label">{{ __('البريد') }}</label><input name="email" type="email" class="input" dir="ltr"></div>
        <div><label class="label">{{ __('الجوال') }}</label><input name="phone" class="input" dir="ltr" inputmode="tel" placeholder="05xxxxxxxx"></div>
        <p class="text-xs text-slate-500 sm:col-span-2">{{ __('يكفي البريد أو الجوال. لا يُكتب للمستخدم كلمة مرور: من له بريد تصله دعوة ليعيّنها بنفسه، ومن له جوال فقط يدخل برقمه برمز يصله.') }}</p>
        <label class="flex items-center gap-2 pt-6 text-sm" data-staff-only><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked> {{ __('نشط') }}</label>
        <div class="fd-sec">{{ __('الصلاحيات') }}</div>
        <p class="hidden rounded-xl bg-slate-50 p-3 text-sm text-slate-600 sm:col-span-2 dark:bg-slate-800/60 dark:text-slate-300" data-owner-only>{{ __('المالك له كل الصلاحيات في كل الفروع والصناديق، فلا يُحدَّد له دور. ويمكنه تعيين رمز الموافقة ليوافق به على خصومات الكاشير.') }}</p>
        <div data-staff-only><label class="label">{{ __('الدور') }}</label><select required name="role_id" class="input">@foreach ($roles as $r)<option value="{{ $r->id }}">{{ $r->name }}</option>@endforeach</select></div>
        <div data-staff-only><label class="label">{{ __('حد العهدة النقدية') }}</label><input name="custody_limit" type="number" step="0.01" min="0" class="input" dir="ltr" placeholder="{{ __('اتركه فارغًا ليكون بلا حد') }}"><p class="mt-1 text-xs text-slate-500">{{ __('للمندوب والمحصّل: يُوقَف التحصيل النقدي الميداني حتى يُسلِّم ما لديه إلى الصندوق.') }}</p></div>
        @if ($shop)
        <div><label class="label">{{ __('رمز الموافقة في نقطة البيع') }}</label><input name="pos_pin" type="password" inputmode="numeric" maxlength="6" class="input" dir="ltr" autocomplete="new-password" placeholder="{{ __('4–6 أرقام — اتركه فارغًا لعدم التغيير') }}"><p class="mt-1 text-xs text-slate-500">{{ __('للمدير: يوافق به على خصم الكاشير الذي يتجاوز حد دوره.') }} <label class="inline-flex items-center gap-1"><input type="hidden" name="clear_pin" value="0"><input type="checkbox" name="clear_pin" value="1"> {{ __('حذف الرمز') }}</label></p></div>
        @endif
        <div class="sm:col-span-2" data-staff-only><label class="label">{{ __('الفروع') }}</label>
            {{-- كل الفروع: يعمل على فروع المنشأة كلها ومنها ما يُضاف لاحقًا، فلا يُختار فرع (TAS-4274) --}}
            <label class="mb-2 flex items-center gap-2 text-sm"><input type="hidden" name="all_branches" value="0"><input type="checkbox" name="all_branches" value="1" checked> {{ __('كل الفروع') }}</label>
            <div class="flex flex-wrap gap-3" data-req-group data-branch-list>@foreach ($branches as $b)<label class="flex items-center gap-2 rounded-xl border border-slate-200 px-3 py-2 text-sm dark:border-slate-700"><input type="checkbox" required name="branches[]" value="{{ $b->id }}"> {{ $b->name }}</label>@endforeach</div>
        </div>
        @if ($shop)
        {{-- الصناديق (اختياري): يبيع ويفتح الوردية منها فقط؛ بلا اختيار = كل صناديق فروعه --}}
        <div class="sm:col-span-2" data-reg-box data-staff-only><label class="label">{{ __('الصناديق المسموحة (اختياري)') }}</label>
            <div class="flex flex-wrap gap-2">@foreach ($registers as $r)<label class="flex items-center gap-2 rounded-xl border border-slate-200 px-3 py-2 text-sm dark:border-slate-700" data-reg-branch="{{ $r->branch_id }}"><input type="checkbox" name="cash_register_ids[]" value="{{ $r->id }}"> {{ $r->name }} <span class="text-xs text-slate-500">· {{ $branches->firstWhere('id', $r->branch_id)?->name }}</span></label>@endforeach</div>
            <p class="mt-1 text-xs text-slate-500">{{ __('اتركها بلا اختيار ليعمل الموظف على كل صناديق فروعه. ولا ينطبق هذا على المالك.') }}</p>
        </div>
        @endif
    </x-form-dialog>


    <script>
        function check(dialogId, name, values) {
            document.querySelectorAll(`#${dialogId} input[name="${name}"]`).forEach(c => c.checked = values.map(String).includes(c.value));
        }
        // المالك (#22): لا دور ولا فروع ولا صناديق ولا إيقاف، فتُخفى حقولها وتتعطل (لا تُرسل ولا تُطلب)، ويبقى رمز الموافقة
        function openUser(values, branches, action, registers = []) {
            const dlg = document.getElementById('dlg-user'), owner = !!values?.owner;
            dlg.querySelectorAll('[data-staff-only]').forEach(el => { el.hidden = owner; el.querySelectorAll('input,select').forEach(i => i.disabled = owner); });
            dlg.querySelectorAll('[data-owner-only]').forEach(el => el.classList.toggle('hidden', !owner));
            openForm('dlg-user', values, action); check('dlg-user', 'branches[]', branches); check('dlg-user', 'cash_register_ids[]', registers);
            dlg.querySelector('input[type=checkbox][name="all_branches"]').checked = !!(values?.all_branches ?? true); syncRegs();
        }
        // «كل الفروع» يخفي قائمة الفروع ويعطّلها (فلا تُطلب)، والصناديق تظهر لفروع الموظف فقط، وصندوق فرع أُلغي اختياره يُلغى معه
        function syncRegs() {
            const dlg = document.getElementById('dlg-user'), all = dlg.querySelector('input[type=checkbox][name="all_branches"]'), list = dlg.querySelector('[data-branch-list]');
            const every = all.checked && !all.disabled;
            list.classList.toggle('hidden', every); list.querySelectorAll('input').forEach(i => i.disabled = every || all.disabled);
            const on = [...dlg.querySelectorAll('input[name="branches[]"]:checked')].map(c => c.value), box = dlg.querySelector('[data-reg-box]');
            if (!box) return;
            dlg.querySelectorAll('[data-reg-branch]').forEach(l => { const show = every || on.includes(l.dataset.regBranch); l.classList.toggle('hidden', !show); if (!show) l.querySelector('input').checked = false; });
            box.classList.toggle('hidden', !dlg.querySelector('[data-reg-branch]:not(.hidden)'));
        }
        document.getElementById('dlg-user').addEventListener('change', e => { if (['branches[]', 'all_branches'].includes(e.target.name)) syncRegs(); });
        function openRole(values = null, permissions = [], action = null) { openForm('dlg-role', values, action); check('dlg-role', 'permissions[]', permissions); }
    </script>
</x-layouts.app>
