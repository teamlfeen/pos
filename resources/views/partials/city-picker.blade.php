{{-- اختيار مدينة أو أكثر من قائمة المدن السعودية (TAS-3388): بحث، ومجموعات حسب المنطقة، وشارات المختار. name = cities[] --}}
@php $pid = $id ?? 'cp'; @endphp
<div class="sm:col-span-2" data-city-picker>
    <label class="label" for="{{ $pid }}-q">{{ $label }}</label>
    <div class="mb-2 flex min-h-8 flex-wrap gap-1.5" data-cp-chips><span class="text-sm text-slate-500" data-cp-empty>{{ $empty }}</span></div>
    <input id="{{ $pid }}-q" type="search" class="input" placeholder="{{ __('ابحث عن مدينة') }}" autocomplete="off" data-cp-q data-on-open>
    <div class="mt-2 max-h-56 overflow-y-auto rounded-xl border border-slate-200 p-2 dark:border-slate-800" data-cp-list>
        @foreach (\App\Support\SaudiCities::grouped() as $region => $cities)
            <div data-cp-group>
                <div class="px-1 pb-1 pt-2 text-xs font-semibold text-slate-500 first:pt-0">{{ __($region) }}</div>
                <div class="grid grid-cols-2 gap-x-2 sm:grid-cols-3">
                    @foreach ($cities as [$ar, $name])
                        <label class="flex cursor-pointer items-center gap-2 rounded-md px-1 py-1 text-sm hover:bg-slate-50 dark:hover:bg-slate-800" data-cp-item="{{ $ar }} {{ \App\Support\SaudiCities::LIST[$ar][1] }}"><input type="checkbox" name="cities[]" value="{{ $ar }}" data-cp-name="{{ $name }}"> <span class="truncate">{{ $name }}</span></label>
                    @endforeach
                </div>
            </div>
        @endforeach
        <p class="hidden p-2 text-sm text-slate-500" data-cp-none>{{ __('لا توجد مدينة بهذا الاسم.') }}</p>
    </div>
    @isset($hint)<p class="mt-1 text-xs text-slate-500">{{ $hint }}</p>@endisset
</div>
@once
<script>
    // الشارات تتبع المختار، والبحث يصفّي القائمة (بالعربية أو الإنجليزية، بلا همزات)
    (() => {
        const norm = t => String(t || '').replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي').toLowerCase().trim();
        const sync = box => {
            const chips = box.querySelector('[data-cp-chips]'), on = [...box.querySelectorAll('[name="cities[]"]:checked')];
            chips.querySelectorAll('[data-cp-chip]').forEach(c => c.remove());
            box.querySelector('[data-cp-empty]').hidden = on.length > 0;
            on.forEach(i => {
                const b = document.createElement('button');
                b.type = 'button'; b.dataset.cpChip = i.value; b.className = 'inline-flex items-center gap-1 rounded-lg bg-slate-900 px-2 py-0.5 text-xs text-white dark:bg-white dark:text-slate-900';
                b.textContent = i.dataset.cpName; b.title = __('إزالة'); b.insertAdjacentHTML('beforeend', '<span aria-hidden="true">×</span>');
                b.onclick = () => { i.checked = false; sync(box); };
                chips.append(b);
            });
        };
        const filter = box => {
            const q = norm(box.querySelector('[data-cp-q]').value);
            let any = false;
            box.querySelectorAll('[data-cp-group]').forEach(g => {
                let n = 0;
                g.querySelectorAll('[data-cp-item]').forEach(l => { const ok = !q || norm(l.dataset.cpItem).includes(q); l.hidden = !ok; n += ok; });
                g.hidden = !n; any ||= n > 0;
            });
            box.querySelector('[data-cp-none]').classList.toggle('hidden', any);
        };
        document.addEventListener('change', e => { const box = e.target.closest?.('[data-city-picker]'); if (!box) return; if (e.target.matches('[data-cp-q]') && !e.isTrusted) { e.target.value = ''; filter(box); } /* فتح النافذة */ sync(box); }, true); // الالتقاط: حدث فتح النافذة لا ينتشر
        document.addEventListener('input', e => { if (e.target.matches?.('[data-cp-q]')) filter(e.target.closest('[data-city-picker]')); });
        document.addEventListener('keydown', e => { if (e.key === 'Enter' && e.target.matches?.('[data-cp-q]')) e.preventDefault(); });
    })();
</script>
@endonce
