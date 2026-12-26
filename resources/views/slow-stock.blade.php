@php
    use App\Services\SlowStock;
    $f = fn ($v) => number_format((float) $v, 2);
    $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
    $tz = config('app.display_timezone');
    $gradeBadge = ['dead' => 'badge-bad', 'stagnant' => 'badge-warn', 'slow' => ''];
    $canPromote = $all->filter(fn ($r) => ! $r['promotion'] && in_array($r['suggestion']['type'], ['percent', 'bxgy'], true));
    $suggest = function (array $r) use ($q) {
        $s = $r['suggestion'];

        return match ($s['type']) {
            'percent' => __('خصم :v%', ['v' => $s['value']]),
            'bxgy' => __('اشترِ 2 والثالث بخصم :v%', ['v' => $s['value']]),
            'transfer' => __('انقل :qty إلى :branch', ['qty' => $q($s['transfer']['qty']), 'branch' => $s['transfer']['branch']]),
            default => ($s['reason'] ?? '') === 'no_discount' ? __('سعر نهائي لا يقبل الخصم: راجع السعر أو انقله') : __('لا هامش لخصم: أوقف شراءه وراجع سعره'),
        };
    };
@endphp
<x-layouts.app :title="__('المخزون الراكد')" :subtitle="__('أصناف لا تبيع، ولكل صنف العرض المناسب له بضغطة')">
    <x-slot:actions>
        <button type="button" class="btn btn-ghost border border-slate-300 dark:border-slate-700" onclick="openForm('dlg-slow', @js($settings), @js(route('promotions.slow-stock.settings')))">{{ __('حدود الركود') }}</button>
        @if ($canPromote->isNotEmpty())
            <form method="POST" action="{{ route('promotions.slow-stock.promote', array_filter(['branch' => $branch])) }}" data-promote-all>@csrf
                <button class="btn btn-primary">{{ __('أنشئ كل العروض المقترحة (:n)', ['n' => $canPromote->count()]) }}</button>
            </form>
        @endif
    </x-slot:actions>

    <div class="mb-4 grid grid-cols-2 gap-3 xl:grid-cols-4" data-slow-stats>
        <x-stat :label="__('قيمة مجمّدة (بالتكلفة)')" :value="$all->sum('value')" money tone="bad" :hint="__('بسعر البيع :amount', ['amount' => $f($all->sum('retail'))])" />
        <x-stat :label="__('أصناف ميتة')" :value="$all->where('grade', 'dead')->count()" :hint="__('بلا بيع منذ :n يومًا أو أكثر', ['n' => $settings['dead_days']])" />
        <x-stat :label="__('أصناف توقف بيعها')" :value="$all->where('grade', 'stagnant')->count()" :hint="__('بلا بيع منذ :n يومًا', ['n' => $settings['stagnant_days']])" />
        <x-stat :label="__('أصناف بطيئة')" :value="$all->where('grade', 'slow')->count()" :hint="__('رصيدها يكفي أكثر من :n يومًا', ['n' => $settings['slow_cover']])" />
    </div>

    <form method="GET" class="mb-4 flex flex-wrap items-center gap-2">
        <div class="flex w-fit flex-wrap gap-1 rounded-xl bg-slate-100 p-1 text-sm dark:bg-slate-800">
            @foreach (['' => 'الكل'] + collect(SlowStock::GRADES)->map(fn ($g) => $g[0])->all() as $k => $l)
                <a href="{{ route('promotions.slow-stock', array_filter(['grade' => $k, 'branch' => $branch])) }}" @class(['rounded-lg px-3 py-1', 'bg-white font-semibold shadow-sm dark:bg-slate-950' => ($grade ?? '') === $k, 'text-slate-500' => ($grade ?? '') !== $k])>{{ __($l) }} <span class="tabular-nums text-xs text-slate-400">{{ $k === '' ? $all->count() : $all->where('grade', $k)->count() }}</span></a>
            @endforeach
        </div>
        @if ($branches->count() > 1)
            @if ($grade)<input type="hidden" name="grade" value="{{ $grade }}">@endif
            <select name="branch" class="input w-auto" onchange="this.form.submit()" aria-label="{{ __('الفرع') }}">
                <option value="">{{ __('كل الفروع') }}</option>
                @foreach ($branches as $b)<option value="{{ $b->public_id }}" @selected($branch === $b->public_id)>{{ $b->name }}</option>@endforeach
            </select>
        @endif
    </form>

    <form method="POST" action="{{ route('promotions.slow-stock.promote', array_filter(['branch' => $branch])) }}" id="slow-form">
        @csrf
        <div class="card overflow-x-auto p-0">
            <table class="table min-w-[60rem]" data-slow-table>
                <thead><tr>
                    <th class="w-8"><input type="checkbox" aria-label="{{ __('تحديد الكل') }}" onchange="document.querySelectorAll('[data-slow-pick]').forEach(c => c.checked = this.checked)"></th>
                    <th>{{ __('الصنف') }}</th><th>{{ __('الحالة') }}</th><th>{{ __('آخر بيع') }}</th><th>{{ __('الرصيد') }}</th><th>{{ __('قيمة مجمّدة') }}</th><th>{{ __('يكفي') }}</th><th>{{ __('المقترح') }}</th><th></th>
                </tr></thead>
                <tbody>
                @forelse ($rows as $r)
                    @php $s = $r['suggestion']; $ready = ! $r['promotion'] && in_array($s['type'], ['percent', 'bxgy'], true); @endphp
                    <tr data-slow-row="{{ $r['grade'] }}">
                        <td>@if ($ready)<input type="checkbox" name="items[]" value="{{ $r['key'] }}" data-slow-pick aria-label="{{ $r['name'] }}">@endif</td>
                        <td>
                            <a href="{{ route('products.show', $r['public_id']) }}" class="font-medium hover:underline">{{ $r['name'] }}</a>
                            <div class="text-xs text-slate-500"><bdi dir="ltr">{{ $r['sku'] }}</bdi>@if ($branches->count() > 1) · {{ $r['branch'] }}@endif</div>
                        </td>
                        <td class="whitespace-nowrap">
                            <span class="badge {{ $gradeBadge[$r['grade']] }}">{{ __(SlowStock::GRADES[$r['grade']][0]) }}</span>
                            @if ($r['expired'])<a href="{{ route('batches.index', ['state' => 'expired']) }}" class="badge badge-bad hover:underline">{{ __('فيه دفعة منتهية') }}</a>
                            @elseif ($r['expiring'])<span class="badge badge-bad" title="{{ __('أقرب انتهاء صلاحية') }}">{{ __('تنتهي :d', ['d' => $r['expires_on']->format('Y-m-d')]) }}</span>@endif
                            @if ($r['on_order'])<div class="mt-1 text-xs text-slate-500">{{ __('عليه أمر شراء مفتوح') }}</div>@endif
                        </td>
                        <td class="whitespace-nowrap text-sm">{{ ! $r['last_sale'] ? __('لم يُبع إطلاقًا') : match ((int) $r['idle']) { 0 => __('اليوم'), 1 => __('أمس'), default => __('منذ :n يومًا', ['n' => $r['idle']]) } }}<div class="text-xs text-slate-500">{{ __('بيع :qty في :n يومًا', ['qty' => $q($r['sold']), 'n' => $settings['window']]) }}</div></td>
                        <td class="tabular-nums">{{ $q($r['qty']) }}</td>
                        <td class="tabular-nums whitespace-nowrap">{{ $f($r['value']) }}</td>
                        <td class="whitespace-nowrap text-sm">{{ $r['cover'] === null ? '—' : __(':n يومًا', ['n' => $r['cover']]) }}</td>
                        <td class="text-sm" data-suggestion="{{ $s['type'] }}">
                            @if ($r['promotion'])
                                <span class="badge badge-good">{{ __('عليه عرض') }}</span> <a href="{{ route('promotions.index') }}" class="text-xs hover:underline">{{ $r['promotion']->name }}</a>
                            @else
                                <span class="font-medium">{{ $suggest($r) }}</span>
                                @if (in_array($s['type'], ['percent', 'bxgy'], true))<div class="text-xs text-slate-500">{{ __('أعلى خصم يبقي هامشك :m%: :max%', ['m' => $settings['min_margin'], 'max' => $s['max']]) }}</div>@endif
                                @if ($s['transfer'] && $s['type'] !== 'transfer')<div class="text-xs text-slate-500">{{ __('أو انقل :qty إلى :branch', ['qty' => $q($s['transfer']['qty']), 'branch' => $s['transfer']['branch']]) }}</div>@endif
                            @endif
                        </td>
                        <td class="whitespace-nowrap">
                            @if ($ready)
                                <button class="btn btn-ghost border border-slate-300 !py-1 text-sm dark:border-slate-700" name="items[]" value="{{ $r['key'] }}" formnovalidate onclick="document.querySelectorAll('[data-slow-pick]').forEach(c => c.checked = false)">{{ __('أنشئ العرض') }}</button>
                            @elseif ($s['type'] === 'transfer')
                                <a href="{{ route('transfers.index') }}" class="btn btn-ghost border border-slate-300 !py-1 text-sm dark:border-slate-700">{{ __('التحويلات') }}</a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-empty-row cols="9">{{ __('لا توجد أصناف راكدة بالحدود الحالية. مخزونك يتحرك.') }}</x-empty-row>
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($rows->contains(fn ($r) => ! $r['promotion'] && in_array($r['suggestion']['type'], ['percent', 'bxgy'], true)))
            <div class="mt-3 flex flex-wrap items-center justify-between gap-2 text-sm text-slate-500">
                <span>{{ __('العرض يبدأ الآن لمدة :n يومًا في فرع الصنف، وتعدّله أو توقفه من صفحة العروض.', ['n' => $settings['promo_days']]) }}</span>
                <button class="btn btn-ghost border border-slate-300 dark:border-slate-700">{{ __('أنشئ عروض المحدد') }}</button>
            </div>
        @endif
    </form>

    <x-form-dialog id="dlg-slow" :label="__('حدود الركود')" :title="__('حدود المخزون الراكد')" :action="route('promotions.slow-stock.settings')" :hint="__('الصنف الأحدث من «فترة السماح» لا يُحسب راكدًا.')">
        <div><label class="label">{{ __('نافذة حساب البيع (يوم)') }}</label><input name="window" type="number" min="30" max="365" required class="input"></div>
        <div><label class="label">{{ __('بطيء: رصيده يكفي أكثر من (يوم)') }}</label><input name="slow_cover" type="number" min="30" max="730" required class="input"></div>
        <div><label class="label">{{ __('راكد: بلا بيع منذ (يوم)') }}</label><input name="stagnant_days" type="number" min="14" max="365" required class="input"></div>
        <div><label class="label">{{ __('ميت: بلا بيع منذ (يوم)') }}</label><input name="dead_days" type="number" min="30" max="730" required class="input"></div>
        <div><label class="label">{{ __('فترة السماح للصنف الجديد (يوم)') }}</label><input name="new_days" type="number" min="0" max="180" required class="input"></div>
        <div><label class="label">{{ __('أدنى هامش يبقى بعد الخصم (%)') }}</label><input name="min_margin" type="number" min="0" max="50" required class="input"></div>
        <div><label class="label">{{ __('مدة العرض المقترح (يوم)') }}</label><input name="promo_days" type="number" min="3" max="90" required class="input"></div>
    </x-form-dialog>
</x-layouts.app>
