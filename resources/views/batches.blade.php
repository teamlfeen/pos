@php
    $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
    $f = fn ($v) => number_format((float) $v, 2);
    $tabs = ['attention' => __('تحتاج انتباه'), 'expired' => __('منتهية'), 'soon' => __('تنتهي خلال :n يوم', ['n' => App\Models\StockBatch::SOON_DAYS]), 'all' => __('كل الدفعات')];
    $tones = ['expired' => 'badge-bad', 'soon' => 'badge-warn', 'ok' => 'badge-good', 'none' => 'badge'];
@endphp
<x-layouts.app :title="__('الدفعات وتاريخ الصلاحية')">
    <div class="mb-4 grid grid-cols-1 gap-3 sm:grid-cols-3">
        <a href="{{ route('batches.index', ['state' => 'expired'] + request()->only('location')) }}" class="card block !p-5 transition hover:border-rose-400">
            <div class="text-xs font-medium text-slate-500">{{ __('منتهية الصلاحية في المخزون') }}</div>
            <div class="mt-2 text-3xl font-bold tabular-nums text-rose-600">{{ $f($summary['expired']->v) }}</div>
            <div class="text-sm text-slate-500"><span class="tabular-nums">{{ $summary['expired']->c }}</span> {{ __('دفعة بالتكلفة — لا تُباع') }}</div>
        </a>
        <a href="{{ route('batches.index', ['state' => 'soon'] + request()->only('location')) }}" class="card block !p-5 transition hover:border-amber-400">
            <div class="text-xs font-medium text-slate-500">{{ __('تنتهي خلال :n يوم', ['n' => App\Models\StockBatch::SOON_DAYS]) }}</div>
            <div class="mt-2 text-3xl font-bold tabular-nums text-amber-600">{{ $f($summary['soon']->v) }}</div>
            <div class="text-sm text-slate-500"><span class="tabular-nums">{{ $summary['soon']->c }}</span> {{ __('دفعة — تُباع أولًا تلقائيًا') }}</div>
        </a>
        <div class="card !p-5">
            <div class="text-xs font-medium text-slate-500">{{ __('كل الدفعات القائمة') }}</div>
            <div class="mt-2 text-3xl font-bold tabular-nums">{{ $f($summary['all']->v) }}</div>
            <div class="text-sm text-slate-500"><span class="tabular-nums">{{ $summary['all']->c }}</span> {{ __('دفعة') }}</div>
        </div>
    </div>

    <form method="GET" class="card mb-4 flex flex-wrap items-center gap-2">
        <div class="flex flex-wrap gap-1">@foreach ($tabs as $k => $label)<a href="{{ route('batches.index', ['state' => $k] + request()->only('location', 'q')) }}" @class(['btn !py-1.5', 'btn-primary' => $state === $k, 'btn-ghost' => $state !== $k])>{{ $label }}</a>@endforeach</div>
        <input type="hidden" name="state" value="{{ $state }}">
        <select name="location" class="input w-full !py-1.5 sm:w-auto" onchange="this.form.submit()" aria-label="{{ __('الموقع') }}"><option value="">{{ __('كل المواقع') }}</option>@foreach ($locations as $l)<option value="{{ $l->id }}" @selected(request('location') == $l->id)>{{ $l->branch->code }} · {{ $l->name }}</option>@endforeach</select>
        <div class="flex w-full min-w-0 gap-2 sm:w-auto sm:min-w-64 sm:flex-1"><input name="q" value="{{ request('q') }}" class="input min-w-0 flex-1 !py-1.5" placeholder="{{ __('الصنف أو رقم الدفعة') }}"><button class="btn btn-ghost !py-1.5">{{ __('بحث') }}</button></div>
    </form>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>{{ __('الصنف') }}</th><th>{{ __('الدفعة') }}</th><th>{{ __('الموقع') }}</th><th>{{ __('ينتهي') }}</th><th>{{ __('المتبقي') }}</th><th class="text-end">{{ __('الكمية') }}</th><th class="text-end">{{ __('القيمة') }}</th><th></th></tr></thead>
            <tbody>
            @forelse ($list as $b)
                @php $st = $b->state(); $days = $b->daysLeft(); @endphp
                <tr>
                    <td class="min-w-44"><div class="font-medium">{{ $b->product->name }}</div><div class="text-xs text-slate-500" dir="ltr">#{{ $b->product->sku }}</div></td>
                    <td class="whitespace-nowrap font-medium tabular-nums" dir="ltr">{{ $b->batch_no }}</td>
                    <td class="whitespace-nowrap text-sm text-slate-500">{{ $b->location->branch->code }} · {{ $b->location->name }}</td>
                    <td class="whitespace-nowrap tabular-nums">{{ $b->expires_on?->format('Y-m-d') ?? '—' }}</td>
                    <td class="whitespace-nowrap"><span class="{{ $tones[$st] }}">{{ match ($st) { 'expired' => __('منتهية منذ :n يوم', ['n' => abs($days)]), 'soon' => $days === 0 ? __('تنتهي اليوم') : __('متبقٍ :n يوم', ['n' => $days]), 'ok' => __('متبقٍ :n يوم', ['n' => $days]), default => __('بدون تاريخ') } }}</span></td>
                    <td class="text-end font-semibold tabular-nums">{{ $q($b->quantity) }} <span class="text-xs font-normal text-slate-500">{{ App\Models\Product::unitLabel($b->product->unit) }}</span></td>
                    <td class="text-end tabular-nums text-slate-500">{{ $f((float) $b->quantity * (float) $b->product->cost) }}</td>
                    <td class="whitespace-nowrap text-end">
                        @if ($st !== 'expired')<a href="{{ route('labels.index', ['batch' => $b->id]) }}" class="me-3 text-sm text-slate-500 hover:underline">{{ __('ملصقات') }}</a>@endif
                        <button type="button" @class(['text-sm hover:underline', 'font-medium text-rose-600' => $st === 'expired', 'text-slate-500' => $st !== 'expired'])
                            onclick='openForm("dlg-dispose", {quantity: {{ (float) $b->quantity }}}, "{{ route('batches.dispose', $b) }}"); document.getElementById("dsName").textContent = {{ json_encode($b->product->name.' — '.__('دفعة').' '.$b->batch_no.' — '.__('المتبقي').' '.$q($b->quantity)) }}'>{{ __('إتلاف') }}</button>
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="py-10 text-center text-slate-500">{{ $state === 'all' ? __('لا توجد دفعات.') : __('لا توجد دفعات في هذا التبويب.') }} {{ __('فعّل «تتبع الدفعات وتاريخ الصلاحية» للصنف واستلمه بفاتورة مشتريات برقم الدفعة وتاريخ الانتهاء.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
        <div class="mt-4">{{ $list->links() }}</div>
        <p class="mt-3 text-xs text-slate-500">{{ __('البيع والتحويل يأخذان الأقرب انتهاءً أولًا (FEFO) ويتجاوزان المنتهي، والمرتجع يعود إلى الدفعة نفسها. الإتلاف يُقيَّد خسارة مخزون.') }}</p>
    </div>

    <x-form-dialog id="dlg-dispose" :label="__('إتلاف')" :action="'#'">
        <p class="text-sm sm:col-span-2" id="dsName"></p>
        <div><label class="label" for="ds-qty">{{ __('الكمية المتلفة') }}</label><input id="ds-qty" name="quantity" type="number" step="any" min="0.001" class="input" required dir="ltr"></div>
        <div><label class="label" for="ds-note">{{ __('السبب') }}</label><input id="ds-note" name="note" class="input" maxlength="255" placeholder="{{ __('انتهاء الصلاحية') }}"></div>
    </x-form-dialog>
</x-layouts.app>
