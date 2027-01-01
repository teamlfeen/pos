{{-- إعدادات أوراق أمر الشغل (TAS-3145): الأقسام الظاهرة، ونص الرأس والتذييل والشروط بالعربية والإنجليزية، والورق واللون واللغة، مع معاينة حية على آخر أمر --}}
@php use App\Support\WorkOrderPrint as WP; @endphp
<x-layouts.app :title="__('أوراق أمر الشغل')">
    <x-slot:actions><a href="{{ route('work-orders.index') }}" class="btn btn-ghost">{{ __('أوامر الشغل') }}</a></x-slot:actions>

    <div class="grid gap-4 lg:grid-cols-[minmax(0,26rem)_minmax(0,1fr)]">
        <form method="POST" action="{{ route('work-orders.print-settings.save') }}" class="card space-y-5" data-wo-print>
            @csrf @method('PUT')
            <p class="text-sm text-slate-500">{{ __('تُطبع الأوراق بشعار المنشأة واسمها، أو بشعار الفرع إن كانت له هوية خاصة. الشعار يُغيَّر من إعدادات المنشأة.') }}</p>

            <section class="space-y-2">
                <div class="font-bold">{{ __('الأقسام الظاهرة') }}</div>
                <div class="grid gap-1.5 sm:grid-cols-2">
                    @foreach (WP::SECTIONS as $k => $l)
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="sections[{{ $k }}]" value="1" @checked($s['sections'][$k])> {{ __($l) }}</label>
                    @endforeach
                </div>
            </section>

            <section class="grid gap-3 sm:grid-cols-2">
                <div><label class="label" for="wp-paper">{{ __('حجم الورق') }}</label><select id="wp-paper" name="paper" class="input">@foreach (WP::PAPERS as $k => $l)<option value="{{ $k }}" @selected($s['paper'] === $k)>{{ __($l) }}</option>@endforeach</select>
                    <p class="mt-1 text-xs text-slate-500">{{ __('ورقة الموافقة تُطبع على A4 إذا اخترت الحراري.') }}</p></div>
                <div><label class="label" for="wp-lang">{{ __('لغة الأوراق') }}</label><select id="wp-lang" name="lang" class="input">@foreach (WP::LANGS as $k => $l)<option value="{{ $k }}" @selected($s['lang'] === $k)>{{ __($l) }}</option>@endforeach</select></div>
                <div class="sm:col-span-2"><span class="label">{{ __('لون الهوية') }}</span>
                    <div class="flex items-center gap-3">
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" data-wp-own @checked($s['color'])> {{ __('لون خاص بالأوراق') }}</label>
                        <input type="color" name="color" value="{{ $s['color'] ?? $defaultColor }}" @disabled(! $s['color']) class="h-9 w-14 cursor-pointer rounded border border-slate-200 disabled:opacity-40 dark:border-slate-700" aria-label="{{ __('لون الهوية') }}">
                    </div>
                    <p class="mt-1 text-xs text-slate-500">{{ __('بدونه يُستعمل لون هوية الفرع أو اللون الأساسي لمظهر المنشأة.') }}</p></div>
            </section>

            <section class="grid gap-3 sm:grid-cols-2">
                <div><label class="label" for="wp-header">{{ __('نص الرأس') }}</label><textarea id="wp-header" name="header" rows="2" class="input" maxlength="{{ WP::TEXT_MAX }}" placeholder="{{ __('مثل: العنوان، والسجل التجاري، والهاتف') }}">{{ $s['header'] }}</textarea></div>
                <div><label class="label" for="wp-header-en">{{ __('نص الرأس بالإنجليزية') }}</label><textarea id="wp-header-en" name="header_en" rows="2" class="input" dir="ltr" maxlength="{{ WP::TEXT_MAX }}">{{ $s['header_en'] }}</textarea></div>
                <div><label class="label" for="wp-footer">{{ __('نص التذييل') }}</label><textarea id="wp-footer" name="footer" rows="2" class="input" maxlength="{{ WP::TEXT_MAX }}" placeholder="{{ __('مثل: ساعات العمل، أو رسالة شكر') }}">{{ $s['footer'] }}</textarea></div>
                <div><label class="label" for="wp-footer-en">{{ __('نص التذييل بالإنجليزية') }}</label><textarea id="wp-footer-en" name="footer_en" rows="2" class="input" dir="ltr" maxlength="{{ WP::TEXT_MAX }}">{{ $s['footer_en'] }}</textarea></div>
            </section>

            <section class="space-y-3">
                <div><label class="label" for="wp-terms">{{ __('شروط المركز') }}</label><textarea id="wp-terms" name="terms" rows="6" class="input" maxlength="5000">{{ implode("\n", \App\Models\WorkOrder::terms(auth()->user()->establishment)) }}</textarea>
                    <p class="mt-1 text-xs text-slate-500">{{ __('كل سطر بند.') }}</p></div>
                <div><label class="label" for="wp-terms-en">{{ __('الشروط بالإنجليزية') }}</label><textarea id="wp-terms-en" name="terms_en" rows="4" class="input" dir="ltr" maxlength="5000">{{ implode("\n", $s['terms_en']) }}</textarea>
                    <p class="mt-1 text-xs text-slate-500">{{ __('تُطبع عندما تكون لغة الأوراق الإنجليزية.') }}</p></div>
            </section>

            <div class="flex justify-end"><button class="btn btn-primary">{{ __('حفظ') }}</button></div>
        </form>

        <div class="min-w-0">
            <div class="sticky top-0 space-y-2">
                @if ($sample)
                    <div class="flex flex-wrap items-center gap-1.5" role="tablist">
                        @foreach (WP::SHEETS as $k => $l)<button type="button" @class(['chip', 'chip-on' => $loop->first]) role="tab" data-wp-sheet="{{ $k }}" data-url="{{ route('work-orders.'.$k, $sample) }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}">{{ __($l) }}</button>@endforeach
                        <span class="ms-auto text-xs text-slate-500">{{ __('معاينة حية على الأمر :number (لا تُحفظ)', ['number' => $sample->number]) }}</span>
                    </div>
                    <iframe data-wp-frame title="{{ __('معاينة') }}" class="h-[75vh] w-full rounded-xl border border-slate-200 bg-zinc-200 dark:border-slate-700"></iframe>
                @else
                    <div class="card text-center text-sm text-slate-500">{{ __('أضف أول أمر شغل لتظهر المعاينة الحية هنا.') }}</div>
                @endif
            </div>
        </div>
    </div>

    <script>
        (() => {
            const form = document.querySelector('[data-wo-print]'), frame = document.querySelector('[data-wp-frame]');
            const color = form.elements.color, own = form.querySelector('[data-wp-own]');
            own.addEventListener('change', () => { color.disabled = !own.checked; refresh(); });
            if (!frame) return;
            let sheet = document.querySelector('[data-wp-sheet]'), timer = null;
            function refresh() {
                clearTimeout(timer);
                timer = setTimeout(() => {
                    const q = new URLSearchParams();
                    form.querySelectorAll('input[name^="sections["]').forEach((i) => { if (i.checked) q.set(`preview[${i.name.replace('[', '][')}`, 1); });
                    q.set('preview[sections][_]', 0);
                    ['paper', 'lang', 'header', 'header_en', 'footer', 'footer_en', 'terms', 'terms_en'].forEach((k) => q.set(`preview[${k}]`, form.elements[k].value));
                    if (!color.disabled) q.set('preview[color]', color.value);
                    frame.src = sheet.dataset.url + '?' + q.toString();
                }, 250);
            }
            document.querySelectorAll('[data-wp-sheet]').forEach((b) => b.addEventListener('click', () => {
                sheet = b;
                document.querySelectorAll('[data-wp-sheet]').forEach((x) => { x.setAttribute('aria-selected', x === b ? 'true' : 'false'); x.classList.toggle('chip-on', x === b); });
                refresh();
            }));
            form.addEventListener('input', refresh);
            form.addEventListener('change', refresh);
            refresh();
        })();
    </script>
</x-layouts.app>
