<x-layouts.app :title="__('الأدوار والصلاحيات')">
        <div>
            <div class="mb-4 flex items-center justify-between"><p class="text-sm text-slate-500">{{ __('أنشئ أدوارًا خاصة بمنشأتك واختر صلاحيات كل دور. للمالك كل الصلاحيات دائمًا.') }}</p><button type="button" class="btn btn-primary" onclick="openRole()">+ {{ __('دور مخصص') }}</button></div>
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                @foreach ($roles as $r)
                    <div class="card !p-4">
                        <div class="flex items-center justify-between">
                            <div class="font-semibold">{{ $r->name }} <span class="text-xs font-normal text-slate-500">· {{ __(':count مستخدم', ['count' => $r->users_count]) }}</span></div>
                            <button type="button" class="text-sm text-slate-500 hover:text-brand-600" onclick='openRole({{ json_encode(["name" => $r->name, "max_discount_percent" => $r->max_discount_percent === null ? "" : \App\Services\PosApprovalService::fmt((float) $r->max_discount_percent)]) }}, {{ json_encode($r->permissions) }}, "{{ route('roles.update', $r) }}")'>{{ __('تعديل') }}</button>
                        </div>
                        @if (in_array('discount', $r->permissions, true))<div class="mt-1 text-xs text-slate-500">{{ __('حد الخصم:') }} {{ $r->max_discount_percent === null ? __('بدون حد') : __(':pct% على السطر — وما يتجاوزه يحتاج موافقة مدير', ['pct' => \App\Services\PosApprovalService::fmt((float) $r->max_discount_percent)]) }}</div>@endif
                        <div class="mt-2 flex flex-wrap gap-1">
                            @foreach (\App\Models\Role::PERMISSIONS as $group => $perms)
                                @foreach ($perms as $key => $label)
                                    @if (in_array($key, $r->permissions, true))
                                        @php $ch = array_keys(\App\Models\Role::CHILDREN[$key] ?? []); $on = count(array_intersect($ch, $r->permissions)); @endphp
                                        <span class="badge border border-slate-200 text-slate-600 dark:border-slate-700 dark:text-slate-300" @if ($ch) title="{{ collect(\App\Models\Role::CHILDREN[$key])->only($r->permissions)->map(fn ($l) => __($l))->join(' · ') }}" @endif>{{ __($label) }}@if ($ch) <span class="text-slate-400">{{ $on }}/{{ count($ch) }}</span>@endif</span>
                                    @endif
                                @endforeach
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

    <x-form-dialog id="dlg-role" :label="__('دور')" :action="route('roles.store')" wide :tabs="true">
        <div class="fd-sec">{{ __('الدور') }}</div>
        <div><label class="label">{{ __('اسم الدور') }}</label><input name="name" class="input" required placeholder="{{ __('مشرف صالة') }}"></div>
        <div><label class="label">{{ __('حد الخصم على السطر (%)') }}</label><input name="max_discount_percent" type="number" step="0.01" min="0" max="100" class="input" dir="ltr" placeholder="{{ __('اتركه فارغًا ليكون بلا حد') }}"><p class="mt-1 text-xs text-slate-500">{{ __('ما يتجاوزه يحتاج فيه الكاشير إلى موافقة مدير برمزه.') }}</p></div>
        @foreach (\App\Models\Role::PERMISSIONS as $group => $perms)
            <div class="fd-sec">{{ __($group) }}</div>
            <div class="sm:col-span-2" data-perm-group>
                <div class="mb-2 flex justify-end"><button type="button" class="text-xs text-slate-500 hover:underline" onclick="permAll(this)">{{ __('تحديد الكل') }}</button></div>
                <div class="grid gap-2 sm:grid-cols-2">
                    @foreach ($perms as $key => $label)
                        @php $children = \App\Models\Role::CHILDREN[$key] ?? []; @endphp
                        <div @class(['rounded-xl border border-slate-200 dark:border-slate-700', 'sm:col-span-2' => $children])>
                            <label class="flex items-center gap-2 px-3 py-2 text-sm font-medium"><input type="checkbox" name="permissions[]" value="{{ $key }}" data-parent onchange="permSync(this.form)"> {{ __($label) }}</label>
                            @if ($children)
                                <div class="grid gap-x-4 gap-y-1.5 border-t border-slate-100 px-3 py-2 ps-8 sm:grid-cols-2 dark:border-slate-800" data-children="{{ $key }}">
                                    @foreach ($children as $ck => $cl)
                                        <label class="flex items-start gap-2 text-sm text-slate-600 dark:text-slate-300"><input type="checkbox" name="permissions[]" value="{{ $ck }}" class="mt-0.5"> <span>{{ __($cl) }}@if (in_array($ck, \App\Models\Role::RESTRICTED, true)) <span class="badge badge-warn !py-0">{{ __('تُمنح صراحة') }}</span>@endif</span></label>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        @endforeach
    </x-form-dialog>

    <script>
        function openRole(values = null, permissions = [], action = null) {
            openForm('dlg-role', values, action);
            document.querySelectorAll('#dlg-role input[name="permissions[]"]').forEach(c => c.checked = permissions.includes(c.value));
            permSync(document.querySelector('#dlg-role form'));
        }
        // الصلاحية الفرعية تعمل مع قسمها فقط: تتعطل عند إلغائه، وتفعيل القسم يحدد فرعياته الافتراضية إن لم يُحدد منها شيء
        function permSync(form, changed = null) {
            form.querySelectorAll('[data-children]').forEach(box => {
                const parent = form.querySelector(`input[data-parent][value="${box.dataset.children}"]`);
                box.querySelectorAll('input').forEach(c => { c.disabled = !parent.checked; });
                box.classList.toggle('opacity-50', !parent.checked);
            });
        }
        document.addEventListener('change', (e) => {
            const p = e.target.closest('#dlg-role input[data-parent]');
            if (!p) return;
            const box = p.form.querySelector(`[data-children="${p.value}"]`);
            if (box && p.checked && ![...box.querySelectorAll('input')].some(c => c.checked)) box.querySelectorAll('input').forEach(c => { c.checked = !c.closest('label').querySelector('.badge'); });
        });
        function permAll(btn) {
            const g = btn.closest('[data-perm-group]'), all = [...g.querySelectorAll('input')], on = !all.every(c => c.checked);
            all.forEach(c => { c.checked = on && !(c.closest('label').querySelector('.badge')); if (c.hasAttribute('data-parent')) c.checked = on; });
            permSync(btn.form);
        }
    </script>
</x-layouts.app>
