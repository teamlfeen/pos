@php
    use App\Models\Quotation;
    $f = fn ($v) => number_format((float) $v, 2);
    $tabs = ['open' => 'العروض المفتوحة', 'order_draft' => 'أوامر بيع مسودة', 'ordered' => 'أوامر البيع القائمة', 'invoiced' => 'المفوترة', 'expired' => 'منتهية الصلاحية', 'closed' => 'مرفوضة وملغاة', 'all' => 'الكل'];
@endphp
<x-layouts.app :title="__('عروض الأسعار وأوامر البيع')" :subtitle="__('عرض سعر يُرسل للعميل برابط أو PDF فيقبله من جواله، ثم يُؤكَّد أمرَ بيع يحجز الكمية في المستودع، ثم يتحول إلى فاتورة بالأسعار المتفق عليها.')">
    <x-slot:actions><a href="{{ request()->fullUrlWithQuery(['export' => 'xlsx', 'page' => null]) }}" class="btn btn-ghost" title="{{ __('تصدير القائمة الحالية بالتصفية نفسها') }}">{{ __('تصدير Excel') }}</a>@if (auth()->user()->canRoute('quotations.create'))<a href="{{ route('quotations.create', ['as' => 'order']) }}" class="btn btn-ghost">+ {{ __('أمر بيع جديد') }}</a><a href="{{ route('quotations.create') }}" class="btn btn-primary">+ {{ __('عرض سعر جديد') }}</a>@endif</x-slot:actions>

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat :label="__('قيمة العروض المفتوحة')" :value="$summary['open_value']" money :hint="__(':count عرض بانتظار العميل', ['count' => $counts['open']])" />
        <x-stat :label="__('أوامر بيع قائمة (محجوزة)')" :value="$summary['ordered_value']" money :hint="__(':count أمر بانتظار التسليم والفوترة', ['count' => $counts['ordered']])" :tone="$counts['ordered'] ? 'warn' : null" />
        <x-stat :label="__('معدل التحويل (90 يومًا)')" :value="$summary['rate'] === null ? '—' : $summary['rate'].'%'" :hint="__(':won من :all عرض محسوم', ['won' => $summary['won'], 'all' => $summary['all']])" :tone="$summary['rate'] !== null && $summary['rate'] >= 50 ? 'good' : null" />
        <x-stat :label="__('فُوتر هذا الشهر')" :value="$summary['month_invoiced']" money />
    </div>

    <div class="mb-3 flex gap-1 overflow-x-auto border-b border-slate-200 text-sm dark:border-slate-800">
        @foreach ($tabs as $k => $l)
            <a href="{{ request()->fullUrlWithQuery(['tab' => $k, 'page' => null]) }}" @class(['whitespace-nowrap border-b-2 px-3 py-2 -mb-px', 'border-slate-900 font-semibold dark:border-white' => $tab === $k, 'border-transparent text-slate-500 hover:text-slate-900 dark:hover:text-white' => $tab !== $k])>
                {{ __($l) }}@if (isset($counts[$k]) && $counts[$k]) <span class="ms-1 rounded-full bg-slate-100 px-1.5 text-xs tabular-nums dark:bg-slate-800">{{ $counts[$k] }}</span>@endif
            </a>
        @endforeach
    </div>

    <form method="GET" class="card mb-4 flex flex-wrap items-end gap-2 !p-3">
        <input type="hidden" name="tab" value="{{ $tab }}">
        @if ($branches->count() > 1)
            <div><label class="label !text-xs" for="qt-branch">{{ __('الفرع') }}</label><select id="qt-branch" name="branch" class="input !w-44"><option value="">{{ __('كل الفروع') }}</option>@foreach ($branches as $b)<option value="{{ $b->id }}" @selected(request('branch') == $b->id)>{{ $b->name }}</option>@endforeach</select></div>
        @endif
        <div class="min-w-48 flex-1"><label class="label !text-xs" for="qt-q">{{ __('بحث') }}</label><input id="qt-q" name="q" value="{{ request('q') }}" class="input" placeholder="{{ __('رقم العرض أو الأمر، العميل، الجوال') }}"></div>
        <button class="btn btn-primary">{{ __('عرض') }}</button>
    </form>

    <div class="card overflow-x-auto">
        <table class="table" data-cols="quotations">
            <thead><tr><th>{{ __('الرقم') }}</th><th>{{ __('التاريخ') }}</th><th>{{ __('العميل') }}</th><th>{{ __('صالح حتى / التسليم') }}</th><th class="text-end">{{ __('الإجمالي') }}</th><th>{{ __('الحالة') }}</th><th>{{ __('بواسطة') }}</th><th></th></tr></thead>
            <tbody>
            @forelse ($list as $q)
                @php $st = $q->displayStatus(); @endphp
                <tr>
                    <td dir="ltr" class="whitespace-nowrap text-start"><a href="{{ route('quotations.show', $q) }}" class="font-medium hover:underline">{{ $q->displayNumber() }}</a>@if ($q->order_number)<div class="text-xs text-slate-500">{{ $q->number }}</div>@endif</td>
                    <td class="whitespace-nowrap tabular-nums text-slate-500">{{ $q->issued_on->format('Y-m-d') }}<div class="text-xs">{{ $q->branch->code }}</div></td>
                    <td>@if ($q->party)<a href="{{ route('parties.show', $q->party) }}" class="font-medium hover:underline">{{ $q->party->name }}</a>@else<span class="font-medium">{{ $q->buyer_name }}</span>@endif
                        @if ($q->customerPhone())<div class="text-xs text-slate-500" dir="ltr">{{ $q->customerPhone() }}</div>@endif</td>
                    <td class="whitespace-nowrap text-sm tabular-nums">
                        @if (in_array($q->status, ['ordered', 'order_draft'], true))
                            {{ $q->delivery_on ? __('تسليم :date', ['date' => $q->delivery_on->format('Y-m-d')]) : __('بدون موعد تسليم') }}
                        @elseif ($q->valid_until)
                            <span @class(['text-rose-600 dark:text-rose-400' => $st === 'expired', 'text-slate-500' => $st !== 'expired'])>{{ $q->valid_until->format('Y-m-d') }}</span>
                        @else — @endif
                    </td>
                    <td class="text-end font-semibold tabular-nums">{{ $f($q->total) }}</td>
                    <td class="whitespace-nowrap"><span class="{{ Quotation::TONES[$st] }}">{{ __(Quotation::STATUSES[$st]) }}</span>
                        @if ($q->accepted_via === 'link')<div class="text-xs text-slate-500">{{ __('قبِله العميل من الرابط') }}</div>@endif
                        @if ($q->invoice)<div class="text-xs"><a href="{{ route('invoices.show', $q->invoice) }}" class="hover:underline" dir="ltr">{{ $q->invoice->number }}</a></div>@endif</td>
                    <td class="text-sm text-slate-500">{{ $q->user?->name }}</td>
                    <td class="text-end">@if (in_array($q->status, Quotation::OPEN, true))
                        <form method="POST" action="{{ route('quotations.to-order', $q) }}" onsubmit="return confirm(@js(__('تحويل :number لأمر بيع مسودة؟', ['number' => $q->number])))">@csrf<button class="btn btn-ghost whitespace-nowrap !px-3 !py-1 text-xs" title="{{ __('يأخذ رقم أمر بيع ويبقى قابلًا للتعديل، والحجز عند التأكيد') }}">← {{ __('أمر بيع') }}</button></form>
                    @endif</td>
                </tr>
            @empty
                <x-empty-row cols="8">{{ __('لا توجد عروض هنا') }}<x-slot:action>@if (auth()->user()->canRoute('quotations.create'))<a href="{{ route('quotations.create') }}" class="btn btn-primary">{{ __('أنشئ عرض سعر') }}</a>@endif</x-slot:action></x-empty-row>
            @endforelse
            </tbody>
        </table>
        <div class="mt-4">{{ $list->links() }}</div>
    </div>
</x-layouts.app>
