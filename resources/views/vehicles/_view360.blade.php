{{-- تبويب «معاينة 360°» في صفحة السيارة (TAS-3021 المرحلة 2): دوران خارجي من لقطات متتالية، وبانوراما داخلية، لكل لون أو لكل الألوان --}}
@php
    use App\Support\Vehicles;
    $L = Vehicles::VIEW360;
    $colours = Vehicles::colours($car);
    $v = Vehicles::view360($car);
    $url = fn ($p) => route('products.image', basename($p));
    $state = ['spin' => collect($v['spin'])->map(fn ($l) => ['count' => count($l), 'first' => $url($l[0]), 'frames' => array_map($url, $l)])->all(), 'pano' => collect($v['pano'])->map($url)->all()];
@endphp
@vite('resources/js/vehicle-360.js')
<div id="v360" data-url="{{ route('vehicles.view360', $car) }}">
    <p class="mb-4 text-sm text-slate-500">{{ __('يرى العميل في المتجر تبويبين بجانب الصور: «360° خارجي» يدير السيارة بالسحب، و«360° داخلي» يتجوّل داخلها. لكل لون معاينته، وإلا تظهر معاينة «كل الألوان».') }}</p>
    @if ($colours)
        <div class="mb-4 flex flex-wrap items-center gap-2" role="radiogroup" aria-label="{{ __('اللون') }}">
            <span class="text-sm font-semibold">{{ __('اللون') }}:</span>
            <label class="cursor-pointer rounded-full border border-slate-200 px-3 py-1 text-sm has-[:checked]:border-slate-900 has-[:checked]:bg-slate-900 has-[:checked]:text-white dark:border-slate-700 dark:has-[:checked]:border-white dark:has-[:checked]:bg-white dark:has-[:checked]:text-slate-900"><input type="radio" name="v360c" value="" class="sr-only" checked>{{ __('كل الألوان') }}</label>
            @foreach ($colours as $c)
                <label class="cursor-pointer rounded-full border border-slate-200 px-3 py-1 text-sm has-[:checked]:border-slate-900 has-[:checked]:bg-slate-900 has-[:checked]:text-white dark:border-slate-700 dark:has-[:checked]:border-white dark:has-[:checked]:bg-white dark:has-[:checked]:text-slate-900"><input type="radio" name="v360c" value="{{ $c }}" class="sr-only">{{ $c }} <span class="tabular-nums opacity-70" data-v360-badge="{{ $c }}"></span></label>
            @endforeach
        </div>
    @endif
    <div class="grid gap-4 lg:grid-cols-2">
        @foreach (['spin' => [__('الدوران الخارجي'), __('من :min إلى :max لقطة متتالية حول السيارة بزاوية ثابتة (كل 10° تقريبًا = 36 لقطة). اختر كل اللقطات مرة واحدة، وتُرتَّب بأسماء ملفاتها.', ['min' => $L['frames_min'], 'max' => $L['frames_max']]), true], 'pano' => [__('البانوراما الداخلية'), __('صورة واحدة من كاميرا 360° (عرضها ضعف ارتفاعها) تُلتقط من منتصف المقصورة، حتى :mb ميغابايت.', ['mb' => intdiv($L['pano_kb'], 1024)]), false]] as $k => [$title, $hint, $multi])
            <section class="rounded-2xl border border-slate-200 p-4 dark:border-slate-700" data-v360-kind="{{ $k }}">
                <div class="flex items-start justify-between gap-3">
                    <div><h3 class="font-bold">{{ $title }}</h3><p class="mt-0.5 text-xs text-slate-500">{{ $hint }}</p></div>
                    <span class="shrink-0 rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold tabular-nums dark:bg-slate-800 empty:hidden" data-v360-count></span>
                </div>
                <div class="relative mt-3 aspect-video overflow-hidden rounded-xl border border-slate-200 bg-slate-50 dark:border-slate-700 dark:bg-slate-800" data-v360-box>
                    <div class="absolute inset-0 grid place-items-center p-4 text-center text-sm text-slate-500" data-v360-empty data-text="{{ $k === 'spin' ? __('لا لقطات بعد') : __('لا بانوراما بعد') }}"></div>
                </div>
                <div class="mt-3 flex flex-wrap items-center gap-2">
                    <label class="btn btn-primary cursor-pointer">
                        <input type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" data-v360-file @if ($multi) multiple @endif>
                        <span data-v360-pick>{{ $k === 'spin' ? __('رفع اللقطات') : __('رفع البانوراما') }}</span>
                    </label>
                    @if ($multi)<button type="button" class="btn btn-ghost" data-v360-act="reverse">{{ __('عكس الاتجاه') }}</button>@endif
                    <button type="button" class="btn btn-ghost text-rose-600" data-v360-act="clear">{{ __('حذف') }}</button>
                    <span class="text-xs text-slate-500" data-v360-progress aria-live="polite"></span>
                </div>
            </section>
        @endforeach
    </div>
</div>
<script>
(() => {
    const box = document.getElementById('v360'), URL_ = box.dataset.url, MIN = {{ $L['frames_min'] }};
    const token = document.querySelector('meta[name="csrf-token"]')?.content || '{{ csrf_token() }}';
    let S = {{ Illuminate\Support\Js::from(['spin' => (object) $state['spin'], 'pano' => (object) $state['pano']]) }}, busy = false;
    const colour = () => box.querySelector('[name=v360c]:checked')?.value || '';
    const kills = {};
    async function call(method, body) {
        const r = await fetch(URL_, {method, headers: {'X-CSRF-TOKEN': token, Accept: 'application/json', ...(body instanceof FormData ? {} : {'Content-Type': 'application/json'})}, body: body instanceof FormData ? body : JSON.stringify(body)});
        const j = await r.json().catch(() => ({}));
        if (!r.ok) throw new Error(Object.values(j.errors || {})[0]?.[0] || j.message || __('تعذّر الحفظ'));
        return j;
    }
    function paint() {
        const c = colour();
        box.querySelectorAll('[data-v360-badge]').forEach(b => { const n = S.spin[b.dataset.v360Badge]?.count || 0, p = S.pano[b.dataset.v360Badge]; b.textContent = n || p ? '·' + (n ? ' ' + n : '') + (p ? ' ◐' : '') : ''; });
        box.querySelectorAll('[data-v360-kind]').forEach(sec => {
            const k = sec.dataset.v360Kind, stage = sec.querySelector('[data-v360-box]'), own = S[k][c], inherit = !own && c !== '' ? S[k][''] : null, cur = own || inherit;
            kills[k]?.(); kills[k] = null;
            const n = k === 'spin' ? (cur?.count || 0) : (cur ? 1 : 0);
            // لون بلا معاينة خاصة يعرض في المتجر معاينة «كل الألوان»
            sec.querySelector('[data-v360-count]').textContent = inherit ? __('من «كل الألوان»') : k === 'spin' ? (n ? `${n} ${__('لقطة')}` : '') : (n ? '✓' : '');
            sec.querySelectorAll('[data-v360-act]').forEach(b => b.disabled = !own || busy);
            sec.querySelector('[data-v360-file]').disabled = busy;
            const empty = sec.querySelector('[data-v360-empty]'), few = k === 'spin' && n && n < MIN;
            empty.hidden = !!n && !few;
            empty.textContent = few ? __('ارفع :n لقطات على الأقل ليظهر الدوران في المتجر').replace(':n', MIN) : empty.dataset.text;
            if (n && !few && window.Veh360) kills[k] = k === 'spin' ? Veh360.spin(stage, cur.frames) : Veh360.pano(stage, cur);
        });
    }
    // الترتيب الطبيعي لأسماء الملفات (frame2 قبل frame10)
    const byName = (a, b) => a.name.localeCompare(b.name, undefined, {numeric: true, sensitivity: 'base'});
    box.addEventListener('change', async e => {
        if (e.target.name === 'v360c') return paint();
        const input = e.target.closest('[data-v360-file]');
        if (!input || !input.files.length) return;
        const sec = input.closest('[data-v360-kind]'), k = sec.dataset.v360Kind, prog = sec.querySelector('[data-v360-progress]'), c = colour();
        const files = [...input.files].sort(byName);
        input.value = '';
        busy = true; paint();
        try {
            // رفع مجموعة جديدة يستبدل لقطات اللون السابقة
            if (k === 'spin' && S.spin[c]?.count) S = await call('PATCH', {kind: k, colour: c, action: 'clear'});
            for (const [i, f] of files.entries()) {
                prog.textContent = files.length > 1 ? __('رُفعت :a من :b').replace(':a', i).replace(':b', files.length) : __('جارٍ الرفع…');
                const fd = new FormData();
                fd.append('kind', k); fd.append('colour', c); fd.append('image', f);
                S = await call('POST', fd);
            }
            window.toast?.(k === 'spin' ? __('حُفظت لقطات الدوران.') : __('حُفظت البانوراما.'), 'success');
        } catch (err) { window.toast?.(err.message, 'error'); }
        prog.textContent = ''; busy = false; paint();
    });
    box.addEventListener('click', async e => {
        const b = e.target.closest('[data-v360-act]');
        if (!b) return;
        const k = b.closest('[data-v360-kind]').dataset.v360Kind;
        if (b.dataset.v360Act === 'clear' && !confirm(__('حذف هذه المعاينة؟'))) return;
        try { S = await call('PATCH', {kind: k, colour: colour(), action: b.dataset.v360Act}); paint(); } catch (err) { window.toast?.(err.message, 'error'); }
    });
    // الحزمة وحدة (module) تُحمَّل بعد هذا السكربت
    window.Veh360 ? paint() : addEventListener('load', paint);
})();
</script>
