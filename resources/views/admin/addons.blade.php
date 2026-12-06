<x-layouts.admin title="أسعار الإضافات" subtitle="لكل إضافة نموذج تسعير: مجانية، أو شراء لمرة واحدة، أو اشتراك شهري و/أو سنوي يتجدد من بطاقة المتجر، مع تجربة مجانية اختيارية للمدفوعة.">
    <div class="mb-4 flex flex-wrap items-center gap-2" role="tablist">
        @foreach (['prices' => 'الأسعار والإتاحة', 'revenue' => 'إيراد الإضافات', 'log' => 'سجل إعدادات الإضافات'] as $k => $label)
            <a href="?tab={{ $k }}" role="tab" aria-selected="{{ $tab === $k ? 'true' : 'false' }}" @class(['btn !py-1.5 text-sm', 'btn-primary' => $tab === $k, 'btn-ghost' => $tab !== $k])>{{ __($label) }}</a>
        @endforeach
    </div>

    @if ($tab === 'revenue')
        @include('admin.partials.addon-revenue')
    @elseif ($tab === 'log')
        {{-- سجل تغييرات سياسة الإضافات (TAS-3074): من غيّر، وماذا تغيّر، ومتى --}}
        <div class="card overflow-x-auto p-0" data-policy-log>
            <table class="table">
                <thead><tr><th>{{ __('الوقت') }}</th><th>{{ __('الإضافة') }}</th><th>{{ __('بواسطة') }}</th><th>{{ __('التغييرات') }}</th></tr></thead>
                <tbody>
                @forelse ($log as $c)
                    <tr>
                        <td class="whitespace-nowrap text-xs"><bdi dir="ltr">{{ $c->created_at?->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</bdi></td>
                        <td class="font-semibold">{{ __(\App\Support\Addons::name($c->addon_key)) }}</td>
                        <td class="text-sm">{{ $c->admin?->name ?? '—' }}</td>
                        <td class="text-sm">
                            <ul class="space-y-0.5">
                                @foreach ($c->changes as $f => [$old, $new])
                                    @php
                                        $fmt = fn ($v) => match (true) {
                                            $v === null || $v === '' => '—',
                                            is_bool($v) => $v ? __('نعم') : __('لا'),
                                            $f === 'availability' => __(\App\Support\AddonPolicy::STATES[$v] ?? $v),
                                            $f === 'badge' => __(\App\Support\AddonPolicy::BADGES[$v] ?? $v),
                                            $f === 'available_before' => \Illuminate\Support\Carbon::parse($v)->timezone(config('app.display_timezone'))->format('Y-m-d H:i'),
                                            default => (string) $v,
                                        };
                                    @endphp
                                    <li><span class="text-slate-500">{{ __(\App\Support\AddonPolicy::FIELDS[$f] ?? $f) }}:</span> <bdi>{{ $fmt($old) }}</bdi> {{ app()->getLocale() === 'en' ? '→' : '←' }} <bdi class="font-semibold">{{ $fmt($new) }}</bdi></li>
                                @endforeach
                            </ul>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="py-10 text-center text-sm text-slate-500">{{ __('لم تتغير إعدادات أي إضافة بعد.') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $log->links() }}</div>
    @else
    <form method="POST" action="{{ route('admin.addons.update') }}" class="card overflow-x-auto p-0" data-addon-prices>
        @csrf @method('PUT')
        <table class="table">
            <thead><tr><th>{{ __('الإضافة') }}</th><th>{{ __('الإتاحة') }}</th><th>{{ __('نموذج التسعير') }}</th><th>{{ __('لمرة واحدة (ريال)') }}</th><th>{{ __('شهريًا (ريال)') }}</th><th>{{ __('سنويًا (ريال)') }}</th><th>{{ __('التجربة (يوم)') }}</th><th>{{ __('الأنشطة المناسبة') }}</th></tr></thead>
            <tbody>
            @foreach ($addons as $key => [$name, $desc, $cat])
                @php
                    $p = $prices[$key] ?? null;
                    $model = old("prices.$key.model", $p?->model ?? 'free');
                @endphp
                <tr data-price-row="{{ $key }}" data-model="{{ $model }}">
                    <td class="min-w-44">
                        <div class="font-bold">{{ __($name) }}</div>
                        <div class="text-xs text-slate-500">{{ str_starts_with($key, 'store_') ? __('المتجر الإلكتروني').' — ' : '' }}{{ __($cat) }}</div>
                    </td>
                    {{-- سياسة الإضافة (TAS-3074) --}}
                    @php $pol = \App\Support\AddonPolicy::of($key); @endphp
                    <td class="min-w-40 text-xs" data-policy="{{ $key }}" data-state="{{ $pol['state'] }}">
                        <span @class(['badge', 'badge-good' => $pol['state'] === 'all', 'badge-warn' => $pol['state'] === 'existing', 'badge-bad' => $pol['state'] === 'off'])>{{ __(\App\Support\AddonPolicy::STATES[$pol['state']]) }}</span>
                        @if ($pol['state'] === 'existing' && $pol['before'])<span class="mt-1 block text-slate-500">{{ __('المسجّلة قبل') }} <bdi dir="ltr">{{ $pol['before']->timezone(config('app.display_timezone'))->format('Y-m-d') }}</bdi></span>@endif
                        @if ($pol['state'] === 'off')<span class="mt-1 block text-slate-500">{{ $pol['keep'] ? __('المشتركون حتى نهاية اشتراكهم') : __('متوقفة للجميع') }}</span>@endif
                        @if ($pol['badge'])<span class="mt-1 block text-slate-500">{{ __('الشارة') }}: {{ __(\App\Support\AddonPolicy::BADGES[$pol['badge']]) }}</span>@endif
                        <button type="button" class="mt-1 underline" data-open-policy onclick='openPolicy({{ json_encode(["key" => $key, "name" => __($name), "state" => $pol["state"], "before" => $pol["before"]?->timezone(config("app.display_timezone"))->format("Y-m-d\\TH:i"), "keep" => $pol["keep"], "trial" => $pol["trial"], "badge" => $pol["badge"], "notice" => $pol["notice"], "notice_en" => $pol["notice_en"]], JSON_HEX_APOS | JSON_UNESCAPED_UNICODE) }})'>{{ __('الإعدادات') }}</button>
                    </td>
                    <td>
                        <select name="prices[{{ $key }}][model]" class="input w-44" data-model-select aria-label="{{ __(':name — نموذج التسعير', ['name' => __($name)]) }}">
                            @foreach (\App\Models\AddonPrice::MODELS as $m => $ml)<option value="{{ $m }}" @selected($model === $m)>{{ __($ml) }}</option>@endforeach
                        </select>
                    </td>
                    <td data-for="once"><input type="number" step="0.01" min="0" name="prices[{{ $key }}][once]" value="{{ old("prices.$key.once", $p ? (float) $p->price_once : 0) }}" class="input w-28 tabular-nums" dir="ltr" aria-label="{{ __(':name لمرة واحدة', ['name' => __($name)]) }}"></td>
                    <td data-for="recurring"><input type="number" step="0.01" min="0" name="prices[{{ $key }}][monthly]" value="{{ old("prices.$key.monthly", $p ? (float) $p->price_monthly : 0) }}" class="input w-28 tabular-nums" dir="ltr" aria-label="{{ __(':name شهريًا', ['name' => __($name)]) }}"></td>
                    <td data-for="recurring"><input type="number" step="0.01" min="0" name="prices[{{ $key }}][yearly]" value="{{ old("prices.$key.yearly", $p ? (float) $p->price_yearly : 0) }}" class="input w-28 tabular-nums" dir="ltr" aria-label="{{ __(':name سنويًا', ['name' => __($name)]) }}"></td>
                    <td data-for="paid"><input type="number" step="1" min="0" max="365" name="prices[{{ $key }}][trial]" value="{{ old("prices.$key.trial", $p ? (int) $p->trial_days : 0) }}" class="input w-20 tabular-nums" dir="ltr" aria-label="{{ __(':name — أيام التجربة', ['name' => __($name)]) }}"></td>
                    {{-- ربط الإضافة بالنشاط (TAS-2951): تظهر أولًا للمنشآت التي يناسبها نشاطها --}}
                    <td class="min-w-56 max-w-sm text-xs" data-fit="{{ $key }}">
                        @if (isset(\App\Support\Addons::ALL[$key]))
                            @php $fr = \App\Support\AddonFit::rule($key); @endphp
                            <span class="line-clamp-2 text-slate-600 dark:text-slate-300">{{ \App\Support\AddonFit::describe($key) }}</span>
                            <button type="button" class="mt-1 underline" onclick='openFit({{ json_encode(["key" => $key, "name" => __($name), "all" => $fr["all"], "sectors" => $fr["sectors"], "kinds" => $fr["kinds"]], JSON_HEX_APOS | JSON_UNESCAPED_UNICODE) }})'>{{ __('تعديل') }}</button>
                        @else
                            <span class="text-slate-400">{{ __('إضافة متجر: تظهر مع المتجر الإلكتروني') }}</span>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 px-5 py-3 dark:border-slate-800">
            <p class="max-w-3xl text-xs text-slate-500">{{ __('جعل إضافة مدفوعة يخفي شاشاتها عن المتاجر التي لم تشترها أو تشترك فيها (بياناتها محفوظة). المشتراة مرة واحدة لا تنتهي ولا تتجدد، والاشتراك يتجدد من البطاقة المحفوظة مع تذكير قبل نهايته بثلاثة أيام، ويتوقف بعد مهلة السداد إن لم يُدفع. التجربة مرة واحدة لكل منشأة.') }}</p>
            <button class="btn btn-primary">{{ __('حفظ الأسعار') }}</button>
        </div>
    </form>
    <script>
        // تظهر حقول النموذج المختار فقط
        document.querySelectorAll('[data-price-row]').forEach((row) => {
            const sel = row.querySelector('[data-model-select]');
            const sync = () => {
                const m = sel.value;
                row.querySelectorAll('[data-for]').forEach((td) => {
                    const on = td.dataset.for === m || (td.dataset.for === 'paid' && m !== 'free');
                    td.querySelector('input').disabled = !on;
                    td.classList.toggle('opacity-30', !on);
                });
            };
            sel.addEventListener('change', sync); sync();
        });
    </script>
    @endif

    {{-- إعدادات الإضافة من المنصة (TAS-3074): الإتاحة، والمشتركون عند الإيقاف، والتجربة، والشارة، والملاحظة --}}
    <x-form-dialog id="dlg-policy" :label="__('إعدادات الإضافة')" :title="__('إعدادات الإضافة')" action="#">
        <div class="sm:col-span-2">
        <p class="mb-3 text-sm font-semibold" data-policy-name></p>
        <fieldset class="space-y-2">
            <legend class="label">{{ __('الإتاحة') }}</legend>
            @foreach (\App\Support\AddonPolicy::STATES as $sk => $sl)
                <label class="flex items-start gap-2 text-sm"><input type="radio" name="availability" value="{{ $sk }}" class="mt-1" required>
                    <span><b>{{ __($sl) }}</b><span class="block text-xs text-slate-500">{{ __(['all' => 'تظهر لكل المنشآت المناسبة لها وتعمل لها.', 'existing' => 'تبقى لمن سُجّل قبل التاريخ أو فعّلها أو اشترك فيها، ولا تظهر للمنشآت الجديدة ولا تبدأ بها.', 'off' => 'لا تظهر ولا تعمل لأحد، ولا تتجدد اشتراكاتها. البيانات محفوظة.'][$sk]) }}</span></span></label>
            @endforeach
        </fieldset>
        <div class="mt-3" data-policy-for="existing"><label class="label" for="pol-before">{{ __('المنشآت المسجّلة قبل') }}</label><input id="pol-before" type="datetime-local" name="available_before" class="input" dir="ltr"></div>
        <label class="fd-check mt-3" data-policy-for="off"><input type="hidden" name="keep_subscribers" value="0"><input type="checkbox" name="keep_subscribers" value="1"><span>{{ __('إبقاؤها لمن له اشتراك مدفوع ساري حتى نهايته (بلا تجديد)') }}</span></label>
        <label class="fd-check mt-3"><input type="hidden" name="allow_trial" value="0"><input type="checkbox" name="allow_trial" value="1"><span>{{ __('السماح بالتجربة المجانية (للمدفوعة التي لها أيام تجربة)') }}</span></label>
        <div class="mt-3"><label class="label" for="pol-badge">{{ __('الشارة') }}</label>
            <select id="pol-badge" name="badge" class="input"><option value="">{{ __('بلا شارة') }}</option>@foreach (\App\Support\AddonPolicy::BADGES as $bk => $bl)<option value="{{ $bk }}">{{ __($bl) }}</option>@endforeach</select></div>
        <div class="mt-3"><label class="label" for="pol-notice">{{ __('ملاحظة للتجار') }}</label><textarea id="pol-notice" name="notice" class="input" rows="2" maxlength="300" placeholder="{{ __('تظهر على بطاقة الإضافة في صفحة الإضافات') }}"></textarea></div>
        <div class="mt-3"><label class="label" for="pol-notice-en">{{ __('ملاحظة للتجار (إنجليزي)') }}</label><textarea id="pol-notice-en" name="notice_en" class="input" rows="2" maxlength="300" dir="ltr"></textarea></div>
        </div>
    </x-form-dialog>
    <script>
        function openPolicy(p) {
            const dlg = document.getElementById('dlg-policy'), form = dlg.querySelector('form');
            form.action = @json(route('admin.addons.policy', '__K__')).replace('__K__', p.key); form._method.value = 'PUT';
            dlg.querySelector('[data-policy-name]').textContent = p.name;
            form.querySelectorAll('[name=availability]').forEach((r) => r.checked = r.value === p.state);
            form.available_before.value = p.before || '';
            form.querySelector('[name=keep_subscribers][type=checkbox]').checked = p.keep;
            form.querySelector('[name=allow_trial][type=checkbox]').checked = p.trial;
            form.badge.value = p.badge || ''; form.notice.value = p.notice || ''; form.notice_en.value = p.notice_en || '';
            syncPolicy(); dlg.showModal();
        }
        function syncPolicy() {
            const form = document.querySelector('#dlg-policy form'), state = form.querySelector('[name=availability]:checked')?.value;
            form.querySelectorAll('[data-policy-for]').forEach((el) => el.hidden = el.dataset.policyFor !== state);
            form.available_before.required = state === 'existing';
            if (state === 'existing' && !form.available_before.value) { const d = new Date(Date.now() - new Date().getTimezoneOffset() * 6e4); form.available_before.value = d.toISOString().slice(0, 16); }
        }
        document.querySelectorAll('#dlg-policy [name=availability]').forEach((r) => r.addEventListener('change', syncPolicy));
    </script>

    {{-- محرر الأنشطة المناسبة لإضافة (TAS-2951) --}}
    <dialog id="dlg-fit" class="m-auto w-full max-w-3xl rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="fit-title">
        <form method="POST" class="flex max-h-[85vh] flex-col" data-fit-form>
            @csrf @method('PUT')
            <div class="border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                <h2 id="fit-title" class="text-lg font-bold">{{ __('الأنشطة المناسبة') }} — <span data-fit-name></span></h2>
                <p class="mt-1 text-xs text-slate-500">{{ __('تظهر الإضافة فقط للمنشآت التي يناسبها نشاطها، وتُخفى عن غيرها (ويبقى المفعّل منها ظاهرًا ليُوقف). القطاع يشمل كل أنشطته.') }}</p>
            </div>
            <div class="min-h-0 flex-1 space-y-4 overflow-y-auto px-5 py-4">
                <label class="fd-check"><input type="hidden" name="all" value="0"><input type="checkbox" name="all" value="1" data-fit-all><span class="font-medium">{{ __('تناسب كل الأنشطة') }}</span></label>
                <div class="space-y-3" data-fit-list>
                    @foreach (\App\Support\ActivityCatalog::SECTORS as $sk => $sector)
                        <fieldset class="rounded-xl border border-slate-200 p-3 dark:border-slate-800">
                            <legend class="px-1"><label class="flex items-center gap-2 text-sm font-semibold"><input type="checkbox" name="sectors[]" value="{{ $sk }}"> {{ __($sector['label']) }} <span class="text-xs font-normal text-slate-500">({{ __('القطاع كله') }})</span></label></legend>
                            <div class="flex flex-wrap gap-x-4 gap-y-1.5 text-sm">
                                @foreach ($sector['kinds'] as $kk => $def)
                                    <label class="flex items-center gap-1.5"><input type="checkbox" name="kinds[]" value="{{ $kk }}"> {{ __($def[0]) }}</label>
                                @endforeach
                            </div>
                        </fieldset>
                    @endforeach
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2 border-t border-slate-200 px-5 py-3 dark:border-slate-800">
                <label class="flex items-center gap-1.5 text-xs text-slate-500"><input type="checkbox" name="restore" value="1"> {{ __('العودة إلى الافتراضي') }}</label>
                <button type="button" class="btn btn-ghost ms-auto" onclick="this.closest('dialog').close()">{{ __('إلغاء') }}</button>
                <button class="btn btn-primary">{{ __('حفظ') }}</button>
            </div>
        </form>
    </dialog>
    <script>
        function openFit(f) {
            const dlg = document.getElementById('dlg-fit'), form = dlg.querySelector('form');
            form.reset();
            form.action = @json(route('admin.addons.fit', '__K__')).replace('__K__', f.key);
            dlg.querySelector('[data-fit-name]').textContent = f.name;
            form.querySelector('[data-fit-all]').checked = f.all;
            form.querySelectorAll('input[name="sectors[]"]').forEach((c) => c.checked = f.sectors.includes(c.value));
            form.querySelectorAll('input[name="kinds[]"]').forEach((c) => c.checked = f.kinds.includes(c.value));
            sync();
            dlg.showModal();
        }
        const sync = () => { const f = document.querySelector('[data-fit-form]'); f.querySelector('[data-fit-list]').classList.toggle('opacity-40', f.querySelector('[data-fit-all]').checked); };
        document.querySelector('[data-fit-all]').addEventListener('change', sync);
    </script>
</x-layouts.admin>
