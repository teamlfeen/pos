@php
    $f = fn ($v) => number_format((float) $v, 2);
    $delta = function ($cur, $prev) {
        if ($prev == 0) { return null; }
        return ($cur - $prev) / abs($prev) * 100;
    };
    $methodMax = max(1, $methods->max('in'));
    // ما يخص البيع من الصندوق (الورديات، والكاشير، وطلبات الفواتير) لا يظهر لمتجر إلكتروني وحده (TAS-3558)
    $dashEst = auth()->user()->establishment;
    $dashPos = ! $dashEst || in_array('pos', \App\Platform\PosControls::scopes($dashEst), true);
@endphp
<x-layouts.app :title="__('لوحة التحكم')">
    {{-- الفلاتر في سطر العنوان (ثابتة معه عند التمرير) --}}
    <x-slot:titleAside>@include('dashboard.switch', ['active' => null])</x-slot:titleAside>
    <x-slot:actions>
    <form method="GET" class="flex flex-wrap items-center gap-2">
        {{-- صف واحد: الفترة (باختصاراتها) والفرع، والتطبيق يعرض مباشرة --}}
        <x-date-range :from="$filters['from']" :to="$filters['to']" submit class="w-64" />
        {{-- المتجر الإلكتروني وحده بلا «فروع» (TAS-3921): لا فلتر لمتجر واحد، و«كل المتاجر» لأكثر --}}
        @if (! $storeOnly || $branches->count() > 1)
        <select name="branch_id" class="input w-52" onchange="this.form.submit()">
            <option value="">{{ $storeOnly ? __('كل المتاجر') : __('كل الفروع') }}</option>
            @foreach ($branches as $b)<option value="{{ $b->id }}" @selected($filters['branch_id'] == $b->id)>{{ $b->name }}</option>@endforeach
        </select>
        @endif
    </form>
    </x-slot:actions>


    {{-- «ابدأ هنا» (TAS-2976): خطوات الإعداد حتى تكتمل أو يخفيها المالك --}}
    @if ($onboarding)
        @php $ob = $onboarding['progress']; @endphp
        <section class="card mb-6" data-getting-started aria-labelledby="gs-title">
            <div class="flex flex-wrap items-center gap-3">
                <div class="w-full min-w-0 sm:w-auto sm:flex-1">
                    <h2 id="gs-title" class="text-lg font-bold">{{ __('ابدأ هنا') }}</h2>
                    <p class="text-sm text-slate-500">{{ __('أكمل إعداد منشأتك لتبدأ البيع: :done من :total خطوات مكتملة.', ['done' => $ob['done'], 'total' => $ob['total']]) }}</p>
                </div>
                <a href="{{ route('onboarding', $onboarding['next'] ?? null) }}" class="btn btn-primary">{{ $ob['done'] > 1 ? __('أكمل الإعداد') : __('ابدأ الإعداد') }}</a>
                <form method="POST" action="{{ route('onboarding.hide') }}">@csrf<button class="btn btn-ghost" title="{{ __('تعود إليها من «الإعدادات»') }}">{{ __('إخفاء') }}</button></form>
            </div>
            <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800" role="progressbar" aria-valuemin="0" aria-valuemax="{{ $ob['total'] }}" aria-valuenow="{{ $ob['done'] }}" aria-labelledby="gs-title">
                <div class="h-full rounded-full bg-slate-900 dark:bg-white" style="width: {{ $ob['percent'] }}%"></div>
            </div>
            <ol class="mt-4 grid gap-2 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-7">
                @foreach ($onboarding['steps'] as $k => $s)
                    <li>
                        <a href="{{ route('onboarding', $k) }}" @class(['flex h-full items-center gap-2 rounded-xl border px-3 py-2 text-sm transition hover:border-slate-400 dark:hover:border-slate-500', 'border-slate-200 dark:border-slate-700' => ! $s['done'], 'border-transparent bg-slate-50 text-slate-500 dark:bg-slate-800/60 dark:text-slate-400' => $s['done']])>
                            <span @class(['grid size-6 shrink-0 place-items-center rounded-full text-[11px] font-bold', 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => $s['done'], 'border border-dashed border-slate-400 text-slate-500' => ! $s['done']])>
                                @if ($s['done'])<svg class="size-3.5" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 12l5 5 9-10"/></svg><span class="sr-only">{{ __('مكتملة') }}</span>@else{{ $loop->iteration }}@endif
                            </span>
                            <span @class(['min-w-0 font-medium', 'line-through decoration-slate-400' => $s['done']])>{{ __($s['title']) }}</span>
                            @if ($s['skipped'])<span class="badge ms-auto shrink-0">{{ __('تخطيتها') }}</span>@endif
                        </a>
                    </li>
                @endforeach
            </ol>
        </section>
    @endif

    {{-- القنوات (TAS-3921): قسم لكل قناة بيع فعّلتها المنشأة بأرقامها الحية --}}
    @foreach ($channelCards as $channel => $cards)
        <section class="mb-6" aria-labelledby="dash-ch-{{ $channel }}" data-channel-cards="{{ $channel }}">
            <h2 id="dash-ch-{{ $channel }}" class="mb-3 font-bold">{{ __(\App\Services\ChannelCards::TITLES[$channel]) }}</h2>
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                @foreach ($cards as $c)
                    <x-stat :label="$c['label']" :value="$c['value']" :money="$c['money'] ?? false" :tone="$c['tone'] ?? null" :href="$c['href'] ?? null" :hint="$c['hint'] ?? null" />
                @endforeach
            </div>
        </section>
    @endforeach

    {{-- المؤشرات: كل بطاقة مقارنة بالفترة السابقة بنفس الطول --}}
    @php
        $prevLabel = $prevRange[0] === $prevRange[1] ? $prevRange[0] : $prevRange[0].' → '.$prevRange[1];
        $q = array_filter(['from' => $filters['from'], 'to' => $filters['to'], 'branch_id' => $filters['branch_id']]);
        $rep = fn ($key) => auth()->user()->can('reports') ? route('reports.show', [$key] + $q) : null;
        $cards = [
            ['صافي المبيعات', 'net', true, false, (filled($dashEst?->vat_number) || $current['vat'] > 0 ? __('شامل الضريبة · منها ضريبة :vat', ['vat' => $f($current['vat'])]) : null), 'cart', $rep('sales-summary')],
            ['عدد الفواتير', 'count', false, false, null, 'receipt', route('invoices.index', ['kind' => 'sale'] + $q)],
            ['متوسط الفاتورة', 'avg', true, false, null, 'chart', $rep('sales-by-hour')],
            ['مجمل الربح', 'gross', true, false, __('هامش :margin · قبل الضريبة', ['margin' => $current['margin'] !== null ? number_format($current['margin'], 1).'%' : '—']), 'trend', $rep('sales-by-product')],
            ['المرتجعات', 'returns', true, true, null, 'return', route('invoices.index', ['kind' => 'credit_note'] + $q)],
            ['المصروفات', 'expenses', true, true, $current['income'] ? __('دخل آخر :amount', ['amount' => $f($current['income'])]) : null, 'down', $rep('expenses')],
            ['صافي الربح', 'net_profit', true, false, __('مجمل الربح + الدخل الآخر − المصروفات'), 'wallet', auth()->user()->can('accounting') ? route('accounting.income', $q) : null],
        ];
    @endphp
    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ($cards as [$label, $key, $money, $inverse, $hint, $icon, $href])
            @php
                $value = $current[$key];
                $prev = $previous[$key];
                $d = $delta($value, $prev);
                $good = $d !== null && ($inverse ? $d <= 0 : $d >= 0);
                $tag = $href ? 'a' : 'div';
            @endphp
            <{{ $tag }} @if ($href) href="{{ $href }}" @endif class="kpi card group block !p-5 {{ $href ? 'transition hover:border-slate-400 dark:hover:border-slate-600' : '' }}" title="{{ __('الفترة السابقة :period: :value', ['period' => $prevLabel, 'value' => $money ? $f($prev) : $prev]) }}">
                <div class="flex items-center gap-3">
                    <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200"><x-icon :name="$icon" /></span>
                    <div class="flex-1 text-sm font-medium text-slate-500">{{ __($label) }}</div>
                    @if ($href)<span class="grid size-7 place-items-center rounded-full border border-slate-200 text-slate-400 transition group-hover:border-slate-400 group-hover:text-slate-900 dark:border-slate-700 dark:group-hover:text-white"><svg class="size-3.5 rtl:rotate-180" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg></span>@endif
                </div>
                <div @class(['mt-3 text-3xl font-bold tabular-nums tracking-tight', 'text-rose-600 dark:text-rose-400' => $value < 0])><bdi dir="ltr">{{ $money ? $f($value) : $value }}</bdi>@if ($money) <x-sar class="text-[0.7em] opacity-60" />@endif</div>
                <div class="mt-1 flex flex-wrap items-center gap-x-2 text-xs text-slate-500">
                    @if ($d !== null)
                        <span @class(['inline-flex items-center gap-0.5 rounded-md px-1.5 py-0.5 font-semibold tabular-nums', 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300' => $good, 'bg-rose-50 text-rose-700 dark:bg-rose-950 dark:text-rose-300' => ! $good])>{{ $d >= 0 ? '▲' : '▼' }} {{ number_format(abs($d), 1) }}%</span>
                        <span class="tabular-nums">{{ __('السابق') }} <bdi dir="ltr">{{ $money ? $f($prev) : $prev }}</bdi></span>
                    @else
                        <span>{{ $value == 0 ? __('لا حركة في الفترتين') : __('جديد — لا شيء في الفترة السابقة') }}</span>
                    @endif
                </div>
                @if ($hint)<div class="mt-1 text-[11px] text-slate-400">{{ $hint }}</div>@endif
            </{{ $tag }}>
        @endforeach
        @php $sv = auth()->user()->can('reports') ? route('reports.show', ['stock-valuation']) : null; @endphp
        <{{ $sv ? 'a' : 'div' }} @if ($sv) href="{{ $sv }}" @endif class="kpi card group block !p-5 transition hover:border-slate-400 dark:hover:border-slate-600">
            <div class="flex items-center gap-3">
                <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200"><x-icon name="box" /></span>
                <div class="flex-1 text-sm font-medium text-slate-500">{{ __('قيمة المخزون الحالية (بالتكلفة)') }}</div>
                @if ($sv)<span class="grid size-7 place-items-center rounded-full border border-slate-200 text-slate-400 transition group-hover:border-slate-400 group-hover:text-slate-900 dark:border-slate-700 dark:group-hover:text-white"><svg class="size-3.5 rtl:rotate-180" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg></span>@endif
            </div>
            <div class="mt-3 text-3xl font-bold tabular-nums tracking-tight">{{ $f($stock['cost']) }} <x-sar class="text-[0.7em] opacity-60" /></div>
            <div class="mt-1 text-xs text-slate-500 tabular-nums">{{ __('بسعر البيع :amount', ['amount' => $f($stock['retail'])]) }}</div>
            <div class="mt-1 text-[11px] text-slate-400 tabular-nums">{{ __(':items صنف · :qty وحدة أساسية · هامش متوقع :margin', ['items' => $stock['items'], 'qty' => number_format($stock['qty'], 0), 'margin' => $f($stock['retail'] - $stock['cost'])]) }}</div>
        </{{ $sv ? 'a' : 'div' }}>
    </div>

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        {{-- هدف الشهر: المحقق مقابل الهدف، وخط المتوقع حسب أيام الشهر --}}
        <div class="card !p-5 sm:col-span-2" id="target">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <div class="text-xs font-medium text-slate-500">{{ __('هدف المبيعات — شهر') }} <bdi dir="ltr" class="tabular-nums">{{ $targetMonth }}</bdi></div>
                    @if ($target)
                        <div class="mt-2 flex flex-wrap items-baseline gap-x-2"><span class="text-3xl font-bold tabular-nums tracking-tight">{{ number_format($target['percent'], 1) }}%</span><span class="text-sm text-slate-500 tabular-nums">{{ __(':done من :total', ['done' => $f($target['achieved']), 'total' => $f($target['amount'])]) }}</span></div>
                    @else
                        <div class="mt-2 text-sm text-slate-500">{{ $filters['branch_id'] ? ($storeOnly ? __('لم يحدد هدف لهذا الشهر لهذا المتجر.') : __('لم يحدد هدف لهذا الشهر لهذا الفرع.')) : __('لم يحدد هدف لهذا الشهر.') }}</div>
                    @endif
                </div>
                @can('settings')
                    <button type="button" class="btn btn-ghost !px-3 !py-1 text-xs" onclick="openForm('dlg-target')">{{ $target ? __('تعديل الهدف') : __('تحديد هدف') }}</button>
                @endcan
            </div>
            @if ($target)
                <div class="relative mt-4 h-3 rounded-full bg-slate-100 dark:bg-slate-800">
                    <div class="h-3 rounded-full bg-brand-600" style="width: {{ min(100, $target['percent']) }}%"></div>
                    <div class="absolute -top-1 h-5 w-0.5 rounded bg-slate-400 dark:bg-slate-500" style="inset-inline-start: {{ $target['expected_percent'] }}%" title="{{ __('المتوقع حتى اليوم :pct%', ['pct' => number_format($target['expected_percent'], 0)]) }}"></div>
                </div>
                <div class="mt-3 grid grid-cols-3 gap-2 text-xs">
                    <div><div class="text-slate-500">{{ __('الوتيرة') }}</div><div @class(['font-semibold tabular-nums', 'text-emerald-600 dark:text-emerald-400' => $target['pace'] >= 100, 'text-amber-600 dark:text-amber-400' => $target['pace'] < 100])>{{ __(':pct% من المتوقع', ['pct' => number_format($target['pace'], 0)]) }}</div></div>
                    <div><div class="text-slate-500">{{ __('المتبقي') }}</div><div class="font-semibold tabular-nums">{{ $target['remaining'] > 0 ? $f($target['remaining']) : __('تحقق الهدف').' ✓' }}</div></div>
                    <div><div class="text-slate-500">{{ __('المطلوب يوميًا') }}</div><div class="font-semibold tabular-nums">{{ $target['remaining'] > 0 ? $f($target['per_day']) : '—' }} <span class="font-normal text-slate-400">({{ __(':count يوم', ['count' => $target['days_left']]) }})</span></div></div>
                </div>
            @endif
        </div>
        <x-stat @class(['xl:col-span-2' => ! $dashPos && ! $pendingRequests]) :label="__('مستحق لنا من العملاء')" :value="$receivables" money tone="warn" :href="auth()->user()->can('reports') ? route('reports.show', ['receivables-aging']) : null" :hint="__('مستحق للموردين :amount', ['amount' => $f($payables)])" />
        @if ($dashPos || $pendingRequests)<x-stat :label="__('طلبات فواتير بانتظار الصندوق')" :value="$pendingRequests" icon="clock" :href="route('invoice-requests.index')" :tone="$pendingRequests ? 'warn' : null" />@endif
    </div>

    @if ($gym)
        <section class="mb-6" aria-labelledby="dash-gym">
            <div class="mb-2 flex items-center justify-between gap-2">
                <h2 id="dash-gym" class="font-bold">{{ __('النادي الرياضي') }}</h2>
                @can('reports')<a href="{{ route('gym.reports') }}" class="text-sm font-semibold underline-offset-4 hover:underline">{{ __('تقارير النادي') }}</a>@endcan
            </div>
            <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <x-stat :label="__('العضويات النشطة')" :value="number_format($gym['active'])" :href="route('gym.index', ['state' => 'active'])" />
                <x-stat :label="__('تنتهي خلال 7 أيام')" :value="number_format($gym['expiring'])" :tone="$gym['expiring'] ? 'warn' : null" :href="route('gym.index', ['state' => 'expiring'])" />
                <x-stat :label="__('مجمّدة الآن')" :value="number_format($gym['frozen'])" :href="route('gym.index', ['state' => 'frozen'])" />
                <x-stat :label="__('زيارات اليوم')" :value="number_format($gym['today'])" :href="route('gym.checkins')" />
            </div>
        </section>
    @endif

    @if (count($alerts = \App\Support\Alerts::for(auth()->user())))
        <div class="card mb-6 !p-3" id="alerts">
            <div class="mb-1 px-3 pt-1 font-bold">{{ __('يحتاج انتباهك') }}</div>
            <div class="grid gap-x-4 md:grid-cols-2 xl:grid-cols-3">@include('partials.alerts-list')</div>
        </div>
    @endif

    {{-- المتجر الإلكتروني الآن (TAS-3769): بطاقات حية، وزر التحديث يجلب البطاقة وحدها --}}
    @if ($live)
        <div class="mb-6 grid gap-6 xl:grid-cols-3" data-live-cards>
            @foreach ($live as $card => $data)
                @include('dashboard.live', ['card' => $card] + $data)
            @endforeach
        </div>
        <script>
            document.addEventListener('click', async (e) => {
                const btn = e.target.closest('[data-live-refresh]');
                if (!btn || btn.disabled) return;
                const card = btn.closest('[data-live-card]');
                btn.disabled = true;
                btn.querySelector('svg')?.classList.add('animate-spin');
                card.setAttribute('aria-busy', 'true');
                const html = await fetch(btn.dataset.liveRefresh, {headers: {Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest'}}).then(r => r.ok ? r.text() : null).catch(() => null);
                if (html) {
                    card.outerHTML = html;
                    return;
                }
                btn.disabled = false;
                btn.querySelector('svg')?.classList.remove('animate-spin');
                card.removeAttribute('aria-busy');
                window.toast(__('تعذّر تحديث البطاقة، حاول مرة أخرى'), 'error');
            });
        </script>
    @endif

    <div class="mb-6 grid gap-6 xl:grid-cols-3">
        {{-- اتجاه المبيعات: فلتر خاص (فترة/تجميع/مؤشر)، والمؤشر المختار سلسلة واحدة --}}
        @php
            $cf = $chartFilters;
            $metricLabels = App\Services\SalesAnalytics::METRICS;
            $metric = $cf['metric'];
            $totals = collect(array_keys($metricLabels))->mapWithKeys(fn ($k) => [$k => $chart->sum($k)]);
            $maxVal = max(1, $chart->max(fn ($r) => abs($r[$metric])));
            $keep = array_filter(request()->only('range', 'from', 'to', 'branch_id'));
            $chartUrl = fn (array $over) => route('dashboard', array_filter(array_merge($keep, ['c_range' => $cf['range'], 'c_from' => $cf['range'] === 'custom' ? $cf['from'] : null, 'c_to' => $cf['range'] === 'custom' ? $cf['to'] : null, 'c_group' => request('c_group'), 'c_metric' => $metric], $over))).'#chart';
            $step = max(1, (int) ceil($chart->count() / 10));
        @endphp
        <div class="card xl:col-span-2" id="chart">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="font-bold">{{ __($metricLabels[$metric]) }} — {{ __(App\Services\SalesAnalytics::GROUPS[$cf['group']]) }}</h2>
                    <div class="text-xs text-slate-500 tabular-nums"><bdi dir="ltr">{{ $cf['from'] }} → {{ $cf['to'] }}</bdi></div>
                </div>
                <div class="flex flex-wrap gap-1 rounded-xl bg-slate-100 p-1 text-xs dark:bg-slate-800">
                    @foreach (App\Services\SalesAnalytics::GROUPS as $g => $gl)
                        <a href="{{ $chartUrl(['c_group' => $g]) }}" @class(['rounded-lg px-3 py-1', 'bg-white font-semibold shadow-sm dark:bg-slate-950' => $cf['group'] === $g, 'text-slate-500' => $cf['group'] !== $g])>{{ __($gl) }}</a>
                    @endforeach
                </div>
            </div>
            <form method="GET" action="{{ route('dashboard') }}#chart" class="mb-4 flex flex-wrap items-center gap-2">
                @foreach ($keep as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
                <input type="hidden" name="c_metric" value="{{ $metric }}">
                @if (request('c_group'))<input type="hidden" name="c_group" value="{{ request('c_group') }}">@endif
                <div class="flex flex-wrap gap-1 rounded-xl bg-slate-100 p-1 text-xs dark:bg-slate-800">
                    @foreach ($chartPresets as $k => $label)
                        @continue($k === 'custom')
                        <a href="{{ $chartUrl(['c_range' => $k, 'c_from' => null, 'c_to' => null, 'c_group' => null]) }}" @class(['rounded-lg px-3 py-1', 'bg-white font-semibold shadow-sm dark:bg-slate-950' => $cf['range'] === $k, 'text-slate-500' => $cf['range'] !== $k])>{{ __($label) }}</a>
                    @endforeach
                </div>
                <input type="hidden" name="c_range" value="custom">
                <x-date-range from-name="c_from" to-name="c_to" :from="$cf['from']" :to="$cf['to']" submit :class="\Illuminate\Support\Arr::toCssClasses(['w-60 text-xs', 'rounded-xl ring-2 ring-slate-900 dark:ring-white' => $cf['range'] === 'custom'])" />
            </form>

            {{-- كل مؤشرات الفترة، والضغط يبدّل الرسم --}}
            <div class="mb-4 grid grid-cols-3 gap-2 sm:grid-cols-6">
                @foreach ($metricLabels as $k => $label)
                    <a href="{{ $chartUrl(['c_metric' => $k]) }}" @class(['rounded-xl border px-3 py-2 transition', 'border-slate-900 bg-slate-50 dark:border-white dark:bg-slate-800' => $metric === $k, 'border-slate-200 hover:border-slate-400 dark:border-slate-800 dark:hover:border-slate-600' => $metric !== $k])>
                        <div class="truncate text-[11px] text-slate-500">{{ __($label) }}</div>
                        <div @class(['text-sm font-bold tabular-nums', 'text-rose-600 dark:text-rose-400' => $k === 'returns' || $totals[$k] < 0])>{{ $k === 'count' ? (int) $totals[$k] : $f($totals[$k]) }}</div>
                    </a>
                @endforeach
            </div>

            <div class="relative h-56">
                <div class="pointer-events-none absolute inset-0 flex flex-col justify-between">
                    @foreach ([1, 0.5, 0] as $g)
                        <div class="flex items-center gap-2 text-[10px] text-slate-400"><span class="w-12 text-start tabular-nums">{{ number_format($maxVal * $g, 0) }}</span><div class="h-px flex-1 bg-slate-100 dark:bg-slate-800"></div></div>
                    @endforeach
                </div>
                <div class="absolute inset-y-0 end-0 start-14 flex items-end gap-[2px]">
                    @foreach ($chart as $row)
                        @php $v = $row[$metric]; @endphp
                        <div class="group relative flex h-full flex-1 items-end justify-center">
                            <div @class(['w-full max-w-8 rounded-t-[4px] transition-opacity group-hover:opacity-70', 'bg-brand-600' => $v >= 0, 'bg-rose-500' => $v < 0]) style="height: {{ $v == 0 ? 0 : max(2, abs($v) / $maxVal * 100) }}%"></div>
                            <div class="pointer-events-none absolute bottom-full z-10 mb-1 hidden min-w-40 whitespace-nowrap rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs shadow-lg group-hover:block dark:border-slate-700 dark:bg-slate-900">
                                <div class="mb-1 font-semibold tabular-nums">{{ $row['from'] === $row['to'] ? $row['from'] : $row['from'].' → '.$row['to'] }}</div>
                                <div class="flex justify-between gap-4"><span class="text-slate-500">{{ __('المبيعات') }}</span><span class="tabular-nums">{{ $f($row['sales']) }}</span></div>
                                <div class="flex justify-between gap-4"><span class="text-slate-500">{{ __('المرتجعات') }}</span><span class="tabular-nums">{{ $f($row['returns']) }}</span></div>
                                <div class="flex justify-between gap-4"><span class="text-slate-500">{{ __('مجمل الربح') }}</span><span class="tabular-nums">{{ $f($row['profit']) }}</span></div>
                                <div class="flex justify-between gap-4"><span class="text-slate-500">{{ __('الفواتير') }}</span><span class="tabular-nums">{{ $row['count'] }}</span></div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
            <div class="ms-14 mt-2 flex gap-[2px] overflow-hidden text-[10px] text-slate-400">
                {{-- على الجوال يظهر نصف التسميات حتى لا تتلاصق --}}
                @foreach ($chart as $i => $row)<div @class(['min-w-0 flex-1 whitespace-nowrap text-center', 'max-sm:invisible' => $i % ($step * 2) !== 0])>{{ $i % $step === 0 ? $row['label'] : '' }}</div>@endforeach
            </div>
        </div>

        <div class="card">
            <h2 class="font-bold">{{ __('التحصيل حسب طريقة الدفع') }}</h2>
            <div class="mb-4 text-xs text-slate-500 tabular-nums">{{ __('الداخل :amount · مقارنة بـ', ['amount' => $f($methods->sum('in'))]) }} <bdi dir="ltr">{{ $prevLabel }}</bdi></div>
            <div class="space-y-4">
                @foreach ($methods as $m)
                    @php $md = $delta($m['in'], $m['prev_in']); @endphp
                    <div>
                        <div class="mb-1 flex items-center justify-between gap-2 text-sm">
                            <span>{{ __($m['label']) }} <span class="text-xs text-slate-400 tabular-nums">{{ __(':count عملية', ['count' => $m['count']]) }}</span></span>
                            <span class="flex items-center gap-2">
                                @if ($md !== null)<span @class(['text-[11px] font-semibold tabular-nums', 'text-emerald-600 dark:text-emerald-400' => $md >= 0, 'text-rose-600 dark:text-rose-400' => $md < 0])>{{ $md >= 0 ? '▲' : '▼' }}{{ number_format(abs($md), 0) }}%</span>@endif
                                <span class="font-semibold tabular-nums">{{ $f($m['in']) }}</span>
                            </span>
                        </div>
                        <div class="h-2 rounded-full bg-slate-100 dark:bg-slate-800"><div class="h-2 rounded-full bg-brand-600" style="width: {{ $m['in'] / $methodMax * 100 }}%"></div></div>
                        @if ($m['out'] > 0)<div class="mt-1 text-xs text-slate-500">{{ __('خارج :amount · صافي', ['amount' => $f($m['out'])]) }} <bdi dir="ltr">{{ $f($m['in'] - $m['out']) }}</bdi></div>@endif
                    </div>
                @endforeach
            </div>
            {{-- قائمة الورديات تحل محلها بطاقة «الورديات المفتوحة» في قسم المحل (TAS-3921)، فلا يتكرر الرقم --}}
            @if (! isset($channelCards['shop']) && ($dashPos || $openSessions->isNotEmpty()))
            <div class="mt-6 border-t border-slate-200 pt-4 dark:border-slate-800">
                <div class="mb-2 text-sm font-semibold">{{ __('الورديات المفتوحة (:count)', ['count' => $openSessions->count()]) }}</div>
                @forelse ($openSessions as $s)
                    <a href="{{ route('sessions.show', $s) }}" class="flex justify-between py-1 text-sm hover:underline"><span>{{ $s->cashRegister->branch->code }} · {{ $s->cashRegister->name }}</span><span class="text-slate-500">{{ $s->opener->name }} · {{ $s->opened_at->format('H:i') }}</span></a>
                @empty
                    <div class="text-sm text-slate-500">{{ __('لا توجد ورديات مفتوحة.') }}</div>
                @endforelse
            </div>
            @endif
        </div>
    </div>

    @php $dashCashier = $dashPos || $byCashier->isNotEmpty(); @endphp
    <div @class(['mb-6 grid gap-6', 'lg:grid-cols-3' => $dashCashier, 'lg:grid-cols-2' => ! $dashCashier])>
        <div class="card">
            <h2 class="mb-3 font-bold">{{ $storeOnly ? __('المبيعات حسب المتجر') : __('المبيعات حسب الفرع') }}</h2>
            <table class="table"><tbody>
                @forelse ($byBranch as $r)<tr><td>{{ $r->n }}</td><td class="text-slate-500">{{ __(':count فاتورة', ['count' => $r->c]) }}</td><td class="text-end font-semibold tabular-nums">{{ $f($r->t) }}</td></tr>
                @empty<tr><td class="py-4 text-center text-slate-500">{{ __('لا توجد مبيعات في الفترة.') }}</td></tr>@endforelse
            </tbody></table>
        </div>
        <div class="card">
            <h2 class="mb-3 font-bold">{{ __('الأصناف الأكثر مبيعًا') }}</h2>
            <table class="table"><tbody>
                @forelse ($topProducts as $r)<tr><td>{{ $r->n }}</td><td class="text-slate-500 tabular-nums">{{ (float) $r->q }}</td><td class="text-end font-semibold tabular-nums">{{ $f($r->t) }}</td></tr>
                @empty<tr><td class="py-4 text-center text-slate-500">{{ __('لا توجد مبيعات في الفترة.') }}</td></tr>@endforelse
            </tbody></table>
        </div>
        @if ($dashCashier)
        <div class="card">
            <h2 class="mb-3 font-bold">{{ __('أداء الكاشير') }}</h2>
            <table class="table"><tbody>
                @forelse ($byCashier as $r)<tr><td>{{ $r->n }}</td><td class="text-slate-500">{{ __(':count فاتورة', ['count' => $r->c]) }}</td><td class="text-end font-semibold tabular-nums">{{ $f($r->t) }}</td></tr>
                @empty<tr><td class="py-4 text-center text-slate-500">{{ __('لا توجد مبيعات في الفترة.') }}</td></tr>@endforelse
            </tbody></table>
        </div>
        @endif
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="card overflow-x-auto xl:col-span-2">
            {{-- بلا محل (TAS-3920): الحركات المالية وسنداتها، لا الصندوق --}}
            <div class="mb-3 flex items-center justify-between"><h2 class="font-bold">{{ $dashPos ? __('آخر حركات الصندوق') : __('آخر الحركات المالية') }}</h2><a href="{{ route($dashPos ? 'cash.index' : 'vouchers.index') }}" class="text-sm text-slate-500 hover:underline">{{ __('عرض الكل') }}</a></div>
            <table class="table">
                <thead><tr><th>{{ __('الوقت') }}</th>@if ($dashPos)<th>{{ __('الصندوق') }}</th>@endif<th>{{ __('الطريقة') }}</th><th>{{ __('الحساب') }}</th><th>{{ __('البيان') }}</th><th class="text-end">{{ __('المبلغ') }}</th></tr></thead>
                <tbody>
                @forelse ($recent as $m)
                    <tr>
                        <td class="whitespace-nowrap tabular-nums text-slate-500">{{ $m->created_at->format('m-d H:i') }}</td>
                        @if ($dashPos)<td>{{ $m->cashRegister?->name ?? '—' }}</td>@endif
                        <td>{{ __(\App\Models\CashMovement::VOUCHER_METHODS[$m->method]) }}@if ($m->terminal)<div class="text-xs text-slate-500" dir="ltr">{{ $m->terminal->terminal_id }}</div>@endif</td>
                        <td class="text-slate-500">{{ $m->financialAccount->name }}</td>
                        <td>{{ $m->description ?? __(\App\Models\CashMovement::CATEGORIES[$m->category]) }}</td>
                        <td @class(['whitespace-nowrap text-end font-semibold tabular-nums', 'text-emerald-600 dark:text-emerald-400' => $m->direction === 'in', 'text-rose-600 dark:text-rose-400' => $m->direction === 'out'])>{{ $m->direction === 'in' ? '+' : '−' }}{{ $f($m->amount) }}</td>
                    </tr>
                @empty
                    <x-empty-row :cols="$dashPos ? 6 : 5">{{ __('لا توجد حركات.') }}</x-empty-row>
                @endforelse
                </tbody>
            </table>
        </div>
        @php $h = $stockHealth; $rep = fn ($v) => route('reports.show', ['key' => 'stock-planning', 'plan_view' => $v]); $repOk = auth()->user()->can('reports'); @endphp
        <div class="card">
            <div class="mb-3 flex items-center justify-between gap-2"><h2 class="font-bold">{{ __('صحة المخزون') }}</h2>@if ($repOk)<a href="{{ $rep('buy') }}" class="text-sm text-slate-500 hover:underline">{{ __('التخطيط ←') }}</a>@endif</div>
            <div class="grid grid-cols-2 gap-2 text-sm">
                <a @if ($repOk) href="{{ $rep('buy') }}" @endif class="rounded-xl border border-slate-200 p-3 hover:border-slate-400 dark:border-slate-800 dark:hover:border-slate-600">
                    <div class="text-xs text-slate-500">{{ __('ينفد خلال أسبوع') }}</div>
                    <div @class(['mt-1 text-xl font-bold tabular-nums', 'text-rose-600 dark:text-rose-400' => $h['runout']])>{{ $h['runout'] }}</div>
                    <div class="text-[11px] text-slate-400">{{ $h['out'] ? __('منها :count نفدت', ['count' => $h['out']]) : __('حسب سرعة البيع') }}</div>
                </a>
                <a href="{{ route('products', ['low' => 1]) }}" class="rounded-xl border border-slate-200 p-3 hover:border-slate-400 dark:border-slate-800 dark:hover:border-slate-600">
                    <div class="text-xs text-slate-500">{{ __('تحت حد الطلب') }}</div>
                    <div @class(['mt-1 text-xl font-bold tabular-nums', 'text-amber-600 dark:text-amber-400' => $h['below']])>{{ $h['below'] }}</div>
                    <div class="text-[11px] text-slate-400">{{ __('صنف في موقع') }}</div>
                </a>
                <a @if ($repOk) href="{{ $rep('dead') }}" @endif class="rounded-xl border border-slate-200 p-3 hover:border-slate-400 dark:border-slate-800 dark:hover:border-slate-600">
                    <div class="text-xs text-slate-500">{{ __('راكد (دون بيع 30 يومًا)') }}</div>
                    <div class="mt-1 text-xl font-bold tabular-nums">{{ $h['dead'] }}</div>
                    <div class="text-[11px] tabular-nums text-slate-400">{{ __('قيمته :amount', ['amount' => $f($h['dead_value'])]) }}</div>
                </a>
                <a @if ($repOk) href="{{ $rep('buy') }}" @endif class="rounded-xl border border-slate-200 p-3 hover:border-slate-400 dark:border-slate-800 dark:hover:border-slate-600">
                    <div class="text-xs text-slate-500">{{ __('الشراء المقترح') }}</div>
                    <div class="mt-1 text-xl font-bold tabular-nums">{{ $f($h['buy_cost']) }}</div>
                    <div class="text-[11px] text-slate-400">{{ __('بالتكلفة لتغطية شهر') }}</div>
                </a>
            </div>
            <div class="mt-4 mb-1 text-xs font-semibold text-slate-500">{{ __('الأقرب للنفاد') }}</div>
            @forelse ($h['soon'] as $r)
                <div class="flex items-center justify-between gap-2 border-b border-slate-100 py-2 text-sm last:border-0 dark:border-slate-800">
                    <div class="min-w-0"><div class="truncate font-medium">{{ $r->name }}</div><div class="truncate text-xs text-slate-500">{{ $r->code }} · {{ $r->loc }} · {{ __('الرصيد :stock · اطلب :qty', ['stock' => (float) $r->stock, 'qty' => (float) $r->suggested]) }}</div></div>
                    <span @class(['badge shrink-0 whitespace-nowrap', 'badge-bad' => $r->stock <= 0 || $r->cover < 2, 'badge-warn' => $r->stock > 0 && $r->cover >= 2])>{{ $r->stock <= 0 ? __('نفد') : ($r->cover < 1 ? __('أقل من يوم') : __('يكفي :count يوم', ['count' => floor($r->cover)])) }}</span>
                </div>
            @empty
                <div class="py-2 text-sm text-slate-500">{{ __('لا يوجد صنف قريب من النفاد حسب مبيعات آخر 30 يومًا.') }}</div>
            @endforelse
            @if (($h['runout'] || $h['below']) && auth()->user()->can('purchase'))<a href="{{ route('smart-reorder.index') }}" class="btn btn-ghost mt-3 w-full text-sm">{{ __('أمر شراء بالمقترح ←') }}</a>@endif
        </div>
        </div>
    </div>

    @can('settings')
        <x-form-dialog id="dlg-target" :label="__('هدف المبيعات')" :action="route('sales-targets.store')">
            <div class="sm:col-span-2"><label class="label">{{ __('الشهر') }}</label><input name="month" type="month" class="input" value="{{ $targetMonth }}" required dir="ltr"></div>
            @foreach ($branches as $b)
                <div><label class="label">{{ $b->name }}</label><input name="targets[{{ $b->id }}]" type="number" step="0.01" min="0" class="input" dir="ltr" placeholder="0.00" value="{{ isset($targetsByBranch[$b->id]) ? (float) $targetsByBranch[$b->id] : '' }}"></div>
            @endforeach
            <p class="sm:col-span-2 text-xs text-slate-500">{{ $storeOnly ? __('الهدف = صافي المبيعات شامل الضريبة (المبيعات − المرتجعات). اترك الحقل فارغًا لحذف الهدف.') : __('الهدف = صافي المبيعات شامل الضريبة (المبيعات − المرتجعات). هدف المنشأة مجموع الفروع، واترك الحقل فارغًا لحذف هدف الفرع.') }}</p>
        </x-form-dialog>
    @endcan
</x-layouts.app>
