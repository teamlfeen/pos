@php
    $ai = $req->setup_method === 'ai';
    $mode = old('business_mode', $suggestion['mode'] ?? $req->business_mode);
    $kind = old('business_kind', $suggestion['kind'] ?? null);
    $site = old('site_type', $suggestion['site'] ?? 'store');
@endphp
<x-signup-shell step="setup" :req="$req" :heading="__('إعداد المتجر')" :subheading="$ai ? __('صف نشاطك ونقترح الإعداد المناسب، ثم راجعه وأكمل.') : __('اختر نوع نشاطك وطريقة عملك، ثم أكمل لتجهيز متجرك.')">
    <form method="POST" action="{{ route('signup.complete') }}" class="grid gap-x-4 gap-y-6 sm:grid-cols-2" novalidate data-signup-setup>
        @csrf
        @if ($errors->any())
            <div class="rounded-xl border border-red-300 bg-red-50 p-3 text-sm text-red-700 sm:col-span-2 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300" role="alert">{{ $errors->first() }}</div>
        @endif

        @if ($ai)
            {{-- الإعداد بالذكاء الاصطناعي: الوصف يقترح الفئة والنشاط ونوع الفرع، والمالك يراجع قبل الإكمال --}}
            <div class="rounded-2xl border border-slate-200 p-4 sm:col-span-2 dark:border-slate-700" data-ai-box>
                <label class="label" for="description">{{ __('صف نشاطك بجملة أو جملتين') }}</label>
                <textarea id="description" name="description" rows="3" maxlength="500" class="input" placeholder="{{ __('مثال: محل خياطة ثياب رجالية في الرياض، وأبيع أقمشة أيضًا') }}">{{ old('description', $req->description) }}</textarea>
                <div class="mt-3 flex flex-wrap items-center gap-3">
                    <button type="button" class="btn btn-primary" data-ai-suggest data-url="{{ route('signup.suggest') }}">{{ __('اقترح الإعداد') }}</button>
                    <p class="text-sm text-slate-500" data-ai-result aria-live="polite">
                        @if ($suggestion){{ $suggestion['matched'] ? __('اقترحنا الإعداد من وصفك، فراجعه.') : __('لم نتعرف على النشاط من الوصف، فاختره من القائمة.') }}@endif
                    </p>
                </div>
                <div class="mt-3 flex flex-wrap gap-2" data-ai-kinds>
                    @foreach ($suggestion['kinds'] ?? [] as $k)
                        <button type="button" class="badge cursor-pointer" data-pick-kind="{{ $k['kind'] }}" data-pick-mode="{{ $k['mode'] }}">{{ $k['label'] }}</button>
                    @endforeach
                </div>
            </div>
        @endif

        <fieldset class="sm:col-span-2" data-business-mode>
            <legend class="label">{{ __('فئة النشاط') }}</legend>
            <div class="grid gap-2 sm:grid-cols-2">
                @foreach ([
                    'retail' => ['التجزئة', 'بقالة، سوبر ماركت، قطع غيار، إلكترونيات، ملابس…', 'M3 9l1.5-5h15L21 9M3 9h18M3 9a3 3 0 006 0 3 3 0 006 0 3 3 0 006 0M5 12v8h14v-8M10 20v-5h4v5'],
                    'restaurant' => ['المطاعم والمقاهي', 'مطعم، مقهى، مخبز… بالطاولات والمطبخ والسفري والتوصيل.', 'M7 3v8a2 2 0 002 2v8M5 3v5a2 2 0 002 2M9 3v5a2 2 0 01-2 2M17 21V3c-2 0-4 2-4 6v5h4'],
                ] as $m => [$name, $desc, $icon])
                    <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-slate-200 p-3 has-[:checked]:border-slate-900 has-[:checked]:ring-1 has-[:checked]:ring-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white dark:has-[:checked]:ring-white">
                        <input type="radio" name="business_mode" value="{{ $m }}" class="mt-1" @checked($mode === $m)>
                        <svg class="mt-0.5 size-6 shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $icon }}"/></svg>
                        <span class="min-w-0"><span class="block font-bold">{{ __($name) }}</span><span class="mt-0.5 block text-xs text-slate-500">{{ __($desc) }}</span></span>
                    </label>
                @endforeach
            </div>
            @error('business_mode')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
            <div class="mt-3"><label class="label">{{ __('النشاط') }}</label>
                @include('partials.business-kind', ['mode' => $mode, 'kind' => $kind])
                @error('business_kind')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror</div>
        </fieldset>

        <fieldset class="sm:col-span-2">
            <legend class="label">{{ __('طريقة العمل') }}</legend>
            <div class="grid gap-2 sm:grid-cols-2">
                @foreach ([
                    'store' => ['فرع بمحل', 'محل أو معرض يزوره العملاء، ويبيع من نقطة البيع ويمكنه البيع إلكترونيًا أيضًا.', 'M3 21h18M5 21V8l7-5 7 5v13M9 21v-6h6v6'],
                    'cloud' => ['متجر سحابي', 'بلا محل: تبيع إلكترونيًا أو منتجات رقمية، وتظهر فواتيرك بعنوان المنشأة.', 'M7 18a4 4 0 01-.5-7.97A6 6 0 0118 9a4.5 4.5 0 01-1 9H7z'],
                ] as $value => [$name, $desc, $icon])
                    <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-slate-200 p-3 has-[:checked]:border-slate-900 has-[:checked]:ring-1 has-[:checked]:ring-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white dark:has-[:checked]:ring-white">
                        <input type="radio" name="site_type" value="{{ $value }}" class="mt-1" @checked($site === $value)>
                        <svg class="mt-0.5 size-6 shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $icon }}"/></svg>
                        <span class="min-w-0"><span class="block font-bold">{{ __($name) }}</span><span class="mt-0.5 block text-xs text-slate-500">{{ __($desc) }}</span></span>
                    </label>
                @endforeach
            </div>
            @error('site_type')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
        </fieldset>

        @if ($plans->count() === 1 && $plan)
            <input type="hidden" name="plan" value="{{ $plan->code }}">
            <div class="sm:col-span-2" data-single-plan>
                <span class="label">{{ __('الاشتراك') }}</span>
                <div @class(['grid gap-2', 'sm:grid-cols-3' => count($plan->cycles()) === 3, 'sm:grid-cols-2' => count($plan->cycles()) === 2])>
                    @foreach ($plan->cycles() as $c)
                        <label class="relative flex cursor-pointer flex-col rounded-xl border border-slate-200 p-3 has-[:checked]:border-slate-900 has-[:checked]:ring-1 has-[:checked]:ring-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white dark:has-[:checked]:ring-white" data-cycle-card="{{ $c }}">
                            <span class="flex items-center gap-2 font-bold"><input type="radio" name="cycle" value="{{ $c }}" @checked(old('cycle', $cycle) === $c)> {{ __(\App\Models\Subscription::CYCLES[$c]) }}</span>
                            <span class="mt-1 text-sm"><bdi class="font-bold">{{ number_format($plan->perMonth($c), $plan->perMonth($c) == floor($plan->perMonth($c)) ? 0 : 2) }}</bdi> <x-sar /> {{ __('/ شهريًا') }}</span>
                            <span class="mt-0.5 text-xs text-slate-500">@if ($c === 'monthly'){{ __('يُدفع كل شهر') }}@else<bdi>{{ number_format($plan->price($c)) }}</bdi> <x-sar /> {{ $c === 'yearly' ? __('كل سنة') : __('كل سنتين') }}@endif</span>
                            @if ($plan->savingPct($c) > 0)<span class="absolute end-2 top-2 badge">{{ __('وفّر :pct%', ['pct' => $plan->savingPct($c)]) }}</span>@endif
                        </label>
                    @endforeach
                </div>
                @error('cycle')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                <p class="mt-2 text-xs text-slate-500">{{ app(\App\Payments\HyperPay::class)->enabled() ? __('متجرك جاهز فور التسجيل، وتكمل الدفع خلال :days أيام بمدى أو بطاقة ائتمانية أو Apple Pay أو بالتحويل البنكي. الأسعار لا تشمل ضريبة القيمة المضافة.', ['days' => $paymentDays]) : __('متجرك جاهز فور التسجيل، وتكمل الدفع بالتحويل البنكي خلال :days أيام. الأسعار لا تشمل ضريبة القيمة المضافة.', ['days' => $paymentDays]) }}</p>
            </div>
        @else
            <div class="sm:col-span-2">
                <span class="label">{{ __('الباقة') }}</span>
                <div @class(['grid gap-2', 'sm:grid-cols-3' => $plans->count() >= 3, 'sm:grid-cols-2' => $plans->count() < 3])>
                    @foreach ($plans as $p)
                        <label class="flex cursor-pointer flex-col rounded-xl border border-slate-200 p-3 has-[:checked]:border-slate-900 has-[:checked]:ring-1 has-[:checked]:ring-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white dark:has-[:checked]:ring-white">
                            <span class="flex items-center gap-2 font-bold"><input type="radio" name="plan" value="{{ $p->code }}" @checked(old('plan', $plan?->code) === $p->code)> {{ $p->label('name') }}</span>
                            <span class="mt-1 text-xs text-slate-500"><bdi>{{ number_format($p->price_monthly) }}</bdi> <x-sar /> {{ __('شهريًا') }}</span>
                        </label>
                    @endforeach
                </div>
            </div>
            <div class="sm:col-span-2">
                <span class="label">{{ __('دورة الدفع') }}</span>
                <div class="flex gap-4 text-sm">
                    @foreach (['monthly' => 'شهري', 'yearly' => 'سنوي', 'biennial' => 'سنتان'] as $c => $label)
                        <label class="flex items-center gap-2"><input type="radio" name="cycle" value="{{ $c }}" @checked(old('cycle', $cycle) === $c)> {{ __($label) }}</label>
                    @endforeach
                </div>
            </div>
        @endif

        <div class="flex flex-col-reverse gap-3 sm:col-span-2 sm:flex-row sm:items-center sm:justify-between">
            <a href="{{ route('signup.method') }}" class="text-center text-sm text-slate-500 underline underline-offset-4">{{ __('تغيير طريقة الإعداد') }}</a>
            <button class="btn btn-primary w-full py-3 sm:w-auto sm:px-10">{{ __('إنشاء المتجر') }}</button>
        </div>
    </form>
    @if ($ai)
    <script>
        (() => {
            const form = document.querySelector('[data-signup-setup]'), btn = form.querySelector('[data-ai-suggest]'), out = form.querySelector('[data-ai-result]'), chips = form.querySelector('[data-ai-kinds]');
            const t = {{ \Illuminate\Support\Js::from(['wait' => __('نحلل الوصف…'), 'ok' => __('اقترحنا الإعداد من وصفك، فراجعه.'), 'none' => __('لم نتعرف على النشاط من الوصف، فاختره من القائمة.'), 'fail' => __('تعذر الاقتراح — اختر الإعداد يدويًا.')]) }};
            const esc = (s) => String(s).replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);
            const pick = (mode, kind) => {
                const radio = form.querySelector(`[name="business_mode"][value="${mode}"]`);
                if (radio) { radio.checked = true; radio.dispatchEvent(new Event('change', { bubbles: true })); }
                const sel = form.querySelector('[data-business-kind]');
                if (sel && kind) { sel.value = kind; sel.dispatchEvent(new Event('change', { bubbles: true })); }
            };
            chips.addEventListener('click', (e) => { const b = e.target.closest('[data-pick-kind]'); if (b) pick(b.dataset.pickMode, b.dataset.pickKind); });
            btn.addEventListener('click', async () => {
                const text = form.querySelector('[name="description"]').value.trim();
                if (text.length < 3) { form.querySelector('[name="description"]').focus(); return; }
                btn.disabled = true; out.textContent = t.wait;
                try {
                    const res = await fetch(btn.dataset.url, { method: 'POST', headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': form.querySelector('[name=_token]').value }, body: JSON.stringify({ description: text }) });
                    if (!res.ok) throw new Error();
                    const s = await res.json();
                    pick(s.mode, s.kind);
                    const site = form.querySelector(`[name="site_type"][value="${s.site}"]`); if (site) site.checked = true;
                    chips.innerHTML = s.kinds.map((k) => `<button type="button" class="badge cursor-pointer" data-pick-kind="${esc(k.kind)}" data-pick-mode="${esc(k.mode)}">${esc(k.label)}</button>`).join('');
                    out.textContent = s.matched ? t.ok : t.none;
                } catch { out.textContent = t.fail; }
                btn.disabled = false;
            });
        })();
    </script>
    @endif
</x-signup-shell>
