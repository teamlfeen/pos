@php
    use App\Models\FinancialAccount;
    use App\Services\PaymentMethods as PM;
    $canOwner = auth()->user()->isOwner();
    $total = fn ($type) => $accounts->where('type', $type)->sum(fn ($a) => (float) $a->balance);
    // قيم النافذة: req[fields][key] = المستوى، وreq[inherit] = يتبع النوع
    $flat = fn (?array $rules) => collect(['fields', 'attachments'])->flatMap(fn ($p) => collect($rules[$p] ?? [])->mapWithKeys(fn ($v, $k) => ["req[$p][$k]" => $v]))->all();
    $accountTypes = ['cash' => 'cash', 'bank' => 'bank', 'wallet' => 'wallet', 'bnpl' => 'bnpl', 'network' => 'card'];
@endphp
<x-layouts.app :title="__('طرق الدفع')" :subtitle="__('النوع ثم طرقه: النقد، والشبكة بأجهزتها، والتحويل البنكي ببنوكه، والمحفظة، و«اشترِ الآن وادفع لاحقًا» (تابي وتمارا)، والشيك. لكل طريقة حسابها الذي تُسجَّل عليه الحركة، والحقول والمرفقات التي تطلبها عند الدفع.')">
    {{-- الدفع الإلكتروني قسم مستقل يُفتح من هنا ومن القائمة (TAS-3233) --}}
    <x-slot:actions>@can('settings')<a href="{{ route('online-payments.index') }}" class="btn btn-ghost" data-online-payments-link>{{ __('الدفع الإلكتروني') }}</a>@endcan @can('manage-cash')<a href="{{ route('account-transfers.index') }}" class="btn btn-ghost">{{ __('التحويل بين الحسابات') }}</a>@endcan @if ($canOwner)<button type="button" class="btn btn-primary" onclick="openForm('dlg-account', {'req[inherit]': 1})">+ {{ __('طريقة دفع') }}</button>@endif</x-slot:actions>
    <div class="mb-6 grid gap-4 sm:grid-cols-4">
        <x-stat :label="__('إجمالي الأرصدة')" :value="$accounts->sum(fn ($a) => (float) $a->balance)" money />
        <x-stat :label="__('النقدية')" :value="$total('cash')" money />
        <x-stat :label="__('البنوك')" :value="$total('bank')" money />
        <x-stat :label="__('المحافظ والمستحقات')" :value="$total('wallet') + $total('network') + $total('bnpl')" money />
    </div>

    <div class="space-y-5">
        @foreach ($groups as $g)
            @php $count = $g['items']->count() + $g['settle']->count(); $summary = PM::summary($g['rules'], $g['type']); @endphp
            <section class="card overflow-hidden" id="pm-{{ $g['type'] }}">
                <div class="flex flex-wrap items-start gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                    <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-slate-900 text-white dark:bg-white dark:text-slate-900" aria-hidden="true">
                        <svg class="size-6" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="{{ $g['icon'] }}"/></svg>
                    </span>
                    <div class="min-w-0 flex-1">
                        <h2 class="flex flex-wrap items-center gap-2 text-base font-bold">{{ __($g['label']) }} <span class="badge">{{ $count }}</span></h2>
                        <p class="mt-0.5 text-sm text-slate-500">{{ __($g['hint']) }}</p>
                        <p class="mt-1.5 text-xs text-slate-500"><span class="font-semibold text-slate-700 dark:text-slate-300">{{ __('يُطلب عند الدفع:') }}</span> {{ $summary ?: __('لا شيء إضافي') }}</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        @unless (in_array($g['type'], ['card', 'cheque'], true))<span class="whitespace-nowrap text-sm font-bold tabular-nums" dir="ltr">{{ number_format($g['balance'], 2) }}</span>@endunless
                        @if ($canOwner)
                            <button type="button" class="btn btn-ghost !py-1.5 text-sm" onclick='openForm("dlg-type-{{ $g['type'] }}", {{ json_encode($flat($g['rules'])) }}, "{{ route('payment-methods.type', $g['type']) }}")'>{{ __('الحقول والمرفقات') }}</button>
                            @if ($g['type'] === 'card')
                                <a href="{{ route('registers') }}" class="btn btn-ghost !py-1.5 text-sm">+ {{ __('جهاز شبكة') }}</a>
                                <button type="button" class="btn btn-ghost !py-1.5 text-sm" onclick="openForm('dlg-account', {type: 'network', 'req[inherit]': 1})">+ {{ __('حساب تسوية') }}</button>
                            @elseif ($g['type'] === 'cheque')
                                <a href="{{ route('cheques.index') }}" class="btn btn-ghost !py-1.5 text-sm">{{ __('الشيكات') }}</a>
                            @else
                                <button type="button" class="btn btn-ghost !py-1.5 text-sm" onclick="openForm('dlg-account', {type: @js($g['type']), 'req[inherit]': 1})">+ {{ __(['cash' => 'صندوق نقدية', 'bank' => 'بنك', 'wallet' => 'محفظة', 'bnpl' => 'مزود'][$g['type']]) }}</button>
                            @endif
                        @endif
                    </div>
                </div>
                @if ($count)
                    <div class="overflow-x-auto">
                        <table class="table" data-cols="off" data-type="{{ $g['type'] }}">
                            <thead><tr><th>{{ $g['type'] === 'card' ? __('الجهاز') : __('الطريقة') }}</th><th>{{ __('الفرع') }}</th><th>{{ $g['type'] === 'card' ? __('حساب التسوية') : __('الآيبان / الرقم') }}</th><th>{{ __('الحقول والمرفقات') }}</th><th>{{ __('الحالة') }}</th>@if ($g['type'] !== 'card')<th class="text-end">{{ __('الرصيد') }}</th>@endif<th></th></tr></thead>
                            <tbody>
                                @foreach ($g['items'] as $m)
                                    @php $own = is_array($m->requirements); $req = $own ? PM::summary(PM::clean($g['type'], $m->requirements), $g['type']) : null; @endphp
                                    <tr>
                                        <td class="whitespace-nowrap">
                                            <div class="font-semibold">{{ $m->name }}</div>
                                            <div class="text-xs text-slate-500">
                                                @if ($g['type'] === 'card')<span dir="ltr">TID {{ $m->terminal_id }}</span>{{ $m->provider ? ' · '.$m->provider : '' }}{{ $m->isIntegrated() ? ' · '.__('مربوط') : '' }}
                                                @elseif ($m->custodian_id){{ __('عهدة :name', ['name' => $m->custodian?->name]) }}
                                                @elseif ($g['type'] === 'bank' && ($m->bank_name || $m->iban))<x-bank :iban="$m->iban" :name="$m->bank_name" size="sm" />
                                                @else{{ $m->bank_name ?: __($g['label']) }}@endif
                                            </div>
                                        </td>
                                        <td class="whitespace-nowrap text-slate-500">@if ($g['type'] === 'card'){{ $m->branch?->name }}@elseif ($m->isCheque() || $m->custodian_id) — @else{{ $m->branchScopeLabel() }}@endif</td>
                                        <td class="whitespace-nowrap text-xs text-slate-500" @if ($g['type'] !== 'card') dir="ltr" @endif>{{ $g['type'] === 'card' ? ($m->settlementAccount?->name ?? '—') : ($m->iban ?: ($m->account_number ?: '—')) }}</td>
                                        <td class="min-w-48 text-xs">@if ($g['type'] === 'cheque' || ! $own)<span class="text-slate-500">{{ __('حسب النوع') }}</span>@else<span class="badge">{{ __('خاص') }}</span> <span class="text-slate-600 dark:text-slate-300">{{ $req ?: __('لا شيء إضافي') }}</span>@endif</td>
                                        <td>@if ($m->is_active)<span class="badge badge-ok">{{ __('مفعّل') }}</span>@else<span class="badge badge-warn">{{ __('موقوف') }}</span>@endif</td>
                                        @if ($g['type'] !== 'card')<td class="whitespace-nowrap text-end font-bold tabular-nums {{ (float) $m->balance < 0 ? 'text-rose-600' : '' }}"><span dir="ltr">{{ number_format((float) $m->balance, 2) }}</span></td>@endif
                                        <td class="whitespace-nowrap text-end">
                                            @if ($g['type'] === 'cheque')<a href="{{ route('cheques.index', ['dir' => $m->type === 'cheque_in' ? 'in' : 'out']) }}" class="text-sm text-slate-500 hover:underline">{{ __('الشيكات') }}</a>
                                            @elseif ($g['type'] === 'card')@if ($canOwner)<button type="button" class="text-sm text-slate-500 hover:text-slate-900 dark:hover:text-white" onclick='openForm("dlg-terminal", {{ json_encode(["req[inherit]" => (int) ! $own] + $flat($own ? $m->requirements : $g['rules'])) }}, "{{ route('payment-methods.terminal', $m) }}"); document.querySelector("#dlg-terminal [data-title]").textContent = {{ json_encode(__('حقول :name ومرفقاته', ['name' => $m->name])) }}'>{{ __('تعديل') }}</button>@endif
                                            @elseif ($canOwner)<button type="button" class="text-sm text-slate-500 hover:text-slate-900 dark:hover:text-white" onclick='openForm("dlg-account", {{ json_encode($m->only(["type", "name", "bank_name", "iban", "account_number", "branch_id", "is_active"]) + ["all_branches" => (int) $m->all_branches, "req[inherit]" => (int) ! $own] + $flat($own ? $m->requirements : $g['rules'])) }}, "{{ route('manage.update', ['account', $m->id]) }}")'>{{ __('تعديل') }}</button>@endif
                                        </td>
                                    </tr>
                                @endforeach
                                @foreach ($g['settle'] as $a)
                                    <tr class="bg-slate-50/60 dark:bg-slate-800/30">
                                        <td class="whitespace-nowrap"><div class="font-semibold">{{ $a->name }}</div><div class="text-xs text-slate-500">{{ __('حساب تسوية') }}{{ $a->bank_name ? ' · '.$a->bank_name : '' }}</div></td>
                                        <td class="whitespace-nowrap text-slate-500">{{ $a->branchScopeLabel() }}</td>
                                        <td class="whitespace-nowrap text-xs text-slate-500" dir="ltr">{{ $a->account_number ?: '—' }}</td>
                                        <td class="text-xs text-slate-500">{{ __('مبالغ الأجهزة المرتبطة به حتى تحوّلها الشركة إلى البنك') }}</td>
                                        <td>@if ($a->is_active)<span class="badge badge-ok">{{ __('مفعّل') }}</span>@else<span class="badge badge-warn">{{ __('موقوف') }}</span>@endif</td>
                                        <td class="whitespace-nowrap text-end">@if ($canOwner)<span class="me-3 font-bold tabular-nums" dir="ltr">{{ number_format((float) $a->balance, 2) }}</span><button type="button" class="text-sm text-slate-500 hover:text-slate-900 dark:hover:text-white" onclick='openForm("dlg-account", {{ json_encode($a->only(["type", "name", "bank_name", "account_number", "branch_id", "is_active"]) + ["all_branches" => (int) $a->all_branches, "req[inherit]" => 1]) }}, "{{ route('manage.update', ['account', $a->id]) }}")'>{{ __('تعديل') }}</button>@endif</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <p class="px-5 py-6 text-center text-sm text-slate-500">{{ $g['type'] === 'card' ? __('لا توجد أجهزة شبكة بعد. أضفها من «الصناديق وأجهزة الشبكة».') : __('لا توجد طرق في هذا النوع بعد.') }}</p>
                @endif
            </section>
        @endforeach
    </div>

    {{-- الطريقة: البيانات، والحقول، والمرفقات، والحساب --}}
    <x-form-dialog id="dlg-account" :label="__('طريقة دفع')" :action="route('manage.store', 'account')" wide :tabs="true">
        <div class="fd-sec">{{ __('البيانات') }}</div>
        <div><label class="label" for="pmType">{{ __('النوع') }}</label><select id="pmType" required name="type" class="input" data-on-open data-req-type>@foreach (FinancialAccount::TYPES as $k => $l)<option value="{{ $k }}">{{ __($k === 'network' ? 'شبكة (حساب تسوية)' : ($k === 'bnpl' ? 'اشترِ الآن وادفع لاحقًا (تابي وتمارا)' : ($k === 'bank' ? 'تحويل بنكي' : $l))) }}</option>@endforeach</select></div>
        <div><label class="label" for="pmName">{{ __('الاسم') }}</label><input id="pmName" name="name" class="input" required placeholder="{{ __('بنك الرياض - المبيعات') }}"></div>
        {{-- المزود لكل الأنواع غير النقدية: البنك (إجباري) أو مزود المحفظة أو الشبكة أو التقسيط --}}
        <div class="sm:col-span-2 [form:has(select[name=type]_option[value=cash]:checked)_&]:hidden"><label class="label" for="pmProv"><span class="hidden [form:has(select[name=type]_option[value=bank]:checked)_&]:inline">{{ __('البنك') }} <span class="text-rose-500">*</span></span><span class="hidden [form:has(select[name=type]_option[value=wallet]:checked)_&]:inline">{{ __('مزود المحفظة') }}</span><span class="hidden [form:has(select[name=type]_option[value=network]:checked)_&]:inline">{{ __('مزود الشبكة') }}</span><span class="hidden [form:has(select[name=type]_option[value=bnpl]:checked)_&]:inline">{{ __('المزود') }}</span></label><input id="pmProv" name="bank_name" class="input" list="pmProviders" placeholder="{{ __('مثل: الراجحي، STC Pay، تابي') }}">
            <datalist id="pmProviders">@foreach ([...FinancialAccount::BNPL_PROVIDERS, 'مصرف الراجحي', 'البنك الأهلي السعودي', 'بنك الرياض', 'البنك السعودي الأول', 'البنك العربي الوطني', 'بنك البلاد', 'بنك الجزيرة', 'مصرف الإنماء', 'STC Pay', 'urpay'] as $p)<option value="{{ $p }}">@endforeach</datalist></div>
        <p class="hidden text-xs text-slate-500 sm:col-span-2 [form:has(select[name=type]_option[value=network]:checked)_&]:block">{{ __('تُسجَّل عليه مبالغ مدى والبطاقات من أجهزة الشبكة حتى تحوّلها الشركة إلى البنك، فاربطه بالأجهزة من «الصناديق وأجهزة الشبكة».') }}</p>
        <p class="hidden text-xs text-slate-500 sm:col-span-2 [form:has(select[name=type]_option[value=bnpl]:checked)_&]:block">{{ __('يظهر في نقطة البيع تحت «اشترِ الآن وادفع لاحقًا»، ويبقى رصيده مستحقًا على المزود حتى يحوّله إلى البنك.') }}</p>
        <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked> {{ __('مفعّل') }}</label>

        <div class="fd-sec">{{ __('الحقول') }}</div>
        @include('partials.pay-req-editor', ['part' => 'fields', 'types' => ['cash', 'card', 'bank', 'wallet', 'bnpl'], 'inherit' => true])

        <div class="fd-sec">{{ __('المرفقات') }}</div>
        @include('partials.pay-req-editor', ['part' => 'attachments', 'types' => ['cash', 'card', 'bank', 'wallet', 'bnpl']])

        <div class="fd-sec">{{ __('الحساب') }}</div>
        {{-- النقدية خاصة بفرع (إجباري)، وغيرها الفرع اختياري ومعه «خاص بهذا الفرع / لكل الفروع» --}}
        <div>
            <label class="label" for="pmBranch">{{ __('الفرع') }} <span class="text-rose-500 hidden [form:has(select[name=type]_option[value=cash]:checked)_&]:inline">*</span><span class="text-xs font-normal text-slate-400 [form:has(select[name=type]_option[value=cash]:checked)_&]:hidden">({{ __('اختياري') }})</span></label>
            <select id="pmBranch" name="branch_id" class="input"><option value="">{{ __('بلا فرع (للمنشأة كلها)') }}</option>@foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select>
            <p class="mt-1 hidden text-xs text-slate-500 [form:has(select[name=type]_option[value=cash]:checked)_&]:block">{{ __('النقدية تتبع فرعًا واحدًا وتُستخدم في صناديقه فقط.') }}</p>
        </div>
        <div class="[form:has(select[name=type]_option[value=cash]:checked)_&]:hidden"><label class="label" for="pmNo"><span class="[form:has(select[name=type]_option[value=network]:checked)_&]:hidden [form:has(select[name=type]_option[value=bnpl]:checked)_&]:hidden">{{ __('رقم الحساب') }}</span><span class="hidden [form:has(select[name=type]_option[value=network]:checked)_&]:inline [form:has(select[name=type]_option[value=bnpl]:checked)_&]:inline">{{ __('رقم التاجر') }}</span></label><input id="pmNo" name="account_number" class="input" dir="ltr"></div>
        <div class="hidden sm:col-span-2 [form:has(select[name=branch\_id]_option:not(:first-child):checked)_&]:block [form:has(select[name=type]_option[value=cash]:checked)_&]:!hidden">
            <span class="label">{{ __('استخدام الحساب') }}</span>
            <div class="grid grid-cols-2 gap-1 rounded-xl bg-slate-100 p-1 text-sm dark:bg-slate-800" role="radiogroup" aria-label="{{ __('استخدام الحساب') }}">
                <label class="pk-seg"><input type="radio" name="all_branches" value="0" class="sr-only" checked><span>{{ __('خاص بهذا الفرع') }}</span></label>
                <label class="pk-seg"><input type="radio" name="all_branches" value="1" class="sr-only"><span>{{ __('لكل الفروع') }}</span></label>
            </div>
        </div>
        <div class="hidden sm:col-span-2 [form:has(select[name=type]_option[value=bank]:checked)_&]:block"><label class="label" for="pmIban">{{ __('الآيبان') }} <span class="text-rose-500">*</span></label><input id="pmIban" name="iban" class="input" dir="ltr" placeholder="SA0000000000000000000000" maxlength="34"></div>
        <p class="text-xs text-slate-500 sm:col-span-2">{{ __('كل دفعة بهذه الطريقة تُسجَّل على هذا الحساب، ويُربط تلقائيًا بدليل الحسابات، فلا تتغير القيود ولا الأرصدة.') }}</p>
    </x-form-dialog>

    {{-- جهاز الشبكة: حقوله ومرفقاته فقط (بياناته في «الصناديق وأجهزة الشبكة») --}}
    <x-form-dialog id="dlg-terminal" :label="__('جهاز شبكة')" action="#" wide :tabs="true">
        <div class="fd-sec">{{ __('الحقول') }}</div>
        @include('partials.pay-req-editor', ['part' => 'fields', 'types' => ['card'], 'inherit' => true])
        <div class="fd-sec">{{ __('المرفقات') }}</div>
        @include('partials.pay-req-editor', ['part' => 'attachments', 'types' => ['card']])
    </x-form-dialog>

    {{-- الإعداد الافتراضي لكل نوع --}}
    @foreach ($groups as $g)
        <x-form-dialog :id="'dlg-type-'.$g['type']" :label="__('حقول :type ومرفقاته', ['type' => __($g['label'])])" action="#" wide :tabs="true" :hint="__('تتبعه كل طرق هذا النوع ما لم تُخصَّص الطريقة نفسها.')">
            @if ($g['type'] !== 'cheque' || count(PM::TYPE_FIELDS['cheque']))
                <div class="fd-sec">{{ __('الحقول') }}</div>
                @if ($g['type'] === 'cheque')<p class="text-xs text-slate-500 sm:col-span-2">{{ __('رقم الشيك والبنك المسحوب عليه وتاريخ الاستحقاق مطلوبة دائمًا.') }}</p>@endif
                @include('partials.pay-req-editor', ['part' => 'fields', 'types' => [$g['type']]])
            @endif
            <div class="fd-sec">{{ __('المرفقات') }}</div>
            @include('partials.pay-req-editor', ['part' => 'attachments', 'types' => [$g['type']]])
        </x-form-dialog>
    @endforeach

    <script>
        // بنود الحقول والمرفقات للنوع المختار فقط، و«حسب إعداد النوع» يعطّلها (والمعطّل لا يُرسل)
        const pmTypes = @js($accountTypes);
        function pmSync(form) {
            const sel = form.querySelector('[data-req-type]'), inherit = form.querySelector('[data-req-inherit]')?.checked;
            form.querySelectorAll('[data-req-types]').forEach(row => { if (sel) row.hidden = !row.dataset.reqTypes.split(' ').includes(pmTypes[sel.value]); });
            form.querySelectorAll('[data-req-editor] [type=radio]').forEach(i => i.disabled = !!i.closest('[hidden]') || !!inherit);
        }
        document.querySelectorAll('[data-req-type], [data-req-inherit]').forEach(el => el.addEventListener('change', () => pmSync(el.form)));
        document.querySelectorAll('[data-req-editor]').forEach(ed => pmSync(ed.closest('form')));
    </script>
</x-layouts.app>
