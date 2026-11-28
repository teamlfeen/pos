@php
    use App\Services\Seasonality as S;
    $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 1), '0'), '.') ?: '0';
    $badge = fn (string $a) => match ($a) {
        'prepare', 'peak' => 'bg-slate-900 text-white dark:bg-white dark:text-slate-900',
        'reduce', 'slow' => 'border border-slate-400 text-slate-700 dark:border-slate-500 dark:text-slate-200',
        default => 'bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400',
    };
    // شدة اللون حسب المؤشر (لون واحد بدرجات: فاتح = بيع أقل، غامق = بيع أكثر)
    $items = fn (int $n) => match (true) { $n === 1 => __('صنف واحد'), $n === 2 => __('صنفان'), $n <= 10 => __(':n أصناف', ['n' => $n]), default => __(':n صنفًا', ['n' => $n]) };
    $shade = fn (float $i) => (int) round(min(100, max(6, $i / 2 * 100)));
@endphp
<x-layouts.app :title="__('موسمية المبيعات')">
    <x-slot:actions>
        @if ($canImport)<button type="button" class="btn btn-ghost" onclick="openForm('dlg-history')">{{ __('استيراد سجل مبيعات سابق') }}</button>@endif
        <a href="{{ route('smart-reorder.index') }}" class="btn btn-primary">{{ __('الطلبيات الذكية') }}</a>
    </x-slot:actions>

    <p class="mb-4 max-w-3xl text-sm text-slate-500">{{ __('يحلل صافي المبيعات الشهرية لكل صنف (البيع ناقص المرتجع) ليحدد أشهر الذروة والركود، ومتى تطلب الصنف قبل موسمه، ومتى تخفّض الكميات. يلزم 12 شهرًا من المبيعات على الأقل، ويمكنك استيراد مبيعات الأشهر السابقة من نظامك القديم. الطلبيات الذكية تأخذ معامل الموسم في حساب الكميات المقترحة.') }}</p>

    <div class="mb-4 grid grid-cols-2 gap-3 xl:grid-cols-4">
        <x-stat :label="__('اطلب الآن')" :value="$counts['prepare'] ?? 0" :tone="($counts['prepare'] ?? 0) ? 'warn' : null" :hint="__('ذروتها خلال شهرين')" />
        <x-stat :label="__('في موسم الذروة')" :value="$counts['peak'] ?? 0" :hint="__('حافظ على مخزون أعلى')" />
        <x-stat :label="__('خفّض الطلب')" :value="($counts['reduce'] ?? 0) + ($counts['slow'] ?? 0)" :hint="__('ركود حالي أو قادم')" />
        <x-stat :label="__('أصناف محللة')" :value="$rows->count()" :hint="$historyMonths ? __('مع :n شهرًا من السجل المستورد', ['n' => $historyMonths]) : __('من مبيعات النظام')" />
    </div>

    <form class="mb-4 flex flex-wrap items-end gap-2">
        <div><label class="label">{{ __('الموقع') }}</label><select name="location" class="input !py-1.5 text-sm" onchange="this.form.submit()"><option value="">{{ __('كل المواقع') }}</option>@foreach ($locations as $l)<option value="{{ $l->id }}" @selected($location?->id === $l->id)>{{ $l->branch->code }} · {{ $l->name }}</option>@endforeach</select></div>
        <div><label class="label">{{ __('التصنيف') }}</label><select name="category" class="input !py-1.5 text-sm" onchange="this.form.submit()"><option value="">{{ __('كل التصنيفات') }}</option>@foreach ($categories as $c)<option value="{{ $c->id }}" @selected((int) request('category') === $c->id)>{{ $c->name }}</option>@endforeach</select></div>
        <div class="min-w-48 flex-1 sm:flex-none"><label class="label" for="ss-q">{{ __('بحث') }}</label><input id="ss-q" name="q" value="{{ request('q') }}" class="input !py-1.5 text-sm" placeholder="{{ __('اسم الصنف أو رمزه') }}"></div>
        @if ($action)<input type="hidden" name="action" value="{{ $action }}">@endif
        <button class="btn btn-ghost !py-1.5">{{ __('عرض') }}</button>
    </form>

    <div class="card min-w-0 !pt-2" data-tabs="season">
        <div class="tabs mb-4" role="tablist" aria-label="{{ __('أقسام الموسمية') }}">
            <button type="button" role="tab" class="tab" data-tab="products">{{ __('الأصناف') }} <span class="tab-count">{{ $rows->count() }}</span></button>
            <button type="button" role="tab" class="tab" data-tab="calendar">{{ __('تقويم المواسم') }}</button>
        </div>

        <section data-panel="products" role="tabpanel">
            <div class="mb-3 flex flex-wrap gap-2">
                <a href="{{ request()->fullUrlWithQuery(['action' => null]) }}" @class(['btn !px-3 !py-1', 'btn-primary' => ! $action, 'btn-ghost' => $action])>{{ __('الكل') }}</a>
                @foreach (S::ACTIONS as $k => $l)
                    @if ($counts[$k] ?? 0)<a href="{{ request()->fullUrlWithQuery(['action' => $k]) }}" @class(['btn !px-3 !py-1', 'btn-primary' => $action === $k, 'btn-ghost' => $action !== $k])>{{ __($l) }} <span class="text-xs tabular-nums opacity-70">{{ $counts[$k] }}</span></a>@endif
                @endforeach
            </div>
            <div class="overflow-x-auto">
                <table class="table">
                    <thead><tr>
                        <th>{{ __('الصنف') }}</th>
                        <th class="min-w-64">{{ __('المبيعات حسب الشهر') }} <span class="font-normal text-slate-400">({{ __('الأغمق = بيع أكثر') }})</span></th>
                        <th>{{ __('أشهر الذروة') }}</th>
                        <th>{{ __('الإجراء الآن') }}</th>
                        <th class="text-end">{{ __('توقع هذا الشهر') }}</th>
                        <th class="text-end">{{ __('المخزون') }}</th>
                    </tr></thead>
                    <tbody>
                    @forelse ($rows as $p)
                        @php $s = $p->season; @endphp
                        <tr>
                            <td class="min-w-40"><a href="{{ route('seasonality.show', [$p, 'location' => $location?->id]) }}" class="font-medium hover:underline">{{ $p->name }}</a>@if ($p->sku)<div class="text-xs text-slate-500" dir="ltr">{{ $p->sku }}</div>@endif</td>
                            <td>
                                @if ($s['status'] === 'ok')
                                    <div class="flex gap-0.5 text-slate-900 dark:text-white" role="img" aria-label="{{ __('مؤشر المبيعات الشهري') }}">
                                        @foreach (S::MONTHS as $m => $name)
                                            <span @class(['h-6 flex-1 rounded-sm', 'ring-2 ring-slate-900 ring-offset-1 ring-offset-white dark:ring-white dark:ring-offset-slate-900' => $m === $month])
                                                style="background: color-mix(in srgb, currentColor {{ $shade($s['index'][$m]) }}%, transparent)"
                                                title="{{ __($name) }}: {{ __(S::LEVELS[$s['levels'][$m]]) }} — {{ __('متوسط :n شهريًا', ['n' => $qty($s['avg'][$m])]) }} (×{{ number_format($s['index'][$m], 2) }})"></span>
                                        @endforeach
                                    </div>
                                    <div class="mt-1 flex justify-between text-[10px] text-slate-400"><span>{{ __('يناير') }}</span><span>{{ __('يونيو') }}</span><span>{{ __('ديسمبر') }}</span></div>
                                @else
                                    <span class="text-xs text-slate-500">{{ $s['status'] === 'short' ? ($s['span'] > 10 ? __('بيانات :n شهرًا فقط — تلزم 12 شهرًا', ['n' => $s['span']]) : __('بيانات :n أشهر فقط — تلزم 12 شهرًا', ['n' => $s['span']])) : __('لا توجد مبيعات مكتملة بعد') }}</span>
                                @endif
                            </td>
                            <td class="text-sm">{{ $s['peaks'] ? collect($s['peaks'])->map(fn ($m) => __(S::MONTHS[$m]))->join(__('، ')) : '—' }}@foreach ($s['hijri'] as $e => $l)<div class="mt-1 text-xs font-medium">{{ __('مرتبط بـ:name', ['name' => __(\App\Support\HijriSeasons::EVENTS[$e])]) }} (×{{ number_format($l['lift'], 1) }})</div>@endforeach</td>
                            <td><span class="inline-block whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-medium {{ $badge($s['action']) }}">{{ __(S::ACTIONS[$s['action']]) }}</span>@if ($s['action_note'])<div class="mt-1 text-xs text-slate-500">{{ $s['action_note'] }}</div>@endif</td>
                            <td class="text-end tabular-nums">{{ $s['forecast'] ? $qty(array_values($s['forecast'])[0]) : '—' }}<div class="text-xs text-slate-500">{{ __('بيع حتى الآن :n', ['n' => $qty($s['this_month'])]) }}</div></td>
                            <td class="text-end tabular-nums">{{ $qty($p->stock_qty) }}@if ($p->cover_months !== null)<div class="text-xs text-slate-500">{{ __('يكفي :n شهر', ['n' => $qty($p->cover_months)]) }}</div>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-10 text-center text-slate-500">{{ __('لا توجد مبيعات للتحليل.') }}@if ($canImport) {{ __('استورد سجل المبيعات السابق لتظهر الموسمية من اليوم الأول.') }}@endif</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section data-panel="calendar" role="tabpanel" hidden>
            <div class="mb-4 grid gap-3 sm:grid-cols-2">
                @foreach (\App\Support\HijriSeasons::EVENTS as $e => $name)
                    @php [$from, $to] = \App\Support\HijriSeasons::next($e, now(config('app.display_timezone'))->toImmutable()) ?? [null, null]; $linked = $rows->filter(fn ($p) => isset($p->season['hijri'][$e])); @endphp
                    @if ($from)
                        <div class="rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                            <div class="flex flex-wrap items-baseline justify-between gap-2"><span class="font-bold">{{ __($name) }}</span><span class="text-sm text-slate-500">{{ __('من :from إلى :to (تقريبي)', ['from' => S::day($from->toDateString()), 'to' => S::day($to->toDateString()).' '.$to->year]) }}</span></div>
                            <div class="mt-1 text-sm">{{ $linked->isNotEmpty() ? __('أصناف يرتفع بيعها في الموسم: :items — اطلبها قبل :date.', ['items' => $linked->pluck('name')->join(__('، ')), 'date' => S::day($from->subDays(30)->toDateString())]) : __('لا توجد أصناف يرتفع بيعها في هذا الموسم بشكل واضح.') }}</div>
                        </div>
                    @endif
                @endforeach
            </div>
            <p class="mb-3 text-sm text-slate-500">{{ __('مواسم رمضان والحج تتقدم نحو 11 يومًا كل سنة، لذلك تُحسب من تاريخها الفعلي. لكل شهر ميلادي: الأصناف التي تبلغ ذروتها فيه، والأصناف التي يجب طلبها فيه استعدادًا لذروة الشهر التالي، وعدد الأصناف الراكدة.') }}</p>
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                @foreach ($calendar as $m => $c)
                    <div @class(['min-w-0 rounded-xl border p-3', 'border-slate-900 dark:border-white' => $m === $month, 'border-slate-200 dark:border-slate-700' => $m !== $month])>
                        <div class="mb-2 flex items-center justify-between"><span class="font-bold">{{ __($c['name']) }}</span>@if ($m === $month)<span class="rounded-full bg-slate-900 px-2 py-0.5 text-[11px] text-white dark:bg-white dark:text-slate-900">{{ __('الشهر الحالي') }}</span>@endif</div>
                        <div class="text-xs font-semibold text-slate-500">{{ __('ذروة') }}</div>
                        <ul class="mb-2 mt-1 space-y-0.5 text-sm">
                            @forelse ($c['peak']->take(5) as $p)<li class="flex justify-between gap-2"><a href="{{ route('seasonality.show', $p) }}" class="truncate hover:underline">{{ $p->name }}</a><span class="shrink-0 tabular-nums text-slate-500">×{{ number_format($p->season['index'][$m], 1) }}</span></li>@empty<li class="text-slate-400">—</li>@endforelse
                            @if ($c['peak']->count() > 5)<li class="text-xs text-slate-500">{{ $c['peak']->count() - 5 > 2 ? __('و:items أخرى', ['items' => $items($c['peak']->count() - 5)]) : __('و:items', ['items' => $items($c['peak']->count() - 5)]) }}</li>@endif
                        </ul>
                        <div class="text-xs font-semibold text-slate-500">{{ __('اطلب في هذا الشهر') }}</div>
                        <div class="mt-1 text-sm">{{ $c['order']->isNotEmpty() ? $c['order']->take(4)->pluck('name')->join(__('، ')).($c['order']->count() > 4 ? '…' : '') : '—' }}</div>
                        @if ($c['low']->isNotEmpty())<div class="mt-2 text-xs text-slate-500">{{ __('في ركود:') }} {{ $items($c['low']->count()) }}</div>@endif
                    </div>
                @endforeach
            </div>
        </section>
    </div>

    @if ($canImport)
        <x-form-dialog id="dlg-history" :label="__('سجل مبيعات سابق')" :action="route('seasonality.import')" :hint="__('مبيعات الأشهر قبل بدء العمل على النظام، لتظهر الموسمية مباشرة.')">
            <div class="sm:col-span-2"><label class="label" for="ss-file">{{ __('ملف CSV') }}</label><input id="ss-file" type="file" name="file" accept=".csv,text/csv" class="input" required></div>
            <div class="rounded-lg bg-slate-50 p-3 text-xs leading-6 text-slate-600 sm:col-span-2 dark:bg-slate-800/60 dark:text-slate-300">
                {{ __('ثلاثة أعمدة: رمز الصنف، الشهر (YYYY-MM)، الكمية المباعة بالوحدة الأساسية.') }}
                <pre class="mt-1 font-mono" dir="ltr">sku,month,quantity
SKU-001,2025-01,42
SKU-001,2025-02,37</pre>
                {{ __('إعادة استيراد الشهر نفسه تستبدل كميته. الشهر الحالي لا يُقبل لأنه غير مكتمل.') }}
            </div>
        </x-form-dialog>
        <script>document.querySelector('#dlg-history form').enctype = 'multipart/form-data';</script>
    @endif
</x-layouts.app>
