@php
    use App\Http\Controllers\Admin\TeamController;
    use App\Models\PlatformTeamChange;
    use App\Platform\AdminAccess;
    $tz = config('app.display_timezone');
    $canManage = $me->allows('team', 'manage');
    $isFull = $me->hasFullAccess();
    $states = ['active' => ['نشط', 'badge-good'], 'invited' => ['بانتظار قبول الدعوة', ''], 'disabled' => ['موقوف', 'badge-bad']];
    $levels = ['manage' => 'إدارة', 'view' => 'عرض'];
    // المستخدمون حسب القسم بترتيب الأقسام، ثم من بلا قسم
    $byDept = $shown->groupBy(fn ($a) => (int) $a->department_id);
    $sections = $departments->map(fn ($d) => [$d, $byDept->get($d->id, collect())])
        ->push([null, $byDept->get(0, collect())])
        ->filter(fn ($x) => $x[1]->isNotEmpty() || ($x[0] && request('q') === null));
    $rolesByDept = $roles->groupBy(fn ($r) => (int) $r->department_id);
@endphp
<x-layouts.admin title="الفريق والصلاحيات" subtitle="فريق المنصة مرتبًا حسب الأقسام، ولكل مستخدم دور يحدد ما يفتحه في اللوحة وما يعدّل فيه.">
    <x-slot:actions>
        @if ($canManage && in_array($tab, ['users', 'log'], true))
            <button type="button" class="btn btn-primary" onclick="openForm('dlg-admin', {})" data-add-admin>{{ __('+ مستخدم') }}</button>
        @endif
        @if ($isFull && $tab === 'roles')
            <button type="button" class="btn btn-primary" onclick="openForm('dlg-role', {})" data-add-role>{{ __('+ دور') }}</button>
        @endif
        @if ($canManage && $tab === 'departments')
            <button type="button" class="btn btn-primary" onclick="openForm('dlg-dept', {}); teamHeads()" data-add-dept>{{ __('+ قسم') }}</button>
        @endif
    </x-slot:actions>

    <nav class="flex flex-wrap gap-2 text-sm" aria-label="{{ __('أقسام الصفحة') }}">
        @foreach (TeamController::TABS as $k => $l)
            <a href="{{ route('admin.team.index', ['tab' => $k]) }}" @class(['rounded-full px-3 py-1', 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => $tab === $k, 'bg-slate-100 dark:bg-slate-800' => $tab !== $k]) @if ($tab === $k) aria-current="page" @endif>{{ __($l) }}
                @if ($k === 'users')<span class="tabular-nums">{{ $admins->count() }}</span>@elseif ($k === 'roles')<span class="tabular-nums">{{ $roles->count() }}</span>@elseif ($k === 'departments')<span class="tabular-nums">{{ $departments->count() }}</span>@endif
            </a>
        @endforeach
    </nav>

    @if ($inviteUrl)
        <div class="card mt-4 flex flex-wrap items-center gap-3 !p-4" data-invite-url>
            <div class="min-w-0 flex-1">
                <p class="font-bold">{{ __('رابط الدعوة') }}</p>
                <p class="text-sm text-slate-500">{{ __('أُرسل بالبريد، ويمكنك نسخه وإرساله بطريقة أخرى. صالح 7 أيام ولمرة واحدة.') }}</p>
                <p class="mt-1 truncate text-xs text-slate-500" dir="ltr">{{ $inviteUrl[1] }}</p>
            </div>
            <button type="button" class="btn btn-ghost" data-copy="{{ $inviteUrl[1] }}" onclick="navigator.clipboard.writeText(this.dataset.copy).then(() => window.toast?.(__('نُسخ الرابط.'), 'success'))">{{ __('نسخ الرابط') }}</button>
        </div>
    @endif

    {{-- ── المستخدمون حسب القسم ── --}}
    @if ($tab === 'users')
        <form class="mt-4 flex flex-wrap gap-2">
            <input type="hidden" name="tab" value="users">
            <input name="q" value="{{ request('q') }}" class="input !w-72 max-w-full !py-1.5 text-sm" placeholder="{{ __('الاسم أو البريد أو المسمى') }}" aria-label="{{ __('بحث') }}">
        </form>
        <div class="mt-4 space-y-4">
            @forelse ($sections as [$dept, $members])
                <section class="card scroll-mt-20 overflow-hidden !p-0" id="dept-{{ $dept?->id ?? 0 }}" data-team-dept="{{ $dept?->id ?? 0 }}">
                    <header class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-5 py-3 dark:border-slate-800">
                        <div class="min-w-0">
                            <h2 class="font-bold">{{ $dept ? __($dept->name) : __('بلا قسم') }} <span class="text-sm font-normal text-slate-500 tabular-nums">({{ $members->count() }})</span></h2>
                            @if ($dept)<p class="text-xs text-slate-500">{{ __((string) $dept->description) }}@if ($dept->head) · {{ __('رئيس القسم:') }} {{ $dept->head->name }}@endif</p>@endif
                        </div>
                        @if ($canManage && $dept)
                            <button type="button" class="btn btn-ghost text-xs" onclick="openForm('dlg-admin', {department_id: '{{ $dept->id }}'})">{{ __('+ مستخدم في القسم') }}</button>
                        @endif
                    </header>
                    @if ($members->isEmpty())
                        <p class="px-5 py-4 text-sm text-slate-500">{{ __('لا يوجد أحد في هذا القسم بعد.') }}</p>
                    @else
                        {{-- الجوال: قائمة مكدسة بدل الجدول --}}
                        <ul class="divide-y divide-slate-100 sm:hidden dark:divide-slate-800" data-team-mobile>
                            @foreach ($members as $a)
                                @php [$stLabel, $stClass] = $states[$a->status()]; @endphp
                                <li @class(['space-y-2 px-4 py-3', 'opacity-60' => ! $a->is_active])>
                                    <div class="flex items-start gap-3">
                                        <span class="grid size-9 shrink-0 place-items-center rounded-full bg-slate-100 text-sm font-bold dark:bg-slate-800" aria-hidden="true">{{ mb_substr($a->name, 0, 1) }}</span>
                                        <div class="min-w-0 flex-1">
                                            <div class="font-semibold">{{ $a->name }}@if ($a->is($me)) <span class="text-xs font-normal text-slate-500">({{ __('أنت') }})</span>@endif @if ($dept && $dept->head_id === $a->id)<span class="badge ms-1 text-[11px]">{{ __('رئيس القسم') }}</span>@endif</div>
                                            <div class="truncate text-xs text-slate-500" dir="ltr">{{ $a->email }}</div>
                                            <div class="mt-1 text-sm">{{ $a->role ? __($a->role->name) : '—' }}@if ($a->job_title) <span class="text-slate-500">· {{ $a->job_title }}</span>@endif</div>
                                        </div>
                                        <span class="badge shrink-0 {{ $stClass }}">{{ __($stLabel) }}</span>
                                    </div>
                                    @include('admin.partials.team-actions')
                                </li>
                            @endforeach
                        </ul>
                        <div class="hidden overflow-x-auto sm:block">
                            <table class="table text-sm">
                                <thead><tr><th>{{ __('المستخدم') }}</th><th>{{ __('المسمى الوظيفي') }}</th><th>{{ __('الدور') }}</th><th>{{ __('الحالة') }}</th><th>{{ __('آخر دخول') }}</th><th></th></tr></thead>
                                <tbody>
                                    @foreach ($members as $a)
                                        @php [$stLabel, $stClass] = $states[$a->status()]; @endphp
                                        <tr data-team-admin="{{ $a->id }}" @class(['opacity-60' => ! $a->is_active])>
                                            <td>
                                                <div class="flex items-center gap-3">
                                                    <span class="grid size-9 shrink-0 place-items-center rounded-full bg-slate-100 text-sm font-bold dark:bg-slate-800" aria-hidden="true">{{ mb_substr($a->name, 0, 1) }}</span>
                                                    <div class="min-w-0">
                                                        <div class="font-semibold">{{ $a->name }}@if ($a->is($me)) <span class="text-xs font-normal text-slate-500">({{ __('أنت') }})</span>@endif @if ($dept && $dept->head_id === $a->id)<span class="badge ms-1 text-[11px]">{{ __('رئيس القسم') }}</span>@endif</div>
                                                        <div class="truncate text-xs text-slate-500" dir="ltr">{{ $a->email }}</div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td>{{ $a->job_title ?: '—' }}</td>
                                            <td class="whitespace-nowrap">{{ $a->role ? __($a->role->name) : '—' }}@if ($a->role?->full_access) <span class="badge ms-1 text-[11px]">{{ __('كل الصلاحيات') }}</span>@endif</td>
                                            <td class="whitespace-nowrap"><span class="badge {{ $stClass }}">{{ __($stLabel) }}</span></td>
                                            <td class="whitespace-nowrap text-slate-500"><bdi>{{ $a->last_login_at?->timezone($tz)->format('Y-m-d H:i') ?? '—' }}</bdi></td>
                                            <td>
                                                @include('admin.partials.team-actions')
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </section>
            @empty
                <p class="card py-8 text-center text-slate-500">{{ __('لا يوجد مستخدم بهذا البحث.') }}</p>
            @endforelse
        </div>
    @endif

    {{-- ── الأدوار حسب القسم ── --}}
    @if ($tab === 'roles')
        @unless ($isFull)
            <p class="mt-4 text-sm text-slate-500">{{ __('الأدوار وصلاحياتها يديرها مدير المنصة فقط.') }}</p>
        @endunless
        <div class="mt-4 space-y-6">
            @foreach ($departments->concat([null]) as $dept)
                @php $list = $rolesByDept->get($dept?->id ?? 0, collect()); @endphp
                @continue($list->isEmpty())
                <section>
                    <h2 class="mb-2 font-bold">{{ $dept ? __($dept->name) : __('أدوار عامة لكل الأقسام') }}</h2>
                    <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                        @foreach ($list as $role)
                            <article class="card flex flex-col gap-3 !p-4" data-team-role="{{ $role->id }}">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <h3 class="font-bold">{{ __($role->name) }}</h3>
                                        @if ($role->description)<p class="text-xs text-slate-500">{{ __((string) $role->description) }}</p>@endif
                                    </div>
                                    <span class="badge shrink-0 tabular-nums">{{ __('المستخدمون: :n', ['n' => $role->members_count]) }}</span>
                                </div>
                                <ul class="flex flex-wrap gap-1.5 text-xs">
                                    @foreach ($role->summary() as [$label, $level])
                                        <li class="rounded-full border px-2 py-0.5 {{ $level === 'manage' ? 'border-slate-900 font-semibold dark:border-white' : 'border-slate-300 text-slate-600 dark:border-slate-700 dark:text-slate-400' }}">{{ $label }}@unless ($role->full_access) · {{ __($levels[$level]) }}@endunless</li>
                                    @endforeach
                                </ul>
                                @if ($isFull)
                                    <div class="mt-auto flex justify-end gap-1 border-t border-slate-100 pt-2 dark:border-slate-800">
                                        <button type="button" class="btn btn-ghost text-xs" onclick="openForm('dlg-role', {{ json_encode(['name' => $role->name, 'description' => $role->description, 'department_id' => (string) $role->department_id, 'full_access' => $role->full_access ? '1' : '0'] + collect(AdminAccess::areas())->mapWithKeys(fn ($x, $k) => ["perms[$k]" => $role->full_access ? '' : ($role->permissions[$k] ?? '')])->all(), JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) }}, '{{ route('admin.team.roles.update', $role->id) }}')">{{ __('تعديل') }}</button>
                                        @unless ($role->is_system)
                                            <form method="POST" action="{{ route('admin.team.roles.destroy', $role->id) }}" onsubmit="return confirm(__('حذف الدور نهائيًا؟'))">@csrf @method('DELETE')<button class="btn btn-ghost text-xs">{{ __('حذف') }}</button></form>
                                        @endunless
                                    </div>
                                @endif
                            </article>
                        @endforeach
                    </div>
                </section>
            @endforeach
        </div>
    @endif

    {{-- ── الأقسام ── --}}
    @if ($tab === 'departments')
        <div class="mt-4 grid gap-3 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($departments as $dept)
                <article class="card flex flex-col gap-2 !p-4" data-team-department="{{ $dept->id }}">
                    <h3 class="font-bold">{{ __($dept->name) }}</h3>
                    <p class="text-sm text-slate-500">{{ $dept->description ? __($dept->description) : '—' }}</p>
                    <dl class="grid grid-cols-3 gap-2 text-center text-xs">
                        <div class="rounded-xl bg-slate-50 p-2 dark:bg-slate-800/60"><dt class="text-slate-500">{{ __('المستخدمون') }}</dt><dd class="text-lg font-bold tabular-nums">{{ $dept->members_count }}</dd></div>
                        <div class="rounded-xl bg-slate-50 p-2 dark:bg-slate-800/60"><dt class="text-slate-500">{{ __('الأدوار') }}</dt><dd class="text-lg font-bold tabular-nums">{{ $dept->roles_count }}</dd></div>
                        <div class="rounded-xl bg-slate-50 p-2 dark:bg-slate-800/60"><dt class="text-slate-500">{{ __('رئيس القسم') }}</dt><dd class="mt-1 truncate font-semibold">{{ $dept->head?->name ?? '—' }}</dd></div>
                    </dl>
                    <div class="mt-auto flex justify-end gap-1 border-t border-slate-100 pt-2 dark:border-slate-800">
                        <a class="btn btn-ghost text-xs" href="{{ route('admin.team.index', ['tab' => 'users']) }}#dept-{{ $dept->id }}">{{ __('الأعضاء') }}</a>
                        @if ($canManage)
                            <button type="button" class="btn btn-ghost text-xs" onclick="openForm('dlg-dept', {{ json_encode(['name' => $dept->name, 'description' => $dept->description, 'head_id' => (string) $dept->head_id, 'dept_ref' => (string) $dept->id], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) }}, '{{ route('admin.team.departments.update', $dept->id) }}'); teamHeads()">{{ __('تعديل') }}</button>
                            <form method="POST" action="{{ route('admin.team.departments.destroy', $dept->id) }}" onsubmit="return confirm(__('حذف القسم؟ تصير أدواره عامة.'))">@csrf @method('DELETE')<button class="btn btn-ghost text-xs">{{ __('حذف') }}</button></form>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>
    @endif

    {{-- ── سجل التغييرات ── --}}
    @if ($tab === 'log')
        <section class="card mt-4 overflow-x-auto !p-0">
            <table class="table text-sm" data-team-log>
                <thead><tr><th>{{ __('الوقت') }}</th><th>{{ __('بواسطة') }}</th><th>{{ __('العملية') }}</th><th>{{ __('التفاصيل') }}</th></tr></thead>
                <tbody>
                    @forelse ($log as $c)
                        <tr>
                            <td class="whitespace-nowrap"><bdi>{{ $c->created_at->timezone($tz)->format('Y-m-d H:i') }}</bdi></td>
                            <td class="whitespace-nowrap">{{ $c->actor?->name ?? '—' }}</td>
                            <td class="whitespace-nowrap">{{ __(PlatformTeamChange::ACTIONS[$c->action] ?? $c->action) }} {{ __(PlatformTeamChange::SUBJECTS[$c->subject_type] ?? '') }}: <span class="font-semibold">{{ $c->subject_name }}</span></td>
                            <td class="min-w-64 text-xs text-slate-600 dark:text-slate-400">
                                @foreach ($c->details ?? [] as $field => $v)
                                    <div><span class="text-slate-500">{{ __(PlatformTeamChange::FIELDS[$field] ?? $field) }}:</span>
                                        @if (is_array($v)) <bdi>{{ $v[0] ?? '—' }}</bdi> ← <bdi class="font-semibold">{{ $v[1] ?? '—' }}</bdi> @else <bdi>{{ $v ?? '—' }}</bdi> @endif
                                    </div>
                                @endforeach
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="py-8 text-center text-slate-500">{{ __('لا توجد تغييرات بعد.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>
        @if ($log)<div class="mt-4">{{ $log->links() }}</div>@endif
    @endif

    {{-- ── النوافذ ── --}}
    @if ($canManage)
        <x-form-dialog id="dlg-admin" :label="__('مستخدم')" :action="route('admin.team.admins.store')" :hint="__('يصله بريد بدعوة يعيّن منها كلمة مروره، ثم يدخل بالتحقق بخطوتين.')">
            <div><label class="label" for="ad-name">{{ __('الاسم') }}</label><input id="ad-name" name="name" class="input" required maxlength="120"></div>
            <div><label class="label" for="ad-title">{{ __('المسمى الوظيفي') }}</label><input id="ad-title" name="job_title" class="input" maxlength="80" placeholder="{{ __('مثل: أخصائي خدمة عملاء') }}"></div>
            <div><label class="label" for="ad-email">{{ __('البريد الإلكتروني') }}</label><input id="ad-email" name="email" type="email" class="input" required dir="ltr" maxlength="190"></div>
            <div><label class="label" for="ad-phone">{{ __('رقم الجوال') }}</label><input id="ad-phone" name="phone" class="input" dir="ltr" maxlength="20" placeholder="05xxxxxxxx"></div>
            <div><label class="label" for="ad-dept">{{ __('القسم') }}</label>
                <select id="ad-dept" name="department_id" class="input" required data-on-open onchange="teamRoles(this)">
                    <option value="">{{ __('اختر القسم') }}</option>
                    @foreach ($departments as $d)<option value="{{ $d->id }}">{{ __($d->name) }}</option>@endforeach
                </select></div>
            <div><label class="label" for="ad-role">{{ __('الدور') }}</label>
                <select id="ad-role" name="role_id" class="input" required data-role-select>
                    <option value="">{{ __('اختر الدور') }}</option>
                    @foreach ($roles as $r)
                        @php $grantable = $me->role?->covers($r); @endphp
                        <option value="{{ $r->id }}" data-dept="{{ $r->department_id ?? '' }}" @disabled(! $grantable)>{{ __($r->name) }}@if (! $r->department_id) ({{ __('عام') }})@endif @if (! $grantable) — {{ __('أوسع من صلاحياتك') }}@endif</option>
                    @endforeach
                </select>
                <p class="mt-1 text-xs text-slate-500">{{ __('تظهر أدوار القسم المختار والأدوار العامة.') }}</p>
            </div>
        </x-form-dialog>

        <x-form-dialog id="dlg-dept" :label="__('قسم')" :action="route('admin.team.departments.store')">
            <input type="hidden" name="dept_ref" value="">
            <div class="sm:col-span-2"><label class="label" for="dp-name">{{ __('اسم القسم') }}</label><input id="dp-name" name="name" class="input" required maxlength="80" placeholder="{{ __('مثل: خدمة العملاء') }}"></div>
            <div class="sm:col-span-2"><label class="label" for="dp-desc">{{ __('الوصف') }}</label><input id="dp-desc" name="description" class="input" maxlength="255" placeholder="{{ __('ما يتولاه القسم') }}"></div>
            <div class="sm:col-span-2"><label class="label" for="dp-head">{{ __('رئيس القسم') }}</label>
                <select id="dp-head" name="head_id" class="input" data-head-select>
                    <option value="">{{ __('بلا رئيس') }}</option>
                    @foreach ($admins->where('is_active', true) as $a)<option value="{{ $a->id }}" data-dept="{{ $a->department_id }}">{{ $a->name }}</option>@endforeach
                </select>
                <p class="mt-1 text-xs text-slate-500">{{ __('يُختار من أعضاء القسم، فيُعيَّن بعد إضافة أعضائه.') }}</p>
            </div>
        </x-form-dialog>
    @endif

    @if ($isFull)
        <x-form-dialog id="dlg-role" :label="__('دور')" :action="route('admin.team.roles.store')" wide>
            <div><label class="label" for="rl-name">{{ __('اسم الدور') }}</label><input id="rl-name" name="name" class="input" required maxlength="80" placeholder="{{ __('مثل: موظف خدمة العملاء') }}"></div>
            <div><label class="label" for="rl-dept">{{ __('القسم') }}</label>
                <select id="rl-dept" name="department_id" class="input">
                    <option value="">{{ __('عام لكل الأقسام') }}</option>
                    @foreach ($departments as $d)<option value="{{ $d->id }}">{{ __($d->name) }}</option>@endforeach
                </select></div>
            <div class="sm:col-span-2"><label class="label" for="rl-desc">{{ __('الوصف') }}</label><input id="rl-desc" name="description" class="input" maxlength="255"></div>
            <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="hidden" name="full_access" value="0"><input type="checkbox" name="full_access" value="1" data-on-open onchange="teamFull(this)"> {{ __('الصلاحيات الكاملة (مدير المنصة): كل الصفحات، ومنها إدارة الأدوار') }}</label>
            <div class="sm:col-span-2" data-perm-matrix>
                <p class="label">{{ __('الصلاحيات') }}</p>
                <div class="overflow-hidden rounded-xl border border-slate-200 dark:border-slate-800">
                    <table class="w-full text-sm">
                        <thead class="bg-slate-50 text-xs text-slate-500 dark:bg-slate-800/60"><tr><th class="px-3 py-2 text-start">{{ __('الصفحة') }}</th><th class="w-16 px-1 py-2">{{ __('بلا') }}</th><th class="w-16 px-1 py-2">{{ __('عرض') }}</th><th class="w-16 px-1 py-2">{{ __('إدارة') }}</th></tr></thead>
                        @foreach (AdminAccess::AREAS as $group => $areas)
                            <tbody class="border-t border-slate-200 dark:border-slate-800">
                                <tr><th colspan="4" class="bg-slate-50/50 px-3 pt-2 text-start text-[11px] font-bold text-slate-400 dark:bg-transparent">{{ __($group) }}</th></tr>
                                @foreach ($areas as $key => [$label, $about])
                                    <tr class="border-t border-slate-100 dark:border-slate-800/60">
                                        <td class="px-3 py-1.5"><div class="font-medium">{{ __($label) }}</div><div class="text-xs text-slate-500">{{ __($about) }}</div></td>
                                        @foreach (['' => 'بلا', 'view' => 'عرض', 'manage' => 'إدارة'] as $v => $vl)
                                            <td class="px-1 text-center"><input type="radio" name="perms[{{ $key }}]" value="{{ $v }}" @checked($v === '') aria-label="{{ __($label) }}: {{ __($vl) }}"></td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        @endforeach
                    </table>
                </div>
                <p class="mt-1 text-xs text-slate-500">{{ __('«عرض» يفتح الصفحة دون تعديل، و«إدارة» يعدّل وينفّذ الإجراءات.') }}</p>
            </div>
        </x-form-dialog>
    @endif

    <script>
        // أدوار القسم المختار والأدوار العامة فقط
        function teamRoles(sel) {
            const role = sel.form.querySelector('[data-role-select]');
            [...role.options].forEach((o) => { if (o.value) o.hidden = !!o.dataset.dept && o.dataset.dept !== sel.value; });
            if (role.selectedOptions[0]?.hidden) role.value = '';
        }
        // الصلاحيات الكاملة تغني عن الجدول
        function teamFull(box) {
            const m = box.form.querySelector('[data-perm-matrix]');
            m.hidden = box.checked;
            m.querySelectorAll('input').forEach((i) => (i.disabled = box.checked));
        }
        // رئيس القسم من أعضائه فقط
        function teamHeads() {
            const form = document.querySelector('#dlg-dept form'), ref = form.elements.dept_ref.value;
            [...form.querySelector('[data-head-select]').options].forEach((o) => { if (o.value) o.hidden = o.dataset.dept !== ref; });
        }
    </script>
</x-layouts.admin>
