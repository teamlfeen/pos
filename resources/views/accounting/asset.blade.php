@php use App\Models\FixedAsset; use App\Models\PayrollRun; $fmt = fn ($v) => number_format((float) $v, 2); $a = $asset; $tzNow = now(config('app.display_timezone')); @endphp
<x-layouts.app :title="$a->name" :subtitle="$a->code.' · '.__($a->categoryLabel()).' · '.($a->department?->name ?? $a->branch?->name ?? __('المنشأة'))">
    <x-slot:actions>
        <button type="button" class="btn btn-ghost" onclick='openForm("dlg-asset-edit", {{ json_encode($a->only(['name', 'serial', 'branch_id', 'department_id', 'notes'])) }}, "{{ route('accounting.assets.update', $a) }}")'>{{ __('تعديل البيانات') }}</button>
        @if ($a->status === 'active')
            <button type="button" class="btn btn-ghost !text-rose-600" onclick="openForm('dlg-dispose'); dsType(document.getElementById('ds-type'))">{{ __('استبعاد (بيع / إتلاف)') }}</button>
        @endif
        <button type="button" onclick="print()" class="btn btn-ghost">{{ __('طباعة') }}</button>
    </x-slot:actions>
    @include('accounting._tabs')

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat :label="__('التكلفة')" :value="$a->cost" money :hint="(float) $a->vat ? __('ضريبة مدخلات :amount', ['amount' => $fmt($a->vat)]) : null" />
        <x-stat :label="__('مجمع الإهلاك')" :value="$a->accumulated()" money :hint="(float) $a->opening_accumulated ? __('منه سابق للنظام :amount', ['amount' => $fmt($a->opening_accumulated)]) : null" />
        <x-stat :label="__('القيمة الدفترية')" :value="$a->status === 'disposed' ? 0 : $a->bookValue()" money :hint="$a->status === 'active' ? __('الخردة :amount', ['amount' => $fmt($a->salvage_value)]) : null" />
        <x-stat :label="__('الحالة')" :value="__($a->statusLabel())" :hint="$a->status === 'active' && ! $a->fullyDepreciated() ? __('المتبقي :months شهر × :amount', ['months' => $a->remainingMonths(), 'amount' => $fmt($a->monthly())]) : null" />
    </div>

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="card lg:col-span-2 overflow-x-auto !p-0">
            <div class="p-4 pb-0"><h2 class="font-bold">{{ __('جدول الإهلاك') }}</h2><p class="text-xs text-slate-500">{{ __('القسط الثابت من :month على :months شهر — المرحّل ثم المتوقع', ['month' => preg_replace_callback('/^\S+/u', fn ($m) => __($m[0]), PayrollRun::monthName($a->depreciation_start)), 'months' => $a->useful_life_months]) }}</p></div>
            <table class="table !text-sm">
                <thead><tr><th>{{ __('الشهر') }}</th><th class="text-end">{{ __('الإهلاك') }}</th><th class="text-end">{{ __('المجمع') }}</th><th class="text-end">{{ __('القيمة الدفترية') }}</th><th></th></tr></thead>
                <tbody>
                @php $future = 0; @endphp
                @forelse ($rows as $r)
                    @php $hide = ! $r['posted'] && ++$future > 12; @endphp
                    <tr @class(['text-slate-400' => ! $r['posted'], 'hidden' => $hide]) @if ($hide) data-more @endif>
                        <td class="whitespace-nowrap">{{ PayrollRun::monthName($r['month']) }}</td>
                        <td class="text-end tabular-nums">{{ $fmt($r['amount']) }}</td>
                        <td class="text-end tabular-nums">{{ $fmt($r['accumulated']) }}</td>
                        <td class="text-end tabular-nums">{{ $fmt($r['book']) }}</td>
                        <td class="whitespace-nowrap text-xs">{{ $r['posted'] ? __('مرحّل ✓') : __('متوقع') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-6 text-center text-slate-500">{{ __('لا يوجد إهلاك (الأصل مُهلك بالكامل أو قيمته تساوي قيمة الخردة).') }}</td></tr>
                @endforelse
                </tbody>
            </table>
            @if ($future > 12)
                <button type="button" class="w-full border-t border-slate-200 p-3 text-sm text-slate-500 hover:underline print:hidden dark:border-slate-800" onclick="document.querySelectorAll('[data-more]').forEach(r => r.classList.remove('hidden')); this.remove()">{{ __('عرض بقية الجدول (:count شهر)', ['count' => $future - 12]) }}</button>
            @endif
        </div>

        <div class="space-y-4">
            <div class="card">
                <h2 class="mb-3 font-bold">{{ __('البيانات') }}</h2>
                <dl class="space-y-1.5 text-sm">
                    <div class="flex justify-between gap-2"><dt class="text-slate-500">{{ __('تاريخ الشراء') }}</dt><dd><bdi dir="ltr">{{ $a->acquired_on->toDateString() }}</bdi></dd></div>
                    <div class="flex justify-between gap-2"><dt class="text-slate-500">{{ __('التمويل') }}</dt><dd class="text-end">{{ __(FixedAsset::FUNDING[$a->funding]) }}@if ($a->account)<div class="text-xs text-slate-500">{{ $a->account->name }}</div>@endif</dd></div>
                    @if ($a->supplier_name || $a->supplier_invoice)<div class="flex justify-between gap-2"><dt class="text-slate-500">{{ __('المورد') }}</dt><dd class="text-end">{{ $a->supplier_name ?: '—' }}@if ($a->supplier_invoice)<div class="text-xs text-slate-500" dir="ltr">{{ $a->supplier_invoice }}</div>@endif</dd></div>@endif
                    @if ($a->serial)<div class="flex justify-between gap-2"><dt class="text-slate-500">{{ __('الرقم التسلسلي') }}</dt><dd dir="ltr">{{ $a->serial }}</dd></div>@endif
                    <div class="flex justify-between gap-2"><dt class="text-slate-500">{{ __('الإهلاك السنوي') }}</dt><dd class="tabular-nums">{{ $fmt($a->monthly() * 12) }} ({{ round(100 / max(1, $a->useful_life_months / 12), 1) }}%)</dd></div>
                    @if ($a->status === 'disposed')
                        <div class="flex justify-between gap-2 border-t border-slate-200 pt-1.5 dark:border-slate-800"><dt class="text-slate-500">{{ __(FixedAsset::DISPOSALS[$a->disposal_type]) }}</dt><dd><bdi dir="ltr">{{ $a->disposed_on->toDateString() }}</bdi></dd></div>
                        <div class="flex justify-between gap-2"><dt class="text-slate-500">{{ __('مبلغ البيع') }}</dt><dd class="tabular-nums">{{ $fmt($a->disposal_amount) }}@if ($a->disposalAccount)<div class="text-xs text-slate-500">{{ $a->disposalAccount->name }}</div>@endif</dd></div>
                        @php $res = round((float) $a->disposal_amount - ((float) $a->cost - $a->accumulated()), 2); @endphp
                        <div class="flex justify-between gap-2 font-semibold"><dt>{{ $res >= 0 ? __('ربح الاستبعاد') : __('خسارة الاستبعاد') }}</dt><dd @class(['tabular-nums', 'text-rose-600' => $res < 0])>{{ $fmt(abs($res)) }}</dd></div>
                        @if ($a->disposal_note)<p class="text-xs text-slate-500">{{ $a->disposal_note }}</p>@endif
                    @endif
                    @if ($a->notes)<p class="border-t border-slate-200 pt-1.5 text-xs text-slate-500 dark:border-slate-800">{{ $a->notes }}</p>@endif
                </dl>
            </div>
            <div class="card">
                <h2 class="mb-3 font-bold">{{ __('القيود') }}</h2>
                <div class="divide-y divide-slate-100 text-sm dark:divide-slate-800">
                    @forelse ($entries as $e)
                        <a href="{{ route('accounting.entries.show', $e) }}" class="flex items-center justify-between gap-2 py-2 hover:opacity-80"><span><bdi dir="ltr">{{ $e->number }}</bdi> · {{ __($e->typeLabel()) }}</span><b class="tabular-nums">{{ $fmt($e->total) }}</b></a>
                    @empty
                        <p class="py-3 text-center text-slate-500">—</p>
                    @endforelse
                </div>
                <a href="{{ route('accounting.assets') }}" class="mt-2 block text-xs text-slate-500 hover:underline">{{ __('قيود الإهلاك الشهرية في «ترحيل الإهلاك» ←') }}</a>
            </div>
        </div>
    </div>

    <x-form-dialog id="dlg-asset-edit" :label="__('بيانات الأصل')" action="#">
        <div class="sm:col-span-2"><label class="label" for="ae-name">{{ __('الاسم') }}</label><input id="ae-name" name="name" maxlength="150" class="input" required></div>
        <div><label class="label" for="ae-serial">{{ __('الرقم التسلسلي') }}</label><input id="ae-serial" name="serial" maxlength="100" class="input" dir="ltr"></div>
        <div><label class="label" for="ae-dept">{{ __('القسم') }}</label><select id="ae-dept" name="department_id" class="input"><option value="">—</option>@foreach ($departments as $d)<option value="{{ $d->id }}">{{ $d->label }}</option>@endforeach</select></div>
        <div><label class="label" for="ae-branch">{{ __('الفرع') }}</label><select id="ae-branch" name="branch_id" class="input"><option value="">{{ __('المنشأة') }}</option>@foreach ($allBranches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
        <div><label class="label" for="ae-notes">{{ __('ملاحظات') }}</label><input id="ae-notes" name="notes" maxlength="500" class="input"></div>
        <p class="text-xs text-slate-500 sm:col-span-2">{{ __('التكلفة والعمر والتمويل ثابتة بعد الإضافة. ونقل الأصل إلى قسم آخر يؤثر في توزيع الإهلاك بدءًا من الترحيل التالي.') }}</p>
    </x-form-dialog>

    @if ($a->status === 'active')
        <x-form-dialog id="dlg-dispose" :label="__('استبعاد أصل')" :action="route('accounting.assets.dispose', $a)">
            <div><label class="label" for="ds-type">{{ __('النوع') }}</label><select required id="ds-type" name="disposal_type" class="input" onchange="dsType(this)">@foreach (FixedAsset::DISPOSALS as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
            <div><label class="label" for="ds-date">{{ __('التاريخ') }}</label><input id="ds-date" name="disposed_on" type="date" value="{{ $tzNow->toDateString() }}" max="{{ $tzNow->toDateString() }}" class="input" required></div>
            <div data-sale><label class="label" for="ds-amount">{{ __('مبلغ البيع') }}</label><input id="ds-amount" name="disposal_amount" type="number" step="0.01" min="0" class="input" dir="ltr" oninput="dsResult()"></div>
            <div data-sale><label class="label" for="ds-acc">{{ __('أُودع في حساب') }}</label><select id="ds-acc" name="disposal_account_id" class="input">@foreach ($accounts as $acc)<option value="{{ $acc->id }}">{{ $acc->name }}</option>@endforeach</select></div>
            <div class="sm:col-span-2"><label class="label" for="ds-note">{{ __('ملاحظة') }}</label><input id="ds-note" name="disposal_note" maxlength="255" class="input" placeholder="{{ __('المشتري، سبب الإتلاف…') }}"></div>
            <p id="ds-result" class="text-sm text-slate-500 sm:col-span-2"></p>
        </x-form-dialog>
        <script>
            const dsBook = {{ json_encode($a->bookValue()) }};
            function dsType(sel) { document.querySelectorAll('#dlg-dispose [data-sale]').forEach(el => { el.hidden = sel.value !== 'sale'; el.querySelectorAll('input,select').forEach(i => i.disabled = el.hidden); }); dsResult(); document.querySelector('#dlg-dispose [data-title]').textContent = @js(__('استبعاد :code', ['code' => $a->code])); }
            function dsResult() {
                const sale = document.getElementById('ds-type').value === 'sale' ? (+document.getElementById('ds-amount').value || 0) : 0, r = sale - dsBook;
                document.getElementById('ds-result').textContent = __('القيمة الدفترية :book (حسب الإهلاك المرحّل) — :result').replace(':book', dsBook.toFixed(2)).replace(':result', (r >= 0 ? __('ربح :amount') : __('خسارة :amount')).replace(':amount', Math.abs(r).toFixed(2)));
            }
        </script>
    @endif
</x-layouts.app>
