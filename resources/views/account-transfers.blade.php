@php
    use App\Models\FinancialAccount;
    $label = fn ($a) => $a->name.' — '.__(FinancialAccount::LABELS[$a->type]).($a->branch ? ' · '.$a->branch->code : '');
    $grouped = $accounts->where('is_active', true)->whereNotIn('type', array_keys(FinancialAccount::CHEQUE_TYPES))->groupBy('type');
@endphp
<x-layouts.app :title="__('التحويل بين الحسابات')" :subtitle="\App\Platform\PosControls::words(__('إيداع نقدية الصندوق في البنك، أو تزويد الصندوق بالفكة، أو التحويل بين البنوك والمحافظ — بسند مرقّم قابل للطباعة.'), __('إيداع النقدية في البنك، أو التحويل بين البنوك والمحافظ — بسند مرقّم قابل للطباعة.'))">
    <x-slot:actions><button type="button" class="btn btn-primary" onclick="openForm('dlg-transfer', {transfer_date: '{{ now(config('app.display_timezone'))->toDateString() }}'})">+ {{ __('تحويل جديد') }}</button></x-slot:actions>

    {{-- أرصدة الحسابات: ضغطة على الحساب تفلتر تحويلاته --}}
    <div class="mb-4 flex gap-3 overflow-x-auto pb-1">
        @foreach ($accounts->where('is_active', true) as $a)
            <a href="{{ request()->fullUrlWithQuery(['account' => request('account') == $a->id ? null : $a->id, 'page' => null]) }}" @class(['card min-w-52 shrink-0 !p-3 transition hover:border-slate-400', '!border-slate-900 dark:!border-white' => request('account') == $a->id])>
                <div class="flex items-center justify-between gap-2 text-xs text-slate-500"><span>{{ __(FinancialAccount::LABELS[$a->type]) }}{{ $a->branch ? ' · '.$a->branch->code : '' }}</span>@if (request('account') == $a->id)<span class="badge">{{ __('مُصفّى') }}</span>@endif</div>
                <div class="mt-1 truncate font-semibold">{{ $a->name }}</div>
                <div @class(['mt-1 text-lg font-bold tabular-nums', 'text-rose-600' => (float) $a->balance < 0])>{{ number_format((float) $a->balance, 2) }}</div>
            </a>
        @endforeach
    </div>

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat :label="__('سندات التحويل')" :value="$summary['count']" :hint="$range->label()" />
        <x-stat :label="__('إجمالي المحوَّل')" :value="$summary['amount']" money />
        <x-stat :label="__('رسوم التحويل')" :value="$summary['fees']" money :tone="$summary['fees'] ? 'warn' : null" :hint="__('تُقيَّد مصروفًا على الحساب المصدر')" />
        <x-stat :label="__('ملغاة')" :value="$summary['cancelled']" :tone="$summary['cancelled'] ? 'bad' : null" />
    </div>

    <x-filter-bar :range="$range" :keep="['account' => request('account')]">
        <div><label class="label !text-xs">{{ __('الحالة') }}</label><select name="status" class="input !w-36"><option value="">{{ __('الكل') }}</option><option value="posted" @selected(request('status') === 'posted')>{{ __('مرحّل') }}</option><option value="cancelled" @selected(request('status') === 'cancelled')>{{ __('ملغي') }}</option></select></div>
    </x-filter-bar>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>{{ __('السند') }}</th><th>{{ __('التاريخ') }}</th><th>{{ __('من حساب') }}</th><th></th><th>{{ __('إلى حساب') }}</th><th class="text-end">{{ __('المبلغ') }}</th><th class="text-end">{{ __('الرسوم') }}</th><th>{{ __('المرجع') }}</th><th>{{ __('بواسطة') }}</th><th>{{ __('الحالة') }}</th><th></th></tr></thead>
            <tbody>
            @forelse ($transfers as $t)
                <tr @class(['opacity-60' => $t->isCancelled(), 'bg-emerald-50/60 dark:bg-emerald-950/30' => session('print') === $t->id])>
                    <td dir="ltr" class="whitespace-nowrap text-start font-medium">{{ $t->number }}</td>
                    <td class="whitespace-nowrap tabular-nums text-slate-500">{{ $t->transfer_date->format('Y-m-d') }}</td>
                    <td><div class="font-medium">{{ $t->from->name }}</div><div class="text-xs text-slate-500">{{ __(FinancialAccount::LABELS[$t->from->type] ?? '') }}</div></td>
                    <td class="text-slate-400">←</td>
                    <td><div class="font-medium">{{ $t->to->name }}</div><div class="text-xs text-slate-500">{{ __(FinancialAccount::LABELS[$t->to->type] ?? '') }}</div></td>
                    <td class="text-end font-semibold tabular-nums">{{ number_format((float) $t->amount, 2) }}</td>
                    <td class="text-end tabular-nums text-slate-500">{{ (float) $t->fee ? number_format((float) $t->fee, 2) : '—' }}</td>
                    <td class="text-xs text-slate-500" dir="auto">{{ $t->reference ?? '—' }}@if ($t->notes)<div class="max-w-48 truncate" title="{{ $t->notes }}">{{ $t->notes }}</div>@endif</td>
                    <td class="text-sm">{{ $t->user->name }}</td>
                    <td>@if ($t->isCancelled())<span class="badge bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-300" title="{{ $t->cancel_reason }}">{{ __('ملغي') }}</span>@else<span class="badge bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300">{{ __('مرحّل') }}</span>@endif</td>
                    <td class="whitespace-nowrap text-sm">
                        <a href="{{ route('account-transfers.voucher', $t) }}" target="_blank" class="act" title="{{ __('طباعة') }}" aria-label="{{ __('طباعة') }}"><x-icon name="print" class="size-4" /></a>
                        @unless ($t->isCancelled())<button type="button" class="text-rose-600 hover:underline" onclick='openForm("dlg-cancel", null, "{{ route('account-transfers.cancel', $t) }}"); document.getElementById("cancelNo").textContent = {{ json_encode($t->number.' — '.number_format((float) $t->amount, 2)) }}'>{{ __('إلغاء') }}</button>@endunless
                    </td>
                </tr>
            @empty
                <x-empty-row cols="11">{{ __('لا توجد تحويلات في هذه الفترة.') }}</x-empty-row>
            @endforelse
            </tbody>
        </table>
        <div class="mt-4">{{ $transfers->links() }}</div>
    </div>

    <x-form-dialog id="dlg-transfer" :label="__('تحويل')" :action="route('account-transfers.store')" wide>
        <div><label class="label">{{ __('من حساب') }}</label><select name="from_account_id" class="input" required onchange="trHint()"><option value="">{{ __('اختر…') }}</option>@foreach ($grouped as $type => $list)<optgroup label="{{ __(FinancialAccount::LABELS[$type]) }}">@foreach ($list as $a)<option value="{{ $a->id }}" data-balance="{{ (float) $a->balance }}" @selected(old('from_account_id') == $a->id)>{{ $label($a) }}</option>@endforeach</optgroup>@endforeach</select><div id="trBal" class="mt-1 text-xs text-slate-500"></div></div>
        <div><label class="label">{{ __('إلى حساب') }}</label><select name="to_account_id" class="input" required><option value="">{{ __('اختر…') }}</option>@foreach ($grouped as $type => $list)<optgroup label="{{ __(FinancialAccount::LABELS[$type]) }}">@foreach ($list as $a)<option value="{{ $a->id }}" @selected(old('to_account_id') == $a->id)>{{ $label($a) }}</option>@endforeach</optgroup>@endforeach</select></div>
        <div><label class="label">{{ __('المبلغ') }}</label><input name="amount" type="number" step="0.01" min="0.01" class="input text-lg" required dir="ltr" value="{{ old('amount') }}"></div>
        <div><label class="label">{{ __('رسوم التحويل (اختياري)') }}</label><input name="fee" type="number" step="0.01" min="0" class="input" dir="ltr" placeholder="0.00" value="{{ old('fee') }}"></div>
        <div><label class="label">{{ __('التاريخ') }}</label><input name="transfer_date" type="date" class="input" max="{{ now(config('app.display_timezone'))->toDateString() }}" value="{{ old('transfer_date') }}"></div>
        <div><label class="label">{{ __('رقم العملية / المرجع') }}</label><input name="reference" class="input" dir="auto" maxlength="100" value="{{ old('reference') }}"></div>
        <div class="sm:col-span-2"><label class="label">{{ __('ملاحظات') }}</label><input name="notes" class="input" maxlength="500" placeholder="{{ __('مثال: إيداع مبيعات يوم الخميس') }}" value="{{ old('notes') }}"></div>
        <p class="sm:col-span-2 text-xs text-slate-500">{{ \App\Platform\PosControls::words(__('يُسجَّل التحويل حركتين بنفس رقم السند (صادرة من المصدر وواردة إلى المستلم). وإذا كان الحساب نقدية صندوق عليه وردية مفتوحة، يدخل في حساب نقد الوردية.'), __('يُسجَّل التحويل حركتين بنفس رقم السند (صادرة من المصدر وواردة إلى المستلم).')) }}</p>
    </x-form-dialog>
    <x-form-dialog id="dlg-cancel" :label="__('إلغاء سند')" :action="'#'">
        <div class="sm:col-span-2 text-sm">{{ __('السند:') }} <b id="cancelNo"></b><p class="mt-1 text-xs text-slate-500">{{ __('الإلغاء يعكس الحركتين (والرسوم) بحركات مقابلة، والسند يبقى في السجل.') }}</p></div>
        <div class="sm:col-span-2"><label class="label">{{ __('سبب الإلغاء') }}</label><input name="reason" class="input" required maxlength="255"></div>
    </x-form-dialog>
    <script>
        function trHint() {
            const o = document.querySelector('#dlg-transfer [name=from_account_id]').selectedOptions[0];
            document.getElementById('trBal').textContent = o?.dataset.balance !== undefined ? __('الرصيد الحالي:') + ' ' + (+o.dataset.balance).toFixed(2) : '';
        }
        @if ($errors->any() && old('amount') !== null) addEventListener('DOMContentLoaded', () => { document.getElementById('dlg-transfer').showModal(); trHint(); }); @endif
    </script>
</x-layouts.app>
