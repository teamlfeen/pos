{{-- مطالبة التأمين (TAS-2979): المسودة (إخراج بنود) ثم الإرسال وملف CSV، ثم رد الشركة بالمرفوض وسببه لكل بند، ثم السداد بسند قبض --}}
@php
    $cur = \App\Support\Currency::symbol(auth()->user()->establishment->currency);
    $money = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $st = \App\Models\InsuranceClaim::STATUSES;
    $tz = config('app.display_timezone');
    $respond = ! in_array($claim->status, ['draft', 'paid'], true);
    $draft = $claim->status === 'draft';
    $canPay = in_array($claim->status, ['accepted', 'partial'], true) && $claim->due() > 0 && $registers->isNotEmpty();
    $lines = $claim->lines->sortBy('service_date');
@endphp
<x-layouts.app :title="__('مطالبة :number', ['number' => $claim->number])">
    <x-slot:actions>
        <a href="{{ route('medical.claims.index') }}" class="btn btn-ghost">{{ __('المطالبات') }}</a>
        <a href="{{ route('medical.claims.export', $claim) }}" class="btn btn-ghost">{{ __('تصدير CSV') }}</a>
        @if ($draft)
            <form method="POST" action="{{ route('medical.claims.submit', $claim) }}" onsubmit="return confirm(@js(__('إرسال المطالبة؟ لا تُعدّل بنودها بعد الإرسال.')))">@csrf<button class="btn btn-primary">{{ __('إرسال المطالبة') }}</button></form>
        @endif
        @if ($canPay)<button type="button" class="btn btn-primary" onclick='openForm("dlg-pay", {method: "transfer", amount: @json($claim->due()), cash_register_id: @json($registers->first()->id)})'>{{ __('تسجيل السداد') }}</button>@endif
    </x-slot:actions>

    <section class="card mb-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <div class="text-lg font-bold">{{ $claim->company?->displayName() }}</div>
                <div class="mt-0.5 flex flex-wrap gap-x-3 text-sm text-slate-500">
                    <span dir="ltr">{{ $claim->number }}</span>
                    <span>{{ __('الفترة') }} <span dir="ltr" class="tabular-nums">{{ $claim->period_from?->format('Y-m-d') }} → {{ $claim->period_to?->format('Y-m-d') }}</span></span>
                    @if ($claim->company?->payer_code)<span>{{ __('رمز الدافع في نفيس') }}: <span dir="ltr">{{ $claim->company->payer_code }}</span></span>@endif
                    @if ($claim->submitted_at)<span>{{ __('أُرسلت :date', ['date' => $claim->submitted_at->timezone($tz)->format('Y-m-d')]) }}</span>@endif
                    @if ($claim->responded_at)<span>{{ __('ردت الشركة :date', ['date' => $claim->responded_at->timezone($tz)->format('Y-m-d')]) }}</span>@endif
                    @if ($claim->reference)<span>{{ __('مرجع السداد') }} <span dir="ltr">{{ $claim->reference }}</span></span>@endif
                </div>
                @if ($claim->movement)
                    <div class="mt-1 text-sm">{{ __('سند القبض') }} <a href="{{ route('vouchers.show', $claim->movement) }}" class="font-semibold underline" dir="ltr">{{ $claim->movement->voucher_number }}</a></div>
                @endif
            </div>
            <span class="{{ $st[$claim->status][1] ?? 'badge' }} whitespace-nowrap">{{ __($st[$claim->status][0] ?? $claim->status) }}</span>
        </div>
    </section>

    <div class="mb-4 grid grid-cols-2 gap-3 xl:grid-cols-4">
        <x-stat :label="__('المطالب به')" :value="$claim->claimed" money />
        <x-stat :label="__('المرفوض')" :value="$claim->rejected" money :tone="(float) $claim->rejected > 0 ? 'bad' : null" />
        <x-stat :label="__('المدفوع')" :value="$claim->paid" money :tone="(float) $claim->paid > 0 ? 'good' : null" />
        <x-stat :label="__('المتبقي على الشركة')" :value="$claim->due()" money :tone="$claim->due() > 0 ? 'warn' : null" />
    </div>

    <div class="card">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
            <h2 class="font-bold">{{ __('بنود المطالبة') }}</h2>
            @if ($draft)<p class="text-sm text-slate-500">{{ __('البند الذي تُخرجه يعود إلى الحصص غير المطالب بها.') }}</p>@endif
            @if ($respond)<p class="text-sm text-slate-500">{{ __('سجّل المبلغ المرفوض وسببه لكل بند رفضته الشركة، ثم احفظ الرد.') }}</p>@endif
        </div>
        @if ($respond)<form method="POST" action="{{ route('medical.claims.respond', $claim) }}">@csrf @method('PUT')@endif
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>{{ __('الفاتورة') }}</th><th>{{ __('التاريخ') }}</th><th>{{ __('المريض') }}</th><th>{{ __('رقم العضوية') }}</th><th>{{ __('رقم الموافقة') }}</th><th>{{ __('الإجمالي') }}</th><th>{{ __('حصة المريض') }}</th><th>{{ __('المطالب به') }}</th><th>{{ __('المرفوض') }}</th><th>{{ __('سبب الرفض') }}</th>@if ($draft)<th class="w-8"></th>@endif</tr></thead>
                <tbody>
                @foreach ($lines as $l)
                    <tr>
                        <td dir="ltr" class="whitespace-nowrap text-start">@if ($l->invoice)<a href="{{ route('invoices.show', $l->invoice) }}" class="font-semibold hover:underline">{{ $l->invoice->number }}</a>@else — @endif</td>
                        <td dir="ltr" class="whitespace-nowrap text-start tabular-nums">{{ $l->service_date?->format('Y-m-d') }}</td>
                        <td>{{ $l->party?->name }}@if ($l->party?->national_id)<div class="text-xs text-slate-500" dir="ltr">{{ $l->party->national_id }}</div>@endif</td>
                        <td dir="ltr" class="whitespace-nowrap text-start">{{ $l->policy?->member_no ?: '—' }}</td>
                        <td dir="ltr" class="whitespace-nowrap text-start">{{ $l->approval_ref ?: '—' }}</td>
                        <td class="whitespace-nowrap tabular-nums">{{ $money($l->gross) }}</td>
                        <td class="whitespace-nowrap tabular-nums">{{ $money($l->patient_share) }}</td>
                        <td class="whitespace-nowrap font-semibold tabular-nums">{{ $money($l->amount) }}</td>
                        @if ($respond)
                            <td><input name="lines[{{ $l->id }}][rejected]" type="number" step="0.01" min="0" max="{{ (float) $l->amount }}" value="{{ old("lines.{$l->id}.rejected", (float) $l->rejected ?: '') }}" class="input !py-1 w-24 tabular-nums" aria-label="{{ __('المرفوض') }}"></td>
                            <td><input name="lines[{{ $l->id }}][reason]" value="{{ old("lines.{$l->id}.reason", $l->reject_reason) }}" class="input !py-1 min-w-40" maxlength="255" aria-label="{{ __('سبب الرفض') }}"></td>
                        @else
                            <td class="whitespace-nowrap tabular-nums">{{ (float) $l->rejected ? $money($l->rejected) : '—' }}</td>
                            <td class="text-sm">{{ $l->reject_reason ?: '—' }}</td>
                        @endif
                        @if ($draft)
                            <td class="!px-1 text-end"><form method="POST" action="{{ route('medical.claims.remove', [$claim, $l]) }}" onsubmit="return confirm(@js(__('إخراج البند من المطالبة؟')))">@csrf @method('DELETE')<button class="text-rose-600" aria-label="{{ __('إخراج') }}" title="{{ __('إخراج من المطالبة') }}">×</button></form></td>
                        @endif
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @if ($respond)
            @error('reason')<p class="mt-2 text-sm text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
            <div class="mt-3"><button class="btn btn-primary">{{ __('حفظ رد الشركة') }}</button></div>
        </form>
        @endif
    </div>

    @if ($canPay)
        <x-form-dialog id="dlg-pay" :label="__('السداد')" :action="route('medical.claims.pay', $claim)" :title="__('سداد شركة التأمين')" :submit="__('تسجيل السداد')"
            :hint="__('يُسجّل سند قبض على حساب الشركة.')">
            <div class="sm:col-span-2 text-sm text-slate-500">{{ __('المتبقي :amount :cur', ['amount' => $money($claim->due()), 'cur' => $cur]) }}</div>
            @if ($registers->count() > 1)
                <div class="sm:col-span-2"><label class="label" for="py-register">{{ __('الصندوق') }}</label><select id="py-register" name="cash_register_id" class="input" required>@foreach ($registers as $r)<option value="{{ $r->id }}">{{ $r->name }}</option>@endforeach</select></div>
            @else
                <input type="hidden" name="cash_register_id" value="{{ $registers->first()->id }}">
            @endif
            <div class="sm:col-span-2"><div class="label">{{ __('طريقة الدفع') }}</div>
                <div class="flex flex-wrap gap-1.5">@foreach (\App\Models\CashMovement::VOUCHER_METHODS as $k => $l)<label class="chip cursor-pointer"><input type="radio" name="method" value="{{ $k }}" class="sr-only" required> {{ __($l) }}</label>@endforeach</div></div>
            <div><label class="label" for="py-amount">{{ __('المبلغ') }}</label><input id="py-amount" name="amount" type="number" step="0.01" min="0.01" max="{{ $claim->due() }}" class="input tabular-nums" required></div>
            <div data-when="method=transfer"><label class="label" for="py-account">{{ __('الحساب البنكي') }}</label><select id="py-account" name="financial_account_id" class="input"><option value="">{{ __('اختر') }}</option>@foreach ($accounts as $acc)<option value="{{ $acc->id }}">{{ $acc->name }}</option>@endforeach</select></div>
            <div class="sm:col-span-2" data-when="method=transfer"><label class="label" for="py-ref">{{ __('رقم التحويل') }}</label><input id="py-ref" name="reference" class="input" dir="ltr" maxlength="100"></div>
        </x-form-dialog>
        <script>
            // حقول التحويل تظهر (وتُرسل) فقط عند اختيار «تحويل»
            (() => {
                const f = document.getElementById('dlg-pay').querySelector('form');
                const apply = () => f.querySelectorAll('[data-when]').forEach((box) => {
                    const [k, v] = box.dataset.when.split('='), on = f.elements[k]?.value === v;
                    box.hidden = !on; box.querySelectorAll('input,select').forEach((el) => (el.disabled = !on));
                });
                f.addEventListener('change', apply); f.addEventListener('reset', () => setTimeout(apply));
                new MutationObserver(apply).observe(f.closest('dialog'), { attributes: true, attributeFilter: ['open'] });
                apply();
            })();
        </script>
    @endif
</x-layouts.app>
