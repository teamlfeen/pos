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
                                    @if (in_array($key, $r->permissions, true))<span class="badge border border-slate-200 text-slate-600 dark:border-slate-700 dark:text-slate-300">{{ __($label) }}</span>@endif
                                @endforeach
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

    <x-form-dialog id="dlg-role" :label="__('دور')" :action="route('roles.store')" wide>
        <div><label class="label">{{ __('اسم الدور') }}</label><input name="name" class="input" required placeholder="{{ __('مشرف صالة') }}"></div>
        <div><label class="label">{{ __('حد الخصم على السطر (%)') }}</label><input name="max_discount_percent" type="number" step="0.01" min="0" max="100" class="input" dir="ltr" placeholder="{{ __('اتركه فارغًا ليكون بلا حد') }}"><p class="mt-1 text-xs text-slate-500">{{ __('ما يتجاوزه يحتاج فيه الكاشير إلى موافقة مدير برمزه.') }}</p></div>
        @foreach (\App\Models\Role::PERMISSIONS as $group => $perms)
            <div class="sm:col-span-2">
                <div class="mb-2 text-sm font-semibold text-slate-500">{{ __($group) }}</div>
                <div class="grid gap-2 sm:grid-cols-2">
                    @foreach ($perms as $key => $label)
                        <label class="flex items-center gap-2 rounded-xl border border-slate-200 px-3 py-2 text-sm dark:border-slate-700"><input type="checkbox" name="permissions[]" value="{{ $key }}"> {{ __($label) }}</label>
                    @endforeach
                </div>
            </div>
        @endforeach
    </x-form-dialog>

    <script>
        function openRole(values = null, permissions = [], action = null) {
            openForm('dlg-role', values, action);
            document.querySelectorAll('#dlg-role input[name="permissions[]"]').forEach(c => c.checked = permissions.includes(c.value));
        }
    </script>
</x-layouts.app>
