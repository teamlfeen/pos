<x-layouts.admin title="المدفوعات الإلكترونية" subtitle="كل محاولات الدفع للمنصة بالبطاقة أو تابي أو تمارا: من المالك ومن التجديد التلقائي.">
    @php $fmt = fn ($d) => $d?->timezone(config('app.display_timezone'))->format('Y-m-d H:i'); @endphp
    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <div class="card">
            <p class="text-sm text-slate-500">{{ __('الربط بـ HyperPay') }}</p>
            <p class="mt-1 text-lg font-bold">{{ ['live' => __('الإنتاج'), 'test' => __('بيئة الاختبار'), 'simulator' => __('المحاكي المحلي')][$gateway['mode']] ?? $gateway['mode'] }}</p>
            <p class="mt-1 text-xs text-slate-500">
                {{ $gateway['enabled'] ? __('مفعّل: :methods', ['methods' => collect($gateway['methods'])->map(fn ($m) => __(\App\Models\OnlinePayment::METHODS[$m]))->join(__('، '))]) : __('غير مفعّل (المفاتيح ناقصة)') }}
                <br>{{ __('الإشعارات') }} (<bdi dir="ltr">webhook</bdi>): {{ $gateway['webhook'] ? __('مضبوطة') : __('غير مضبوطة') }}
            </p>
        </div>
        <div class="card"><p class="text-sm text-slate-500">{{ __('المحصّل هذا الشهر') }}</p><p class="mt-1 text-2xl font-extrabold"><bdi>{{ number_format($month['paid'], 2) }}</bdi> <x-sar /></p></div>
        <div class="card"><p class="text-sm text-slate-500">{{ __('عمليات ناجحة هذا الشهر') }}</p><p class="mt-1 text-2xl font-extrabold">{{ $month['count'] }}</p></div>
        <div class="card"><p class="text-sm text-slate-500">{{ __('مرفوضة هذا الشهر') }}</p><p class="mt-1 text-2xl font-extrabold">{{ $month['failed'] }}</p></div>
    </div>

    <form method="GET" class="mt-4 flex flex-wrap items-end gap-2">
        <div class="min-w-0 flex-1 basis-60"><label class="label">{{ __('بحث') }}</label><input name="q" value="{{ $q }}" class="input" placeholder="{{ __('المتجر أو المرجع') }}"></div>
        <div><label class="label">{{ __('الحالة') }}</label><select name="status" class="input"><option value="">{{ __('الكل') }}</option>@foreach (\App\Models\OnlinePayment::STATUSES as $k => [$l])<option value="{{ $k }}" @selected($status === $k)>{{ __($l) }}</option>@endforeach</select></div>
        <div><label class="label">{{ __('المصدر') }}</label><select name="source" class="input"><option value="">{{ __('الكل') }}</option><option value="renewal" @selected(request('source') === 'renewal')>{{ __('التجديد التلقائي') }}</option></select></div>
        <button class="btn btn-primary">{{ __('عرض') }}</button>
    </form>

    <section class="card mt-4 overflow-x-auto p-0">
        <table class="table">
            <thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('المتجر') }}</th><th>{{ __('البند') }}</th><th>{{ __('المبلغ') }}</th><th>{{ __('الوسيلة') }}</th><th>{{ __('الحالة') }}</th><th>{{ __('رمز النتيجة') }}</th><th>{{ __('المرجع') }}</th><th></th></tr></thead>
            <tbody>
            @forelse ($payments as $o)
                <tr class="whitespace-nowrap">
                    <td><bdi>{{ $fmt($o->created_at) }}</bdi></td>
                    <td><a class="hover:underline" href="{{ route('admin.stores.show', $o->establishment) }}">{{ $o->establishment?->name }}</a></td>
                    <td>{{ $o->label() }}@if ($o->recurring) <span class="badge">{{ __('تلقائي') }}</span>@endif</td>
                    <td><bdi>{{ number_format($o->amount, 2) }}</bdi> <x-sar /></td>
                    <td>{{ $o->methodLabel() }}@if ($o->last4) <bdi dir="ltr">•••• {{ $o->last4 }}</bdi>@endif</td>
                    <td><span class="badge {{ $o->statusBadge() }}">{{ $o->statusLabel() }}</span>@if ((float) $o->refunded_amount > 0) <span class="badge" data-refunded>{{ __('مسترد :amount', ['amount' => number_format((float) $o->refunded_amount, 2)]) }}</span>@endif</td>
                    <td dir="ltr" class="text-end font-mono text-xs" title="{{ $o->result_message }}">{{ $o->result_code ?? '—' }}</td>
                    <td dir="ltr" class="text-end font-mono text-xs">@if ($o->status === 'paid')<a class="underline" href="{{ route('admin.payments.invoice', $o) }}" target="_blank" rel="noopener" title="{{ __('الفاتورة') }}">{{ $o->merchant_reference }}</a>@else{{ $o->merchant_reference }}@endif</td>
                    @php $left = round((float) $o->amount - (float) $o->refunded_amount, 2); $leftStr = number_format($left, 2, '.', ''); @endphp
                    {{-- استرداد تابي أو تمارا من المزود مباشرة (TAS-3178) --}}
                    <td>@if ($canRefund && $o->status === 'paid' && in_array($o->provider, \App\Payments\Billing::BNPL, true) && $left > 0)<button type="button" class="btn btn-ghost !px-3 !py-1.5 text-sm" data-refund="{{ $o->id }}" onclick='openForm("dlg-refund", {amount: @json($leftStr), reason: ""}, @json(route('admin.payments.refund', $o)))'>{{ __('استرداد') }}</button>@endif</td>
                </tr>
            @empty
                <x-empty-row cols="9">{{ __('لا توجد مدفوعات.') }}</x-empty-row>
            @endforelse
            </tbody>
        </table>
    </section>
    <div class="mt-4">{{ $payments->links() }}</div>
    @if ($canRefund)
        <x-form-dialog id="dlg-refund" :label="__('استرداد دفعة')" :title="__('استرداد دفعة')" :submit="__('استرداد')" :action="'#'">
            <div><label class="label" for="rf-amount">{{ __('مبلغ الاسترداد') }}</label><input id="rf-amount" name="amount" type="number" step="0.01" min="0.01" class="input" dir="ltr" required></div>
            <div class="sm:col-span-2"><label class="label" for="rf-reason">{{ __('السبب') }}</label><input id="rf-reason" name="reason" class="input" maxlength="200" required><p class="mt-1 text-xs text-slate-500">{{ __('يُسترد من المزود إلى العميل مباشرة. إلغاء الاشتراك أو الإضافة يتم من صفحة المتجر.') }}</p></div>
        </x-form-dialog>
    @endif
</x-layouts.admin>
