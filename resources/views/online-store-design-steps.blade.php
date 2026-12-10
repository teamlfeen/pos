{{-- قسم «كيف نعمل؟» (TAS-3301): خطوات بأيقونة وعنوان ووصف، وسطر بارز، وشكل الخط الزمني. مشترك بين الأجهزة --}}
@php
    $L = \App\Services\StoreLook::class;
    $st = $design['steps'];
    $stSec = collect($design['sections'])->firstWhere('key', 'steps');
@endphp
<section class="card" data-steps-card>
    <input type="hidden" name="steps_form" value="1">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="text-base font-bold">{{ __('قسم «كيف نعمل؟»') }}</h2>
        <span @class(['rounded-full px-2.5 py-0.5 text-xs font-medium', 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => $stSec['on'], 'bg-slate-100 text-slate-500 dark:bg-slate-800' => ! $stSec['on']]) data-steps-shown>{{ $stSec['on'] ? __('ظاهر في الرئيسية') : __('مخفي — فعّله من «أقسام الرئيسية»') }}</span>
    </div>
    <p class="mt-1 text-xs text-slate-500">{{ __('خطوات مرقّمة في خط زمني تشرح للعميل طريقة العمل من الطلب حتى الاستلام. العنوان والعنوان الفرعي وترتيب القسم من «أقسام الرئيسية»، والخطوات نفسها مشتركة بين الجوال وسطح المكتب. اتركها فارغة لتظهر خطوات الطلب الافتراضية.') }}</p>

    <span class="label mt-4">{{ __('الخطوات') }} <span class="font-normal text-slate-400">({{ __('حتى :n', ['n' => $L::MAX_STEPS]) }})</span></span>
    <ol class="space-y-2" data-step-items>
        @for ($n = 0; $n < $L::MAX_STEPS; $n++)
            @php
                $it = $st['items'][$n] ?? ['icon' => null, 'title' => null, 'title_en' => null, 'text' => null, 'text_en' => null];
                $def = $L::DEFAULT_STEPS[$n] ?? null;
                $icon = $it['icon'] ?? $def[0] ?? 'check';
            @endphp
            <li class="flex flex-wrap gap-2 rounded-xl border border-slate-200 p-2.5 dark:border-slate-700" data-step-row @if ($n > count($st['items'])) hidden @endif>
                <span class="grid size-9 shrink-0 place-items-center rounded-full bg-slate-900 text-xs font-bold tabular-nums text-white dark:bg-white dark:text-slate-900">{{ $n + 1 }}</span>
                <details class="relative shrink-0" data-icon-pick>
                    <summary class="grid size-9 cursor-pointer list-none place-items-center rounded-lg border border-slate-200 hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800 [&::-webkit-details-marker]:hidden" aria-label="{{ __('أيقونة الخطوة :n', ['n' => $n + 1]) }}" title="{{ __('اختر الأيقونة') }}" data-icon-now>@include('store.icon', ['icon' => $icon])</summary>
                    <input type="hidden" name="steps[items][{{ $n }}][icon]" value="{{ $icon }}" data-icon-value>
                </details>
                <div class="grid min-w-0 basis-full gap-2 sm:basis-0 sm:flex-1 sm:grid-cols-2">
                    <input name="steps[items][{{ $n }}][title]" value="{{ $it['title'] }}" maxlength="40" class="input !py-1.5 text-sm font-semibold" placeholder="{{ $def ? __($def[1]) : __('عنوان الخطوة') }}" aria-label="{{ __('عنوان الخطوة :n', ['n' => $n + 1]) }}" data-step-title>
                    <input name="steps[items][{{ $n }}][title_en]" value="{{ $it['title_en'] }}" maxlength="40" class="input !py-1.5 text-sm" dir="ltr" placeholder="{{ $def ? __($def[1], [], 'en') : 'Step title' }}" aria-label="{{ __('عنوان الخطوة :n', ['n' => $n + 1]) }} ({{ __('بالإنجليزية') }})">
                    <input name="steps[items][{{ $n }}][text]" value="{{ $it['text'] }}" maxlength="140" class="input !py-1.5 text-sm" placeholder="{{ $def ? __($def[2]) : __('وصف قصير (اختياري)') }}" aria-label="{{ __('وصف الخطوة :n', ['n' => $n + 1]) }}">
                    <input name="steps[items][{{ $n }}][text_en]" value="{{ $it['text_en'] }}" maxlength="140" class="input !py-1.5 text-sm" dir="ltr" placeholder="{{ $def ? __($def[2], [], 'en') : 'Short description (optional)' }}" aria-label="{{ __('وصف الخطوة :n', ['n' => $n + 1]) }} ({{ __('بالإنجليزية') }})">
                </div>
            </li>
        @endfor
    </ol>
    <p class="mt-1 text-xs text-slate-500">{{ __('يظهر صف جديد بعد كتابة عنوان الخطوة الأخيرة. لحذف خطوة امسح عنوانها.') }}</p>

    <div class="mt-4 grid gap-4 sm:grid-cols-2">
        <div>
            <label class="label" for="stNote">{{ __('سطر بارز تحت العنوان (اختياري)') }}</label>
            <input id="stNote" name="steps[note]" value="{{ $st['note'] }}" maxlength="80" class="input" placeholder="{{ __('للتواصل: 0500000000') }}">
            <input name="steps[note_en]" value="{{ $st['note_en'] }}" maxlength="80" class="input mt-2" dir="ltr" placeholder="Contact: 0500000000" aria-label="{{ __('السطر البارز بالإنجليزية') }}">
        </div>
        <div class="space-y-4">
            <fieldset>
                <legend class="label">{{ __('شكل الخط الزمني') }}</legend>
                <div class="flex flex-wrap gap-2">@foreach ($L::STEP_LAYOUTS as $v => $l)<label class="chip"><input type="radio" name="steps[layout]" value="{{ $v }}" class="sr-only" @checked($st['layout'] === $v)>{{ __($l) }}</label>@endforeach</div>
            </fieldset>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="steps[numbers]" value="1" @checked($st['numbers'])> {{ __('إظهار رقم كل خطوة') }}</label>
        </div>
    </div>
</section>

<script>
    // صف فارغ واحد بعد آخر خطوة مكتوبة
    (() => {
        const rows = [...document.querySelectorAll('[data-step-row]')]; if (!rows.length) return;
        const draw = () => { let last = -1; rows.forEach((r, i) => { if (r.querySelector('[data-step-title]').value.trim()) last = i; }); rows.forEach((r, i) => r.hidden = i > last + 1 && !r.contains(document.activeElement)); };
        document.querySelector('[data-step-items]').addEventListener('input', draw);
        draw();
    })();
</script>
