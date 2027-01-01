{{-- تبويب الفحص في صفحة السيارة: البنود يمينًا، ورسم الهيكل ومحرر الجزء المختار يسارًا --}}
@php
    use App\Support\Vehicles;
    $ins = $inspection;
    $chip = 'flex cursor-pointer items-center rounded-lg border border-slate-200 px-2.5 py-1 text-xs has-[:checked]:border-slate-900 has-[:checked]:bg-slate-900 has-[:checked]:text-white dark:border-slate-700 dark:has-[:checked]:border-slate-100 dark:has-[:checked]:bg-slate-100 dark:has-[:checked]:text-slate-900 has-[:focus-visible]:ring-2';
    $dmg = collect($photos)->sortBy(fn ($p) => $p['cat'] === 'dmg' ? 0 : 1)->values();
@endphp
<form method="POST" action="{{ route('vehicles.inspection', $car) }}" data-inspection>
    @csrf @method('PUT')
    <div class="mb-4 flex flex-wrap items-center gap-4 rounded-xl border border-slate-200 p-4 dark:border-slate-700">
        <div class="text-3xl font-bold tabular-nums" data-score>{{ $score !== null ? $score.'%' : '—' }}</div>
        <div class="min-w-0 flex-1 text-sm">
            <div class="font-bold" data-score-label>{{ $score !== null ? Vehicles::scoreLabel($score) : __('لم يُفحص بعد') }}</div>
            <div class="text-slate-500">{{ __('تُحسب النسبة من البنود وأجزاء الهيكل التي حددت حالتها.') }}</div>
        </div>
        @if ($score !== null)<a href="{{ route('vehicles.inspection.print', $car) }}" target="_blank" class="btn btn-ghost">{{ __('طباعة التقرير') }}</a>@endif
    </div>
    <div class="mb-5 grid gap-3 sm:grid-cols-3">
        <div><label class="label" for="ins-date">{{ __('تاريخ الفحص') }}</label><input id="ins-date" type="date" name="ins[date]" class="input" value="{{ $ins['date'] }}"></div>
        <div><label class="label" for="ins-by">{{ __('جهة الفحص') }}</label><input id="ins-by" dir="auto" name="ins[by]" class="input" maxlength="80" value="{{ $ins['by'] }}" placeholder="{{ __('فحص المعرض') }}"></div>
        <label class="flex items-end gap-2 pb-2 text-sm"><input type="hidden" name="ins[on]" value="0"><input type="checkbox" name="ins[on]" value="1" class="rounded" @checked($ins['on'])> {{ __('يظهر التقرير في المتجر') }}</label>
        <div class="sm:col-span-3"><label class="label" for="ins-note">{{ __('ملخص الفحص') }}</label><textarea id="ins-note" dir="auto" name="ins[note]" class="input" rows="2" maxlength="500">{{ $ins['note'] }}</textarea></div>
    </div>
    <div class="grid gap-5 lg:grid-cols-5">
        <div class="min-w-0 space-y-4 lg:col-span-3">
            @foreach (Vehicles::INSPECTION as $sk => [$ar, $enL, $items])
                <fieldset class="rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                    <legend class="px-1 font-bold">{{ $en ? $enL : $ar }}</legend>
                    @foreach ($items as $k => [$iar, $ien])
                        @php $r = $ins['items'][$k] ?? []; @endphp
                        <div class="flex flex-wrap items-center gap-2 border-t border-slate-100 py-2 text-sm first-of-type:border-0 dark:border-slate-800">
                            <span class="min-w-0 basis-full sm:basis-0 sm:flex-1">{{ $en ? $ien : $iar }}</span>
                            <div class="flex gap-1" role="radiogroup" aria-label="{{ $en ? $ien : $iar }}">
                                <label class="{{ $chip }}"><input type="radio" class="sr-only" name="ins[items][{{ $k }}][s]" value="" @checked(empty($r['s'])) data-w="">—<span class="sr-only">{{ __('لم يُفحص') }}</span></label>
                                @foreach (Vehicles::ITEM_STATES as $sv => [$sar, $sen, $w])
                                    <label class="{{ $chip }}"><input type="radio" class="sr-only" name="ins[items][{{ $k }}][s]" value="{{ $sv }}" @checked(($r['s'] ?? null) === $sv) data-w="{{ $w }}">{{ $en ? $sen : $sar }}</label>
                                @endforeach
                            </div>
                            <input dir="auto" name="ins[items][{{ $k }}][n]" class="input !py-1 text-sm basis-full sm:basis-auto sm:!w-48" maxlength="120" value="{{ $r['n'] ?? '' }}" placeholder="{{ __('ملاحظة') }}" aria-label="{{ __('ملاحظة') }} — {{ $en ? $ien : $iar }}">
                        </div>
                    @endforeach
                </fieldset>
            @endforeach
        </div>
        <aside class="min-w-0 rounded-xl border border-slate-200 p-3 lg:col-span-2 dark:border-slate-700">
            <div class="font-bold">{{ __('رسم الهيكل') }}</div>
            <p class="text-xs text-slate-500">{{ __('اضغط على أي جزء لتحديد حالته وإرفاق صورة العيب.') }}</p>
            @include('vehicles._body', ['grades' => collect(Vehicles::PANELS)->map(fn ($x, $k) => isset($ins['body'][$k]) ? Vehicles::PANEL_STATES[$ins['body'][$k]['s']][2] : null)->all(), 'edit' => true, 'class' => 'mx-auto mt-3 h-72'])
            @foreach (Vehicles::PANELS as $k => [$par, $pen])
                @php $r = $ins['body'][$k] ?? []; @endphp
                <div class="mt-3 rounded-xl border border-slate-900 p-3 text-sm dark:border-slate-100" data-panel-ed="{{ $k }}" @unless ($loop->first) hidden @endunless>
                    <div class="font-bold">{{ $en ? $pen : $par }}</div>
                    <div class="mt-2 flex flex-wrap gap-1.5">
                        <label class="{{ $chip }}"><input type="radio" class="sr-only" name="ins[body][{{ $k }}][s]" value="" @checked(empty($r['s'])) data-grade="">{{ __('لم يُحدد') }}</label>
                        @foreach (Vehicles::PANEL_STATES as $sv => [$sar, $sen, $g])
                            <label class="{{ $chip }}"><input type="radio" class="sr-only" name="ins[body][{{ $k }}][s]" value="{{ $sv }}" @checked(($r['s'] ?? null) === $sv) data-grade="{{ $g }}">{{ $en ? $sen : $sar }}</label>
                        @endforeach
                    </div>
                    <input dir="auto" name="ins[body][{{ $k }}][n]" class="input mt-2" maxlength="120" value="{{ $r['n'] ?? '' }}" placeholder="{{ __('وصف العيب') }}" aria-label="{{ __('وصف العيب') }}">
                    <label class="label mt-2" for="ins-p-{{ $k }}">{{ __('صورة العيب') }}</label>
                    <select id="ins-p-{{ $k }}" name="ins[body][{{ $k }}][p]" class="input">
                        <option value="">{{ __('بلا صورة') }}</option>
                        @foreach ($dmg as $i => $p)<option value="{{ $p['file'] }}" @selected(($r['p'] ?? null) === $p['file'])>{{ __(Vehicles::PHOTO_CATS[$p['cat']]) }} — {{ __('صورة :n', ['n' => $i + 1]) }}@if ($p['colour']) ({{ $p['colour'] }})@endif</option>@endforeach
                    </select>
                    @if ($dmg->isEmpty())<p class="mt-1 text-xs text-slate-500">{{ __('ارفع صور العيوب من بطاقة الصنف وصنّفها «العيوب» في تبويب الصور.') }}</p>@endif
                </div>
            @endforeach
        </aside>
    </div>
    <div class="mt-4 flex justify-end"><button class="btn btn-primary">{{ __('حفظ الفحص') }}</button></div>
</form>
<script>
(() => {
    const f = document.querySelector('[data-inspection]'); if (!f) return;
    const map = f.querySelector('[data-body-map]'), W = [1, 0.5, 0];
    const pick = k => {
        map.querySelectorAll('[data-panel]').forEach(p => p.toggleAttribute('data-sel', p.dataset.panel === k));
        f.querySelectorAll('[data-panel-ed]').forEach(d => d.hidden = d.dataset.panelEd !== k);
    };
    map.addEventListener('click', e => { const p = e.target.closest('[data-panel]'); if (p) pick(p.dataset.panel); });
    map.addEventListener('keydown', e => { const p = e.target.closest('[data-panel]'); if (p && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); pick(p.dataset.panel); } });
    // النسبة تُعاد حسابها مع كل تغيير، ولون الجزء يتبع حالته
    const score = () => {
        const w = [...f.querySelectorAll('input[data-w]:checked')].filter(i => i.dataset.w !== '').map(i => +i.dataset.w)
            .concat([...f.querySelectorAll('input[data-grade]:checked')].filter(i => i.dataset.grade !== '').map(i => W[+i.dataset.grade]));
        const s = w.length ? Math.round(w.reduce((a, b) => a + b, 0) / w.length * 100) : null;
        f.querySelector('[data-score]').textContent = s === null ? '—' : s + '%';
        f.querySelector('[data-score-label]').textContent = s === null ? __('لم يُفحص بعد') : s >= 90 ? __('حالة ممتازة') : s >= 75 ? __('حالة جيدة جدًا') : s >= 60 ? __('حالة جيدة') : __('تحتاج إلى عناية');
    };
    f.addEventListener('change', e => {
        const r = e.target;
        if (r.matches('input[data-grade]')) map.querySelector(`[data-panel="${r.closest('[data-panel-ed]').dataset.panelEd}"]`).dataset.grade = r.dataset.grade;
        if (r.matches('input[data-w], input[data-grade]')) score();
    });
    pick(@json(array_key_first(Vehicles::PANELS)));
})();
</script>
