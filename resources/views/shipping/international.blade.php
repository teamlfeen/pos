{{-- «جاهزية الشحن الدولي» (TAS-3759): رمز التنسيق الجمركي والوزن وبلد المنشأ والوصف لكل صنف يُشحن، ونسبة الجاهزية، والحفظ لكل سطر --}}
@php
    use App\Shipping\HsCodes;
    use App\Shipping\IntlReadiness;
    use App\Support\WorldCountries;
    $fieldLabels = collect(IntlReadiness::FIELDS)->map(fn ($l) => __($l));
    $filters = ['' => __('كل الأصناف'), 'ready' => __('جاهزة'), 'incomplete' => __('غير مكتملة')] + collect(IntlReadiness::FIELDS)->mapWithKeys(fn ($l, $f) => ['missing:'.$f => __('ينقصها: :field', ['field' => __($l)])])->all();
    $kg = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
    $ring = function (int $p) {
        return '<svg viewBox="0 0 36 36" class="size-10 -rotate-90" aria-hidden="true"><circle cx="18" cy="18" r="15.9155" fill="none" stroke-width="3.5" class="stroke-slate-200 dark:stroke-slate-700"/>'
            .'<circle cx="18" cy="18" r="15.9155" fill="none" stroke-width="3.5" stroke-linecap="round" pathLength="100" stroke-dasharray="'.$p.' 100" class="stroke-slate-900 dark:stroke-white" data-ring-arc/></svg>';
    };
@endphp
<x-layouts.app :title="__('الشحن والتوصيل')" :subtitle="__('شركات الشحن التي تتعامل معها وأسعارها لعملائك، ومناطق التوصيل وشركات كل منطقة.')">

    @include('shipping._tabs')

    {{-- التنبيه: يُخفى على هذا الجهاز بعد إغلاقه --}}
    <div class="card mb-4 flex items-start gap-3 !p-4" data-intl-notice hidden>
        <span class="grid size-9 shrink-0 place-items-center rounded-full bg-slate-100 dark:bg-slate-800"><x-icon name="alert" class="size-5" /></span>
        <div class="min-w-0 flex-1 text-sm">
            <p class="font-semibold">{{ __('تحقق من جاهزية منتجاتك للشحن الدولي') }}</p>
            <p class="mt-0.5 text-slate-600 dark:text-slate-300">{{ __('الجمارك في بلد الوصول تحتاج لكل منتج رمز التنسيق الجمركي ووزنه وبلد منشئه ووصفه بالعربية والإنجليزية، وإلا قد تتأخر الشحنة أو تُعاد.') }}
                <a href="{{ $learnMore }}" target="_blank" rel="noopener" class="font-semibold underline" data-learn-more>{{ __('اعرف أكثر') }}</a></p>
        </div>
        <button type="button" class="grid size-8 shrink-0 place-items-center rounded-full text-slate-400 hover:bg-slate-100 hover:text-slate-900 dark:hover:bg-slate-800 dark:hover:text-white" data-intl-notice-close aria-label="{{ __('إغلاق') }}">✕</button>
    </div>

    <div class="mb-4 grid gap-3 sm:grid-cols-3" data-intl-summary>
        <x-stat :label="__('الأصناف التي تُشحن')" :value="$summary['total']" icon="box" />
        <x-stat :label="__('جاهزة للشحن الدولي')" :value="$summary['ready']" icon="check" />
        <x-stat :label="__('غير مكتملة')" :value="$summary['total'] - $summary['ready']" icon="alert" />
    </div>

    <div class="card !p-0">
        {{-- البحث والمرشح والأدوات --}}
        <div class="flex flex-wrap items-center gap-2 border-b border-slate-200 p-3 dark:border-slate-800">
            <form method="GET" action="{{ route('shipping.international') }}" class="flex min-w-0 flex-1 flex-wrap gap-2" data-intl-search>
                <input type="search" name="q" value="{{ $search }}" class="input min-w-0 flex-1 sm:max-w-xs" placeholder="{{ __('ابحث باسم الصنف أو رمزه (SKU)') }}" aria-label="{{ __('بحث') }}">
                <select name="filter" class="input w-auto" onchange="this.form.submit()" aria-label="{{ __('المرشح') }}">
                    @foreach ($filters as $k => $label)<option value="{{ $k }}" @selected((string) $filter === (string) $k)>{{ $label }}</option>@endforeach
                </select>
                <button class="btn btn-ghost">{{ __('بحث') }}</button>
            </form>
            <div class="flex flex-wrap gap-2">
                <a href="{{ request()->fullUrl() }}" class="btn btn-ghost" title="{{ __('تحديث') }}" data-intl-refresh>{{ __('تحديث') }}</a>
                <a href="{{ route('shipping.international', array_filter(['q' => $search, 'filter' => $filter, 'export' => 'csv'])) }}" class="btn btn-ghost" data-intl-export>{{ __('تصدير') }}</a>
                <button type="button" class="btn btn-ghost" onclick="openForm('dlg-intl-import')" data-intl-import>{{ __('استيراد') }}</button>
                <button type="button" class="btn btn-ghost" onclick="document.getElementById('dlg-intl-logs').showModal()" data-intl-logs-open>{{ __('سجل العمليات') }}</button>
            </div>
        </div>

        {{-- التعبئة الجماعية: تظهر عند تحديد أصناف --}}
        <form id="intl-bulk" method="POST" action="{{ route('shipping.international.bulk') }}" class="hidden flex-wrap items-center gap-2 border-b border-slate-200 bg-slate-50 p-3 text-sm dark:border-slate-800 dark:bg-slate-900/60" data-intl-bulk>
            @csrf
            <span class="font-semibold">{{ __('المحدد:') }} <bdi data-bulk-count>0</bdi></span>
            <select name="field" class="input w-auto" data-bulk-field aria-label="{{ __('الحقل') }}">
                <option value="hs_code">{{ __('رمز التنسيق الجمركي') }}</option>
                <option value="origin_country">{{ __('بلد المنشأ') }}</option>
                <option value="weight">{{ __('الوزن') }}</option>
            </select>
            <input name="value" class="input w-40" dir="ltr" data-bulk-value data-hs-input autocomplete="off" placeholder="{{ __('الرمز أو الوصف') }}" aria-label="{{ __('القيمة') }}">
            <select class="input hidden w-48" data-bulk-country data-country-select aria-label="{{ __('بلد المنشأ') }}"><option value="">{{ __('اختر الدولة') }}</option></select>
            <select name="weight_unit" class="input hidden w-auto" data-bulk-unit aria-label="{{ __('الوحدة') }}"><option value="kg">{{ __('كجم') }}</option><option value="g">{{ __('جرام') }}</option></select>
            <button class="btn btn-primary">{{ __('تعبئة المحدد') }}</button>
        </form>

        @if ($products->isEmpty())
            <div class="p-8 text-center text-sm text-slate-500" data-intl-empty>{{ $search !== '' || $filter ? __('لا توجد أصناف تطابق البحث أو المرشح.') : __('لا توجد أصناف مخزنية أو أطقم بعد. الخدمات والمنتجات الرقمية لا تُشحن.') }}</div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full min-w-[960px] text-sm" data-intl-table>
                    <thead class="bg-slate-50 text-xs text-slate-500 dark:bg-slate-900/60">
                        <tr>
                            <th class="w-10 px-3 py-2"><input type="checkbox" data-check-all aria-label="{{ __('تحديد الكل') }}"></th>
                            <th class="px-3 py-2 text-start">{{ __('الصنف') }}</th>
                            <th class="px-3 py-2 text-start">{{ __('رمز التنسيق الجمركي') }}</th>
                            <th class="px-3 py-2 text-start">{{ __('الوزن الفعلي') }}</th>
                            <th class="px-3 py-2 text-start">{{ __('بلد المنشأ') }}</th>
                            <th class="px-3 py-2 text-start">{{ __('وصف المنتج') }}</th>
                            <th class="px-3 py-2 text-center">{{ __('الجاهزية') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        @foreach ($products as $p)
                            @php
                                $pct = IntlReadiness::percent($p);
                                $grams = $p->weight !== null && (float) $p->weight < 1;
                            @endphp
                            <tr data-row data-url="{{ route('shipping.international.update', $p) }}" data-name="{{ $p->name }}" data-desc="{{ $p->description }}" data-desc-en="{{ $p->description_en }}">
                                <td class="px-3 py-2 align-middle"><input type="checkbox" name="ids[]" value="{{ $p->id }}" form="intl-bulk" data-check aria-label="{{ __('تحديد :name', ['name' => $p->name]) }}"></td>
                                <td class="px-3 py-2 align-middle">
                                    <div class="flex min-w-0 items-center gap-2">
                                        @if ($img = $p->thumbUrl())<img src="{{ $img }}" alt="" class="size-10 shrink-0 rounded-lg object-cover" loading="lazy">@else<span class="grid size-10 shrink-0 place-items-center rounded-lg bg-slate-100 dark:bg-slate-800"><x-icon name="box" class="size-5 text-slate-400" /></span>@endif
                                        <div class="min-w-0"><div class="max-w-[14rem] truncate font-semibold" title="{{ $p->name }}">{{ $p->name }}</div><div class="text-xs text-slate-500" dir="ltr">{{ $p->sku }}</div></div>
                                    </div>
                                </td>
                                <td class="relative px-3 py-2 align-middle">
                                    <input name="hs_code" value="{{ $p->hs_code }}" class="input w-36 tabular-nums" dir="ltr" inputmode="numeric" maxlength="20" autocomplete="off" placeholder="{{ __('الرمز أو الوصف') }}" data-hs-input aria-label="{{ __('رمز التنسيق الجمركي') }}">
                                    <div class="mt-0.5 max-w-[10rem] truncate text-xs text-slate-500" data-hs-label>{{ HsCodes::label($p->hs_code) }}</div>
                                </td>
                                <td class="px-3 py-2 align-middle">
                                    <div class="flex gap-1">
                                        <input name="weight" type="number" step="any" min="0" value="{{ $p->weight !== null ? ($grams ? $kg($p->weight * 1000) : $kg($p->weight)) : '' }}" class="input w-24 tabular-nums" dir="ltr" aria-label="{{ __('الوزن') }}">
                                        <select name="weight_unit" class="input w-auto" aria-label="{{ __('الوحدة') }}"><option value="g" @selected($grams)>{{ __('جرام') }}</option><option value="kg" @selected(! $grams)>{{ __('كجم') }}</option></select>
                                    </div>
                                </td>
                                <td class="px-3 py-2 align-middle">
                                    <select name="origin_country" class="input w-44" data-country-select aria-label="{{ __('بلد المنشأ') }}">
                                        <option value="">{{ __('اختر الدولة') }}</option>
                                        @if ($p->origin_country)<option value="{{ $p->origin_country }}" selected>{{ WorldCountries::name($p->origin_country) ?? $p->origin_country }}</option>@endif
                                    </select>
                                </td>
                                <td class="px-3 py-2 align-middle">
                                    <div class="flex gap-1" data-desc-chips>
                                        @foreach (['description' => __('العربية'), 'description_en' => 'English'] as $f => $lang)
                                            @php $on = filled($p->{$f}); @endphp
                                            <button type="button" data-desc-chip="{{ $f }}" @class(['inline-flex items-center gap-1 rounded-full border px-2.5 py-1 text-xs font-semibold', 'border-slate-900 bg-slate-900 text-white dark:border-white dark:bg-white dark:text-slate-900' => $on, 'border-dashed border-slate-300 text-slate-500 hover:border-slate-500 dark:border-slate-600' => ! $on]) aria-label="{{ ($on ? __('تعديل') : __('إضافة')).' — '.$lang }}"><span data-chip-mark>{{ $on ? '✓' : '+' }}</span>{{ $lang }}</button>
                                        @endforeach
                                    </div>
                                </td>
                                <td class="px-3 py-2 align-middle">
                                    <div class="relative mx-auto grid size-10 place-items-center" data-ring="{{ $pct }}" title="{{ __('ينقصه: :fields', ['fields' => collect(IntlReadiness::missing($p))->map(fn ($f) => $fieldLabels[$f])->join('، ') ?: '—']) }}">
                                        {!! $ring($pct) !!}<span class="absolute text-[10px] font-bold tabular-nums" data-ring-text>{{ $pct }}%</span>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="px-5 py-3 empty:hidden">{{ $products->links() }}</div>
        @endif
    </div>

    {{-- قائمة رموز التنسيق المشتركة، وقالب الدول يُنسخ إلى القوائم عند فتحها --}}
    <ul class="fixed z-50 hidden max-h-64 w-80 max-w-[90vw] overflow-y-auto rounded-xl border border-slate-200 bg-white py-1 text-sm shadow-xl dark:border-slate-700 dark:bg-slate-900" role="listbox" data-hs-list></ul>
    <template data-countries>@foreach ($countries as $code => $name)<option value="{{ $code }}">{{ $name }}</option>@endforeach</template>

    <x-form-dialog id="dlg-intl-desc" :label="__('وصف المنتج')" :action="'#'" :title="__('وصف المنتج')" :wide="true">
        <p class="text-sm font-semibold sm:col-span-2" data-desc-product></p>
        <div class="sm:col-span-2"><label class="label" for="intl-desc">{{ __('الوصف بالعربية') }}</label><textarea id="intl-desc" name="description" rows="4" maxlength="5000" class="input" dir="rtl"></textarea></div>
        <div class="sm:col-span-2"><label class="label" for="intl-desc-en">{{ __('الوصف بالإنجليزية') }}</label><textarea id="intl-desc-en" name="description_en" rows="4" maxlength="5000" class="input" dir="ltr"></textarea>
            <p class="mt-1 text-xs text-slate-500">{{ __('اكتب ما المنتج ومادته باختصار، فالجمارك في أغلب الدول تقرأ الإنجليزية.') }}</p></div>
    </x-form-dialog>

    <x-form-dialog id="dlg-intl-import" :label="__('استيراد بيانات الشحن الدولي')" :action="route('shipping.international.import')" :title="__('استيراد بيانات الشحن الدولي')" :multipart="true" :submit="__('استيراد')">
        <div class="sm:col-span-2"><label class="label" for="intl-file">{{ __('الملف (CSV أو Excel)') }}</label><input id="intl-file" type="file" name="file" accept=".csv,.txt,.xlsx" class="input" required></div>
        <p class="text-xs text-slate-500 sm:col-span-2">{{ __('الأعمدة: رمز الصنف (إلزامي)، ورمز التنسيق الجمركي، والوزن (كجم)، وبلد المنشأ (رمز الدولة أو اسمها)، والوصف، والوصف بالإنجليزي. الخلية الفارغة لا تغيّر شيئًا، وأسهل طريقة أن تبدأ من ملف «تصدير».') }}</p>
    </x-form-dialog>

    {{-- سجل العمليات: آخر 50 تغييرًا في حقول الشحن الدولي --}}
    <dialog id="dlg-intl-logs" class="m-0 ms-auto h-full max-h-none w-full max-w-md overflow-clip border-s border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100" data-intl-logs>
        <div class="flex h-full flex-col">
            <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                <h3 class="text-lg font-bold">{{ __('سجل العمليات') }}</h3>
                <button type="button" class="grid size-8 place-items-center rounded-full text-slate-400 hover:bg-slate-100 hover:text-slate-900 dark:hover:bg-slate-800 dark:hover:text-white" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button>
            </div>
            <ol class="flex-1 divide-y divide-slate-100 overflow-y-auto text-sm dark:divide-slate-800">
                @forelse ($logs as $l)
                    @php $show = fn ($v) => $v === null || $v === '' ? '—' : ($l['field'] === 'origin_country' ? (WorldCountries::name($v) ?? $v) : ($l['field'] === 'weight' ? __(':n كجم', ['n' => $kg($v)]) : mb_strimwidth((string) $v, 0, 60, '…'))); @endphp
                    <li class="px-5 py-3" data-log-row>
                        <div class="flex items-baseline justify-between gap-2"><span class="truncate font-semibold">{{ $l['product'] }}</span><span class="shrink-0 text-xs text-slate-500" dir="ltr">{{ $l['at']?->tz(config('app.display_timezone'))->format('Y-m-d H:i') }}</span></div>
                        <div class="mt-0.5 text-slate-600 dark:text-slate-300">{{ $fieldLabels[$l['field']] }}: <bdi>{{ $show($l['old']) }}</bdi> ← <bdi>{{ $show($l['new']) }}</bdi></div>
                        <div class="mt-0.5 text-xs text-slate-500">{{ $l['user'] ?? __('النظام') }} · {{ __($l['source']) }}</div>
                    </li>
                @empty
                    <li class="px-5 py-8 text-center text-slate-500">{{ __('لا توجد تغييرات بعد.') }}</li>
                @endforelse
            </ol>
        </div>
    </dialog>

    <script>
    (() => {
        const T = {saved: @js(__('حُفظ')), error: @js(__('تعذّر الحفظ. حاول مرة أخرى.')), none: @js(__('لا توجد نتائج — يمكنك كتابة أي رمز من 6 إلى 12 رقمًا.')), missing: @js(__('ينقصه: :fields')), labels: @js($fieldLabels), edit: @js(__('تعديل')), add: @js(__('إضافة'))};
        const csrf = document.querySelector('meta[name=csrf-token]').content;
        const notice = document.querySelector('[data-intl-notice]');
        if (notice && localStorage.getItem('intl-notice-closed') !== '1') notice.hidden = false;
        notice?.querySelector('[data-intl-notice-close]').addEventListener('click', () => { notice.hidden = true; localStorage.setItem('intl-notice-closed', '1'); });

        // قوائم الدول: تُملأ من القالب عند أول فتح، فتبقى الصفحة خفيفة
        const countryTpl = document.querySelector('template[data-countries]');
        const fillCountries = s => { if (s.dataset.filled) return; const v = s.value; s.append(countryTpl.content.cloneNode(true)); [...s.options].filter(o => o.value === v && o.value).slice(1).forEach(o => o.remove()); s.value = v; s.dataset.filled = '1'; };
        document.querySelectorAll('[data-country-select]').forEach(s => ['mousedown', 'focus', 'keydown'].forEach(e => s.addEventListener(e, () => fillCountries(s), {once: true})));

        // منتقي رمز التنسيق: بحث بالرمز أو الوصف
        const list = document.querySelector('[data-hs-list]');
        let active = null, timer = null;
        const esc = s => String(s).replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
        const place = inp => { const r = inp.getBoundingClientRect(); list.style.top = (r.bottom + 4) + 'px'; list.style.insetInlineStart = (document.dir === 'rtl' ? innerWidth - r.right : r.left) + 'px'; };
        const search = inp => fetch(@js(route('shipping.international.hs')) + '?q=' + encodeURIComponent(inp.value), {headers: {Accept: 'application/json'}}).then(r => r.json()).then(({data}) => {
            if (active !== inp) return;
            list.innerHTML = data.length ? data.map(h => `<li role="option" tabindex="-1" data-code="${h.code}" data-label="${esc(h.label)}" class="flex cursor-pointer gap-2 px-3 py-1.5 hover:bg-slate-100 dark:hover:bg-slate-800"><b class="tabular-nums" dir="ltr">${h.code}</b><span class="truncate">${esc(h.label)}</span></li>`).join('') : `<li class="px-3 py-2 text-xs text-slate-500">${esc(T.none)}</li>`;
            place(inp); list.classList.remove('hidden');
        });
        document.querySelectorAll('[data-hs-input]').forEach(inp => {
            const open = () => { if ('bulkValue' in inp.dataset && document.querySelector('[data-bulk-field]').value !== 'hs_code') return; active = inp; clearTimeout(timer); timer = setTimeout(() => search(inp), 150); };
            inp.addEventListener('focus', open); inp.addEventListener('input', open);
            inp.addEventListener('blur', () => setTimeout(() => { if (active === inp) { list.classList.add('hidden'); active = null; } }, 150));
        });
        list.addEventListener('mousedown', e => {
            const li = e.target.closest('[data-code]'); if (!li || !active) return;
            e.preventDefault(); active.value = li.dataset.code;
            const lbl = active.closest('td')?.querySelector('[data-hs-label]'); if (lbl) lbl.textContent = li.dataset.label;
            list.classList.add('hidden'); active.dispatchEvent(new Event('change', {bubbles: true})); active = null;
        });
        addEventListener('scroll', () => active && place(active), true);

        // حفظ السطر
        const paint = (row, res) => {
            const ring = row.querySelector('[data-ring]');
            ring.querySelector('[data-ring-arc]').setAttribute('stroke-dasharray', res.percent + ' 100');
            ring.querySelector('[data-ring-text]').textContent = res.percent + '%';
            ring.title = T.missing.replace(':fields', res.missing.map(f => T.labels[f]).join('، ') || '—');
            row.dataset.desc = res.product.description || ''; row.dataset.descEn = res.product.description_en || '';
            row.querySelector('[data-hs-label]').textContent = res.product.hs_label || '';
            row.querySelectorAll('[data-desc-chip]').forEach(c => {
                const on = !!res.product[c.dataset.descChip];
                c.querySelector('[data-chip-mark]').textContent = on ? '✓' : '+';
                ['border-slate-900', 'bg-slate-900', 'text-white', 'dark:border-white', 'dark:bg-white', 'dark:text-slate-900'].forEach(k => c.classList.toggle(k, on));
                ['border-dashed', 'border-slate-300', 'text-slate-500', 'dark:border-slate-600'].forEach(k => c.classList.toggle(k, !on));
            });
        };
        const put = (row, body) => fetch(row.dataset.url, {method: 'PUT', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf}, body: JSON.stringify(body)})
            .then(async r => { const j = await r.json().catch(() => ({})); if (!r.ok) throw new Error(j.errors ? Object.values(j.errors)[0][0] : (j.message || T.error)); return j; })
            .then(j => { paint(row, j); window.toast(j.message || T.saved, 'success'); return j; })
            .catch(e => { window.toast(e.message || T.error, 'error'); throw e; });
        // الحفظ تلقائي عند تغيير أي حقل في السطر (كسلة)، بلا زر حفظ يختفي خارج الجدول
        document.querySelectorAll('[data-row]').forEach(row => {
            let t;
            const v = n => row.querySelector(`[name=${n}]`).value.trim();
            row.addEventListener('change', e => {
                if (!['hs_code', 'weight', 'weight_unit', 'origin_country'].includes(e.target.name)) return;
                clearTimeout(t);
                t = setTimeout(() => { row.setAttribute('aria-busy', 'true'); put(row, {hs_code: v('hs_code'), weight: v('weight'), weight_unit: v('weight_unit'), origin_country: v('origin_country')}).catch(() => {}).finally(() => row.removeAttribute('aria-busy')); }, 300);
            });
        });

        // الوصف: الشارة تفتح نافذة تعديل الوصفين
        const dlg = document.getElementById('dlg-intl-desc');
        let descRow = null;
        document.querySelectorAll('[data-desc-chip]').forEach(c => c.addEventListener('click', () => {
            descRow = c.closest('[data-row]');
            dlg.querySelector('[data-desc-product]').textContent = descRow.dataset.name;
            dlg.querySelector('[name=description]').value = descRow.dataset.desc;
            dlg.querySelector('[name=description_en]').value = descRow.dataset.descEn;
            dlg.showModal();
            dlg.querySelector(c.dataset.descChip === 'description' ? '[name=description]' : '[name=description_en]').focus();
        }));
        dlg.querySelector('form').addEventListener('submit', e => {
            e.preventDefault();
            if (!descRow) return;
            put(descRow, {description: dlg.querySelector('[name=description]').value, description_en: dlg.querySelector('[name=description_en]').value}).then(() => dlg.close()).catch(() => {});
        });

        // التحديد والتعبئة الجماعية
        const bulk = document.querySelector('[data-intl-bulk]');
        const checks = [...document.querySelectorAll('[data-check]')];
        const sync = () => { const n = checks.filter(c => c.checked).length; bulk.classList.toggle('hidden', !n); bulk.classList.toggle('flex', !!n); bulk.querySelector('[data-bulk-count]').textContent = n; };
        checks.forEach(c => c.addEventListener('change', sync));
        document.querySelector('[data-check-all]')?.addEventListener('change', e => { checks.forEach(c => c.checked = e.target.checked); sync(); });
        const field = bulk.querySelector('[data-bulk-field]'), value = bulk.querySelector('[data-bulk-value]'), country = bulk.querySelector('[data-bulk-country]'), unit = bulk.querySelector('[data-bulk-unit]');
        const mode = () => {
            const f = field.value;
            value.classList.toggle('hidden', f === 'origin_country'); country.classList.toggle('hidden', f !== 'origin_country'); unit.classList.toggle('hidden', f !== 'weight');
            value.placeholder = f === 'weight' ? '0.5' : '330300'; value.inputMode = f === 'weight' ? 'decimal' : 'numeric';
            if (f === 'origin_country') { fillCountries(country); value.removeAttribute('name'); country.name = 'value'; } else { country.removeAttribute('name'); value.name = 'value'; }
        };
        field.addEventListener('change', mode); mode();
    })();
    </script>
</x-layouts.app>
