@use('App\Support\Permissions')
<x-layouts.app :title="__('الأدوار والصلاحيات')">
    @php
        $pages = Permissions::pages();
        $tree = collect(Permissions::SECTIONS)->map(fn ($s, $key) => ['label' => $s[0], 'pages' => collect($s[1])->keys()->filter(fn ($p) => Permissions::actionsOf($p))->values()]);
        $fmt = fn ($v) => $v === null ? '' : \App\Services\PosApprovalService::fmt((float) $v);
    @endphp
    <div>
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-slate-500">{{ __('الأدوار الأساسية ثابتة؛ انسخ أيًّا منها كدور خاص بمنشأتك ثم عدّل صلاحياته. للمالك كل الصلاحيات دائمًا.') }}</p>
            <button type="button" class="btn btn-primary" onclick="openRole()">+ {{ __('دور خاص') }}</button>
        </div>

        @foreach ([__('الأدوار الأساسية') => $roles->where('is_system', true), __('الأدوار الخاصة') => $roles->where('is_system', false)] as $title => $list)
            <h2 class="mb-2 mt-6 text-sm font-semibold text-slate-500 first:mt-0">{{ $title }}</h2>
            @if ($list->isEmpty())
                <div class="card !p-4 text-sm text-slate-500">{{ __('لا توجد أدوار خاصة بعد — أنشئ دورًا جديدًا أو انسخ دورًا أساسيًا.') }}</div>
            @endif
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                @foreach ($list as $r)
                    @php
                        $perms = Permissions::normalize($r->permissions);
                        $count = count(array_filter($perms, fn ($k) => str_contains($k, '.')));
                        $payload = ['name' => $r->is_system ? __('نسخة من :name', ['name' => $r->name]) : $r->name, 'max_discount_percent' => $fmt($r->max_discount_percent)];
                    @endphp
                    <div class="card flex flex-col !p-4">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <div class="font-semibold">{{ $r->name }}
                                    @if ($r->is_system)<span class="badge ms-1 border border-slate-200 !py-0 text-slate-500 dark:border-slate-700" title="{{ __('دور أساسي لا يُعدَّل') }}"><svg class="inline size-3" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M6 11h12v9H6zM8 11V7a4 4 0 018 0v4"/></svg> {{ __('أساسي') }}</span>@endif
                                </div>
                                <div class="text-xs text-slate-500">{{ __(':count مستخدم', ['count' => $r->users_count]) }} · {{ __(':count إجراء', ['count' => $count]) }}</div>
                            </div>
                            <div class="flex shrink-0 gap-3 text-sm">
                                @unless ($r->is_system)
                                    <button type="button" class="text-slate-500 hover:text-brand-600" onclick='openRole(@json($payload), @json($perms), "{{ route('roles.update', $r) }}")'>{{ __('تعديل') }}</button>
                                @endunless
                                <button type="button" class="text-slate-500 hover:text-brand-600" onclick='openRole(@json(['name' => __('نسخة من :name', ['name' => $r->name]), 'max_discount_percent' => $fmt($r->max_discount_percent)]), @json($perms))'>{{ $r->is_system ? __('نسخ كدور خاص') : __('نسخ') }}</button>
                                @if (! $r->is_system && ! $r->users_count)
                                    <form method="POST" action="{{ route('roles.destroy', $r) }}" onsubmit="return confirm(@js(__('حذف الدور «:name»؟', ['name' => $r->name])))">@csrf @method('DELETE')<button class="text-red-600 hover:underline">{{ __('حذف') }}</button></form>
                                @endif
                            </div>
                        </div>
                        @if (in_array('discount', $perms, true))<div class="mt-1 text-xs text-slate-500">{{ __('حد الخصم:') }} {{ $r->max_discount_percent === null ? __('بدون حد') : __(':pct% على السطر — وما يتجاوزه يحتاج موافقة مدير', ['pct' => $fmt($r->max_discount_percent)]) }}</div>@endif
                        <div class="mt-2 flex flex-wrap gap-1">
                            @foreach ($tree as $section)
                                @php $on = $section['pages']->filter(fn ($p) => in_array($p.'.view', $perms, true) || array_intersect(array_map(fn ($a) => $p.'.'.$a, Permissions::actionsOf($p)), $perms)); @endphp
                                @if ($on->isNotEmpty())
                                    <span class="badge border border-slate-200 text-slate-600 dark:border-slate-700 dark:text-slate-300" title="{{ $on->map(fn ($p) => __($pages[$p]['label']))->join(' · ') }}">{{ __($section['label']) }} <span class="text-slate-400">{{ $on->count() }}/{{ $section['pages']->count() }}</span></span>
                                @endif
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        @endforeach
    </div>

    <x-form-dialog id="dlg-role" :label="__('دور')" :action="route('roles.store')" wide :tabs="true" size="max-w-4xl">
        <div class="fd-sec">{{ __('الدور') }}</div>
        <div><label class="label">{{ __('اسم الدور') }}</label><input name="name" class="input" required maxlength="100" placeholder="{{ __('مشرف صالة') }}"></div>
        <div><label class="label">{{ __('حد الخصم على السطر (%)') }}</label><input name="max_discount_percent" type="number" step="0.01" min="0" max="100" class="input" dir="ltr" placeholder="{{ __('اتركه فارغًا ليكون بلا حد') }}"><p class="mt-1 text-xs text-slate-500">{{ __('يعمل مع صلاحية «إعطاء خصم» في نقطة البيع، وما يتجاوزه يحتاج موافقة مدير برمزه.') }}</p></div>

        <div class="fd-sec">{{ __('الصلاحيات') }}</div>
        <div class="sm:col-span-2" data-perm-tree>
            <div class="sticky top-0 z-10 -mx-1 mb-3 flex flex-wrap items-center gap-2 bg-white px-1 pb-2 dark:bg-slate-900">
                <input type="search" class="input max-w-xs flex-1" placeholder="{{ __('ابحث عن صفحة أو صلاحية…') }}" oninput="permFilter(this)" data-perm-search>
                <span class="text-sm text-slate-500"><span data-perm-count>0</span> / {{ count(Permissions::keys()) }} {{ __('محدد') }}</span>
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
            box.querySelectorAll('input[name="permissions[]"]').forEach(c => { if (!c.closest('[data-perm-page]').hidden) c.checked = on && !c.hasAttribute('data-perm-restricted'); });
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
            tree.querySelector('[data-perm-count]').textContent = tree.querySelectorAll('input[name="permissions[]"]:checked').length;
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
