{{-- السعر الأساسي الموحد (TAS-3635): سعر واحد لكل الأنشطة يشمل كل الخدمات لفرع واحد، والفرق في الفروع والصناديق والمستخدمين والإضافات --}}
@php
    $sp = \App\Platform\ServicePricing::settings();
    $u = $sp['unified'];
    $num = fn ($v) => number_format((float) $v, fmod((float) $v, 1) ? (fmod((float) $v * 10, 1) ? 2 : 1) : 0);
    $pct = fn ($v) => rtrim(rtrim(number_format((float) $v, 1), '0'), '.');
    $tiers = collect($sp['branch_tiers']);
    $perMonth = $u['yearly'] / 12;
    $saving = $u['monthly'] > 0 ? (int) round((1 - $perMonth / $u['monthly']) * 100) : 0;
    $addons = \App\Platform\ServicePricing::paidAddons();
    $sep = app()->isLocale('ar') ? '، ' : ', ';
@endphp
<h2 class="text-center text-2xl font-extrabold sm:text-3xl">{{ __('سعر واحد لكل الأنشطة') }}</h2>
<p class="mx-auto mt-2 max-w-2xl text-center text-slate-500">{{ __('كل الخدمات في اشتراك واحد، أيًّا كان نشاطك. وتدفع زيادة فقط حين يكبر عملك: فرع أو صندوق أو مستخدمون أو إضافة تحتاجها. جرّب مجانًا :days، وإن لم يعجبك النظام خلال شهر من أول دفعة استرد كامل ما دفعته.', ['days' => $trialText]) }}</p>
<div class="mt-6 flex justify-center">
    <div class="inline-flex rounded-full border border-slate-200 p-1 text-sm dark:border-slate-700" role="tablist" data-svc-cycle>
        <button type="button" data-cycle="yearly" class="rounded-full px-4 py-1.5 font-medium" aria-pressed="true">{{ __('سنوي') }}@if ($saving > 0) <span class="text-xs opacity-70"><bdi dir="ltr">−{{ $saving }}%</bdi></span>@endif</button>
        <button type="button" data-cycle="monthly" class="rounded-full px-4 py-1.5 font-medium" aria-pressed="false">{{ __('شهري') }}</button>
    </div>
</div>
<div class="mx-auto mt-10 grid max-w-5xl gap-5 lg:grid-cols-5" data-unified-pricing>
    <div class="flex flex-col rounded-2xl border-2 border-slate-900 p-6 lg:col-span-3 dark:border-white" data-base-card>
        <h3 class="text-lg font-bold">{{ __('الاشتراك الأساسي') }}</h3>
        <p class="mt-1 text-sm text-slate-500">{{ __('السعر نفسه للمطعم والمقهى والبقالة والمتجر وكل نشاط.') }}</p>
        <div class="mt-5" data-price="yearly">
            <div class="flex flex-wrap items-baseline gap-x-2 gap-y-1">
                @if ($saving > 0)<s class="text-xl text-slate-400" data-was><bdi>{{ $num($u['monthly']) }}</bdi></s>@endif
                <span class="text-5xl font-extrabold"><bdi>{{ $num($perMonth) }}</bdi></span> <x-sar /> <span class="text-slate-500">{{ __('شهريًا') }}</span>
            </div>
            <p class="mt-2 text-sm font-semibold" data-was-now>{{ __('كان :was وصار :now', ['was' => $num($u['monthly']), 'now' => $num($perMonth)]) }}</p>
            <p class="mt-1 text-sm text-slate-500">{{ __(':first ريال للسنة الأولى، ثم :renewal ريال لكل تجديد سنوي (:month ريال شهريًا).', ['first' => $num($u['yearly']), 'renewal' => $num($u['renewal']), 'month' => $num($u['renewal'] / 12)]) }}</p>
        </div>
        <div class="mt-5 hidden" data-price="monthly">
            <div class="flex items-baseline gap-1"><span class="text-5xl font-extrabold"><bdi>{{ $num($u['monthly']) }}</bdi></span> <x-sar /> <span class="text-slate-500">{{ __('شهريًا') }}</span></div>
            <p class="mt-2 text-sm text-slate-500">{{ __('ادفع شهرًا بشهر وألغِ متى شئت. وبالاشتراك السنوي يصير الشهر :now ريال.', ['now' => $num($perMonth)]) }}</p>
        </div>
        <ul class="mt-5 flex-1 space-y-2 text-sm">
            @if ($homeServices->isNotEmpty())<li class="flex gap-2"><span aria-hidden="true">✓</span>{{ __('قناة بيع تختارها: :list', ['list' => $homeServices->map(fn ($s) => $s->label())->implode(__(' أو '))]) }}</li>@endif
            <li class="flex gap-2"><span aria-hidden="true">✓</span>{{ __('فرع واحد فيه :registers و:users', ['registers' => trans_choice(\App\Models\CoreService::REGISTERS, $u['registers'], ['count' => $u['registers']]), 'users' => trans_choice(\App\Models\CoreService::USERS, $u['users'], ['count' => $u['users']])]) }}</li>
            <li class="flex gap-2"><span aria-hidden="true">✓</span>{{ __('الفواتير الضريبية، والمخزون، والتقارير') }}</li>
            <li class="flex gap-2"><span aria-hidden="true">✓</span>{{ __('الطلبات الإلكترونية بلا حد') }}</li>
        </ul>
        <a href="{{ $to('signup') }}" class="btn btn-primary mt-6 w-full">{{ __('ابدأ تجربتك المجانية') }}</a>
    </div>
    <div class="grid content-start gap-4 lg:col-span-2">
        <div class="rounded-2xl border border-slate-200 p-5 dark:border-slate-800" data-limits>
            <h3 class="font-bold">{{ __('حين يكبر عملك') }}</h3>
            <dl class="mt-3 grid gap-2 text-sm">
                @foreach ([
                    // السعر بالقناة (TAS-3926): كل قناة بعد الأولى بالسعر الأساسي بخصم channel_pct%
                    [__('قناة بيع إضافية (خصم :pct%)', ['pct' => \App\Platform\ServicePricing::pctLabel($u['channel_pct'])]), $u['yearly'] * (1 - $u['channel_pct'] / 100), $u['monthly'] * (1 - $u['channel_pct'] / 100)],
                    [__('فرع إضافي'), $u['branch_yearly'], $u['branch_monthly']],
                    [__('صندوق إضافي'), $sp['register']['yearly'], $sp['register']['monthly']],
                    [__(':n مستخدمين إضافيين', ['n' => $sp['users']['pack']]), $sp['users']['yearly'], $sp['users']['monthly']],
                ] as [$label, $yearly, $monthly])
                    <div class="flex justify-between gap-3">
                        <dt>{{ $label }}</dt>
                        <dd class="text-end"><span data-price="yearly"><bdi>{{ $num($yearly) }}</bdi> {{ __('كل سنة') }}</span><span class="hidden" data-price="monthly"><bdi>{{ $num($monthly) }}</bdi> {{ __('كل شهر') }}</span></dd>
                    </div>
                @endforeach
            </dl>
            <p class="mt-3 text-sm" data-channel-example>{{ __('مثال: محل ومتجر إلكتروني معًا = :total ريال للسنة الأولى (:first للقناة الأولى، و:second للثانية).', ['total' => $num($u['yearly'] * (2 - $u['channel_pct'] / 100)), 'first' => $num($u['yearly']), 'second' => $num($u['yearly'] * (1 - $u['channel_pct'] / 100))]) }}</p>
            <p class="mt-3 text-xs text-slate-500">{{ __('لا يتوقف عملك عند الحد: ما تضيفه يُحسب تلقائيًا في فاتورتك القادمة بنسبة المدة المتبقية.') }}@if ($tiers->isNotEmpty()) {{ $tiers->map(fn ($t) => __('من الفرع :n خصم :pct%', ['n' => $t['from'], 'pct' => $pct($t['pct'])]))->implode($sep) }}.@endif</p>
        </div>
        @if ($addons->isNotEmpty())
            <div class="rounded-2xl border border-slate-200 p-5 dark:border-slate-800" data-paid-addons>
                <h3 class="font-bold">{{ __('إضافات حسب حاجتك') }}</h3>
                <dl class="mt-3 grid gap-2 text-sm">
                    @foreach ($addons as $a)
                        <div class="flex justify-between gap-3">
                            <dt>{{ __($a['name']) }}</dt>
                            <dd class="shrink-0 text-end">
                                <span data-price="yearly">{!! $a['yearly'] > 0 ? '<bdi>'.e($num($a['yearly'])).'</bdi> '.e(__('كل سنة')) : '<bdi>'.e($num($a['monthly'])).'</bdi> '.e(__('كل شهر')) !!}</span>
                                <span class="hidden" data-price="monthly">{!! $a['monthly'] > 0 ? '<bdi>'.e($num($a['monthly'])).'</bdi> '.e(__('كل شهر')) : '<bdi>'.e($num($a['yearly'])).'</bdi> '.e(__('كل سنة')) !!}</span>
                            </dd>
                        </div>
                    @endforeach
                </dl>
            </div>
        @endif
    </div>
</div>
<div class="mx-auto mt-4 flex max-w-5xl items-start gap-3 rounded-xl border border-slate-200 p-3 text-sm dark:border-slate-800" data-guarantee>
    <svg class="mt-0.5 size-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 3l8 4v5c0 5-3.5 8-8 9-4.5-1-8-4-8-9V7z"/><path d="M9 12l2 2 4-4"/></svg>
    <span><b>{{ __('ضمان استرداد كامل لمدة شهر.') }}</b> {{ __('ألغِ في أي وقت، واسترد كامل ما دفعته إن ألغيت خلال شهر من أول دفعة.') }} <a href="{{ $to('terms') }}#refund" data-peek="{{ $to('terms') }}#refund" class="underline">{{ __('الشروط والأحكام') }}</a></span>
</div>
<script>
    (() => {
        const sw = document.querySelector('[data-svc-cycle]');
        const pick = (c) => {
            sw.querySelectorAll('[data-cycle]').forEach(b => { const on = b.dataset.cycle === c; b.setAttribute('aria-pressed', on); b.classList.toggle('bg-slate-900', on); b.classList.toggle('text-white', on); b.classList.toggle('dark:bg-white', on); b.classList.toggle('dark:text-slate-900', on); });
            document.querySelectorAll('[data-unified-pricing] [data-price]').forEach(el => el.classList.toggle('hidden', el.dataset.price !== c));
        };
        sw.addEventListener('click', (e) => { const b = e.target.closest('[data-cycle]'); if (b) pick(b.dataset.cycle); });
        pick('yearly');
    })();
</script>
