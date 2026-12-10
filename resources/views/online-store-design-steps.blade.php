{{-- قسم الخط الزمني في الرئيسية (TAS-3301): لأي غرض (طريقة العمل، رحلة الطلب، قصة المتجر، الصيانة، الحجز…).
     قوالب جاهزة، وخطوات بأيقونة ووسم وعنوان ووصف ورابط، وسطر بارز، وكل تفاصيل الشكل. مشترك بين الأجهزة --}}
@php
    $L = \App\Services\StoreLook::class;
    $st = $design['steps'];
    $stSec = collect($design['sections'])->firstWhere('key', 'steps');
    $presets = collect($L::STEP_PRESETS)->map(fn ($p) => ['title' => $p['title'], 'look' => $p['look'],
        'items' => array_map(fn ($i) => ['icon' => $i[0], 'tag' => $i[1], 'title' => $i[2][0], 'title_en' => $i[2][1], 'text' => $i[3][0], 'text_en' => $i[3][1]], $p['items'])]);
@endphp
<section class="card" data-steps-card>
    <input type="hidden" name="steps_form" value="1">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="text-base font-bold">{{ __('قسم الخط الزمني') }}</h2>
        <span @class(['rounded-full px-2.5 py-0.5 text-xs font-medium', 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => $stSec['on'], 'bg-slate-100 text-slate-500 dark:bg-slate-800' => ! $stSec['on']]) data-steps-shown>{{ $stSec['on'] ? __('ظاهر في الرئيسية') : __('مخفي — فعّله من «أقسام الرئيسية»') }}</span>
    </div>
    <p class="mt-1 text-xs text-slate-500">{{ __('خطوات مرقّمة في خط زمني لأي غرض: طريقة العمل، أو رحلة الطلب، أو قصة متجرك بالسنوات، أو مراحل الصيانة أو الحجز. العنوان والعنوان الفرعي وترتيب القسم من «أقسام الرئيسية»، والخطوات والشكل مشتركة بين الجوال وسطح المكتب.') }}</p>

    {{-- القوالب الجاهزة --}}
    <div class="mt-4">
        <span class="label">{{ __('ابدأ من قالب') }}</span>
        <div class="flex flex-wrap gap-2">
            @foreach ($L::STEP_PRESETS as $k => $p)
                <button type="button" class="chip" data-step-preset="{{ $k }}">{{ __($p['label']) }}</button>
            @endforeach
        </div>
        <p class="mt-1 text-xs text-slate-500">{{ __('يملأ القالب العنوان والخطوات والشكل، ثم تعدّلها كما تريد. لا يُحفظ شيء حتى تضغط «حفظ».') }}</p>
    </div>

    <span class="label mt-4">{{ __('الخطوات') }} <span class="font-normal text-slate-400">({{ __('حتى :n', ['n' => $L::MAX_STEPS]) }})</span></span>
    <ol class="space-y-2" data-step-items>
        @for ($n = 0; $n < $L::MAX_STEPS; $n++)
            @php
                $it = ($st['items'][$n] ?? []) + ['icon' => null, 'title' => null, 'title_en' => null, 'text' => null, 'text_en' => null, 'tag' => null, 'tag_en' => null, 'link' => null];
                $def = $L::DEFAULT_STEPS[$n] ?? null;
                $icon = $it['icon'] ?? $def[0] ?? 'check';
            @endphp
            <li class="flex flex-wrap gap-2 rounded-xl border border-slate-200 p-2.5 dark:border-slate-700" data-step-row @if ($n > count($st['items'])) hidden @endif>
                <span class="grid size-9 shrink-0 place-items-center rounded-full bg-slate-900 text-xs font-bold tabular-nums text-white dark:bg-white dark:text-slate-900">{{ $n + 1 }}</span>
                <details class="relative shrink-0" data-icon-pick>
                    <summary class="grid size-9 cursor-pointer list-none place-items-center rounded-lg border border-slate-200 hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800 [&::-webkit-details-marker]:hidden" aria-label="{{ __('أيقونة الخطوة :n', ['n' => $n + 1]) }}" title="{{ __('اختر الأيقونة') }}" data-icon-now>@include('store.icon', ['icon' => $icon])</summary>
                    <input type="hidden" name="steps[items][{{ $n }}][icon]" value="{{ $icon }}" data-icon-value data-sf="icon">
                </details>
                <div class="grid min-w-0 basis-full gap-2 sm:basis-0 sm:flex-1 sm:grid-cols-2">
                    <input name="steps[items][{{ $n }}][title]" value="{{ $it['title'] }}" maxlength="40" class="input !py-1.5 text-sm font-semibold" placeholder="{{ $def ? __($def[1]) : __('عنوان الخطوة') }}" aria-label="{{ __('عنوان الخطوة :n', ['n' => $n + 1]) }}" data-step-title data-sf="title">
                    <input name="steps[items][{{ $n }}][title_en]" value="{{ $it['title_en'] }}" maxlength="40" class="input !py-1.5 text-sm" dir="ltr" placeholder="{{ $def ? __($def[1], [], 'en') : 'Step title' }}" aria-label="{{ __('عنوان الخطوة :n', ['n' => $n + 1]) }} ({{ __('بالإنجليزية') }})" data-sf="title_en">
                    <input name="steps[items][{{ $n }}][text]" value="{{ $it['text'] }}" maxlength="140" class="input !py-1.5 text-sm" placeholder="{{ $def ? __($def[2]) : __('وصف قصير (اختياري)') }}" aria-label="{{ __('وصف الخطوة :n', ['n' => $n + 1]) }}" data-sf="text">
                    <input name="steps[items][{{ $n }}][text_en]" value="{{ $it['text_en'] }}" maxlength="140" class="input !py-1.5 text-sm" dir="ltr" placeholder="{{ $def ? __($def[2], [], 'en') : 'Short description (optional)' }}" aria-label="{{ __('وصف الخطوة :n', ['n' => $n + 1]) }} ({{ __('بالإنجليزية') }})" data-sf="text_en">
                    <details class="sm:col-span-2" @if ($it['tag'] || $it['link']) open @endif>
                        <summary class="cursor-pointer text-xs font-medium text-slate-500">{{ __('وسم ورابط (اختياري)') }}</summary>
                        <div class="mt-2 grid gap-2 sm:grid-cols-3">
                            <input name="steps[items][{{ $n }}][tag]" value="{{ $it['tag'] }}" maxlength="30" class="input !py-1.5 text-sm" placeholder="{{ __('وسم فوق العنوان: 2024، أو اليوم الأول') }}" aria-label="{{ __('وسم الخطوة :n', ['n' => $n + 1]) }}" data-sf="tag">
                            <input name="steps[items][{{ $n }}][tag_en]" value="{{ $it['tag_en'] }}" maxlength="30" class="input !py-1.5 text-sm" dir="ltr" placeholder="Tag (English)" aria-label="{{ __('وسم الخطوة :n', ['n' => $n + 1]) }} ({{ __('بالإنجليزية') }})" data-sf="tag_en">
                            <input name="steps[items][{{ $n }}][link]" value="{{ $it['link'] }}" maxlength="300" class="input !py-1.5 text-sm" dir="ltr" placeholder="/products" aria-label="{{ __('رابط الخطوة :n', ['n' => $n + 1]) }}" data-sf="link">
                        </div>
                    </details>
                </div>
            </li>
        @endfor
    </ol>
    <p class="mt-1 text-xs text-slate-500">{{ __('يظهر صف جديد بعد كتابة عنوان الخطوة الأخيرة. لحذف خطوة امسح عنوانها. وبلا خطوات تظهر خطوات الطلب الافتراضية.') }}</p>

    <div class="mt-4 grid gap-4 sm:grid-cols-2">
        <div>
            <label class="label" for="stNote">{{ __('سطر بارز تحت العنوان (اختياري)') }}</label>
            <input id="stNote" name="steps[note]" value="{{ $st['note'] }}" maxlength="80" class="input" placeholder="{{ __('للتواصل: 0500000000') }}">
            <input name="steps[note_en]" value="{{ $st['note_en'] }}" maxlength="80" class="input mt-2" dir="ltr" placeholder="Contact: 0500000000" aria-label="{{ __('السطر البارز بالإنجليزية') }}">
        </div>
        <fieldset>
            <legend class="label">{{ __('اللون') }}</legend>
            <div class="flex flex-wrap items-center gap-2">
                @foreach ($L::STEP_COLORS as $v => $l)<label class="chip"><input type="radio" name="steps[tone]" value="{{ $v }}" class="sr-only" @checked($st['tone'] === $v) data-look="tone">{{ __($l) }}</label>@endforeach
                <input type="color" name="steps[tone_hex]" value="{{ $st['tone_hex'] ?? '#0f766e' }}" class="h-9 w-14 cursor-pointer rounded-lg border border-slate-200 dark:border-slate-700" aria-label="{{ __('لون تختاره') }}" data-step-hex @if ($st['tone'] !== 'custom') hidden @endif>
            </div>
        </fieldset>
    </div>

    <div class="mt-4 grid gap-4 sm:grid-cols-2">
        @foreach (['layout' => [$L::STEP_LAYOUTS, __('شكل الخط الزمني')], 'marker' => [$L::STEP_MARKERS, __('داخل الدائرة')], 'shape' => [$L::STEP_SHAPES, __('الشكل')], 'size' => [$L::STEP_SIZES, __('الحجم')],
                   'line' => [$L::STEP_LINES, __('الخط بين الخطوات')], 'card' => [$L::STEP_CARDS, __('إطار القسم')], 'head_align' => [$L::INTRO_ALIGN, __('محاذاة العنوان')]] as $k => [$list, $label])
            <fieldset data-look-set="{{ $k }}">
                <legend class="label">{{ $label }}</legend>
                <div class="flex flex-wrap gap-2">@foreach ($list as $v => $l)<label class="chip"><input type="radio" name="steps[{{ $k }}]" value="{{ $v }}" class="sr-only" @checked($st[$k] === $v) data-look="{{ $k }}">{{ __($l) }}</label>@endforeach</div>
            </fieldset>
        @endforeach
    </div>
</section>

<script>
    (() => {
        const card = document.querySelector('[data-steps-card]'); if (!card) return;
        const rows = [...card.querySelectorAll('[data-step-row]')], presets = @json($presets);
        // صف فارغ واحد بعد آخر خطوة مكتوبة
        const draw = () => { let last = -1; rows.forEach((r, i) => { if (r.querySelector('[data-step-title]').value.trim()) last = i; }); rows.forEach((r, i) => r.hidden = i > last + 1 && !r.contains(document.activeElement)); };
        const hex = () => card.querySelector('[data-step-hex]').hidden = card.querySelector('[data-look="tone"]:checked')?.value !== 'custom';
        card.querySelector('[data-step-items]').addEventListener('input', draw);
        card.addEventListener('change', (e) => e.target.matches('[data-look="tone"]') && hex());
        // القالب: يملأ الخطوات والشكل وعنوان القسم في «أقسام الرئيسية» ويفعّله
        card.querySelectorAll('[data-step-preset]').forEach((b) => b.addEventListener('click', () => {
            const p = presets[b.dataset.stepPreset];
            if (rows.some(r => r.querySelector('[data-step-title]').value.trim()) && !confirm(@js(__('استبدال الخطوات الحالية بخطوات القالب؟')))) return;
            rows.forEach((r, i) => {
                const it = p.items[i] || {};
                r.querySelectorAll('[data-sf]').forEach((f) => { f.value = f.dataset.sf === 'icon' ? (it.icon || 'check') : (it[f.dataset.sf] || ''); });
                const svg = document.querySelector(`#iconPanel [data-icon="${it.icon || 'check'}"]`);
                if (svg) r.querySelector('[data-icon-now]').innerHTML = svg.innerHTML;
                const more = r.querySelector('details:not([data-icon-pick])'); if (more) more.open = !!it.tag;
            });
            const look = { layout: 'auto', marker: 'icon_number', shape: 'circle', size: 'md', line: 'dashed', ...p.look };
            Object.entries(look).forEach(([k, v]) => { const r = card.querySelector(`[data-look="${k}"][value="${v}"]`); if (r) r.checked = true; });
            const sec = document.querySelector('#sections [data-key="steps"]');
            if (sec) {
                sec.querySelector('[data-name="title"]').value = p.title[0]; sec.querySelector('[data-name="title_en"]').value = p.title[1];
                const on = sec.querySelector('input[type=checkbox][data-name="on"]'); if (on) on.checked = true;
            }
            hex(); draw();
            card.querySelector('[data-step-title]').focus();
        }));
        draw();
    })();
</script>
