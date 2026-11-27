@php
    use App\Models\PurchaseOrder as PO;
    $f = fn ($v) => number_format((float) $v, 2);
    $tabs = ['open' => ['مفتوحة', ($counts['draft'] ?? 0) + ($counts['sent'] ?? 0) + ($counts['partial'] ?? 0)], 'late' => ['متأخرة', $late], 'draft' => ['مسودات', $counts['draft'] ?? 0],
        'received' => ['مستلمة', $counts['received'] ?? 0], 'closed' => ['مغلقة', $counts['closed'] ?? 0], 'cancelled' => ['ملغاة', $counts['cancelled'] ?? 0], 'all' => ['الكل', $counts->sum()]];
@endphp
<x-layouts.app title="أوامر الشراء">
    <x-slot:actions>
        <a href="{{ request()->fullUrlWithQuery(['export' => 'xlsx', 'page' => null]) }}" class="btn btn-ghost" title="تصدير القائمة الحالية بالتصفية نفسها">تصدير Excel</a>
        <a href="{{ route('purchase-orders.create') }}" class="btn btn-primary">+ أمر شراء</a>
    </x-slot:actions>

    <div class="mb-4 grid grid-cols-2 gap-3 xl:grid-cols-4">
        <x-stat label="بانتظار الاستلام" :value="($counts['sent'] ?? 0) + ($counts['partial'] ?? 0)" :hint="($counts['partial'] ?? 0).' مستلم جزئيًا'" />
        <x-stat label="قيمة الباقي من الموردين" :value="$pending" money hint="شامل الضريبة" />
        <x-stat label="متأخرة عن موعد التسليم" :value="$late" :tone="$late ? 'bad' : null" hint="تابعها مع المورد" />
        <x-stat label="مستلم هذا الشهر" :value="$month" money hint="فواتير مشتريات من أوامر" />
    </div>

    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap gap-1 rounded-xl bg-slate-100 p-1 text-sm dark:bg-slate-800">
            @foreach ($tabs as $k => [$l, $n])
                <a href="{{ route('purchase-orders.index', array_filter(['tab' => $k, 'supplier' => request('supplier'), 'q' => request('q')])) }}" @class(['whitespace-nowrap rounded-lg px-3 py-1', 'bg-white font-semibold shadow-sm dark:bg-slate-950' => $tab === $k, 'text-slate-500' => $tab !== $k])>{{ $l }} <span class="text-xs tabular-nums text-slate-400">{{ $n }}</span></a>
            @endforeach
        </div>
        <form class="flex flex-wrap gap-2">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <select name="supplier" class="input !w-56 !py-1.5 text-sm" data-picker="supplier" data-picker-add="0" onchange="this.form.submit()"><option value="">كل الموردين</option>@foreach ($suppliers as $s)<option value="{{ $s->id }}" @selected(request('supplier') == $s->id)>{{ $s->name }}</option>@endforeach</select>
            <input name="q" value="{{ request('q') }}" class="input !w-44 !py-1.5 text-sm" placeholder="رقم الأمر أو عرض المورد">
        </form>
    </div>

    <div class="card overflow-x-auto !p-0">
        <table class="table" data-cols="purchase-orders">
            <thead><tr><th>الأمر</th><th>المورد</th><th>يستلم في</th><th>التسليم المتوقع</th><th>الاستلام</th><th class="text-end">الإجمالي</th><th>الحالة</th></tr></thead>
            <tbody>
                @forelse ($orders as $o)
                    @php $pct = $o->receivedPct(); @endphp
                    <tr>
                        <td class="whitespace-nowrap"><a href="{{ route('purchase-orders.show', $o) }}" class="font-medium hover:underline" dir="ltr">{{ $o->number }}</a><div class="text-xs tabular-nums text-slate-400">{{ $o->order_date->toDateString() }}</div></td>
                        <td>{{ $o->supplier->name }}@if ($o->supplier_seen_at)<div class="text-xs text-emerald-700 dark:text-emerald-400">اطّلع المورد</div>@endif</td>
                        <td class="text-sm">{{ $o->location->name }}<div class="text-xs text-slate-400">{{ $o->location->branch->name }}</div></td>
                        <td @class(['whitespace-nowrap tabular-nums', 'font-semibold text-rose-600' => $o->isLate()])>{{ $o->expected_on?->toDateString() ?? '—' }}@if ($o->isLate())<div class="text-xs font-normal">متأخر {{ (int) $o->expected_on->diffInDays(now(config('app.display_timezone'))->startOfDay()) }} يوم</div>@endif</td>
                        <td class="min-w-28">
                            <div class="h-1.5 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800"><div class="h-full rounded-full bg-slate-900 dark:bg-slate-100" style="width: {{ min(100, $pct) }}%"></div></div>
                            <div class="mt-0.5 text-xs tabular-nums text-slate-500">{{ rtrim(rtrim(number_format($pct, 1), '0'), '.') }}%</div>
                        </td>
                        <td class="text-end font-semibold tabular-nums">{{ $f($o->total) }}</td>
                        <td><span class="badge {{ PO::TONES[$o->status] }} whitespace-nowrap">{{ PO::STATUSES[$o->status] }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-10 text-center text-slate-500">لا توجد أوامر{{ $tab !== 'all' ? ' هنا' : '' }}. أنشئ أمر شراء، أرسله للمورد برابط أو PDF، واستلم البضاعة على دفعات — كل استلام يصبح فاتورة مشتريات ويدخل المخزون.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-3">{{ $orders->links() }}</div>
</x-layouts.app>
