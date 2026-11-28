@php use App\Support\Money; $partyName = $partyId ? $parties->firstWhere('id', $partyId)?->name : null; @endphp
<x-layouts.app :title="__('كشف حساب — :name', ['name' => $account->name])" :subtitle="$account->code.' · '.__(\App\Models\LedgerAccount::TYPES[$account->type]).($partyName ? ' · '.$partyName : '').' · '.$range->label()">
    <x-slot:actions>
        <a href="{{ request()->fullUrlWithQuery(['export' => 'xlsx', 'account' => $account->id]) }}" class="btn btn-ghost">{{ __('تصدير Excel') }}</a>
        <button type="button" onclick="print()" class="btn btn-ghost">{{ __('طباعة') }}</button>
    </x-slot:actions>
    @include('accounting._tabs')
    <x-filter-bar :range="$range" :keep="['branch' => request('branch')]">
        <div class="min-w-56 flex-1 sm:flex-none"><label class="label !text-xs">{{ __('الحساب') }}</label>
            <select name="account" class="input sm:!w-72">
                @foreach ($accounts as $a)<option value="{{ $a->id }}" @selected($a->id === $account->id)>{{ str_repeat('· ', max(0, strlen($a->code) - 2)) }}{{ $a->code }} {{ $a->name }}{{ $a->is_group ? ' ('.__('مجموعة').')' : '' }}</option>@endforeach
            </select>
        </div>
        <div><label class="label !text-xs">{{ __('العميل/المورد') }}</label>
            <select name="party" class="input !w-48" data-picker="any" data-picker-add="0"><option value="">{{ __('الكل') }}</option>@foreach ($parties as $p)<option value="{{ $p->id }}" data-phone="{{ $p->phone }}" @selected($partyId === $p->id)>{{ $p->name }}</option>@endforeach</select>
        </div>
    </x-filter-bar>

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat :label="__('رصيد أول المدة')" :value="$opening" money />
        <x-stat :label="__('مدين الفترة')" :value="$debit" money />
        <x-stat :label="__('دائن الفترة')" :value="$credit" money />
        <x-stat :label="__('الرصيد الختامي')" :value="$closing" money :hint="$account->isDebitNature() ? __('موجب = مدين (طبيعة الحساب)') : __('موجب = دائن (طبيعة الحساب)')" />
    </div>

    <div class="card overflow-x-auto">
        <table class="table !text-sm">
            <thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('القيد') }}</th><th class="min-w-64">{{ __('البيان') }}</th>@if ($account->is_group)<th>{{ __('الحساب') }}</th>@endif<th>{{ __('الطرف') }}</th><th class="text-end">{{ __('مدين') }}</th><th class="text-end">{{ __('دائن') }}</th><th class="text-end">{{ __('الرصيد') }}</th></tr></thead>
            <tbody>
                <tr class="bg-slate-50 font-semibold dark:bg-slate-800/40"><td class="tabular-nums">{{ $range->from->toDateString() }}</td><td></td><td>{{ __('رصيد أول المدة') }}</td>@if ($account->is_group)<td></td>@endif<td></td><td></td><td></td><td class="text-end">{{ Money::show($opening, false) }}</td></tr>
                @forelse ($rows as $r)
                    @php $l = $r['line']; $e = $l->entry; @endphp
                    <tr>
                        <td class="whitespace-nowrap tabular-nums text-slate-500">{{ $e->entry_date->toDateString() }}</td>
                        <td class="whitespace-nowrap"><a href="{{ route('accounting.entries.show', $e) }}" class="hover:underline" dir="ltr">{{ $e->number }}</a></td>
                        <td>{{ $e->description }}@if ($l->description)<div class="text-xs text-slate-500">{{ $l->description }}</div>@endif</td>
                        @if ($account->is_group)<td class="text-xs">{{ $l->account->code }} {{ $l->account->name }}</td>@endif
                        <td class="text-xs">{{ $l->party?->name ?? '' }}</td>
                        <td class="text-end">{{ (float) $l->debit ? Money::show($l->debit) : '' }}</td>
                        <td class="text-end">{{ (float) $l->credit ? Money::show($l->credit) : '' }}</td>
                        <td class="text-end font-medium">{{ Money::show($r['balance'], false) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="py-8 text-center text-slate-500">{{ __('لا توجد حركة على الحساب في هذه الفترة.') }}</td></tr>
                @endforelse
            </tbody>
            <tfoot><tr class="border-t-2 border-slate-900 font-bold dark:border-white"><td colspan="{{ $account->is_group ? 5 : 4 }}">{{ __('الإجمالي والرصيد الختامي') }}</td><td class="text-end">{{ Money::show($debit) }}</td><td class="text-end">{{ Money::show($credit) }}</td><td class="text-end">{{ Money::show($closing, false) }}</td></tr></tfoot>
        </table>
    </div>
</x-layouts.app>
