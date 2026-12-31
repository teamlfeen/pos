@use('App\Support\Permissions')
<x-layouts.app :title="__('الأدوار والصلاحيات')">
    @php
        $pages = Permissions::pages();
        // صفحات الإضافات غير المفعّلة (BUG-5318) وتحويل المخزون لفرع واحد (TAS-3532) لا تظهر، وصلاحياتها المحفوظة تبقى عند الحفظ
        $hiddenPages = Permissions::hiddenPages(auth()->user()->establishment);
        $tree = collect(Permissions::SECTIONS)->map(fn ($s, $key) => ['label' => $key === 'cash' && in_array('pos', $hiddenPages, true) ? 'المالية' : $s[0], 'pages' => collect($s[1])->keys()->filter(fn ($p) => Permissions::actionsOf($p) && ! in_array($p, $hiddenPages, true))->values()])->filter(fn ($s) => $s['pages']->isNotEmpty());
        $shownKeys = $tree->flatMap(fn ($s) => $s['pages'])->sum(fn ($p) => count(Permissions::actionsOf($p)) + count($pages[$p]['extras']));
        $fmt = fn ($v) => $v === null ? '' : \App\Services\PosApprovalService::fmt((float) $v);
        // الترتيب بنمط جدول الفروع (TAS-2713): ?sort=&dir=، والافتراضي الأساسية أولًا ثم الاسم
        $sortable = ['name' => 'الدور', 'type' => 'النوع', 'users' => 'المستخدمون', 'actions' => 'الإجراءات المسموحة', 'discount' => 'حد الخصم'];
        $sort = array_key_exists((string) request('sort'), $sortable) ? request('sort') : null;
        $dir = request('dir') === 'desc' ? 'desc' : 'asc';
        $rows = $roles->map(function ($r) {
            $perms = Permissions::normalize($r->permissions);

            return (object) ['role' => $r, 'perms' => $perms, 'count' => count(array_filter($perms, fn ($k) => str_contains($k, '.')))];
        });
        $key = fn ($row) => match ($sort) {
            'name' => $row->role->name,
            'type' => ($row->role->is_system ? '0' : '1').$row->role->name,
            'users' => $row->role->users_count,
            'actions' => $row->count,
            // لا يخصم < نسبة محددة < بدون حد
            'discount' => ! in_array('discount', $row->perms, true) ? -1 : ($row->role->max_discount_percent === null ? 1000 : (float) $row->role->max_discount_percent),
            default => [$row->role->is_system ? 0 : 1, $row->role->name],
        };
        $rows = $sort ? $rows->sortBy($key, in_array($sort, ['users', 'actions', 'discount'], true) ? SORT_NUMERIC : SORT_NATURAL | SORT_FLAG_CASE, $dir === 'desc') : $rows->sortBy($key);
        $sortUrl = fn ($k) => request()->fullUrlWithQuery(['sort' => $k, 'dir' => $sort === $k && $dir === 'asc' ? 'desc' : 'asc']);
    @endphp
    <div>
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-slate-500">{{ __('الأدوار الأساسية ثابتة؛ انسخ أيًّا منها كدور خاص بمنشأتك ثم عدّل صلاحياته. للمالك كل الصلاحيات دائمًا.') }}</p>
            <button type="button" class="btn btn-primary" onclick="openRole()">+ {{ __('دور خاص') }}</button>
        </div>

        <div class="card relative overflow-x-auto !p-0">
            <table class="table">
                <thead><tr>
                    @foreach ($sortable as $k => $label)
                        <th @class(['text-center' => in_array($k, ['users', 'actions'], true)]) data-col-label="{{ __($label) }}"><a href="{{ $sortUrl($k) }}" class="inline-flex items-center gap-1 whitespace-nowrap hover:text-slate-900 dark:hover:text-white" @if ($sort === $k) aria-sort="{{ $dir === 'asc' ? 'ascending' : 'descending' }}" @endif>{{ __($label) }}<span class="text-[10px] {{ $sort === $k ? '' : 'opacity-0' }}" aria-hidden="true">{{ $sort === $k && $dir === 'desc' ? '▼' : '▲' }}</span></a></th>
                    @endforeach
                    <th>{{ __('الأقسام المتاحة') }}</th><th class="w-px"><span class="sr-only">{{ __('إجراءات') }}</span></th></tr></thead>
                <tbody>
                    @foreach ($rows as $row)
                        @php
                            [$r, $perms, $count] = [$row->role, $row->perms, $row->count];
                            $copy = ['name' => __('نسخة من :name', ['name' => $r->name]), 'max_discount_percent' => $fmt($r->max_discount_percent)];
                        @endphp
                        <tr data-role-row>
                            <td class="whitespace-nowrap font-semibold">{{ $r->name }}</td>
                            <td>@if ($r->is_system)<span class="badge border border-slate-200 text-slate-600 dark:border-slate-700 dark:text-slate-300" title="{{ __('دور أساسي لا يُعدَّل') }}"><svg class="inline size-3" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M6 11h12v9H6zM8 11V7a4 4 0 018 0v4"/></svg> {{ __('أساسي') }}</span>@else<span class="badge bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300">{{ __('خاص') }}</span>@endif</td>
                            <td class="text-center tabular-nums">{{ $r->users_count }}</td>
                            <td class="text-center tabular-nums">{{ $count }}</td>
                            <td class="whitespace-nowrap text-sm">
                                @if (! in_array('discount', $perms, true))
                                    <span class="text-slate-400">{{ __('لا يخصم') }}</span>
                                @elseif ($r->max_discount_percent === null)
                                    {{ __('بدون حد') }}
                                @else
                                    <span title="{{ __('ما يتجاوزه يحتاج موافقة مدير برمزه') }}">{{ __(':pct% على السطر', ['pct' => $fmt($r->max_discount_percent)]) }}</span>
                                @endif
                            </td>
                            <td class="min-w-[24rem]">
                                <div class="flex flex-wrap gap-1">
                                    @foreach ($tree as $section)
                                        @php $on = $section['pages']->filter(fn ($p) => in_array($p.'.view', $perms, true) || array_intersect(array_map(fn ($a) => $p.'.'.$a, Permissions::actionsOf($p)), $perms)); @endphp
                                        @if ($on->isNotEmpty())
                                            <span class="badge border border-slate-200 text-slate-600 dark:border-slate-700 dark:text-slate-300" title="{{ $on->map(fn ($p) => __($pages[$p]['label']))->join(' · ') }}">{{ __($section['label']) }}<span class="ms-1 text-slate-400">{{ $on->count() }}/{{ $section['pages']->count() }}</span></span>
                                        @endif
                                    @endforeach
                                </div>
                            </td>
                            <td class="whitespace-nowrap text-end">
                                @unless ($r->is_system)
                                    <button type="button" class="act" title="{{ __('تعديل') }}" aria-label="{{ __('تعديل') }}" onclick='openRole(@json(['name' => $r->name, 'max_discount_percent' => $fmt($r->max_discount_percent)]), @json($perms), "{{ route('roles.update', $r) }}")'><x-icon name="edit" class="size-4" /></button>
                                @endunless
                                <button type="button" class="act" title="{{ $r->is_system ? __('نسخ كدور خاص') : __('نسخ') }}" aria-label="{{ $r->is_system ? __('نسخ كدور خاص') : __('نسخ') }}" onclick='openRole(@json($copy), @json($perms))'><x-icon name="copy" class="size-4" /></button>
                                @if (! $r->is_system && ! $r->users_count)
                                    <form method="POST" action="{{ route('roles.destroy', $r) }}" class="inline" onsubmit="return confirm(@js(__('حذف الدور «:name»؟', ['name' => $r->name])))">@csrf @method('DELETE')<button class="act act-danger" title="{{ __('حذف') }}" aria-label="{{ __('حذف') }}"><x-icon name="trash" class="size-4" /></button></form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if ($roles->where('is_system', false)->isEmpty())
            <p class="mt-3 text-sm text-slate-500">{{ __('لا توجد أدوار خاصة بعد — أنشئ دورًا جديدًا أو انسخ دورًا أساسيًا.') }}</p>
        @endif
    </div>

    <x-form-dialog id="dlg-role" :label="__('دور')" :action="route('roles.store')" wide :tabs="true" size="max-w-4xl">
        <div class="fd-sec">{{ __('الدور') }}</div>
        <div><label class="label">{{ __('اسم الدور') }}</label><input name="name" class="input" required maxlength="100" placeholder="{{ __('مشرف صالة') }}"></div>
        <div><label class="label">{{ __('حد الخصم على السطر (%)') }}</label><input name="max_discount_percent" type="number" step="0.01" min="0" max="100" class="input" dir="ltr" placeholder="{{ __('اتركه فارغًا ليكون بلا حد') }}"><p class="mt-1 text-xs text-slate-500">{{ __('يعمل مع صلاحية «إعطاء خصم» في نقطة البيع، وما يتجاوزه يحتاج موافقة مدير برمزه.') }}</p></div>

        <div class="fd-sec">{{ __('الصلاحيات') }}</div>
        <div class="sm:col-span-2" data-perm-tree>
            <div class="sticky top-0 z-10 -mx-1 mb-3 flex flex-wrap items-center gap-2 bg-white px-1 pb-2 dark:bg-slate-900">
                <input type="search" class="input max-w-xs flex-1" placeholder="{{ __('ابحث عن صفحة أو صلاحية…') }}" oninput="permFilter(this)" data-perm-search>
                <span class="text-sm text-slate-500"><span data-perm-count>0</span> / {{ $shownKeys }} {{ __('محدد') }}</span>
                <span class="ms-auto flex gap-3 text-sm">
                    <button type="button" class="text-slate-500 hover:underline" onclick="permToggle(this.closest('[data-perm-tree]'), true)">{{ __('تحديد الكل') }}</button>
                    <button type="button" class="text-slate-500 hover:underline" onclick="permToggle(this.closest('[data-perm-tree]'), false)">{{ __('إلغاء الكل') }}</button>
                    <button type="button" class="text-slate-500 hover:underline" onclick="permFold(this, true)">{{ __('فتح الأقسام') }}</button>
                    <button type="button" class="text-slate-500 hover:underline" onclick="permFold(this, false)">{{ __('طي الأقسام') }}</button>
                </span>
            </div>
            <div class="space-y-2">
                @foreach ($tree as $sKey => $section)
                    <details class="rounded-xl border border-slate-200 dark:border-slate-700" data-perm-section>
                        <summary class="flex cursor-pointer items-center gap-2 px-3 py-2 text-sm font-semibold">
                            <input type="checkbox" class="size-4" data-perm-all onclick="event.stopPropagation()" onchange="permToggle(this.closest('[data-perm-section]'), this.checked)" aria-label="{{ __('تحديد كل :name', ['name' => __($section['label'])]) }}">
                            <span class="flex-1">{{ __($section['label']) }}</span>
                            <span class="text-xs font-normal text-slate-500" data-perm-sum></span>
                        </summary>
                        <div class="divide-y divide-slate-100 border-t border-slate-100 dark:divide-slate-800 dark:border-slate-800">
                            @foreach ($section['pages'] as $pKey)
                                @php $page = $pages[$pKey]; @endphp
                                <div class="grid gap-2 px-3 py-2 sm:grid-cols-[14rem_1fr]" data-perm-page data-search="{{ __($page['label']) }} {{ collect($page['extras'])->map(fn ($l) => __($l))->join(' ') }}">
                                    <label class="flex items-center gap-2 text-sm font-medium"><input type="checkbox" class="size-4" data-perm-all onchange="permToggle(this.closest('[data-perm-page]'), this.checked)"> {{ __($page['label']) }}</label>
                                    <div>
                                        <div class="flex flex-wrap gap-x-4 gap-y-1.5">
                                            @foreach (Permissions::actionsOf($pKey) as $action)
                                                <label class="flex items-center gap-1.5 text-sm text-slate-600 dark:text-slate-300"><input type="checkbox" name="permissions[]" value="{{ $pKey }}.{{ $action }}" @if ($action === 'view') data-perm-view @endif> {{ __(Permissions::ACTIONS[$action]) }}</label>
                                            @endforeach
                                        </div>
                                        @foreach ($page['extras'] as $xKey => $xLabel)
                                            <label class="mt-1.5 flex items-start gap-1.5 text-sm text-slate-600 dark:text-slate-300"><input type="checkbox" name="permissions[]" value="{{ $xKey }}" class="mt-0.5" data-perm-extra @if (in_array($xKey, \App\Models\Role::RESTRICTED, true)) data-perm-restricted @endif> <span>{{ __($xLabel) }}@if (in_array($xKey, \App\Models\Role::RESTRICTED, true)) <span class="badge badge-warn !py-0">{{ __('تُمنح صراحة') }}</span>@endif</span></label>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </details>
                @endforeach
            </div>
            {{-- صلاحيات الصفحات المخفية عن هذه المنشأة تبقى كما هي في الدور (تُرسل ولا تُعرض) --}}
            <div hidden data-perm-kept>
                @foreach ($hiddenPages as $pKey)
                    @foreach ([...array_map(fn ($a) => $pKey.'.'.$a, Permissions::actionsOf($pKey)), ...array_keys($pages[$pKey]['extras'])] as $kept)
                        <input type="checkbox" name="permissions[]" value="{{ $kept }}" tabindex="-1">
                    @endforeach
                @endforeach
            </div>
            <p class="mt-3 hidden text-sm text-slate-500" data-perm-empty>{{ __('لا توجد نتائج.') }}</p>
        </div>
    </x-form-dialog>

    <script>
        function openRole(values = null, permissions = [], action = null) {
            openForm('dlg-role', values, action);
            const tree = document.querySelector('#dlg-role [data-perm-tree]');
            tree.querySelectorAll('input[name="permissions[]"]').forEach(c => c.checked = permissions.includes(c.value));
            const search = tree.querySelector('[data-perm-search]');
            search.value = '';
            permFilter(search);
            permSync(tree);
        }
        // «تحديد الكل» لقسم أو صفحة أو الشجرة كلها (الصلاحية المقيّدة لا تُحدد تلقائيًا)
        function permToggle(box, on) {
            box.querySelectorAll('input[name="permissions[]"]').forEach(c => { const p = c.closest('[data-perm-page]'); if (p && !p.hidden) c.checked = on && !c.hasAttribute('data-perm-restricted'); });
            permSync(box.closest('[data-perm-tree]'));
        }
        // حالة مربعات «الكل» (محدد/جزئي) والعدادات
        function permSync(tree) {
            const state = (box) => { const all = [...box.querySelectorAll('input[name="permissions[]"]')], n = all.filter(c => c.checked).length; return [n, all.length]; };
            tree.querySelectorAll('[data-perm-page], [data-perm-section]').forEach(box => {
                const [n, total] = state(box), all = box.querySelector('[data-perm-all]');
                all.checked = n === total; all.indeterminate = n > 0 && n < total;
                const sum = box.querySelector(':scope > summary [data-perm-sum]');
                if (sum) sum.textContent = n ? `${n} / ${total}` : '';
            });
            tree.querySelector('[data-perm-count]').textContent = tree.querySelectorAll('[data-perm-page] input[name="permissions[]"]:checked').length;
        }
        // أي إجراء في الصفحة يحتاج «عرض»، وإلغاء العرض يلغي إجراءاتها
        document.addEventListener('change', (e) => {
            const c = e.target.closest('#dlg-role input[name="permissions[]"]');
            if (!c) return;
            const page = c.closest('[data-perm-page]'), view = page.querySelector('[data-perm-view]');
            if (c.checked && view && !c.hasAttribute('data-perm-extra')) view.checked = true;
            if (c === view && !c.checked) page.querySelectorAll('input[name="permissions[]"]').forEach(x => x.checked = false);
            permSync(c.closest('[data-perm-tree]'));
        });
        function permFilter(input) {
            const tree = input.closest('[data-perm-tree]'), q = input.value.trim().toLowerCase();
            let any = false;
            tree.querySelectorAll('[data-perm-section]').forEach(sec => {
                const title = sec.querySelector('summary').textContent.toLowerCase();
                let hits = 0;
                sec.querySelectorAll('[data-perm-page]').forEach(p => { p.hidden = !!q && !title.includes(q) && !p.dataset.search.toLowerCase().includes(q); hits += !p.hidden; });
                sec.hidden = !hits; sec.open = !!q && hits > 0; any ||= hits > 0;
            });
            tree.querySelector('[data-perm-empty]').classList.toggle('hidden', any);
        }
        function permFold(btn, open) { btn.closest('[data-perm-tree]').querySelectorAll('[data-perm-section]:not([hidden])').forEach(d => d.open = open); }
    </script>
</x-layouts.app>
