@php use App\Support\Money; $tz = config('app.display_timezone'); @endphp
<x-layouts.app :title="'القيد '.$entry->number" :subtitle="$entry->description">
    <x-slot:actions>
        <a href="{{ route('accounting.entries.print', $entry) }}" target="_blank" class="btn btn-ghost">طباعة</a>
        @if ($url = $entry->sourceUrl())<a href="{{ $url }}" class="btn btn-ghost">فتح المستند</a>@endif
        @if (! in_array($entry->kind, ['auto', 'closing'], true) && $entry->status === 'posted' && ! $entry->reversal_of_id)
            <button type="button" class="btn btn-ghost !text-rose-600" onclick="openForm('dlg-reverse', {entry_date: '{{ now($tz)->toDateString() }}'}, '{{ route('accounting.entries.reverse', $entry) }}')">عكس القيد</button>
        @endif
    </x-slot:actions>
    @include('accounting._tabs')

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="رقم القيد" :value="$entry->number" :hint="$entry->typeLabel()" />
        <x-stat label="التاريخ" :value="$entry->entry_date->toDateString()" :hint="$entry->branch?->name ?? 'المنشأة'" />
        <x-stat label="المبلغ" :value="$entry->total" money />
        <x-stat label="الحالة" :value="$entry->status === 'reversed' ? 'معكوس' : 'مرحّل'" :tone="$entry->status === 'reversed' ? 'warn' : 'good'" :hint="$entry->reference ? 'المرجع: '.$entry->reference : null" />
    </div>
    @if ($reversedBy)<div class="card mb-4 !p-3 text-sm">عُكس هذا القيد بالقيد <a class="font-semibold hover:underline" href="{{ route('accounting.entries.show', $reversedBy) }}" dir="ltr">{{ $reversedBy->number }}</a> بتاريخ {{ $reversedBy->entry_date->toDateString() }}.</div>@endif
    @if ($entry->reversalOf)<div class="card mb-4 !p-3 text-sm">هذا قيد عكس للقيد <a class="font-semibold hover:underline" href="{{ route('accounting.entries.show', $entry->reversalOf) }}" dir="ltr">{{ $entry->reversalOf->number }}</a>.</div>@endif

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>الرمز</th><th>الحساب</th><th>العميل/المورد</th><th>الفرع</th><th>البيان</th><th class="text-end">مدين</th><th class="text-end">دائن</th></tr></thead>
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
            <tfoot><tr class="font-bold"><td colspan="5">الإجمالي</td><td class="text-end">{{ Money::show($entry->lines->sum('debit')) }}</td><td class="text-end">{{ Money::show($entry->lines->sum('credit')) }}</td></tr></tfoot>
        </table>
        <div class="mt-3 text-xs text-slate-500">أُنشئ {{ $entry->created_at->timezone($tz)->format('Y-m-d H:i') }}@if ($entry->user) بواسطة {{ $entry->user->name }}@endif @if ($entry->kind === 'auto') · يُحدَّث تلقائيًا إذا تغيّر المستند@endif</div>
    </div>

    <x-form-dialog id="dlg-reverse" label="عكس قيد" :action="'#'">
        <div class="sm:col-span-2 text-sm text-slate-500">يُنشأ قيد مقابل بنفس السطور (يصبح المدين دائنًا والعكس)، ويبقى القيد الأصلي في السجل معلَّمًا «معكوس».</div>
        <div><label class="label">تاريخ العكس</label><input type="date" name="entry_date" class="input" required></div>
        <div><label class="label">السبب</label><input name="reason" class="input" required maxlength="400"></div>
    </x-form-dialog>
    <script>{{-- العكس POST مو PUT --}}document.querySelector('#dlg-reverse form').addEventListener('submit', e => e.target.elements._method.value = 'POST');</script>
</x-layouts.app>
