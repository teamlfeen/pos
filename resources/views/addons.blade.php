{{-- قسم الإضافات: بطاقة لكل ميزة اختيارية مع مفتاح تفعيل، وبحث وتصفية بالتصنيف (من جهة المتصفح) --}}
<x-layouts.app :title="__('الإضافات')">
    <div class="mb-4 flex flex-wrap items-center gap-3">
        <div class="relative min-w-0 flex-1 basis-64">
            <svg class="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
            <input id="adQ" type="search" class="input !ps-9" value="{{ $q }}" placeholder="{{ __('ابحث عن إضافة: المتجر، الضمان، الرواتب…') }}" aria-label="{{ __('بحث في الإضافات') }}" autocomplete="off">
        </div>
        <div class="flex flex-wrap gap-1.5" id="adCats" role="tablist" aria-label="{{ __('التصنيف') }}">
            <button type="button" class="chip chip-on" data-cat="">{{ __('الكل') }}</button>
            <button type="button" class="chip" data-cat="on">{{ __('المفعّلة') }} <span class="tabular-nums opacity-70">{{ count($enabled) }}</span></button>
            @foreach (collect($addons)->pluck(2)->unique() as $c)<button type="button" class="chip" data-cat="{{ $c }}">{{ __($c) }}</button>@endforeach
        </div>
    </div>
    <p class="mb-4 text-sm text-slate-500">{{ __('الأساس يعمل دائمًا: نقطة البيع والفواتير والعملاء والأصناف والمخزون والمشتريات والصندوق والتقارير. فعّل ما تحتاجه من الإضافات لتظهر شاشاته في القائمة، وأوقف ما لا تستخدمه. الإيقاف لا يحذف البيانات.') }}</p>

    <div id="adGrid" class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
        @foreach ($addons as $key => [$name, $desc, $cat, $icon])
            @php
                $paid = \App\Support\Addons::isPaid($key);
                $asub = $paid ? \App\Support\Addons::subscription($est, $key) : null;
                $active = $asub?->isActive();
                $on = in_array($key, $enabled, true) && (! $paid || $active);
            @endphp
            <div class="card flex flex-col gap-3 !p-4" data-addon data-cat="{{ $cat }}" data-on="{{ $on ? 1 : 0 }}" data-hay="{{ __($name) }} {{ __($desc) }} {{ __($cat) }} {{ $name }} {{ $desc }}">
                <div class="flex items-start gap-3">
                    <span @class(['grid size-11 shrink-0 place-items-center rounded-xl', 'bg-brand-600 text-on-brand' => $on, 'bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400' => ! $on])>
                        <svg class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="{{ $icon }}"/></svg>
                    </span>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-2"><h3 class="font-bold">{{ __($name) }}</h3>@if ($on)<span class="badge badge-good">{{ __('مفعّلة') }}</span>@endif</div>
                        <div class="text-xs text-slate-500">{{ __($cat) }}</div>
                    </div>
                </div>
                <p class="flex-1 text-sm text-slate-600 dark:text-slate-300">{{ __($desc) }}</p>
                @if ($paid)
                    <div class="rounded-xl bg-slate-50 px-3 py-2 text-sm dark:bg-slate-800/60" data-addon-price>
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span>
                                @foreach (\App\Support\Addons::cycles($key) as $c)<bdi class="font-bold">{{ number_format(\App\Support\Addons::price($key, $c), 2) }}</bdi> <x-sar /> {{ $c === 'monthly' ? __('/ شهريًا') : __('/ سنويًا') }}@if (! $loop->last) · @endif @endforeach
                            </span>
                            @if ($active)<span class="badge badge-good">{{ __('مشترك حتى :date', ['date' => $asub->ends_at->timezone(config('app.display_timezone'))->format('Y-m-d')]) }}</span>@endif
                        </div>
                        @if ($active && $isOwner && $hasCard)
                            <form method="POST" action="{{ route('subscription.auto-renew') }}" class="mt-1 flex items-center justify-between gap-2 text-xs text-slate-500">@csrf @method('PUT')
                                <input type="hidden" name="addon" value="{{ $key }}"><input type="hidden" name="on" value="{{ $asub->auto_renew ? 0 : 1 }}">
                                <span>{{ $asub->auto_renew ? __('تتجدد تلقائيًا') : __('لا تتجدد تلقائيًا') }}@if ($asub->renew_error) — {{ $asub->renew_error }}@endif</span>
                                <button class="underline">{{ $asub->auto_renew ? __('إيقاف التجديد') : __('تشغيل التجديد') }}</button>
                            </form>
                        @endif
                    </div>
                @endif
                @if ($paid && ! $active)
                    <div class="flex justify-end">
                        @if ($isOwner && $methods)
                            <button type="button" class="btn btn-primary !py-1.5 text-sm" onclick="document.getElementById('dlg-addon-{{ $key }}').showModal()">{{ $asub ? __('تجديد الاشتراك') : __('اشترك') }}</button>
                        @elseif ($isOwner)
                            <span class="text-xs text-slate-500">{{ __('للاشتراك تواصل مع الدعم') }}@if (config('platform.support_phone')): <bdi dir="ltr">{{ config('platform.support_phone') }}</bdi>@endif</span>
                        @else
                            <span class="text-xs text-slate-500">{{ __('يشترك فيها مالك المنشأة.') }}</span>
                        @endif
                    </div>
                    @if ($isOwner && $methods)
                        <dialog id="dlg-addon-{{ $key }}" class="m-auto w-full max-w-md rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
                            <form method="POST" action="{{ route('subscription.pay') }}" class="p-6">
                                @csrf
                                <input type="hidden" name="purpose" value="addon"><input type="hidden" name="addon" value="{{ $key }}">
                                <div class="flex items-start justify-between gap-3">
                                    <h3 class="text-lg font-bold">{{ __('الاشتراك في «:name»', ['name' => __($name)]) }}</h3>
                                    <button type="button" class="grid size-8 place-items-center rounded-full text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button>
                                </div>
                                <div class="mt-4 space-y-2 text-sm">
                                    @foreach (\App\Support\Addons::cycles($key) as $c)
                                        <label class="flex items-center justify-between gap-2 rounded-xl border border-slate-200 px-3 py-2 dark:border-slate-800">
                                            <span class="flex items-center gap-2"><input type="radio" name="cycle" value="{{ $c }}" @checked($loop->first)> {{ __(\App\Models\AddonSubscription::CYCLES[$c]) }}</span>
                                            <span><bdi>{{ number_format(\App\Support\Addons::price($key, $c), 2) }}</bdi> <x-sar /></span>
                                        </label>
                                    @endforeach
                                </div>
                                @include('billing.partials.methods')
                                <button class="btn btn-primary mt-5 w-full">{{ __('ادفع الآن') }}</button>
                            </form>
                        </dialog>
                    @endif
                @endif
                @if ($canEdit && (! $paid || $active))
                    <form method="POST" action="{{ route('addons.update', $key) }}" class="flex justify-end">
                        @csrf @method('PUT')
                        <input type="hidden" name="on" value="{{ $on ? 0 : 1 }}">
                        <button @class(['btn !py-1.5 text-sm', 'btn-ghost' => $on, 'btn-primary' => ! $on])>{{ $on ? __('إيقاف') : __('تفعيل') }}</button>
                    </form>
                @endif
            </div>
        @endforeach
    </div>
    <div id="adNone" class="hidden py-16 text-center text-sm text-slate-500">{{ __('لا توجد إضافة بهذا الاسم.') }}</div>

    <script>
        (() => {
            const q = document.getElementById('adQ'), cards = [...document.querySelectorAll('[data-addon]')];
            const norm = (s) => String(s || '').toLowerCase().replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي').trim();
            let cat = '';
            const run = () => {
                const words = norm(q.value).split(/\s+/).filter(Boolean); let n = 0;
                cards.forEach((c) => {
                    const show = (!cat || (cat === 'on' ? c.dataset.on === '1' : c.dataset.cat === cat)) && words.every((w) => norm(c.dataset.hay).includes(w));
                    c.hidden = !show; n += show;
                });
                document.getElementById('adNone').classList.toggle('hidden', n > 0);
            };
            q.addEventListener('input', run);
            document.getElementById('adCats').addEventListener('click', (e) => {
                const b = e.target.closest('[data-cat]'); if (!b) return;
                cat = b.dataset.cat; document.querySelectorAll('#adCats [data-cat]').forEach((x) => x.classList.toggle('chip-on', x === b)); run();
            });
            run();
        })();
    </script>
</x-layouts.app>
