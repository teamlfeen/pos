@php
    $canOwner = auth()->user()->isOwner();
    $total = fn ($type) => $accounts->where('type', $type)->sum(fn ($a) => (float) $a->balance);
@endphp
<x-layouts.app :title="__('الحسابات المالية')">
    <x-slot:actions>@can('manage-cash')<a href="{{ route('account-transfers.index') }}" class="btn btn-ghost">{{ __('التحويل بين الحسابات') }}</a>@endcan @if ($canOwner)<button type="button" class="btn btn-primary" onclick="openForm('dlg-account')">+ {{ __('حساب') }}</button>@endif</x-slot:actions>
    <div class="mb-6 grid gap-4 sm:grid-cols-4">
        <x-stat :label="__('إجمالي الأرصدة')" :value="$accounts->sum(fn ($a) => (float) $a->balance)" money />
        <x-stat :label="__('النقدية')" :value="$total('cash')" money />
        <x-stat :label="__('البنوك')" :value="$total('bank')" money />
        <x-stat :label="__('المحافظ والمستحقات')" :value="$total('wallet') + $total('network') + $total('bnpl')" money />
    </div>
    {{-- الحسابات المالية: كل حركة داخل/طالع تنزل على حساب --}}
    <section>
        <div class="mb-3 flex items-center justify-between">
            <p class="text-sm text-slate-500">{{ __('تُسجَّل كل حركة واردة أو صادرة على حساب: النقد على حساب نقدية الصندوق، والشبكة على حساب الجهاز، والتحويل على الحساب المختار.') }}</p>
        </div>
        {{-- جدول (طلب حسن: جدول بدل البطاقات) --}}
        <div class="card overflow-x-auto">
            <table class="table" data-cols="accounts">
                <thead><tr><th>{{ __('الحساب') }}</th><th>{{ __('النوع') }}</th><th>{{ __('الفرع') }}</th><th>{{ __('الآيبان / الرقم') }}</th><th>{{ __('الحالة') }}</th><th class="text-end">{{ __('الرصيد') }}</th><th></th></tr></thead>
                <tbody>
                    @forelse ($accounts as $a)
                        <tr>
                            <td class="whitespace-nowrap font-semibold">{{ $a->name }}</td>
                            <td class="whitespace-nowrap text-slate-500">{{ __(\App\Models\FinancialAccount::LABELS[$a->type]) }}</td>
                            <td class="whitespace-nowrap text-slate-500">@unless ($a->isCheque() || $a->custodian_id){{ $a->branchScopeLabel() }}@else — @endunless</td>
                            <td class="whitespace-nowrap text-xs text-slate-500" dir="ltr">{{ $a->iban ?: ($a->account_number ?: '—') }}</td>
                            <td>@if ($a->is_active)<span class="badge badge-ok">{{ __('مفعّل') }}</span>@else<span class="badge badge-warn">{{ __('موقوف') }}</span>@endif</td>
                            <td class="whitespace-nowrap text-end font-bold tabular-nums {{ (float) $a->balance < 0 ? 'text-rose-600' : '' }}"><span dir="ltr">{{ number_format((float) $a->balance, 2) }}</span></td>
                            <td class="whitespace-nowrap text-end">
                                @if ($a->isCheque())<a href="{{ route('cheques.index', ['dir' => $a->type === 'cheque_in' ? 'in' : 'out']) }}" class="text-sm text-slate-500 hover:underline">{{ __('الشيكات') }}</a>
                                @elseif ($canOwner)<button type="button" class="text-sm text-slate-500 hover:text-brand-600" onclick='openForm("dlg-account", {{ json_encode($a->only(["type", "name", "bank_name", "iban", "account_number", "branch_id", "is_active"]) + ["all_branches" => (int) $a->all_branches]) }}, "{{ route('manage.update', ['account', $a->id]) }}")'>{{ __('تعديل') }}</button>@endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-8 text-center text-slate-500">{{ __('لا توجد حسابات بعد.') }}</td></tr>
                    @endforelse
                </tbody>
                <tfoot><tr class="font-bold"><td colspan="5">{{ __('الإجمالي') }}</td><td class="text-end tabular-nums"><span dir="ltr">{{ number_format($accounts->sum(fn ($a) => (float) $a->balance), 2) }}</span></td><td></td></tr></tfoot>
            </table>
        </div>
    </section>


    <x-form-dialog id="dlg-account" :label="__('حساب مالي')" :action="route('manage.store', 'account')">
        <div><label class="label">{{ __('النوع') }}</label><select required name="type" class="input">@foreach (\App\Models\FinancialAccount::TYPES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
        {{-- النقدية خاصة بفرع (إجباري)، وغيرها الفرع اختياري ومعه «خاص بهذا الفرع / لكل الفروع» --}}
        <div>
            <label class="label">{{ __('الفرع') }} <span class="text-rose-500 hidden [form:has(select[name=type]_option[value=cash]:checked)_&]:inline">*</span><span class="text-xs font-normal text-slate-400 [form:has(select[name=type]_option[value=cash]:checked)_&]:hidden">({{ __('اختياري') }})</span></label>
            <select name="branch_id" class="input"><option value="">{{ __('بلا فرع (للمنشأة كلها)') }}</option>@foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select>
            <p class="mt-1 hidden text-xs text-slate-500 [form:has(select[name=type]_option[value=cash]:checked)_&]:block">{{ __('النقدية تتبع فرعًا واحدًا وتُستخدم في صناديقه فقط.') }}</p>
        </div>
        <div class="hidden sm:col-span-2 [form:has(select[name=branch\_id]_option:not(:first-child):checked)_&]:block [form:has(select[name=type]_option[value=cash]:checked)_&]:!hidden">
            <span class="label">{{ __('استخدام الحساب') }}</span>
            <div class="grid grid-cols-2 gap-1 rounded-xl bg-slate-100 p-1 text-sm dark:bg-slate-800" role="radiogroup" aria-label="{{ __('استخدام الحساب') }}">
                <label class="pk-seg"><input type="radio" name="all_branches" value="0" class="sr-only" checked><span>{{ __('خاص بهذا الفرع') }}</span></label>
                <label class="pk-seg"><input type="radio" name="all_branches" value="1" class="sr-only"><span>{{ __('لكل الفروع') }}</span></label>
            </div>
        </div>
        <div class="sm:col-span-2"><label class="label">{{ __('الاسم') }}</label><input name="name" class="input" required placeholder="{{ __('بنك الرياض - المبيعات') }}"></div>
        {{-- الحقول حسب النوع: البنك (اسمه ورقم الحساب والآيبان)، والمحفظة (مزودها ورقمها)، والنقدية بلا شيء --}}
        {{-- المزود ورقم الحساب لكل الأنواع غير النقدية، والآيبان للبنك فقط --}}
        <div class="[form:has(select[name=type]_option[value=cash]:checked)_&]:hidden"><label class="label"><span class="hidden [form:has(select[name=type]_option[value=bank]:checked)_&]:inline">{{ __('البنك') }} <span class="text-rose-500">*</span></span><span class="hidden [form:has(select[name=type]_option[value=wallet]:checked)_&]:inline">{{ __('مزود المحفظة') }}</span><span class="hidden [form:has(select[name=type]_option[value=network]:checked)_&]:inline">{{ __('مزود الشبكة') }}</span><span class="hidden [form:has(select[name=type]_option[value=bnpl]:checked)_&]:inline">{{ __('المزود') }}</span></label><input name="bank_name" class="input" list="bnplProviders" placeholder="{{ __('مثل: الراجحي، STC Pay، تابي') }}"><datalist id="bnplProviders">@foreach (\App\Models\FinancialAccount::BNPL_PROVIDERS as $p)<option value="{{ $p }}">@endforeach</datalist></div>
        <div class="[form:has(select[name=type]_option[value=cash]:checked)_&]:hidden"><label class="label"><span class="[form:has(select[name=type]_option[value=network]:checked)_&]:hidden [form:has(select[name=type]_option[value=bnpl]:checked)_&]:hidden">{{ __('رقم الحساب') }}</span><span class="hidden [form:has(select[name=type]_option[value=network]:checked)_&]:inline [form:has(select[name=type]_option[value=bnpl]:checked)_&]:inline">{{ __('رقم التاجر') }}</span></label><input name="account_number" class="input" dir="ltr"></div>
        <div class="hidden sm:col-span-2 [form:has(select[name=type]_option[value=bank]:checked)_&]:block"><label class="label">{{ __('الآيبان') }} <span class="text-rose-500">*</span></label><input name="iban" class="input" dir="ltr" placeholder="SA0000000000000000000000" maxlength="34"></div>
        <p class="hidden text-xs text-slate-500 sm:col-span-2 [form:has(select[name=type]_option[value=network]:checked)_&]:block">{{ __('تُسجَّل عليه مبالغ مدى والبطاقات من أجهزة الشبكة حتى تحوّلها الشركة إلى البنك، فاربطه بالأجهزة من «الصناديق وأجهزة الشبكة».') }}</p>
        <p class="hidden text-xs text-slate-500 sm:col-span-2 [form:has(select[name=type]_option[value=bnpl]:checked)_&]:block">{{ __('يُختار عند البيع بتابي أو تمارا (طريقة «تحويل» في نقطة البيع)، ويبقى رصيده مستحقًا على المزود حتى يحوّله إلى البنك.') }}</p>
        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked> {{ __('مفعّل') }}</label>
    </x-form-dialog>
</x-layouts.app>
