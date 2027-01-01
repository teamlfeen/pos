<x-layouts.app :title="__('الضمانات')" :subtitle="__('ضمانات الأصناف المباعة: ابحث بالفاتورة أو جوال العميل أو الرقم التسلسلي، واعرف المسؤول عن الضمان (المحل أو الوكيل) وتاريخ انتهائه.')">
    <x-slot:actions><a href="{{ route('warranty.agents') }}" class="btn btn-ghost">{{ __('الوكلاء ومراكز الصيانة') }}</a></x-slot:actions>
    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat :label="__('ضمانات سارية')" :value="$stats['active']" tone="good" />
        <x-stat :label="__('تنتهي خلال 30 يوم')" :value="$stats['soon']" :tone="$stats['soon'] ? 'warn' : null" />
        <x-stat :label="__('سارية على المحل')" :value="$stats['store']" />
        <x-stat :label="__('سارية على الوكلاء')" :value="$stats['agent']" :hint="__(':n وكيل نشط', ['n' => $agents->where('is_active', true)->count()])" />
    </div>

    <div>
        <div>
            <form method="GET" class="card mb-4 flex flex-wrap items-end gap-2 !p-3">
                <div class="min-w-64 flex-1"><label class="label !text-xs">{{ __('بحث') }}</label><input name="q" value="{{ request('q') }}" class="input" placeholder="{{ __('رقم الفاتورة، جوال العميل أو اسمه، أو الرقم التسلسلي') }}" autofocus></div>
                <div><label class="label !text-xs">{{ __('الحالة') }}</label><select name="status" class="input !w-40"><option value="">{{ __('الكل') }}</option>@foreach (['active' => 'سارٍ', 'soon' => 'ينتهي قريبًا', 'expired' => 'منتهي'] as $k => $l)<option value="{{ $k }}" @selected(request('status') === $k)>{{ __($l) }}</option>@endforeach</select></div>
                <div><label class="label !text-xs">{{ __('المسؤول') }}</label><select name="by" class="input !w-36"><option value="">{{ __('الكل') }}</option><option value="store" @selected(request('by') === 'store')>{{ __('المحل') }}</option><option value="agent" @selected(request('by') === 'agent')>{{ __('الوكيل') }}</option></select></div>
                <div><label class="label !text-xs">{{ __('الوكيل') }}</label><select name="agent" class="input !w-44"><option value="">{{ __('الكل') }}</option>@foreach ($agents as $a)<option value="{{ $a->id }}" @selected(request('agent') == $a->id)>{{ $a->name }}</option>@endforeach</select></div>
                <button class="btn btn-primary">{{ __('بحث') }}</button>
            </form>
            <div class="card overflow-x-auto !p-0">
                <table class="table">
                    <thead><tr><th>{{ __('الصنف') }}</th><th>{{ __('الفاتورة') }}</th><th>{{ __('العميل') }}</th><th>{{ __('ينتهي في') }}</th><th>{{ __('المسؤول') }}</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($items as $item)
                        @php $active = $item->warranty_ends_on->toDateString() >= $today; @endphp
                        <tr>
                            <td class="min-w-36"><div class="font-medium">{{ $item->name }}</div>@if ($item->serial_number)<div class="text-xs text-slate-500" dir="ltr">S/N {{ $item->serial_number }}</div>@endif</td>
                            <td class="whitespace-nowrap"><a href="{{ route('invoices.show', $item->invoice) }}" class="underline" dir="ltr">{{ $item->invoice->number }}</a><div class="text-xs text-slate-500">{{ $item->invoice->issued_at->timezone(config('app.display_timezone'))->format('Y-m-d') }} · {{ $item->invoice->branch->name }}</div></td>
                            <td class="whitespace-nowrap">{{ $item->invoice->party?->name ?? __('عميل نقدي') }}@if ($item->invoice->party?->phone)<div class="text-xs text-slate-500" dir="ltr">{{ $item->invoice->party->phone }}</div>@endif</td>
                            <td class="whitespace-nowrap"><span @class(['badge', 'badge-good' => $active, 'badge-bad' => ! $active])>{{ $active ? __('سارٍ') : __('منتهي') }}</span><div class="mt-1 text-xs tabular-nums text-slate-500">{{ $item->warranty_ends_on->format('Y-m-d') }} · {{ __(':n شهر', ['n' => $item->warranty_months]) }} @if ($active)· {{ __('متبقٍ :n يوم', ['n' => (int) \Carbon\Carbon::parse($today)->diffInDays($item->warranty_ends_on)]) }} @endif</div>
                                @if ($claim = $item->warrantyClaims->first())<div class="mt-1 max-w-56 whitespace-normal text-xs text-slate-500" title="{{ $claim->issue }}">{{ __('مطالبات: :n · آخرها :date', ['n' => $item->warranty_claims_count, 'date' => $claim->claimed_on->format('Y-m-d')]) }} — {{ $claim->termLabel() }}</div>@endif</td>
                            <td class="min-w-40">@if ($item->warranty_by === 'agent' && $item->warrantyAgent)<div class="font-medium">{{ $item->warrantyAgent->name }} <span class="badge bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ __('وكيل') }}</span></div><div class="text-xs text-slate-500">{{ $item->warrantyAgent->contactLine(false) }}</div>@else<span class="badge bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ __('المحل') }}</span>@endif</td>
                            <td class="text-end">@if ($active)<button type="button" class="btn btn-ghost whitespace-nowrap !px-3 !py-1 text-xs" data-claim-item="{{ $item->name }}" data-claim-ends="{{ $item->warranty_ends_on->format('Y-m-d') }}" data-claim-restart="{{ \Carbon\Carbon::parse($today)->addMonthsNoOverflow((int) $item->warranty_months)->max($item->warranty_ends_on)->format('Y-m-d') }}" onclick="openClaim(this, '{{ route('warranty.claims.store', [$item->invoice, $item->id]) }}')">{{ __('مطالبة ضمان') }}</button>@endif</td>
                        </tr>
                    @empty
                        <x-empty-row cols="6">{{ __('لا توجد ضمانات بهذا البحث.') }}</x-empty-row>
                    @endforelse
                    </tbody>
                </table>
                <div class="p-4">{{ $items->links() }}</div>
            </div>
        </div>
    </div>

    {{-- مطالبة ضمان (TAS-3447): الموظف يختار مدة الضمان بعد الإصلاح أو الاستبدال --}}
    <x-form-dialog id="dlg-claim" :label="__('مطالبة ضمان')" :title="__('مطالبة ضمان')" :action="route('warranty.index')" :submit="__('تسجيل المطالبة')">
        <div class="sm:col-span-2 rounded-xl bg-slate-50 p-3 text-sm dark:bg-slate-800/60"><b data-claim-name></b><div class="text-xs text-slate-500">{{ __('الضمان الحالي ساري حتى') }} <bdi dir="ltr" data-claim-ends></bdi></div></div>
        <div class="sm:col-span-2"><label class="label">{{ __('العطل') }}</label><input name="issue" class="input" required maxlength="500" placeholder="{{ __('مثال: المروحة لا تعمل') }}"></div>
        <div class="sm:col-span-2"><label class="label">{{ __('الإجراء') }}</label><select name="resolution" class="input" required>@foreach (App\Models\WarrantyClaim::RESOLUTIONS as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
        @php
            $termOpts = ['restart' => [__('ضمان جديد من تاريخ اليوم'), __('مدة الضمان كاملة من اليوم، حتى'), 'data-claim-restart'], 'continue' => [__('إكمال المدة المتبقية'), __('يبقى الضمان حتى تاريخه الأصلي'), 'data-claim-continue']];
        @endphp
        <fieldset class="sm:col-span-2 grid gap-2 @if (! $claimTerm) sm:grid-cols-2 @endif">
            <legend class="label">{{ __('مدة الضمان بعد المطالبة') }}</legend>
            @foreach ($termOpts as $k => [$title, $desc, $attr])
                @continue($claimTerm && $claimTerm !== $k)
                <label class="flex cursor-pointer items-start gap-2 rounded-xl border border-slate-200 p-3 text-sm has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white"><input type="radio" name="term" value="{{ $k }}" class="mt-0.5" required @if ($claimTerm) checked data-fixed @endif><span><b class="block">{{ $title }}</b><span class="text-xs text-slate-500">{{ $desc }} <bdi dir="ltr" {{ $attr }}></bdi></span></span></label>
            @endforeach
            @if ($claimTerm)<p class="text-xs text-slate-500">{{ __('حسب إعداد المتجر في سياسات البيع.') }} @if (auth()->user()->isOwner())<a href="{{ route('sales-policies.index') }}#warranty" class="underline">{{ __('تغيير') }}</a>@endif</p>@endif
        </fieldset>
        <div class="sm:col-span-2"><label class="label">{{ __('ملاحظات') }}</label><textarea name="notes" class="input" rows="2" maxlength="500"></textarea></div>
    </x-form-dialog>
    <script>
        function openClaim(btn, url) {
            openForm('dlg-claim', null, url, 'POST');
            const d = document.getElementById('dlg-claim'), b = btn.dataset;
            d.querySelector('[data-claim-name]').textContent = b.claimItem;
            d.querySelectorAll('[data-claim-ends], [data-claim-continue]').forEach(el => el.textContent = b.claimEnds);
            d.querySelectorAll('[data-claim-restart]').forEach(el => el.textContent = b.claimRestart);
            d.querySelectorAll('[data-fixed]').forEach(el => el.checked = true);
        }
    </script>
</x-layouts.app>
