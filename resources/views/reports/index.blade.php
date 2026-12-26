@php
    $groups_meta = App\Http\Controllers\ReportController::GROUPS;
    $defs = $mine->filter(fn ($d) => $d->editableBy(auth()->user()))->mapWithKeys(fn ($d) => [$d->public_id => [
        'url' => route('reports.custom.update', $d), 'delete_url' => route('reports.custom.destroy', $d), 'name' => $d->name, 'description' => $d->description, 'source' => $d->source, 'cols' => $d->config['columns'] ?? [],
        'grouped' => (bool) ($d->config['grouped'] ?? true), 'filters' => (object) ($d->config['filters'] ?? []), 'sort_column' => $d->config['sort']['column'] ?? '', 'sort_dir' => $d->config['sort']['dir'] ?? 'desc',
        'limit' => $d->config['limit'] ?? '', 'chart' => $d->config['chart'] ?? '', 'visibility' => $d->visibility, 'schedule' => $d->schedule ?? '', 'emails' => implode(', ', $d->emails ?? []), 'based_on' => $d->based_on ?? '',
    ]]);
@endphp
<x-layouts.app :title="__('التقارير')">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-slate-500">{{ __(':n تقرير، ولكل تقرير خيارات تصفية وتصدير Excel وPDF وطباعة.', ['n' => collect(App\Http\Controllers\ReportController::REPORTS)->count()]) }}</p>
        <div class="flex w-full flex-wrap items-center gap-2 sm:w-auto">
            <input type="search" placeholder="{{ __('ابحث عن تقرير…') }}" class="input min-w-0 flex-1 sm:w-64 sm:flex-none" oninput="const q = this.value.trim().toLowerCase(); document.querySelectorAll('[data-report]').forEach(el => el.hidden = q && !el.dataset.report.toLowerCase().includes(q)); document.querySelectorAll('[data-group]').forEach(g => g.hidden = ![...g.querySelectorAll('[data-report]')].some(e => !e.hidden))">
            @if ($catalog)
                <button type="button" class="btn btn-primary shrink-0" onclick="crOpen()">{{ __('+ تقرير') }}</button>
            @endif
        </div>
    </div>
    <div class="space-y-8">
        @if ($mine->isNotEmpty())
            <section data-group>
                <h2 class="mb-3 flex items-center gap-2 font-bold"><svg class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>{{ __('تقاريري') }}</h2>
                <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                    @foreach ($mine as $d)
                        <a href="{{ route('reports.custom.show', $d) }}" data-report="{{ $d->name }} {{ $d->description }}" class="card group !p-4 transition hover:border-slate-900 dark:hover:border-white">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0 font-semibold">{{ $d->name }}</div>
                                <span class="text-slate-400 transition group-hover:-translate-x-1">←</span>
                            </div>
                            @if ($d->description)<p class="mt-1 text-sm text-slate-500">{{ $d->description }}</p>@endif
                            <div class="mt-2 flex flex-wrap gap-1.5 text-xs text-slate-500">
                                <span class="badge">{{ $catalog[$d->source]['label'] ?? $d->source }}</span>
                                @if ($d->schedule)<span class="badge">{{ __('يُرسل بالبريد') }}</span>@endif
                                @if ($d->visibility === 'me')<span class="badge">{{ __('خاص بي') }}</span>@elseif ($d->user)<span>{{ __('أنشأه :name', ['name' => $d->user->name]) }}</span>@endif
                            </div>
                        </a>
                    @endforeach
                </div>
            </section>
        @endif
        @foreach ($groups_meta as $g => [$label, $icon])
            @continue(! isset($groups[$g]))
            <section data-group>
                <h2 class="mb-3 flex items-center gap-2 font-bold"><svg class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icon }}"/></svg>{{ __($label) }}</h2>
                <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                    @foreach ($groups[$g] as $class)
                        <a href="{{ route('reports.show', $class::key()) }}" data-report="{{ $class::title() }} {{ $class::description() }}" class="card group !p-4 transition hover:border-slate-900 dark:hover:border-white">
                            <div class="flex items-start justify-between gap-2">
                                <div class="font-semibold">{{ $class::title() }}</div>
                                <span class="text-slate-400 transition group-hover:-translate-x-1">←</span>
                            </div>
                            <p class="mt-1 text-sm text-slate-500">{{ $class::description() }}</p>
                        </a>
                    @endforeach
                </div>
            </section>
        @endforeach
    </div>

    @if ($catalog)
        <x-form-dialog id="customReport" :label="__('تقرير')" :action="route('reports.custom.store')" :wide="true" :tabs="true" :hint="__('تقرير إضافي بجانب التقارير الأساسية، من أعمدة جاهزة لكل مصدر.')">
            <div class="fd-sec">{{ __('التقرير') }}</div>
            <div class="sm:col-span-2"><label class="label" for="cr-name">{{ __('اسم التقرير') }}</label><input id="cr-name" name="name" class="input" required maxlength="120"></div>
            <div class="sm:col-span-2"><label class="label" for="cr-desc">{{ __('الوصف') }}</label><input id="cr-desc" name="description" class="input" maxlength="300"></div>
            <div><label class="label" for="cr-source">{{ __('مصدر البيانات') }}</label>
                <select id="cr-source" name="source" class="input" required onchange="crSource(this.value)">
                    @foreach ($catalog as $k => $src)<option value="{{ $k }}">{{ $src['label'] }}</option>@endforeach
                </select>
            </div>
            <div><label class="label" for="cr-base">{{ __('ابدأ من تقرير أساسي') }}</label>
                <select id="cr-base" name="based_on" class="input" onchange="this.value && crPreset(this.value)">
                    <option value="">{{ __('بدون، تقرير جديد') }}</option>
                    @foreach ($presets as $k => $p)<option value="{{ $k }}">{{ $p['title'] }}</option>@endforeach
                </select>
            </div>
            {{-- حذف التقرير عند التعديل (لصاحبه أو لمن له صلاحية الإعدادات): نموذج الحذف خارج النافذة (crDelete) --}}
            <div class="sm:col-span-2" data-cr-delete hidden>
                <button type="submit" form="crDelete" class="btn btn-ghost text-rose-600 dark:text-rose-400" onclick="return confirm(@js(__('حذف هذا التقرير؟ لا يمكن التراجع، ويتوقف إرساله بالبريد إن كان مجدولًا.')))">{{ __('حذف التقرير') }}</button>
            </div>

            <div class="fd-sec">{{ __('الأعمدة') }}</div>
            <div class="sm:col-span-2">
                <p class="mb-2 text-xs text-slate-500">{{ __('الأعمدة بالترتيب الذي تظهر به. الأعمدة النصية (الصنف، الفرع، اليوم…) يُجمَّع عليها، والأرقام تُجمع أو يؤخذ متوسطها.') }}</p>
                <div class="space-y-2" data-cols></div>
                <button type="button" class="btn btn-ghost mt-2" onclick="crAddCol(); crSync()">{{ __('+ عمود') }}</button>
            </div>
            <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="checkbox" name="grouped" value="1" checked> {{ __('تجميع الصفوف حسب الأعمدة النصية (إلغاؤه يعرض كل سطر وحده)') }}</label>
            <div><label class="label" for="cr-sort">{{ __('الترتيب حسب') }}</label><select id="cr-sort" name="sort_column" class="input"></select></div>
            <div class="grid grid-cols-2 gap-3">
                <div><label class="label" for="cr-dir">{{ __('الاتجاه') }}</label><select id="cr-dir" name="sort_dir" class="input"><option value="desc">{{ __('تنازلي') }}</option><option value="asc">{{ __('تصاعدي') }}</option></select></div>
                <div><label class="label" for="cr-limit">{{ __('أقصى عدد صفوف') }}</label><input id="cr-limit" name="limit" type="number" min="1" max="{{ App\Reports\Custom\CustomReport::MAX_ROWS }}" class="input" placeholder="{{ App\Reports\Custom\CustomReport::MAX_ROWS }}"></div>
            </div>

            <div class="fd-sec">{{ __('الفلاتر') }}</div>
            <p class="text-xs text-slate-500 sm:col-span-2">{{ __('فلاتر ثابتة تُطبَّق دائمًا، والفترة والفرع يُختاران أيضًا عند فتح التقرير.') }}</p>
            @foreach (App\Reports\Custom\Sources::FILTERS as $k => $label)
                <div data-filter="{{ $k }}"><label class="label" for="cr-f-{{ $k }}">{{ __($label) }}</label>
                    <select id="cr-f-{{ $k }}" name="filters[{{ $k }}]" class="input"><option value="">{{ __('الكل') }}</option>@foreach ($filterOptions[$k] as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>
                </div>
            @endforeach

            <div class="fd-sec">{{ __('العرض والإرسال') }}</div>
            <div><label class="label" for="cr-chart">{{ __('رسم بياني') }}</label>
                <select id="cr-chart" name="chart" class="input"><option value="">{{ __('بدون') }}</option>@foreach (App\Models\ReportDefinition::CHARTS as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select>
            </div>
            <div><label class="label" for="cr-vis">{{ __('من يراه') }}</label>
                <select id="cr-vis" name="visibility" class="input" required><option value="all">{{ __('كل من له صلاحية التقارير') }}</option><option value="me">{{ __('أنا فقط') }}</option></select>
            </div>
            <div><label class="label" for="cr-schedule">{{ __('إرسال بالبريد') }}</label>
                <select id="cr-schedule" name="schedule" class="input"><option value="">{{ __('لا يُرسل') }}</option>@foreach (App\Models\ReportDefinition::SCHEDULES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select>
            </div>
            <div data-when="schedule=daily,weekly,monthly"><label class="label" for="cr-emails">{{ __('البريد') }}</label><input id="cr-emails" name="emails" class="input" dir="ltr" placeholder="name@example.com, …"><p class="mt-1 text-xs text-slate-500">{{ __('حتى 5 عناوين، يُرسل إليها ملف Excel صباحًا.') }}</p></div>
        </x-form-dialog>
        <form id="crDelete" method="POST" action="" hidden>@csrf @method('DELETE')</form>

        <script>
            const CR = {!! json_encode(['catalog' => $catalog, 'presets' => $presets, 'defs' => $defs, 'aggs' => array_map('__', App\Reports\Custom\Sources::AGGS)], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!};
            const crForm = () => document.querySelector('#customReport form');
            // خيارات عمود: الأبعاد، ثم المقاييس بطرق تجميعها (العدّ بلا طريقة)
            function crOptions(source) {
                const s = CR.catalog[source], esc = (t) => String(t).replace(/&/g, '&amp;').replace(/</g, '&lt;');
                let html = `<optgroup label="${esc(__('نصوص يُجمَّع عليها'))}">` + Object.entries(s.dims).map(([k, l]) => `<option value="d.${k}">${esc(l)}</option>`).join('') + '</optgroup>';
                html += `<optgroup label="${esc(__('أرقام'))}">` + Object.entries(s.measures).map(([k, m]) => m.count ? `<option value="m.${k}">${esc(m.label)}</option>`
                    : Object.entries(CR.aggs).map(([a, al]) => `<option value="m.${k}.${a}">${esc(m.label)}${a === 'sum' ? '' : ' (' + esc(al) + ')'}</option>`).join('')).join('') + '</optgroup>';
                return html;
            }
            function crAddCol(token = null) {
                const box = crForm().querySelector('[data-cols]'), source = crForm().elements.source.value, row = document.createElement('div');
                row.className = 'flex items-center gap-1.5';
                row.innerHTML = `<select name="cols[]" class="input min-w-0 flex-1" onchange="crSync()">${crOptions(source)}</select>`
                    + `<button type="button" class="btn btn-ghost !px-2" aria-label="${__('أعلى')}" onclick="const r = this.parentNode; r.previousElementSibling && r.parentNode.insertBefore(r, r.previousElementSibling); crSync()">↑</button>`
                    + `<button type="button" class="btn btn-ghost !px-2" aria-label="${__('أسفل')}" onclick="const r = this.parentNode; r.nextElementSibling && r.parentNode.insertBefore(r.nextElementSibling, r); crSync()">↓</button>`
                    + `<button type="button" class="btn btn-ghost !px-2" aria-label="${__('حذف')}" onclick="this.parentNode.remove(); crSync()">✕</button>`;
                box.append(row);
                const sel = row.querySelector('select');
                if (token && [...sel.options].some(o => o.value === token)) sel.value = token;
                else { const used = [...box.querySelectorAll('select')].map(s => s.value); sel.value = [...sel.options].find(o => !used.includes(o.value))?.value ?? sel.value; }
            }
            function crSetCols(cols) {
                crForm().querySelector('[data-cols]').innerHTML = '';
                (cols?.length ? cols : [null]).forEach(t => crAddCol(t));
            }
            // الترتيب من الأعمدة المختارة، والفلاتر التي يدعمها المصدر فقط
            function crSync(sortValue = null) {
                const f = crForm(), sort = f.elements.sort_column, keep = sortValue ?? sort.value;
                sort.innerHTML = `<option value="">${__('بدون')}</option>` + [...f.querySelectorAll('[name="cols[]"]')].map(s => `<option value="${s.value}">${s.selectedOptions[0]?.textContent ?? ''}</option>`).join('');
                sort.value = [...sort.options].some(o => o.value === keep) ? keep : '';
                const allowed = CR.catalog[f.elements.source.value].filters;
                f.querySelectorAll('[data-filter]').forEach(el => { const on = allowed.includes(el.dataset.filter); el.hidden = !on; el.querySelector('select').disabled = !on; });
            }
            function crSource(source) {
                const s = CR.catalog[source], m = Object.entries(s.measures)[0];
                crSetCols([`d.${Object.keys(s.dims)[0]}`, m[1].count ? `m.${m[0]}` : `m.${m[0]}.sum`]);
                crSync();
            }
            function crPreset(key) {
                const p = CR.presets[key], f = crForm();
                if (!p) return;
                f.elements.source.value = p.source;
                if (!f.elements.name.value) f.elements.name.value = p.title;
                crSetCols(p.columns);
                f.elements.grouped.checked = true;
                f.elements.chart.value = p.chart ?? '';
                f.elements.sort_dir.value = p.sort?.dir ?? 'desc';
                crSync(p.sort?.column ?? '');
            }
            function crOpen(values = null, action = null) {
                const v = values || {};
                openForm('customReport', { name: v.name ?? '', description: v.description ?? '', source: v.source ?? Object.keys(CR.catalog)[0], based_on: v.based_on ?? '', grouped: v.grouped ?? true,
                    sort_dir: v.sort_dir ?? 'desc', limit: v.limit ?? '', chart: v.chart ?? '', visibility: v.visibility ?? 'all', schedule: v.schedule ?? '', emails: v.emails ?? '' }, action);
                const f = crForm();
                Object.entries(v.filters || {}).forEach(([k, val]) => { if (f.elements[`filters[${k}]`]) f.elements[`filters[${k}]`].value = val ?? ''; });
                if (v.cols?.length) { crSetCols(v.cols); crSync(v.sort_column ?? ''); } else crSource(f.elements.source.value);
                document.getElementById('crDelete').action = v.delete_url || '';
                f.querySelector('[data-cr-delete]').hidden = !v.delete_url;
            }
            (window.FD_REOPEN ||= {}).customReport = (v, action) => crOpen({ ...v, grouped: v.grouped === '1' || v.grouped === true, emails: Array.isArray(v.emails) ? v.emails.join(', ') : v.emails }, action);
            addEventListener('DOMContentLoaded', () => {
                if (window.FD_ERROR) return;
                const q = new URLSearchParams(location.search), edit = CR.defs[q.get('edit')];
                if (edit) crOpen(edit, edit.url);
                else if (CR.presets[q.get('copy')]) { crOpen(); crForm().elements.based_on.value = q.get('copy'); crPreset(q.get('copy')); }
            });
        </script>
    @endif
</x-layouts.app>
