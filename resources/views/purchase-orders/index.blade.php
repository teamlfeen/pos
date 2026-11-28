@php
    use App\Models\PurchaseOrder as PO;
    $f = fn ($v) => number_format((float) $v, 2);
    $tabs = ['open' => [__('مفتوحة'), ($counts['draft'] ?? 0) + ($counts['sent'] ?? 0) + ($counts['partial'] ?? 0)], 'late' => [__('متأخرة'), $late], 'draft' => [__('مسودات'), $counts['draft'] ?? 0],
        'received' => [__('مستلمة'), $counts['received'] ?? 0], 'closed' => [__('مغلقة'), $counts['closed'] ?? 0], 'cancelled' => [__('ملغاة'), $counts['cancelled'] ?? 0], 'all' => [__('الكل'), $counts->sum()]];
@endphp
<x-layouts.app :title="__('أوامر الشراء')">
    <x-slot:actions>
        <a href="{{ request()->fullUrlWithQuery(['export' => 'xlsx', 'page' => null]) }}" class="btn btn-ghost" title="{{ __('تصدير القائمة الحالية بالتصفية نفسها') }}">{{ __('تصدير Excel') }}</a>
        <a href="{{ route('purchase-orders.create') }}" class="btn btn-primary">+ {{ __('أمر شراء') }}</a>
    </x-slot:actions>

    <div class="mb-4 grid grid-cols-2 gap-3 xl:grid-cols-4">
        <x-stat :label="__('بانتظار الاستلام')" :value="($counts['sent'] ?? 0) + ($counts['partial'] ?? 0)" :hint="__(':n مستلم جزئيًا', ['n' => $counts['partial'] ?? 0])" />
        <x-stat :label="__('قيمة الباقي من الموردين')" :value="$pending" money :hint="__('شامل الضريبة')" />
        <x-stat :label="__('متأخرة عن موعد التسليم')" :value="$late" :tone="$late ? 'bad' : null" :hint="__('تابعها مع المورد')" />
        <x-stat :label="__('مستلم هذا الشهر')" :value="$month" money :hint="__('فواتير مشتريات من أوامر')" />
    </div>

    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap gap-1 rounded-xl bg-slate-100 p-1 text-sm dark:bg-slate-800">
            @foreach ($tabs as $k => [$l, $n])
                <a href="{{ route('purchase-orders.index', array_filter(['tab' => $k, 'supplier' => request('supplier'), 'q' => request('q')])) }}" @class(['whitespace-nowrap rounded-lg px-3 py-1', 'bg-white font-semibold shadow-sm dark:bg-slate-950' => $tab === $k, 'text-slate-500' => $tab !== $k])>{{ $l }} <span class="text-xs tabular-nums text-slate-400">{{ $n }}</span></a>
            @endforeach
        </div>
        <form class="flex flex-wrap gap-2">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <select name="supplier" class="input !w-56 !py-1.5 text-sm" data-picker="supplier" data-picker-add="0" onchange="this.form.submit()"><option value="">{{ __('كل الموردين') }}</option>@foreach ($suppliers as $s)<option value="{{ $s->id }}" data-phone="{{ $s->phone }}" @selected(request('supplier') == $s->id)>{{ $s->name }}</option>@endforeach</select>
            <input name="q" value="{{ request('q') }}" class="input !w-44 !py-1.5 text-sm" placeholder="{{ __('رقم الأمر أو عرض المورد') }}">
        </form>
    </div>

    <div class="card overflow-x-auto !p-0">
        <table class="table" data-cols="purchase-orders">
            <thead><tr><th>{{ __('الأمر') }}</th><th>{{ __('المورد') }}</th><th>{{ __('يستلم في') }}</th><th>{{ __('التسليم المتوقع') }}</th><th>{{ __('الاستلام') }}</th><th class="text-end">{{ __('الإجمالي') }}</th><th>{{ __('الحالة') }}</th></tr></thead>
            <tbody>
                @forelse ($orders as $o)
                    @php $pct = $o->receivedPct(); @endphp
                    <tr>
                        <td class="whitespace-nowrap"><a href="{{ route('purchase-orders.show', $o) }}" class="font-medium hover:underline" dir="ltr">{{ $o->number }}</a><div class="text-xs tabular-nums text-slate-400">{{ $o->order_date->toDateString() }}</div></td>
                        <td>{{ $o->supplier->name }}@if ($o->supplier_seen_at)<div class="text-xs text-emerald-700 dark:text-emerald-400">{{ __('اطّلع المورد') }}</div>@endif</td>
                        <td class="text-sm">{{ $o->location->name }}<div class="text-xs text-slate-400">{{ $o->location->branch->name }}</div></td>
                        <td @class(['whitespace-nowrap tabular-nums', 'font-semibold text-rose-600' => $o->isLate()])>{{ $o->expected_on?->toDateString() ?? '—' }}@if ($o->isLate())<div class="text-xs font-normal">{{ __('متأخر :n يوم', ['n' => (int) $o->expected_on->diffInDays(now(config('app.display_timezone'))->startOfDay())]) }}</div>@endif</td>
                        <td class="min-w-28">
                            <div class="h-1.5 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800"><div class="h-full rounded-full bg-slate-900 dark:bg-slate-100" style="width: {{ min(100, $pct) }}%"></div></div>
                            <div class="mt-0.5 text-xs tabular-nums text-slate-500">{{ rtrim(rtrim(number_format($pct, 1), '0'), '.') }}%</div>
                        </td>
                        <td class="text-end font-semibold tabular-nums">{{ $f($o->total) }}</td>
                        <td><span class="badge {{ PO::TONES[$o->status] }} whitespace-nowrap">{{ __(PO::STATUSES[$o->status]) }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-10 text-center text-slate-500">{{ $tab !== 'all' ? __('لا توجد أوامر هنا.') : __('لا توجد أوامر.') }} {{ __('أنشئ أمر شراء، أرسله للمورد برابط أو PDF، واستلم البضاعة على دفعات — كل استلام يصبح فاتورة مشتريات ويدخل المخزون.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-3">{{ $orders->links() }}</div>
</x-layouts.app>
