@php
    use App\Services\StockTurnover as ST;
    $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
    $money = fn ($v) => number_format((float) $v, 2);
    $speedBadge = ['fast' => 'badge-good', 'medium' => '', 'slow' => 'badge-warn', 'dead' => 'badge-bad', 'new' => ''];
    $fastDue = $all->where('speed', 'fast')->where('below', true)->where('draft', false);
    $query = fn (array $over = []) => array_filter(array_merge($f, $over), fn ($v) => $v !== '' && $v !== null);
    $days = fn ($n) => trans_choice('{0} اليوم|{1} يوم واحد|{2} يومان|[3,10] :count أيام|[11,*] :count يومًا', (int) $n, ['count' => (int) $n]);
    // التغطية بوحدتها: أيام قبل الشهرين، ثم أشهر، ثم «أكثر من سنة»
    $cover = fn ($n) => $n >= 365 ? __('أكثر من سنة') : ($n >= 60 ? trans_choice('{1} شهر|{2} شهران|[3,10] :count أشهر|[11,*] :count شهرًا', intdiv((int) $n, 30), ['count' => intdiv((int) $n, 30)]) : $days($n));
@endphp
<x-layouts.app :title="__('دوران المخزون')" :subtitle="__('سرعة بيع كل صنف وخامة، وأيام التغطية، وحد الطلب من سرعة البيع ومدة التوريد')">
    <x-slot:actions>
        <button type="button" class="btn btn-ghost border border-slate-300 dark:border-slate-700" onclick="openForm('dlg-turnover', @js($settings), @js(route('stock-turnover.settings')))">{{ __('الإعدادات') }}</button>
        @can('stock')
            <form method="POST" action="{{ route('stock-turnover.levels', $query()) }}">@csrf
                <button class="btn btn-ghost border border-slate-300 dark:border-slate-700" data-turnover-levels>{{ __('طبّق حدود الطلب المقترحة') }}</button>
            </form>
        @endcan
        @if ($fastDue->isNotEmpty() && auth()->user()->can('purchase'))
            <form method="POST" action="{{ route('stock-turnover.order', array_filter(['location' => $f['location']])) }}">@csrf
                <button class="btn btn-primary" data-turnover-order>{{ __('اطلب السريعة التي بلغت حدها (:n)', ['n' => $fastDue->count()]) }}</button>
            </form>
        @endif
    </x-slot:actions>

    @error('turnover')<div class="mb-4 rounded-lg bg-rose-50 p-3 text-sm text-rose-700 dark:bg-rose-950 dark:text-rose-300">{{ $message }}</div>@enderror

    <div class="mb-4 grid grid-cols-2 gap-3 xl:grid-cols-5" data-turnover-stats>
        <x-stat :label="__('أصناف سريعة')" :value="$all->where('speed', 'fast')->count()" :hint="__(':n منها بلغت حد الطلب', ['n' => $fastDue->count()])" :tone="$fastDue->isNotEmpty() ? 'warn' : null" :href="route('stock-turnover.index', $query(['speed' => 'fast']))" />
        <x-stat :label="__('تحتاج طلبًا الآن')" :value="$all->where('below', true)->count()" :hint="__('الرصيد مع المطلوب لا يتجاوز الحد المقترح')" :href="route('stock-turnover.index', $query(['speed' => 'order']))" />
        <x-stat :label="__('بطيئة وراكدة')" :value="$all->whereIn('speed', ['slow', 'dead'])->count()" :hint="__('قيمتها :amount بالتكلفة', ['amount' => $money($all->whereIn('speed', ['slow', 'dead'])->sum('value'))])" :tone="$all->where('speed', 'dead')->isNotEmpty() ? 'bad' : null" :href="route('stock-turnover.index', $query(['speed' => 'slow']))" />
        <x-stat :label="__('صلاحية قريبة')" :value="$all->where('expiring', true)->count()" :hint="__('تنتهي خلال :n يومًا، وتُصرف أولًا', ['n' => $settings['expiry_days']])" :tone="$all->where('expiring', true)->isNotEmpty() ? 'bad' : null" :href="route('stock-turnover.index', $query(['speed' => 'expiring']))" />
        <x-stat :label="__('قيمة المخزون')" :value="$all->sum('value')" money :hint="__('استهلاك :amount في :n يومًا', ['amount' => $money($all->sum('used_value')), 'n' => ($all->first()['weeks'] ?? 0) * 7])" />
    </div>

    <div class="mb-4 grid gap-3 lg:grid-cols-[auto_1fr]">
        {{-- مصفوفة ABC/XYZ: القيمة في الصفوف والانتظام في الأعمدة، والخانة تفتح أصنافها --}}
        <div class="card !p-3" data-turnover-matrix>
            <div class="mb-2 text-sm font-semibold">{{ __('تحليل ABC/XYZ') }}</div>
            <table class="text-center text-sm">
                <tr><td></td>@foreach (ST::XYZ as $x => $xl)<td class="px-2 pb-1 text-xs text-slate-500" title="{{ __($xl) }}">{{ $x }}<div class="font-normal">{{ __($xl) }}</div></td>@endforeach</tr>
                @foreach (ST::ABC as $a => $al)
                    <tr>
                        <td class="pe-2 text-start text-xs text-slate-500" title="{{ __($al) }}"><b class="text-slate-700 dark:text-slate-200">{{ $a }}</b> {{ __($al) }}</td>
                        @foreach (ST::XYZ as $x => $xl)
                            @php $n = $all->where('abc', $a)->where('xyz', $x)->count(); $on = $f['abc'] === $a && $f['xyz'] === $x; @endphp
                            <td class="p-0.5"><a href="{{ route('stock-turnover.index', $query($on ? ['abc' => '', 'xyz' => ''] : ['abc' => $a, 'xyz' => $x])) }}" @class(['block min-w-14 rounded-lg px-2 py-1.5 tabular-nums', 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => $on, 'bg-slate-100 dark:bg-slate-800' => ! $on && $n, 'text-slate-300 dark:text-slate-600' => ! $n])>{{ $n }}</a></td>
                        @endforeach
                    </tr>
                @endforeach
            </table>
            <p class="mt-2 max-w-xs text-xs text-slate-500">{{ __('AX وAY تحتاج متابعة يومية، وCZ أقل أولوية.') }}</p>
        </div>

        <form method="GET" class="card flex flex-wrap content-start items-end gap-2 !p-3">
            <div class="min-w-48 flex-1"><label class="label">{{ __('بحث') }}</label><input name="q" value="{{ $f['q'] }}" class="input !py-1.5 text-sm" placeholder="{{ __('اسم الصنف أو الرمز') }}"></div>
            <div><label class="label">{{ __('السرعة') }}</label>
                <select name="speed" class="input !py-1.5 text-sm" onchange="this.form.submit()">
                    <option value="">{{ __('الكل') }} ({{ $all->count() }})</option>
                    <option value="order" @selected($f['speed'] === 'order')>{{ __('تحتاج طلبًا الآن') }} ({{ $all->where('below', true)->count() }})</option>
                    @foreach (ST::SPEEDS as $k => [$l])<option value="{{ $k }}" @selected($f['speed'] === $k)>{{ __($l) }} ({{ $all->where('speed', $k)->count() }})</option>@endforeach
                    <option value="expiring" @selected($f['speed'] === 'expiring')>{{ __('صلاحية قريبة') }} ({{ $all->where('expiring', true)->count() }})</option>
                </select>
            </div>
            <div><label class="label">{{ __('القيمة') }}</label><select name="abc" class="input !py-1.5 text-sm" onchange="this.form.submit()"><option value="">{{ __('الكل') }}</option>@foreach (ST::ABC as $k => $l)<option value="{{ $k }}" @selected($f['abc'] === $k)>{{ $k }}: {{ __($l) }}</option>@endforeach</select></div>
            <div><label class="label">{{ __('الانتظام') }}</label><select name="xyz" class="input !py-1.5 text-sm" onchange="this.form.submit()"><option value="">{{ __('الكل') }}</option>@foreach (ST::XYZ as $k => $l)<option value="{{ $k }}" @selected($f['xyz'] === $k)>{{ $k }}: {{ __($l) }}</option>@endforeach</select></div>
            <div><label class="label">{{ __('النوع') }}</label><select name="kind" class="input !py-1.5 text-sm" onchange="this.form.submit()"><option value="">{{ __('الأصناف والخامات') }}</option><option value="item" @selected($f['kind'] === 'item')>{{ __('أصناف البيع') }}</option><option value="material" @selected($f['kind'] === 'material')>{{ __('الخامات') }}</option></select></div>
            @if ($locations->count() > 1)
                <div><label class="label">{{ __('الموقع') }}</label><select name="location" class="input !py-1.5 text-sm" onchange="this.form.submit()"><option value="">{{ __('كل المواقع') }}</option>@foreach ($locations as $l)<option value="{{ $l->id }}" @selected($f['location'] === $l->id)>{{ $l->branch?->name }} · {{ $l->name }}</option>@endforeach</select></div>
            @endif
            <button class="btn btn-ghost border border-slate-300 !py-1.5 text-sm dark:border-slate-700">{{ __('عرض') }}</button>
        </form>
    </div>

    {{-- الجوال: بطاقة لكل صنف بدل الجدول العريض --}}
    <div class="space-y-2 md:hidden" data-turnover-cards>
        @forelse ($rows as $r)
            <div class="card !p-3">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <div class="font-medium">{{ $r['name'] }}@if ($r['material'])<span class="badge ms-1">{{ __('خامة') }}</span>@endif</div>
                        <div class="text-xs text-slate-500"><bdi dir="ltr">{{ $r['sku'] }}</bdi> · {{ __('بيع في :n من :m أسبوعًا', ['n' => $r['weeks_active'], 'm' => $r['weeks']]) }}</div>
                    </div>
                    <div class="flex shrink-0 gap-1"><span class="badge {{ $speedBadge[$r['speed']] }}">{{ __(ST::SPEEDS[$r['speed']][0]) }}</span><span class="badge">{{ $r['abc'] }}{{ $r['xyz'] }}</span></div>
                </div>
                <dl class="mt-2 grid grid-cols-3 gap-2 text-sm">
                    <div><dt class="text-xs text-slate-500">{{ __('الرصيد') }}</dt><dd class="tabular-nums">{{ $q($r['stock']) }} <span class="text-xs text-slate-500">{{ __($r['unit']) }}</span></dd></div>
                    <div><dt class="text-xs text-slate-500">{{ __('يكفي') }}</dt><dd>{{ $r['cover'] === null ? '—' : $cover(floor($r['cover'])) }}</dd></div>
                    <div><dt class="text-xs text-slate-500">{{ __('حد الطلب') }}</dt><dd class="tabular-nums">{{ $r['rop'] > 0 ? $q($r['rop']) : '—' }}</dd></div>
                </dl>
                @if ($r['below'] || $r['expiring'] || $r['on_order'] > 0 || $r['draft'])
                    <div class="mt-2 flex flex-wrap items-center gap-1 text-xs">
                        @if ($r['below'])<span class="badge badge-warn">{{ __('بلغ حد الطلب') }}</span>@endif
                        @if ($r['expiring'])<span class="badge badge-bad">{{ $r['expires_in'] < 0 ? __('فيه دفعة منتهية') : __('تنتهي خلال :d', ['d' => $days($r['expires_in'])]) }}</span>@endif
                        @if ($r['on_order'] > 0)<span class="text-slate-500">{{ __('مطلوب :n في أوامر مفتوحة', ['n' => $q($r['on_order'])]) }}</span>@endif
                        @if ($r['draft'])<span class="text-slate-500">{{ __('في مسودة أمر شراء') }}</span>@endif
                    </div>
                @endif
            </div>
        @empty
            <div class="card text-center text-sm text-slate-500">{{ __('لا توجد أصناف بهذا الاختيار. الأصناف تظهر هنا بعد أول بيع أو استلام.') }}</div>
        @endforelse
    </div>

    <div class="card hidden overflow-x-auto p-0 md:block">
        <table class="table min-w-[64rem]" data-turnover-table>
            <thead><tr>
                <th>{{ __('الصنف') }}</th><th>{{ __('التصنيف') }}</th><th>{{ __('البيع اليومي') }}</th><th>{{ __('الرصيد') }}</th><th>{{ __('يكفي') }}</th>
                <th title="{{ __('كم مرة يتجدد الرصيد الحالي في السنة بسرعة البيع الحالية') }}">{{ __('الدوران السنوي') }}</th><th>{{ __('حد الطلب') }}</th><th>{{ __('الحالة') }}</th>
            </tr></thead>
            <tbody>
            @forelse ($rows as $r)
                <tr data-turnover-row="{{ $r['speed'] }}" @if ($r['below'])data-turnover-below @endif>
                    <td>
                        @if ($r['public_id'])<a href="{{ route('products.show', $r['public_id']) }}" class="font-medium hover:underline">{{ $r['name'] }}</a>@else<span class="font-medium">{{ $r['name'] }}</span>@endif
                        @if ($r['material'])<span class="badge ms-1">{{ __('خامة') }}</span>@endif
                        <div class="text-xs text-slate-500"><bdi dir="ltr">{{ $r['sku'] }}</bdi>@if ($locations->count() > 1) · {{ $r['location'] }}@endif</div>
                    </td>
                    <td class="whitespace-nowrap">
                        <span class="badge {{ $speedBadge[$r['speed']] }}">{{ __(ST::SPEEDS[$r['speed']][0]) }}</span>
                        <span class="badge" title="{{ __(ST::ABC[$r['abc']]) }} · {{ __(ST::XYZ[$r['xyz']]) }}">{{ $r['abc'] }}{{ $r['xyz'] }}</span>
                        <div class="mt-1 text-xs text-slate-500">{{ __('بيع في :n من :m أسبوعًا', ['n' => $r['weeks_active'], 'm' => $r['weeks']]) }}</div>
                    </td>
                    <td class="tabular-nums whitespace-nowrap">{{ $q($r['velocity']) }} <span class="text-xs text-slate-500">{{ __($r['unit']) }}</span></td>
                    <td class="tabular-nums whitespace-nowrap">{{ $q($r['stock']) }}<div class="text-xs text-slate-500">{{ $money($r['value']) }}</div></td>
                    <td class="whitespace-nowrap text-sm">{{ $r['cover'] === null ? '—' : $cover(floor($r['cover'])) }}</td>
                    <td class="tabular-nums">{{ $r['turnover'] === null ? '—' : '×'.$r['turnover'] }}</td>
                    <td class="whitespace-nowrap text-sm">
                        @if ($r['rop'] > 0)
                            <span class="tabular-nums font-semibold">{{ $q($r['rop']) }}</span>
                            @if (abs($r['rop'] - $r['reorder_level']) > 0.0005)<span class="text-xs text-slate-500">({{ __('الحالي :n', ['n' => $q($r['reorder_level'])]) }})</span>@endif
                            <div class="text-xs text-slate-500" title="{{ __('مخزون الأمان :n', ['n' => $q($r['safety'])]) }}">{{ $r['lead_measured'] ? __('توريد :d فعلي', ['d' => $days($r['lead'])]) : __('توريد :d افتراضي', ['d' => $days($r['lead'])]) }}@if ($r['supplier']) · {{ $r['supplier'] }}@endif</div>
                        @else
                            <span class="text-slate-400">—</span>
                        @endif
                    </td>
                    <td class="text-sm">
                        @if ($r['below'])<span class="badge badge-warn">{{ __('بلغ حد الطلب') }}</span>@endif
                        @if ($r['on_order'] > 0)<div class="text-xs text-slate-500">{{ __('مطلوب :n في أوامر مفتوحة', ['n' => $q($r['on_order'])]) }}</div>@endif
                        @if ($r['draft'])@can('purchase')<a href="{{ route('purchase-orders.index') }}" class="block text-xs text-slate-500 hover:underline">{{ __('في مسودة أمر شراء') }}</a>@else<div class="text-xs text-slate-500">{{ __('في مسودة أمر شراء') }}</div>@endcan @endif
                        @if ($r['expiring'])<a href="{{ route('batches.index') }}" class="badge badge-bad hover:underline">{{ $r['expires_in'] < 0 ? __('فيه دفعة منتهية') : __('تنتهي خلال :d', ['d' => $days($r['expires_in'])]) }}</a>@endif
                        @if (in_array($r['speed'], ['slow', 'dead'], true) && $r['value'] > 0 && ! $r['material'])
                            @can('settings')<a href="{{ route('promotions.slow-stock') }}" class="block text-xs font-medium hover:underline">{{ __('عرض تصريف أو نقل لفرع آخر') }}</a>@endcan
                        @endif
                    </td>
                </tr>
            @empty
                <x-empty-row cols="8">{{ __('لا توجد أصناف بهذا الاختيار. الأصناف تظهر هنا بعد أول بيع أو استلام.') }}</x-empty-row>
            @endforelse
            </tbody>
        </table>
    </div>
    <p class="mt-3 text-xs text-slate-500">{{ __('حد الطلب المقترح = البيع اليومي × مدة التوريد + مخزون الأمان لمستوى خدمة :s%. ومدة التوريد مقيسة من أوامر الشراء السابقة لكل مورد. والأصناف ذات الدفعات تُصرف بالأقرب انتهاءً تلقائيًا.', ['s' => $settings['service']]) }}</p>

    <x-form-dialog id="dlg-turnover" :label="__('الإعدادات')" :title="__('إعدادات دوران المخزون')" :action="route('stock-turnover.settings')">
        <div><label class="label">{{ __('فترة الحساب (يوم)') }}</label><input name="window" type="number" min="28" max="365" required class="input"></div>
        <div><label class="label">{{ __('سريع: رصيده لا يكفي أكثر من (يوم)') }}</label><input name="fast_days" type="number" min="3" max="60" required class="input"></div>
        <div><label class="label">{{ __('بطيء: رصيده يكفي أكثر من (يوم)') }}</label><input name="slow_days" type="number" min="15" max="365" required class="input"></div>
        <div><label class="label">{{ __('مدة التوريد الافتراضية (يوم)') }}</label><input name="lead_days" type="number" min="1" max="60" required class="input"></div>
        <div><label class="label">{{ __('مستوى الخدمة') }}</label><select name="service" class="input" required>@foreach (array_keys(ST::SERVICE) as $v)<option value="{{ $v }}">{{ $v }}%</option>@endforeach</select></div>
        <div><label class="label">{{ __('تنبيه الصلاحية قبل (يوم)') }}</label><input name="expiry_days" type="number" min="7" max="180" required class="input"></div>
        <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="hidden" name="auto_levels" value="0"><input type="checkbox" name="auto_levels" value="1"> {{ __('حدّث حدود الطلب تلقائيًا كل يوم قبل الطلبيات الذكية') }}</label>
    </x-form-dialog>
</x-layouts.app>
