{{-- تتبع المنتج (TAS-3752): المبيعات والطلبات والمخزون والتقييمات والقنوات وسجل التعديلات في صفحة واحدة --}}
<x-layouts.app :title="__('تتبع المنتج: :name', ['name' => $product->name])">
    <x-slot:actions>
        <a href="{{ route('products', ['q' => $product->sku]) }}" class="btn btn-ghost">{{ __('رجوع إلى الأصناف') }}</a>
        @if ($storeUrl)<button type="button" class="btn btn-ghost" data-copy-link="{{ $storeUrl }}">{{ __('نسخ رابط المنتج') }}</button>@endif
        <form method="POST" action="{{ route('products.duplicate', $product) }}">@csrf<button class="btn btn-ghost">{{ __('تكرار المنتج') }}</button></form>
    </x-slot:actions>

    <div class="mb-4 flex flex-wrap items-center gap-3">
        @php $img = $product->imageUrl(); @endphp
        <span class="flex size-14 shrink-0 items-center justify-center overflow-hidden rounded-xl border border-slate-200 bg-slate-50 text-lg font-bold text-slate-400 dark:border-slate-700 dark:bg-slate-800">@if ($img)<img src="{{ $img }}" alt="" class="h-full w-full object-cover">@else{{ mb_substr($product->name, 0, 1) }}@endif</span>
        <div class="min-w-0">
            <div class="text-lg font-bold break-words">{{ $product->name }} @if (! $product->is_active)<span class="badge align-middle">{{ __('موقوف') }}</span>@endif</div>
            <div class="text-sm text-slate-500">#{{ $product->sku }}@if ($product->category) · {{ $product->category->name }}@endif @if ($product->brand) · {{ $product->brand->name }}@endif · {{ number_format((float) $product->price, 2) }}</div>
        </div>
    </div>

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat :label="__('الكمية المبيعة')" :value="rtrim(rtrim(number_format($stats['qty'], 3, '.', ''), '0'), '.')" :hint="__('آخر 30 يومًا: :n', ['n' => rtrim(rtrim(number_format($stats['qty30'], 3, '.', ''), '0'), '.')])" />
        <x-stat :label="__('إيراد المبيعات')" :value="$stats['total']" money tone="good" :hint="__('آخر 30 يومًا: :n', ['n' => number_format($stats['total30'], 2)])" />
        <x-stat :label="__('الفواتير والطلبات')" :value="$stats['invoices']" :hint="__(':n طلب إلكتروني · :r مرتجع', ['n' => $stats['orders'], 'r' => rtrim(rtrim(number_format($stats['returns'], 3, '.', ''), '0'), '.')])" />
        <x-stat :label="__('الرصيد الحالي')" :value="rtrim(rtrim(number_format($stats['stock'], 3, '.', ''), '0'), '.')" :hint="__(':n موقع', ['n' => $locs->count()])" />
    </div>

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            {{-- المبيعات الشهرية لآخر ستة أشهر --}}
            <section class="card">
                <h2 class="mb-3 font-semibold">{{ __('المبيعات الشهرية') }}</h2>
                @php $max = max(1, $months->max() ?? 0); @endphp
                <div class="grid grid-cols-6 items-end gap-2" style="height: 9rem" data-track-months>
                    @foreach (range(5, 0) as $i)
                        @php $m = now()->startOfMonth()->subMonths($i); $v = (float) ($months[$m->format('Y-m')] ?? 0); @endphp
                        <div class="flex h-full flex-col justify-end text-center" title="{{ number_format($v, 2) }}">
                            <div class="mx-auto w-full max-w-10 rounded-t-md bg-slate-900 dark:bg-white" style="height: {{ max(2, round(max(0, $v) / $max * 100)) }}%"></div>
                            <div class="mt-1 text-[11px] text-slate-500">{{ $m->translatedFormat('M') }}</div>
                        </div>
                    @endforeach
                </div>
            </section>

            <section class="card !p-0">
                <h2 class="px-5 pt-4 font-semibold">{{ __('آخر الفواتير') }}</h2>
                <div class="list-scroll"><table class="table">
                    <thead><tr><th>{{ __('الفاتورة') }}</th><th>{{ __('التاريخ') }}</th><th class="text-end">{{ __('الكمية') }}</th><th class="text-end">{{ __('الإجمالي') }}</th></tr></thead>
                    <tbody>
                    @forelse ($invoices as $r)
                        <tr><td><a href="{{ route('invoices.show', $r->public_id) }}" class="font-medium hover:underline">{{ $r->number }}</a>@if ($r->kind === 'credit_note') <span class="badge">{{ __('مرتجع') }}</span>@endif</td>
                            <td class="whitespace-nowrap text-sm text-slate-500" dir="ltr">{{ \Illuminate\Support\Carbon::parse($r->issued_at)->format('Y-m-d H:i') }}</td>
                            <td class="text-end tabular-nums">{{ (float) $r->quantity * (float) $r->unit_factor }}</td><td class="text-end tabular-nums">{{ number_format((float) $r->line_total, 2) }}</td></tr>
                    @empty
                        <x-empty-row :cols="4">{{ __('لم يُبع بعد') }}</x-empty-row>
                    @endforelse
                    </tbody>
                </table></div>
            </section>

            <section class="card !p-0">
                <h2 class="px-5 pt-4 font-semibold">{{ __('الطلبات الإلكترونية') }}</h2>
                <div class="list-scroll"><table class="table">
                    <thead><tr><th>{{ __('الطلب') }}</th><th>{{ __('الحالة') }}</th><th>{{ __('التاريخ') }}</th><th class="text-end">{{ __('الكمية') }}</th><th class="text-end">{{ __('الإجمالي') }}</th></tr></thead>
                    <tbody>
                    @forelse ($orders as $r)
                        <tr><td><a href="{{ route('online-orders.show', $r->public_id) }}" class="font-medium hover:underline">{{ $r->number }}</a></td>
                            <td><span class="badge">{{ __(\App\Models\OnlineOrder::STATUSES[$r->status] ?? $r->status) }}</span></td>
                            <td class="whitespace-nowrap text-sm text-slate-500" dir="ltr">{{ \Illuminate\Support\Carbon::parse($r->created_at)->format('Y-m-d H:i') }}</td>
                            <td class="text-end tabular-nums">{{ (float) $r->quantity }}</td><td class="text-end tabular-nums">{{ number_format((float) $r->line_total, 2) }}</td></tr>
                    @empty
                        <x-empty-row :cols="5">{{ __('لا طلبات إلكترونية لهذا الصنف') }}</x-empty-row>
                    @endforelse
                    </tbody>
                </table></div>
            </section>

            <section class="card !p-0">
                <div class="flex items-center justify-between gap-2 px-5 pt-4"><h2 class="font-semibold">{{ __('حركة المخزون') }}</h2>@if ($canReports)<a href="{{ route('reports.show', ['stock-movements', 'product' => $product->id]) }}" class="text-sm font-medium hover:underline">{{ __('كرت الصنف كاملًا') }}</a>@endif</div>
                <div class="list-scroll"><table class="table">
                    <thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('الحركة') }}</th><th>{{ __('الموقع') }}</th><th class="text-end">{{ __('الكمية') }}</th><th>{{ __('بواسطة') }}</th></tr></thead>
                    <tbody>
                    @forelse ($movements as $m)
                        <tr><td class="whitespace-nowrap text-sm text-slate-500" dir="ltr">{{ \Illuminate\Support\Carbon::parse($m->created_at)->format('Y-m-d H:i') }}</td>
                            <td>{{ __($reasons[$m->reason] ?? $m->reason) }}</td><td class="text-sm">{{ $m->code }} · {{ $m->location }}</td>
                            <td @class(['text-end tabular-nums', 'text-rose-600 dark:text-rose-400' => (float) $m->quantity < 0])><bdi dir="ltr">{{ (float) $m->quantity > 0 ? '+' : '' }}{{ (float) $m->quantity }}</bdi></td><td class="text-sm text-slate-500">{{ $m->user ?? '—' }}</td></tr>
                    @empty
                        <x-empty-row :cols="5">{{ __('لا حركات مخزون بعد') }}</x-empty-row>
                    @endforelse
                    </tbody>
                </table></div>
            </section>
        </div>

        <div class="space-y-4">
            {{-- قنوات العرض: أين يظهر الصنف للبيع --}}
            <section class="card">
                <h2 class="font-semibold">{{ __('قنوات العرض') }}</h2>
                <p class="mb-3 text-xs text-slate-500">{{ __('اختر أين يظهر الصنف للبيع. الصنف الموقوف لا يظهر في أي قناة.') }}</p>
                <form method="POST" action="{{ route('products.channels', $product) }}" class="space-y-2" data-track-channels>
                    @csrf @method('PUT')
                    @foreach ($channels as $key => [$cLabel, $cHint])
                        <label class="fd-check"><input type="checkbox" name="channels[]" value="{{ $key }}" @checked($product->showsIn($key))><span><span class="block font-medium">{{ __($cLabel) }}</span><span class="text-xs text-slate-500">{{ __($cHint) }}</span></span></label>
                    @endforeach
                    @foreach (array_diff_key(\App\Models\Product::CHANNELS, $channels) as $key => $c)
                        @if ($product->showsIn($key))<input type="hidden" name="channels[]" value="{{ $key }}">@endif
                    @endforeach
                    <button class="btn btn-primary w-full">{{ __('حفظ القنوات') }}</button>
                </form>
            </section>

            <section class="card">
                <h2 class="mb-2 font-semibold">{{ __('الرصيد حسب الموقع') }}</h2>
                @forelse ($locs as $l)
                    <div class="flex justify-between border-b border-slate-100 py-1.5 text-sm last:border-0 dark:border-slate-800"><span>{{ $l->branch }} · {{ $l->location }}</span><b class="tabular-nums">{{ (float) $l->quantity }}</b></div>
                @empty
                    <p class="text-sm text-slate-500">{{ __('لا رصيد مسجل') }}</p>
                @endforelse
            </section>

            <section class="card">
                <h2 class="mb-2 font-semibold">{{ __('التقييمات') }} @if ($product->rating_count)<span class="text-sm font-normal text-slate-500">★ {{ number_format((float) $product->rating_avg, 1) }} ({{ $product->rating_count }})</span>@endif</h2>
                @forelse ($reviews as $r)
                    <div class="border-b border-slate-100 py-2 text-sm last:border-0 dark:border-slate-800"><div class="flex justify-between"><b>{{ $r->author }}</b><span aria-label="{{ __(':n من 5', ['n' => $r->rating]) }}">{{ str_repeat('★', (int) $r->rating) }}{{ str_repeat('☆', 5 - (int) $r->rating) }}</span></div>@if ($r->body)<p class="mt-1 text-slate-600 dark:text-slate-300">{{ $r->body }}</p>@endif</div>
                @empty
                    <p class="text-sm text-slate-500">{{ __('لا تقييمات بعد') }}</p>
                @endforelse
            </section>

            <section class="card">
                <h2 class="mb-2 font-semibold">{{ __('سجل التعديلات') }}</h2>
                <ol class="space-y-3" data-track-log>
                    @forelse ($logs as $log)
                        <li class="text-sm">
                            <div class="flex flex-wrap justify-between gap-1"><b>{{ __(\App\Models\ProductLog::ACTIONS[$log->action] ?? $log->action) }}</b><span class="text-xs text-slate-500" dir="ltr">{{ $log->created_at?->format('Y-m-d H:i') }}</span></div>
                            <div class="text-xs text-slate-500">{{ $log->user?->name ?? __('النظام') }}@if ($log->note) · {{ $log->note }}@endif</div>
                            @foreach ($log->changes ?? [] as $field => [$before, $after])
                                <div class="mt-0.5 text-xs">{{ __(\App\Models\ProductLog::FIELDS[$field] ?? $field) }}: <span class="text-slate-500 line-through">{{ $log->display($field, $before, $names) }}</span> <span class="inline-block rtl:rotate-180" aria-hidden="true">→</span> <span class="font-medium">{{ $log->display($field, $after, $names) }}</span></div>
                            @endforeach
                        </li>
                    @empty
                        <li class="text-sm text-slate-500">{{ __('لا تعديلات مسجلة بعد') }}</li>
                    @endforelse
                </ol>
            </section>
        </div>
    </div>
</x-layouts.app>
