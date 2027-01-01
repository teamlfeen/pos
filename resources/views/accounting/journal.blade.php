@php
    use App\Models\JournalEntry;
    use App\Support\Money;
    $today = now(config('app.display_timezone'))->toDateString();
    $oldLines = old('lines', [[], []]);
@endphp
<x-layouts.app :title="__('دفتر اليومية')" :subtitle="__('كل القيود بالترتيب: التلقائية من المستندات (بربط للمستند الأصلي) واليدوية والافتتاحية.')">
    <x-slot:actions><button type="button" class="btn btn-primary" onclick="jvOpen()">{{ __('+ قيد يدوي') }}</button></x-slot:actions>
    @include('accounting._tabs')

    <div class="mb-4 grid gap-3 sm:grid-cols-3">
        <x-stat :label="__('عدد القيود')" :value="$summary['count']" :hint="$range->label()" />
        <x-stat :label="__('إجمالي المبالغ')" :value="$summary['total']" money />
        <x-stat :label="__('يدوية وافتتاحية')" :value="$summary['manual']" />
    </div>

    <x-filter-bar :range="$range" :search="__('رقم القيد أو البيان أو المرجع')" :keep="['branch' => request('branch')]">
        <div><label class="label !text-xs">{{ __('النوع') }}</label>
            <select name="kind" class="input !w-44">
                <option value="">{{ __('الكل') }}</option>
                <option value="manual" @selected(request('kind') === 'manual')>{{ __('يدوي') }}</option>
                <option value="opening" @selected(request('kind') === 'opening')>{{ __('افتتاحي') }}</option>
                <optgroup label="{{ __('تلقائي') }}">@foreach (JournalEntry::SOURCE_KINDS as $k => $label)<option value="{{ $k }}" @selected(request('kind') === $k)>{{ __($label) }}</option>@endforeach</optgroup>
            </select>
        </div>
        <div><label class="label !text-xs">{{ __('الحساب') }}</label>
            <select name="account" class="input !w-56"><option value="">{{ __('كل الحسابات') }}</option>@foreach ($form['accounts'] as $a)<option value="{{ $a->id }}" @selected(request('account') == $a->id)>{{ $a->code }} {{ $a->name }}</option>@endforeach</select>
        </div>
    </x-filter-bar>

    <div class="space-y-3">
        @forelse ($entries as $e)
            <div @class(['card !p-0 overflow-hidden', 'opacity-70' => $e->status === 'reversed'])>
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-4 py-2.5 dark:border-slate-800">
                    <div class="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1">
                        <a href="{{ route('accounting.entries.show', $e) }}" class="font-semibold hover:underline" dir="ltr">{{ $e->number }}</a>
                        <span class="tabular-nums text-sm text-slate-500">{{ $e->entry_date->toDateString() }}</span>
                        <span class="badge">{{ __($e->typeLabel()) }}</span>
                        @if ($e->status === 'reversed')<span class="badge">{{ __('معكوس') }}</span>@endif
                        @if ($e->reversal_of_id)<span class="badge">{{ __('قيد عكس') }}</span>@endif
                        <span class="min-w-0 truncate text-sm">{{ $e->description }}</span>
                    </div>
                    <div class="flex items-center gap-3 text-sm">
                        @if ($url = $e->sourceUrl())<a href="{{ $url }}" class="text-slate-500 hover:underline">{{ __('المستند ←') }}</a>@endif
                        <span class="font-bold">{{ Money::show($e->total) }}</span>
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <table class="table !text-sm">
                        <tbody>
                        @foreach ($e->lines->sortByDesc(fn ($l) => (float) $l->debit) as $l)
                            <tr>
                                <td class="w-full"><span @class(['ps-8' => (float) $l->credit > 0])><span class="tabular-nums text-slate-400" dir="ltr">{{ $l->account->code }}</span> {{ $l->account->name }}</span>@if ($l->party)<span class="text-xs text-slate-500"> · {{ $l->party->name }}</span>@endif @if ($l->description)<span class="text-xs text-slate-500"> · {{ $l->description }}</span>@endif</td>
                                <td class="whitespace-nowrap text-end">{{ (float) $l->debit ? Money::show($l->debit) : '' }}</td>
                                <td class="whitespace-nowrap text-end">{{ (float) $l->credit ? Money::show($l->credit) : '' }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @empty
            <div class="card py-10 text-center text-slate-500">{{ __('لا توجد قيود في هذه الفترة.') }}</div>
        @endforelse
        <div>{{ $entries->links() }}</div>
    </div>

    {{-- قيد يدوي: سطور مدين/دائن متوازنة --}}
    <dialog id="dlg-jv" class="m-auto w-full max-w-5xl rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 backdrop:backdrop-blur-sm dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
        <form method="POST" action="{{ route('accounting.entries.store') }}" class="space-y-4 p-4 sm:p-6" onsubmit="return jvValid()">
            @csrf
            <div class="flex items-center justify-between">
                <h3 class="text-lg font-bold">{{ __('قيد يومية') }}</h3>
                <button type="button" class="text-slate-400 hover:text-slate-900 dark:hover:text-white" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button>
            </div>
            @if ($errors->any())<div class="rounded-xl border border-rose-300 bg-rose-50 px-3 py-2 text-sm text-rose-700 dark:border-rose-800 dark:bg-rose-950/40 dark:text-rose-300">{{ $errors->first() }}</div>@endif
            <div class="grid gap-3 sm:grid-cols-4">
                <div><label class="label">{{ __('التاريخ') }}</label><input type="date" name="entry_date" class="input" required value="{{ old('entry_date', $today) }}" @if ($locked) min="{{ \Illuminate\Support\Carbon::parse($locked)->addDay()->toDateString() }}" @endif></div>
                <div><label class="label">{{ __('النوع') }}</label><select name="kind" class="input"><option value="manual">{{ __('قيد يدوي') }}</option><option value="opening" @selected(old('kind') === 'opening')>{{ __('قيد افتتاحي') }}</option></select></div>
                <div><label class="label">{{ __('الفرع') }}</label><select name="branch_id" class="input"><option value="">{{ __('المنشأة (بدون فرع)') }}</option>@foreach ($branches as $b)<option value="{{ $b->id }}" @selected(old('branch_id') == $b->id)>{{ $b->name }}</option>@endforeach</select></div>
                <div><label class="label">{{ __('المرجع (اختياري)') }}</label><input name="reference" class="input" maxlength="100" dir="auto" value="{{ old('reference') }}"></div>
                <div class="sm:col-span-4"><label class="label">{{ __('البيان') }}</label><input name="description" class="input" required maxlength="500" placeholder="{{ __('مثال: إثبات إيجار شهر ديسمبر المستحق') }}" value="{{ old('description') }}"></div>
            </div>
            <div class="overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-800">
                <table class="table !text-sm" id="jvLines">
                    <thead><tr><th class="min-w-56">{{ __('الحساب') }}</th><th class="min-w-40">{{ __('العميل/المورد') }}</th><th class="min-w-40">{{ __('مركز التكلفة') }}</th><th class="min-w-28">{{ __('مدين') }}</th><th class="min-w-28">{{ __('دائن') }}</th><th class="min-w-40">{{ __('بيان السطر') }}</th><th></th></tr></thead>
                    <tbody></tbody>
                    <tfoot><tr class="font-semibold"><td colspan="3"><button type="button" class="btn btn-ghost !py-1" onclick="jvRow()">{{ __('+ سطر') }}</button></td><td id="jvD" class="tabular-nums" dir="ltr">0.00</td><td id="jvC" class="tabular-nums" dir="ltr">0.00</td><td colspan="2" id="jvDiff" class="text-sm"></td></tr></tfoot>
                </table>
            </div>
            <p class="text-xs text-slate-500">{{ __('اختر حسابًا فرعيًا لكل سطر، واكتب المبلغ في المدين أو الدائن فقط. لا يُحفظ القيد إلا إذا تساوى المدين والدائن.') }}@if ($locked) {{ __('الدفاتر مقفلة حتى') }} {{ \Illuminate\Support\Carbon::parse($locked)->toDateString() }}.@endif</p>
            <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                <button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">{{ __('إلغاء') }}</button>
                <button class="btn btn-primary">{{ __('ترحيل القيد') }}</button>
            </div>
        </form>
    </dialog>
    <template id="jvTpl">
        <tr>
            <td><select data-f="ledger_account_id" class="input !py-1.5" data-picker="account" data-picker-add="0"><option value="">{{ __('اختر الحساب…') }}</option>@foreach ($form['accounts'] as $a)<option value="{{ $a->id }}">{{ $a->name }} · {{ $a->code }}</option>@endforeach</select></td>
            <td><select data-f="party_id" class="input !py-1.5" data-picker="any" data-picker-add="0"><option value="">—</option>@foreach ($form['parties'] as $p)<option value="{{ $p->id }}" data-phone="{{ $p->phone }}">{{ $p->name }}</option>@endforeach</select></td>
            <td><select data-f="department_id" class="input !py-1.5"><option value="">—</option>@foreach ($form['departments'] as $d)<option value="{{ $d->id }}">{{ $d->label }}</option>@endforeach</select></td>
            <td><input data-f="debit" type="number" step="0.01" min="0" class="input !py-1.5" dir="ltr" oninput="jvSide(this)"></td>
            <td><input data-f="credit" type="number" step="0.01" min="0" class="input !py-1.5" dir="ltr" oninput="jvSide(this)"></td>
            <td><input data-f="description" class="input !py-1.5" maxlength="255"></td>
            <td><button type="button" class="text-slate-400 hover:text-rose-600" onclick="this.closest('tr').remove(); jvSum()" aria-label="{{ __('حذف السطر') }}">✕</button></td>
        </tr>
    </template>
    <script>
        const jvBody = () => document.querySelector('#jvLines tbody');
        function jvRow(v = {}) {
            const tr = document.getElementById('jvTpl').content.firstElementChild.cloneNode(true);
            tr.querySelectorAll('[data-f]').forEach(el => { if (v[el.dataset.f] != null) el.value = v[el.dataset.f]; });
            jvBody().appendChild(tr);
            window.picker?.enhance(tr.querySelector('[data-f=party_id]'));
            window.picker?.enhance(tr.querySelector('[data-f=ledger_account_id]'));
            jvNames(); jvSum();
        }
        function jvNames() {
            [...jvBody().rows].forEach((tr, i) => tr.querySelectorAll('[data-f]').forEach(el => el.name = `lines[${i}][${el.dataset.f}]`));
        }
        function jvSide(input) {
            // سطر واحد = مدين أو دائن
            if (+input.value > 0) input.closest('tr').querySelector(input.dataset.f === 'debit' ? '[data-f=credit]' : '[data-f=debit]').value = '';
            jvSum();
        }
        function jvSum() {
            let d = 0, c = 0;
            jvBody().querySelectorAll('[data-f=debit]').forEach(i => d += +i.value || 0);
            jvBody().querySelectorAll('[data-f=credit]').forEach(i => c += +i.value || 0);
            document.getElementById('jvD').textContent = d.toFixed(2);
            document.getElementById('jvC').textContent = c.toFixed(2);
            const diff = Math.round((d - c) * 100) / 100, el = document.getElementById('jvDiff');
            el.textContent = diff === 0 ? (d > 0 ? __('متوازن ✓') : '') : __('الفرق :amount').replace(':amount', Math.abs(diff).toFixed(2)) + ' ' + (diff > 0 ? __('(المدين أكبر)') : __('(الدائن أكبر)'));
            el.className = 'text-sm ' + (diff === 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400');
            return diff;
        }
        function jvValid() {
            jvNames();
            if (jvSum() !== 0) { alert(__('القيد غير متوازن.')); return false; }
            return true;
        }
        function jvOpen() {
            const dlg = document.getElementById('dlg-jv');
            if (!jvBody().rows.length) { jvRow(); jvRow(); }
            dlg.showModal();
        }
        addEventListener('DOMContentLoaded', () => {
            @if ($errors->any())
                @js(array_values($oldLines)).forEach(v => jvRow(v));
                document.getElementById('dlg-jv').showModal();
                document.querySelector('[data-fd-banner]')?.remove(); // الخطأ ظاهر داخل النافذة، فلا يتكرر في تنبيه خلفها (TAS-3072)
            @elseif (request('new'))
                jvOpen();
            @endif
        });
    </script>
</x-layouts.app>
