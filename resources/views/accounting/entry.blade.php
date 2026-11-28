@php use App\Support\Money; $tz = config('app.display_timezone'); @endphp
<x-layouts.app :title="__('القيد :number', ['number' => $entry->number])" :subtitle="$entry->description">
    <x-slot:actions>
        <a href="{{ route('accounting.entries.print', $entry) }}" target="_blank" class="btn btn-ghost">{{ __('طباعة') }}</a>
        @if ($url = $entry->sourceUrl())<a href="{{ $url }}" class="btn btn-ghost">{{ __('فتح المستند') }}</a>@endif
        @if (! in_array($entry->kind, ['auto', 'closing'], true) && $entry->status === 'posted' && ! $entry->reversal_of_id)
            <button type="button" class="btn btn-ghost !text-rose-600" onclick="openForm('dlg-reverse', {entry_date: '{{ now($tz)->toDateString() }}'}, '{{ route('accounting.entries.reverse', $entry) }}')">{{ __('عكس القيد') }}</button>
        @endif
    </x-slot:actions>
    @include('accounting._tabs')

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat :label="__('رقم القيد')" :value="$entry->number" :hint="__($entry->typeLabel())" />
        <x-stat :label="__('التاريخ')" :value="$entry->entry_date->toDateString()" :hint="$entry->branch?->name ?? __('المنشأة')" />
        <x-stat :label="__('المبلغ')" :value="$entry->total" money />
        <x-stat :label="__('الحالة')" :value="$entry->status === 'reversed' ? __('معكوس') : __('مرحّل')" :tone="$entry->status === 'reversed' ? 'warn' : 'good'" :hint="$entry->reference ? __('المرجع: :ref', ['ref' => $entry->reference]) : null" />
    </div>
    @if ($reversedBy)<div class="card mb-4 !p-3 text-sm">{{ __('عُكس هذا القيد بالقيد') }} <a class="font-semibold hover:underline" href="{{ route('accounting.entries.show', $reversedBy) }}" dir="ltr">{{ $reversedBy->number }}</a> {{ __('بتاريخ') }} {{ $reversedBy->entry_date->toDateString() }}.</div>@endif
    @if ($entry->reversalOf)<div class="card mb-4 !p-3 text-sm">{{ __('هذا قيد عكس للقيد') }} <a class="font-semibold hover:underline" href="{{ route('accounting.entries.show', $entry->reversalOf) }}" dir="ltr">{{ $entry->reversalOf->number }}</a>.</div>@endif

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>{{ __('الرمز') }}</th><th>{{ __('الحساب') }}</th><th>{{ __('العميل/المورد') }}</th><th>{{ __('الفرع') }}</th><th>{{ __('البيان') }}</th><th class="text-end">{{ __('مدين') }}</th><th class="text-end">{{ __('دائن') }}</th></tr></thead>
            <tbody>
            @foreach ($entry->lines->sortByDesc(fn ($l) => (float) $l->debit) as $l)
                <tr>
                    <td dir="ltr" class="text-start tabular-nums text-slate-500">{{ $l->account->code }}</td>
                    <td><a class="hover:underline" href="{{ route('accounting.statement', ['account' => $l->account->id, 'from' => $entry->entry_date->copy()->startOfMonth()->toDateString(), 'to' => $entry->entry_date->copy()->endOfMonth()->toDateString()]) }}">{{ $l->account->name }}</a></td>
                    <td class="text-sm">{{ $l->party?->name ?? '—' }}</td>
                    <td class="text-sm text-slate-500">{{ $l->branch?->name ?? '—' }}@if ($l->department)<div class="text-xs">{{ $l->department->name }}</div>@endif</td>
                    <td class="text-sm text-slate-500">{{ $l->description ?? '' }}</td>
                    <td class="text-end">{{ (float) $l->debit ? Money::show($l->debit) : '' }}</td>
                    <td class="text-end">{{ (float) $l->credit ? Money::show($l->credit) : '' }}</td>
                </tr>
            @endforeach
            </tbody>
            <tfoot><tr class="font-bold"><td colspan="5">{{ __('الإجمالي') }}</td><td class="text-end">{{ Money::show($entry->lines->sum('debit')) }}</td><td class="text-end">{{ Money::show($entry->lines->sum('credit')) }}</td></tr></tfoot>
        </table>
        <div class="mt-3 text-xs text-slate-500">{{ __('أُنشئ') }} {{ $entry->created_at->timezone($tz)->format('Y-m-d H:i') }}@if ($entry->user) {{ __('بواسطة') }} {{ $entry->user->name }}@endif @if ($entry->kind === 'auto') · {{ __('يُحدَّث تلقائيًا إذا تغيّر المستند') }}@endif</div>
    </div>

    <x-form-dialog id="dlg-reverse" :label="__('عكس قيد')" :action="'#'">
        <div class="sm:col-span-2 text-sm text-slate-500">{{ __('يُنشأ قيد مقابل بنفس السطور (يصبح المدين دائنًا والعكس)، ويبقى القيد الأصلي في السجل معلَّمًا «معكوس».') }}</div>
        <div><label class="label">{{ __('تاريخ العكس') }}</label><input type="date" name="entry_date" class="input" required></div>
        <div><label class="label">{{ __('السبب') }}</label><input name="reason" class="input" required maxlength="400"></div>
    </x-form-dialog>
    <script>{{-- العكس POST مو PUT --}}document.querySelector('#dlg-reverse form').addEventListener('submit', e => e.target.elements._method.value = 'POST');</script>
</x-layouts.app>
