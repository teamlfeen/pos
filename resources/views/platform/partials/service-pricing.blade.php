{{-- الأسعار حسب الخدمة (TAS-3498): ثلاث خدمات يختار منها التاجر، بسعرها الشهري والسنوي وما تشمله، وخصم الجمع والفروع --}}
@php
    $sp = \App\Platform\ServicePricing::settings();
    $num = fn ($v) => number_format((float) $v, fmod((float) $v, 1) ? 2 : 0);
    $pct = fn ($v) => rtrim(rtrim(number_format((float) $v, 1), '0'), '.');
    $tiers = collect($sp['branch_tiers']);
@endphp
<h2 class="text-center text-2xl font-extrabold sm:text-3xl">{{ __('ادفع فقط مقابل ما تحتاجه') }}</h2>
<p class="mx-auto mt-2 max-w-2xl text-center text-slate-500">{{ __('اختر الخدمات التي يحتاجها نشاطك: نقطة البيع لكل فرع، أو المتجر الإلكتروني، أو المنيو الإلكتروني. جرّب مجانًا :days، وإن لم يعجبك النظام خلال شهر من أول دفعة استرد كامل ما دفعته.', ['days' => $trialText]) }}</p>
<div class="mt-6 flex justify-center">
    <div class="inline-flex rounded-full border border-slate-200 p-1 text-sm dark:border-slate-700" role="tablist" data-svc-cycle>
        <button type="button" data-cycle="yearly" class="rounded-full px-4 py-1.5 font-medium" aria-pressed="true">{{ __('سنوي') }}</button>
        <button type="button" data-cycle="monthly" class="rounded-full px-4 py-1.5 font-medium" aria-pressed="false">{{ __('شهري') }}</button>
    </div>
</div>
<div class="mt-10 grid gap-5 lg:grid-cols-3" data-home-services>
    @foreach ($homeServices as $svc)
        <div class="flex flex-col rounded-2xl border border-slate-200 p-6 dark:border-slate-800" data-service="{{ $svc->key }}">
            <h3 class="text-lg font-bold">{{ $svc->label() }}</h3>
            <p class="mt-1 text-sm text-slate-500">{{ $svc->label('description') }}</p>
            @foreach (['yearly' => __('سنويًا'), 'monthly' => __('شهريًا')] as $c => $per)
                <div @class(['mt-5', 'hidden' => $c !== 'yearly']) data-price="{{ $c }}">
                    <div class="flex items-baseline gap-1"><span class="text-4xl font-extrabold"><bdi>{{ $num($svc->price($c)) }}</bdi></span> <x-sar /> <span class="text-slate-500">{{ $per }}</span></div>
                    <p class="mt-1 text-xs text-slate-500">
                        @if ($svc->perBranch() && $svc->branchPrice($c) == $svc->price($c))
                            {{ __('لكل فرع') }}
                        @elseif ($svc->perBranch())
                            {{ __('لفرع واحد، وكل فرع إضافي :amount ريال', ['amount' => $num($svc->branchPrice($c))]) }}
                        @else
                            {{ __('للمنشأة كلها') }}
                        @endif
                    </p>
                </div>
            @endforeach
            <ul class="mt-5 flex-1 space-y-2 text-sm">
                @if ($svc->registers_included || $svc->users_included)
                    <li class="flex gap-2"><span aria-hidden="true">✓</span>{{ __(':r صناديق و:u مستخدمين', ['r' => $svc->registers_included, 'u' => $svc->users_included]) }}{{ $svc->perBranch() ? ' '.__('لكل فرع') : '' }}</li>
                @endif
                @if ($svc->products_included)<li class="flex gap-2"><span aria-hidden="true">✓</span>{{ __(':n منتج', ['n' => number_format($svc->products_included)]) }}</li>@endif
            </ul>
            <a href="{{ $to('signup') }}" class="btn btn-ghost mt-6 w-full border border-slate-300 dark:border-slate-700">{{ __('ابدأ تجربتك المجانية') }}</a>
        </div>
    @endforeach
</div>
<div class="mx-auto mt-6 grid max-w-4xl gap-3 text-sm sm:grid-cols-3" data-pricing-notes>
    <div class="rounded-xl bg-slate-100 p-3 dark:bg-slate-800/70"><b>{{ __('خصم الجمع') }}</b><br>{{ __('خدمتان :two%، وثلاث :three%.', ['two' => $pct(\App\Platform\ServicePricing::bundlePct(2)), 'three' => $pct(\App\Platform\ServicePricing::bundlePct(3))]) }}</div>
    <div class="rounded-xl bg-slate-100 p-3 dark:bg-slate-800/70"><b>{{ __('خصم الفروع') }}</b><br>{{ $tiers->isEmpty() ? __('سعر واحد لكل فرع.') : $tiers->map(fn ($t) => __('من الفرع :n خصم :pct%', ['n' => $t['from'], 'pct' => $pct($t['pct'])]))->implode(app()->isLocale('ar') ? '، ' : ', ').'.' }}</div>
    <div class="rounded-xl bg-slate-100 p-3 dark:bg-slate-800/70"><b>{{ __('لا يتوقف عملك عند الحد') }}</b><br>{{ __('صندوق إضافي :reg ريال سنويًا، وكل :pack مستخدمين :users ريال سنويًا، تُضاف تلقائيًا إلى فاتورتك القادمة.', ['reg' => $num($sp['register']['yearly']), 'pack' => $sp['users']['pack'], 'users' => $num($sp['users']['yearly'])]) }}</div>
</div>
<div class="mx-auto mt-4 flex max-w-4xl items-start gap-3 rounded-xl border border-slate-200 p-3 text-sm dark:border-slate-800" data-guarantee>
    <svg class="mt-0.5 size-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 3l8 4v5c0 5-3.5 8-8 9-4.5-1-8-4-8-9V7z"/><path d="M9 12l2 2 4-4"/></svg>
    <span><b>{{ __('ضمان استرداد كامل لمدة شهر.') }}</b> {{ __('ألغِ في أي وقت، واسترد كامل ما دفعته إن ألغيت خلال شهر من أول دفعة.') }} <a href="{{ $to('terms') }}#refund" class="underline">{{ __('الشروط والأحكام') }}</a></span>
</div>
<script>
    (() => {
        const sw = document.querySelector('[data-svc-cycle]');
        const pick = (c) => {
            sw.querySelectorAll('[data-cycle]').forEach(b => { const on = b.dataset.cycle === c; b.setAttribute('aria-pressed', on); b.classList.toggle('bg-slate-900', on); b.classList.toggle('text-white', on); b.classList.toggle('dark:bg-white', on); b.classList.toggle('dark:text-slate-900', on); });
            document.querySelectorAll('[data-home-services] [data-price]').forEach(el => el.classList.toggle('hidden', el.dataset.price !== c));
        };
        sw.addEventListener('click', (e) => { const b = e.target.closest('[data-cycle]'); if (b) pick(b.dataset.cycle); });
        pick('yearly');
    })();
</script>
