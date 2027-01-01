{{-- لوحة المتجر الإلكتروني (TAS-2885): الزيارات والقمع والطلبات والعملاء والسلات، بالفترة نفسها ومقارنتها بالسابقة --}}
@php
    $f = fn ($v) => number_format((float) $v, 2);
    $n = fn ($v) => number_format((float) $v);
    $pct = fn ($v) => $v === null ? '—' : number_format($v, 1).'%';
    $prevLabel = $prevRange[0] === $prevRange[1] ? $prevRange[0] : $prevRange[0].' → '.$prevRange[1];
    $user = auth()->user();
    $ordersUrl = route('online-orders.index');
    $cartsUrl = $user->can('settings') ? route('online-stores.carts', ['store' => $store->public_id]) : null;
    $cards = [
        // [العنوان، المفتاح، النوع money|percent|count، الأقل أفضل، ملاحظة، أيقونة، الرابط]
        ['الزيارات', 'visits', 'count', false, __('في :count جلسة', ['count' => $n($current['sessions'])]), 'eye', '#traffic'],
        ['الزوار الفريدون', 'visitors', 'count', false, __('منهم :count جدد', ['count' => $n($current['new_visitors'])]), 'users', '#traffic'],
        ['معدل التحويل', 'conversion', 'percent', false, __('الجلسات التي انتهت بطلب'), 'percent', '#funnel'],
        ['الطلبات', 'orders', 'count', false, $current['cancelled'] ? __('عدا :count ملغي', ['count' => $current['cancelled']]) : null, 'receipt', $ordersUrl],
        ['قيمة الطلبات', 'revenue', 'money', false, __('شامل الضريبة والتوصيل'), 'money', $ordersUrl],
        ['متوسط الطلب', 'aov', 'money', false, null, 'chart', '#products'],
        ['نسبة الإلغاء', 'cancel_rate', 'percent', true, null, 'return', $ordersUrl],
        ['العملاء الجدد', 'new_customers', 'count', false, __('وعائدون :count', ['count' => $current['returning_customers']]), 'users', '#customers'],
        ['معدل إعادة الشراء', 'repeat_rate', 'percent', false, __('عملاء لهم طلبان أو أكثر'), 'arrows', '#customers'],
        ['قيمة العميل', 'customer_value', 'money', false, __('متوسط إنفاق العميل في الفترة'), 'wallet', '#customers'],
        ['السلات المتروكة', 'abandoned_value', 'money', true, __(':count سلة', ['count' => $current['abandoned']]), 'cart', $cartsUrl],
        ['المستعاد من السلات', 'recovered_value', 'money', false, __(':count سلة استُعيدت', ['count' => $current['recovered']]), 'check', $cartsUrl],
    ];
    $sm = in_array(request('s_metric'), ['visits', 'sessions', 'orders', 'revenue'], true) ? request('s_metric') : 'visits';
    $smLabels = ['visits' => 'الزيارات', 'sessions' => 'الجلسات', 'orders' => 'الطلبات', 'revenue' => 'قيمة الطلبات'];
    $sMax = max(1, collect($series)->max($sm));
    $step = max(1, (int) ceil(count($series) / 10));
    $keep = array_filter(request()->only('range', 'from', 'to', 'store'));
    $bar = fn ($v, $max) => $max > 0 ? max($v > 0 ? 2 : 0, $v / $max * 100) : 0;
@endphp
<x-layouts.app :title="__('لوحة التحكم')">
    <x-slot:titleAside>@include('dashboard.switch', ['active' => $store])</x-slot:titleAside>
    <x-slot:actions>
        <form method="GET" class="flex flex-wrap items-center gap-2">
            <input type="hidden" name="store" value="{{ $store->public_id }}">
            <x-date-range :from="$filters['from']" :to="$filters['to']" submit class="w-64" />
            <a href="{{ $store->url() }}" target="_blank" rel="noopener" class="btn btn-ghost">{{ __('فتح المتجر') }}</a>
        </form>
    </x-slot:actions>


    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4" data-store-kpis>
        @foreach ($cards as [$label, $key, $type, $inverse, $hint, $icon, $href])
            @php
                $value = $current[$key];
                $prev = $previous[$key];
                $fmt = fn ($v) => match ($type) { 'money' => $f($v), 'percent' => $pct($v), default => $n($v) };
                // النسب تُقارن بالفرق بالنقاط، والأرقام بالنسبة المئوية للتغير
                $d = $type === 'percent' ? ($value !== null && $prev !== null ? $value - $prev : null) : ($prev ? ($value - $prev) / abs($prev) * 100 : null);
                $good = $d !== null && ($inverse ? $d <= 0 : $d >= 0);
                $tag = $href ? 'a' : 'div';
            @endphp
            <{{ $tag }} @if ($href) href="{{ $href }}" @endif class="kpi card group block !p-5 {{ $href ? 'transition hover:border-slate-400 dark:hover:border-slate-600' : '' }}" title="{{ __('الفترة السابقة :period: :value', ['period' => $prevLabel, 'value' => $fmt($prev)]) }}">
                <div class="flex items-center gap-3">
                    <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200"><x-icon :name="$icon" /></span>
                    <div class="flex-1 text-sm font-medium text-slate-500">{{ __($label) }}</div>
                    @if ($href)<span class="grid size-7 place-items-center rounded-full border border-slate-200 text-slate-400 transition group-hover:border-slate-400 group-hover:text-slate-900 dark:border-slate-700 dark:group-hover:text-white"><svg class="size-3.5 rtl:rotate-180" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg></span>@endif
                </div>
                <div class="mt-3 text-3xl font-bold tabular-nums tracking-tight"><bdi dir="ltr">{{ $fmt($value) }}</bdi>@if ($type === 'money') <x-sar class="text-[0.7em] opacity-60" />@endif</div>
                <div class="mt-1 flex flex-wrap items-center gap-x-2 text-xs text-slate-500">
                    @if ($d !== null && ($d != 0 || $value))
                        <span @class(['inline-flex items-center gap-0.5 rounded-md px-1.5 py-0.5 font-semibold tabular-nums', 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300' => $good, 'bg-rose-50 text-rose-700 dark:bg-rose-950 dark:text-rose-300' => ! $good])>{{ $d >= 0 ? '▲' : '▼' }} {{ $type === 'percent' ? __(':value نقطة', ['value' => number_format(abs($d), 1)]) : number_format(abs($d), 1).'%' }}</span>
                        <span class="tabular-nums">{{ __('السابق') }} <bdi dir="ltr">{{ $fmt($prev) }}</bdi></span>
                    @else
                        <span>{{ ! $value ? __('لا حركة في الفترتين') : __('جديد — لا شيء في الفترة السابقة') }}</span>
                    @endif
                </div>
                @if ($hint)<div class="mt-1 text-[11px] text-slate-400">{{ $hint }}</div>@endif
            </{{ $tag }}>
        @endforeach
    </div>

    {{-- المتجر الآن (TAS-3769، ونُقلت من لوحة الفروع في TAS-4285): بطاقات حية لهذا المتجر، وزر التحديث يجلب البطاقة وحدها --}}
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
        {{-- الاتجاه اليومي: الزيارات أو الجلسات أو الطلبات أو قيمتها --}}
        <div class="card xl:col-span-2" id="traffic">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="font-bold">{{ __($smLabels[$sm]) }}</h2>
                    <div class="text-xs text-slate-500 tabular-nums"><bdi dir="ltr">{{ $filters['from'] }} → {{ $filters['to'] }}</bdi></div>
                </div>
                <div class="flex flex-wrap gap-1 rounded-xl bg-slate-100 p-1 text-xs dark:bg-slate-800">
                    @foreach ($smLabels as $k => $l)
                        <a href="{{ route('dashboard', $keep + ['s_metric' => $k]) }}#traffic" @class(['rounded-lg px-3 py-1', 'bg-white font-semibold shadow-sm dark:bg-slate-950' => $sm === $k, 'text-slate-500' => $sm !== $k])>{{ __($l) }}</a>
                    @endforeach
                </div>
            </div>
            <div class="relative h-56">
                <div class="pointer-events-none absolute inset-0 flex flex-col justify-between">
                    @foreach ([1, 0.5, 0] as $g)
                        <div class="flex items-center gap-2 text-[10px] text-slate-400"><span class="w-12 text-start tabular-nums">{{ number_format($sMax * $g, 0) }}</span><div class="h-px flex-1 bg-slate-100 dark:bg-slate-800"></div></div>
                    @endforeach
                </div>
                <div class="absolute inset-y-0 end-0 start-14 flex items-end gap-[2px]">
                    @foreach ($series as $row)
                        <div class="group relative flex h-full flex-1 items-end justify-center">
                            <div class="w-full max-w-8 rounded-t-[4px] bg-brand-600 transition-opacity group-hover:opacity-70" style="height: {{ $bar($row[$sm], $sMax) }}%"></div>
                            <div class="pointer-events-none absolute bottom-full z-10 mb-1 hidden min-w-40 whitespace-nowrap rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs shadow-lg group-hover:block dark:border-slate-700 dark:bg-slate-900">
                                <div class="mb-1 font-semibold tabular-nums">{{ $row['from'] === $row['to'] ? $row['from'] : $row['from'].' → '.$row['to'] }}</div>
                                @foreach ($smLabels as $k => $l)
                                    <div class="flex justify-between gap-4"><span class="text-slate-500">{{ __($l) }}</span><span class="tabular-nums">{{ $k === 'revenue' ? $f($row[$k]) : $n($row[$k]) }}</span></div>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
            <div class="ms-14 mt-2 flex gap-[2px] overflow-hidden text-[10px] text-slate-400">
                @foreach ($series as $i => $row)<div @class(['min-w-0 flex-1 whitespace-nowrap text-center', 'max-sm:invisible' => $i % ($step * 2) !== 0])>{{ $i % $step === 0 ? $row['label'] : '' }}</div>@endforeach
            </div>
            <div class="mt-5 border-t border-slate-200 pt-4 dark:border-slate-800">
                <div class="mb-2 text-sm font-semibold">{{ __('الأجهزة') }}</div>
                @php $devTotal = max(1, $devices->sum('count')); @endphp
                <div class="flex h-3 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                    @foreach ($devices->values() as $i => $d)<div @class(['h-full', 'bg-slate-900 dark:bg-white' => $i === 0, 'bg-slate-500' => $i === 1, 'bg-slate-300 dark:bg-slate-600' => $i > 1]) style="width: {{ $d['count'] / $devTotal * 100 }}%"></div>@endforeach
                </div>
                <div class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs">
                    @foreach ($devices->values() as $i => $d)
                        <span class="flex items-center gap-1.5"><span @class(['size-2.5 rounded-full', 'bg-slate-900 dark:bg-white' => $i === 0, 'bg-slate-500' => $i === 1, 'bg-slate-300 dark:bg-slate-600' => $i > 1])></span>{{ $d['name'] }} <span class="tabular-nums text-slate-500">{{ number_format($d['count'] / $devTotal * 100, 0) }}%</span></span>
                    @endforeach
                </div>
            </div>
        </div>

        {{-- مصادر الزيارات والمواقع المحيلة --}}
        <div class="card">
            <h2 class="font-bold">{{ __('مصادر الزيارات') }}</h2>
            <div class="mb-4 text-xs text-slate-500">{{ __('حسب الجلسات، والحملات تشمل روابط المؤثرين') }}</div>
            @php $srcTotal = max(1, $sources->sum('count')); @endphp
            <div class="space-y-3">
                @foreach ($sources as $s)
                    <div>
                        <div class="mb-1 flex justify-between gap-2 text-sm"><span>{{ $s['name'] }}</span><span class="tabular-nums"><span class="text-xs text-slate-400">{{ number_format($s['count'] / $srcTotal * 100, 0) }}%</span> <span class="font-semibold">{{ $n($s['count']) }}</span></span></div>
                        <div class="h-2 rounded-full bg-slate-100 dark:bg-slate-800"><div class="h-2 rounded-full bg-brand-600" style="width: {{ $s['count'] / $srcTotal * 100 }}%"></div></div>
                    </div>
                @endforeach
            </div>
            @if ($referrers->isNotEmpty())
                <div class="mt-4 text-xs font-semibold text-slate-500">{{ __('أكثر المواقع إحالة') }}</div>
                @foreach ($referrers as $host => $c)
                    <div class="flex justify-between gap-2 border-b border-slate-100 py-1.5 text-sm last:border-0 dark:border-slate-800"><bdi dir="ltr" class="truncate">{{ $host }}</bdi><span class="tabular-nums text-slate-500">{{ $n($c) }}</span></div>
                @endforeach
            @endif
        </div>
    </div>

    <div class="mb-6 grid gap-6 xl:grid-cols-3">
        {{-- قمع الشراء: كل خطوة من الجلسات، والفاقد بين الخطوتين --}}
        @php
            $steps = ['session' => 'زيارة المتجر', 'product' => 'عرض منتج', 'cart' => 'السلة', 'checkout' => 'إتمام الطلب', 'order' => 'تقديم الطلب'];
            $top = max(1, $funnel['session']);
        @endphp
        <div class="card xl:col-span-2" id="funnel">
            <h2 class="font-bold">{{ __('قمع الشراء') }}</h2>
            <div class="mb-4 text-xs text-slate-500">{{ __('الجلسات التي وصلت كل خطوة، والنسبة من كل الجلسات') }}</div>
            <div class="space-y-3">
                @foreach ($steps as $k => $l)
                    @php $v = $funnel[$k]; $prevStep = $loop->first ? null : $funnel[array_keys($steps)[$loop->index - 1]]; @endphp
                    <div class="grid grid-cols-[6.5rem_1fr_auto] items-center gap-3 text-sm sm:grid-cols-[8rem_1fr_auto]">
                        <span class="font-medium">{{ __($l) }}</span>
                        <div class="h-7 rounded-lg bg-slate-100 dark:bg-slate-800"><div class="flex h-7 items-center rounded-lg bg-brand-600 px-2 text-xs font-semibold text-on-brand tabular-nums" style="width: {{ $v / $top * 100 }}%; min-width: {{ $v ? '3.5rem' : '0' }}">{{ $v ? number_format($v / $top * 100, 1).'%' : '' }}</div></div>
                        <span class="w-24 text-end tabular-nums"><span class="font-semibold">{{ $n($v) }}</span>@if ($prevStep)<span class="block text-[11px] text-slate-400">{{ __('فاقد :pct', ['pct' => number_format(max(0, 100 - $v / $prevStep * 100), 0).'%']) }}</span>@endif</span>
                    </div>
                @endforeach
            </div>
        </div>

        {{-- أوقات الذروة: الجلسات حسب ساعة البدء --}}
        @php $hMax = max(1, max($hours)); $peak = array_search(max($hours), $hours, true); @endphp
        <div class="card" id="hours">
            <h2 class="font-bold">{{ __('أوقات الذروة') }}</h2>
            <div class="mb-4 text-xs text-slate-500">{{ max($hours) ? __('أكثر ساعة زيارة :hour', ['hour' => sprintf('%02d:00', $peak)]) : __('الجلسات حسب الساعة') }}</div>
            <div class="flex h-48 items-end gap-[2px]" dir="ltr">
                @foreach ($hours as $h => $c)
                    <div class="group relative flex h-full flex-1 items-end"><div @class(['w-full rounded-t-[3px]', 'bg-brand-600' => $c === max($hours) && $c > 0, 'bg-slate-300 dark:bg-slate-600' => ! ($c === max($hours) && $c > 0)]) style="height: {{ $bar($c, $hMax) }}%"></div>
                        <div class="pointer-events-none absolute bottom-full z-10 mb-1 hidden whitespace-nowrap rounded-md border border-slate-200 bg-white px-2 py-1 text-[11px] shadow group-hover:block dark:border-slate-700 dark:bg-slate-900">{{ sprintf('%02d:00', $h) }} · {{ $n($c) }}</div>
                    </div>
                @endforeach
            </div>
            <div class="mt-1 flex justify-between text-[10px] text-slate-400 tabular-nums" dir="ltr"><span>00</span><span>06</span><span>12</span><span>18</span><span>23</span></div>
        </div>
    </div>

    <div class="mb-6 grid gap-6 lg:grid-cols-3">
        {{-- العملاء --}}
        <div class="card" id="customers">
            <h2 class="mb-3 font-bold">{{ __('العملاء') }}</h2>
            @php $cTotal = max(1, $current['customers']); @endphp
            <div class="flex items-baseline justify-between"><span class="text-3xl font-bold tabular-nums">{{ $n($current['customers']) }}</span><span class="text-xs text-slate-500">{{ __('عميل طلب في الفترة') }}</span></div>
            <div class="mt-3 flex h-3 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                <div class="h-full bg-slate-900 dark:bg-white" style="width: {{ $current['new_customers'] / $cTotal * 100 }}%"></div>
                <div class="h-full bg-slate-400" style="width: {{ $current['returning_customers'] / $cTotal * 100 }}%"></div>
            </div>
            <div class="mt-2 flex flex-wrap justify-between gap-2 text-xs">
                <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-full bg-slate-900 dark:bg-white"></span>{{ __('جدد') }} <b class="tabular-nums">{{ $n($current['new_customers']) }}</b></span>
                <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-full bg-slate-400"></span>{{ __('عائدون') }} <b class="tabular-nums">{{ $n($current['returning_customers']) }}</b></span>
            </div>
            <dl class="mt-4 grid grid-cols-2 gap-2 text-sm">
                <div class="rounded-xl border border-slate-200 p-3 dark:border-slate-800"><dt class="text-xs text-slate-500">{{ __('إعادة الشراء') }}</dt><dd class="mt-1 text-lg font-bold tabular-nums">{{ $pct($current['repeat_rate']) }}</dd></div>
                <div class="rounded-xl border border-slate-200 p-3 dark:border-slate-800"><dt class="text-xs text-slate-500">{{ __('قيمة العميل') }}</dt><dd class="mt-1 text-lg font-bold tabular-nums">{{ $f($current['customer_value']) }}</dd></div>
            </dl>
        </div>

        {{-- السلات المتروكة --}}
        <div class="card" id="carts">
            <div class="mb-3 flex items-center justify-between gap-2"><h2 class="font-bold">{{ __('السلات المتروكة') }}</h2>@if ($cartsUrl)<a href="{{ $cartsUrl }}" class="text-sm text-slate-500 hover:underline">{{ __('عرض الكل') }}</a>@endif</div>
            @php $recRate = $current['abandoned'] ? min(100, $current['recovered'] / $current['abandoned'] * 100) : null; @endphp
            <dl class="grid grid-cols-2 gap-2 text-sm">
                <div class="rounded-xl border border-slate-200 p-3 dark:border-slate-800"><dt class="text-xs text-slate-500">{{ __('متروكة') }}</dt><dd class="mt-1 text-lg font-bold tabular-nums">{{ $n($current['abandoned']) }}</dd><dd class="text-[11px] text-slate-400 tabular-nums">{{ $f($current['abandoned_value']) }}</dd></div>
                <div class="rounded-xl border border-slate-200 p-3 dark:border-slate-800"><dt class="text-xs text-slate-500">{{ __('استُعيدت') }}</dt><dd class="mt-1 text-lg font-bold tabular-nums">{{ $n($current['recovered']) }}</dd><dd class="text-[11px] text-slate-400 tabular-nums">{{ $f($current['recovered_value']) }}</dd></div>
            </dl>
            <div class="mt-4 text-xs text-slate-500">{{ __('نسبة الاستعادة') }} <b class="tabular-nums text-slate-900 dark:text-white">{{ $pct($recRate) }}</b></div>
            <div class="mt-1 h-2 rounded-full bg-slate-100 dark:bg-slate-800"><div class="h-2 rounded-full bg-brand-600" style="width: {{ $recRate ?? 0 }}%"></div></div>
        </div>

        {{-- التقييمات --}}
        <div class="card" id="reviews">
            <div class="mb-3 flex items-center justify-between gap-2"><h2 class="font-bold">{{ __('التقييمات') }}</h2>@can('settings')<a href="{{ route('online-stores.reviews') }}" class="text-sm text-slate-500 hover:underline">{{ __('عرض الكل') }}</a>@endcan</div>
            <div class="flex items-baseline gap-2"><span class="text-3xl font-bold tabular-nums">{{ $reviews['avg'] !== null ? number_format($reviews['avg'], 1) : '—' }}</span><span class="text-amber-500" aria-hidden="true">★</span><span class="text-xs text-slate-500">{{ __(':count تقييم', ['count' => $reviews['count']]) }}</span></div>
            @php $rMax = max(1, max($reviews['stars'])); @endphp
            <div class="mt-3 space-y-1.5">
                @foreach ($reviews['stars'] as $star => $c)
                    <div class="flex items-center gap-2 text-xs"><span class="w-6 tabular-nums">{{ $star }}★</span><div class="h-2 flex-1 rounded-full bg-slate-100 dark:bg-slate-800"><div class="h-2 rounded-full bg-slate-900 dark:bg-white" style="width: {{ $c / $rMax * 100 }}%"></div></div><span class="w-8 text-end tabular-nums text-slate-500">{{ $c }}</span></div>
                @endforeach
            </div>
        </div>
    </div>

    {{-- المنتجات: الأكثر مشاهدة، والأكثر مبيعًا، والمضاف إلى السلة دون شراء --}}
    <div class="mb-6 grid gap-6 lg:grid-cols-3" id="products">
        <div class="card overflow-x-auto">
            <h2 class="mb-3 font-bold">{{ __('الأكثر مشاهدة') }}</h2>
            <table class="table"><tbody>
                @forelse ($viewed as $r)<tr><td class="break-words">{{ $r['name'] }}</td><td class="whitespace-nowrap text-end font-semibold tabular-nums">{{ __(':count مشاهدة', ['count' => $n($r['count'])]) }}</td></tr>
                @empty<tr><td class="py-4 text-center text-slate-500">{{ __('لا مشاهدات في الفترة.') }}</td></tr>@endforelse
            </tbody></table>
        </div>
        <div class="card overflow-x-auto">
            <h2 class="mb-3 font-bold">{{ __('الأكثر مبيعًا') }}</h2>
            <table class="table"><tbody>
                @forelse ($sold as $r)<tr><td class="break-words">{{ $r['name'] }}</td><td class="whitespace-nowrap text-slate-500 tabular-nums">{{ (float) $r['qty'] }}</td><td class="whitespace-nowrap text-end font-semibold tabular-nums">{{ $f($r['total']) }}</td></tr>
                @empty<tr><td class="py-4 text-center text-slate-500">{{ __('لا توجد طلبات في الفترة.') }}</td></tr>@endforelse
            </tbody></table>
        </div>
        <div class="card overflow-x-auto">
            <h2 class="font-bold">{{ __('أُضيف إلى السلة دون شراء') }}</h2>
            <div class="mb-3 text-xs text-slate-500">{{ __('من السلات المتروكة في الفترة') }}</div>
            <table class="table"><tbody>
                @forelse ($carted as $r)<tr><td class="break-words">{{ $r['name'] }}</td><td class="whitespace-nowrap text-end font-semibold tabular-nums">{{ __(':count سلة', ['count' => $r['carts']]) }}</td></tr>
                @empty<tr><td class="py-4 text-center text-slate-500">{{ __('لا توجد سلات متروكة في الفترة.') }}</td></tr>@endforelse
            </tbody></table>
        </div>
    </div>

    <div class="mb-6 grid gap-6 lg:grid-cols-3">
        <div class="card overflow-x-auto" id="search">
            <h2 class="mb-3 font-bold">{{ __('كلمات البحث') }}</h2>
            <table class="table"><tbody>
                @forelse ($searches as $q => $c)<tr><td class="break-words"><bdi>{{ $q }}</bdi></td><td class="whitespace-nowrap text-end font-semibold tabular-nums">{{ $n($c) }}</td></tr>
                @empty<tr><td class="py-4 text-center text-slate-500">{{ __('لا عمليات بحث في الفترة.') }}</td></tr>@endforelse
            </tbody></table>
        </div>
        <div class="card overflow-x-auto">
            <h2 class="font-bold">{{ __('بحث بلا نتائج') }}</h2>
            <div class="mb-3 text-xs text-slate-500">{{ __('منتجات يطلبها العملاء ولا يجدونها: فرصة لإضافتها أو لتحسين أسمائها') }}</div>
            <table class="table"><tbody>
                @forelse ($searchesNone as $q => $c)<tr><td class="break-words"><bdi>{{ $q }}</bdi></td><td class="whitespace-nowrap text-end font-semibold tabular-nums">{{ $n($c) }}</td></tr>
                @empty<tr><td class="py-4 text-center text-slate-500">{{ __('كل عمليات البحث وجدت نتائج.') }}</td></tr>@endforelse
            </tbody></table>
        </div>
        <div class="card overflow-x-auto">
            <h2 class="mb-3 font-bold">{{ __('المدن والمناطق') }}</h2>
            <table class="table"><tbody>
                @forelse ($cities as $r)<tr><td class="break-words">{{ $r['name'] }}</td><td class="whitespace-nowrap text-slate-500">{{ __(':count طلب', ['count' => $r['count']]) }}</td><td class="whitespace-nowrap text-end font-semibold tabular-nums">{{ $f($r['total']) }}</td></tr>
                @empty<tr><td class="py-4 text-center text-slate-500">{{ __('لا توجد طلبات في الفترة.') }}</td></tr>@endforelse
            </tbody></table>
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        <div class="card overflow-x-auto">
            <h2 class="mb-3 font-bold">{{ __('طرق الدفع') }}</h2>
            <table class="table"><tbody>
                @forelse ($payments as $r)<tr><td>{{ $r['name'] }}</td><td class="whitespace-nowrap text-slate-500">{{ __(':count طلب', ['count' => $r['count']]) }}</td><td class="whitespace-nowrap text-end font-semibold tabular-nums">{{ $f($r['total']) }}</td></tr>
                @empty<tr><td class="py-4 text-center text-slate-500">{{ __('لا توجد طلبات في الفترة.') }}</td></tr>@endforelse
            </tbody></table>
        </div>
        <div class="card overflow-x-auto">
            <h2 class="mb-3 font-bold">{{ __('الاستلام والشحن') }}</h2>
            <table class="table"><tbody>
                @forelse ($fulfilment as $r)<tr><td>{{ $r['name'] }}</td><td class="whitespace-nowrap text-slate-500">{{ __(':count طلب', ['count' => $r['count']]) }}</td><td class="whitespace-nowrap text-end tabular-nums">@if ($r['fee'] > 0)<span class="text-xs text-slate-500">{{ __('رسوم التوصيل') }}</span> <b>{{ $f($r['fee']) }}</b>@else — @endif</td></tr>
                @empty<tr><td class="py-4 text-center text-slate-500">{{ __('لا توجد طلبات في الفترة.') }}</td></tr>@endforelse
            </tbody></table>
        </div>
    </div>
</x-layouts.app>
