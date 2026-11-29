{{-- النشاط الفعلي تحت الفئة المختارة (business_mode في النموذج نفسه): تُعاد بناء الخيارات عند تغيير الفئة لأن إخفاء الخيارات لا يعمل في Safari --}}
@php
    $kindLabels = collect(\App\Models\Activity::KINDS)->map(fn ($kinds) => collect($kinds)->map(fn ($l) => __($l)));
    $selectedMode = $mode ?? 'retail';
    $selectedKind = $kind ?? null;
@endphp
<select name="business_kind" class="input" data-business-kind data-kinds='@json($kindLabels)'>
    @foreach (\App\Models\Activity::KINDS as $m => $kinds)
        <optgroup label="{{ __(\App\Models\Activity::MODES[$m]) }}">
            @foreach ($kinds as $k => $l)<option value="{{ $k }}" @selected($selectedKind === $k)>{{ __($l) }}</option>@endforeach
        </optgroup>
    @endforeach
</select>
@once
<script>
    (() => {
        const sync = (form) => {
            const sel = form.querySelector('[data-business-kind]');
            const mode = form.querySelector('[name="business_mode"]:checked, select[name="business_mode"]')?.value;
            if (! sel || ! mode) return;
            const kinds = JSON.parse(sel.dataset.kinds)[mode] || {}, keep = sel.value;
            sel.innerHTML = Object.entries(kinds).map(([k, l]) => `<option value="${k}">${l}</option>`).join('');
            sel.value = keep in kinds ? keep : Object.keys(kinds)[0];
        };
        document.addEventListener('change', (e) => { if (e.target.name === 'business_mode' && e.target.form) sync(e.target.form); });
        const boot = () => document.querySelectorAll('[data-business-kind]').forEach((s) => s.form && sync(s.form));
        document.readyState === 'loading' ? addEventListener('DOMContentLoaded', boot) : boot();
    })();
</script>
@endonce
