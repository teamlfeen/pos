{{-- النشاط تحت الفئة المختارة (business_mode في النموذج نفسه)، مجمّعًا حسب قطاعات دليل الأنشطة، ويُختار من نافذة البحث (data-picker).
     تُعاد بناء الخيارات عند تغيير الفئة لأن إخفاء الخيارات لا يعمل في Safari --}}
@php
    $groups = collect(\App\Models\Activity::MODES)->map(fn ($l, $m) => collect(\App\Support\ActivityCatalog::pickerSectors($m))
        ->map(fn ($s) => [__($s['label']), collect($s['kinds'])->map(fn ($d, $k) => [$k, __($d[0])])->values()])->values());
    $selectedKind = $kind ?? null;
@endphp
<select name="business_kind" class="input" data-business-kind data-picker="activity" data-picker-groups="1" data-picker-add="0" data-kinds='@json($groups)'>
    @foreach (\App\Support\ActivityCatalog::pickerSectors() as $s)
        <optgroup label="{{ __($s['label']) }}">
            @foreach ($s['kinds'] as $k => $d)<option value="{{ $k }}" @selected($selectedKind === $k)>{{ __($d[0]) }}</option>@endforeach
        </optgroup>
    @endforeach
</select>
@once
<script>
    (() => {
        const esc = (s) => String(s).replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);
        const sync = (form) => {
            const sel = form.querySelector('[data-business-kind]');
            const mode = form.querySelector('[name="business_mode"]:checked, select[name="business_mode"]')?.value;
            if (! sel || ! mode) return;
            const groups = JSON.parse(sel.dataset.kinds)[mode] || [], keys = groups.flatMap(([, ks]) => ks.map(([k]) => k)), keep = sel.value;
            sel.innerHTML = groups.map(([label, ks]) => `<optgroup label="${esc(label)}">${ks.map(([k, l]) => `<option value="${k}">${esc(l)}</option>`).join('')}</optgroup>`).join('');
            sel.value = keys.includes(keep) ? keep : keys[0];
            sel.dispatchEvent(new Event('change', { bubbles: true })); // يحدّث تسمية حقل الاختيار
        };
        document.addEventListener('change', (e) => {
            if (e.target.name === 'business_mode' && e.target.form) sync(e.target.form);
            // اختيار النشاط قبل الفئة يختار فئته (التجزئة أو المطاعم)
            if (e.target.matches?.('[data-business-kind]') && e.target.form) {
                const mode = Object.entries(JSON.parse(e.target.dataset.kinds)).find(([, gs]) => gs.some(([, ks]) => ks.some(([k]) => k === e.target.value)))?.[0];
                const radio = mode && e.target.form.querySelector(`[name="business_mode"][value="${mode}"]`);
                if (radio && !radio.checked) { radio.checked = true; sync(e.target.form); }
            }
        });
        const boot = () => document.querySelectorAll('[data-business-kind]').forEach((s) => s.form && sync(s.form));
        document.readyState === 'loading' ? addEventListener('DOMContentLoaded', boot) : boot();
    })();
</script>
@endonce
