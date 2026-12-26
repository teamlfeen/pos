{{-- كشف تسوية تاجر (TAS-3370، المرحلة 7): الملخص والشحنات، وتأكيد الدفع، والطباعة --}}
@php $money = fn ($v) => number_format((float) $v, 2); $tz = config('app.display_timezone'); @endphp
<x-layouts.app :title="__('الكشف :number', ['number' => $r->number])">
    <x-slot:actions>
        <a href="{{ route('courier.remittances.show', [$r, 'print' => 1]) }}" target="_blank" class="btn btn-ghost">{{ __('طباعة الكشف') }}</a>
        @if ($r->status === 'draft')
            <form method="POST" action="{{ route('courier.remittances.destroy', $r) }}" onsubmit="return confirm(@js(__('حذف المسودة؟ تعود شحناتها إلى «لم يُسوَّ بعد».')))">@csrf @method('DELETE')<button class="btn btn-ghost">{{ __('حذف المسودة') }}</button></form>
            <button type="button" class="btn btn-primary" onclick='openForm("dlg-pay")'>{{ $r->net >= 0 ? __('تأكيد الدفع للتاجر') : __('تأكيد القبض من التاجر') }}</button>
        @endif
    </x-slot:actions>
    @include('courier._nav')

    <div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-stat :label="__('الشحنات')" :value="$r->shipments_count" />
        <x-stat :label="__('المحصَّل له')" :value="$money($r->collected).' '.$cur" />
        <x-stat :label="__('رسوم الشحن')" :value="$money($r->fees).' '.$cur" />
        <x-stat :label="$r->net >= 0 ? __('الصافي له') : __('الصافي عليه')" :value="$money(abs($r->net)).' '.$cur" />
    </div>

    <div class="card mb-4 text-sm">
        <div class="font-semibold">{{ $r->party?->name }} · <span @class(['badge', 'badge-good' => $r->status === 'paid'])>{{ $r->statusLabel() }}</span></div>
        <div class="text-slate-500">{{ __('الفترة') }}: <span dir="ltr">{{ $r->period_from?->format('Y-m-d') }} – {{ $r->period_to?->format('Y-m-d') }}</span></div>
        @if ($r->status === 'paid')<div class="text-slate-500">{{ __('دُفع في :date من «:account»', ['date' => $r->paid_at->timezone($tz)->format('Y-m-d H:i'), 'account' => $r->account?->name]) }}@if ($r->reference) · {{ __('المرجع') }} <span dir="ltr">{{ $r->reference }}</span>@endif</div>@endif
    </div>

    <div class="card !p-0">
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>{{ __('البوليصة') }}</th><th>{{ __('المرجع') }}</th><th>{{ __('المستلِم') }}</th><th>{{ __('الحالة') }}</th><th>{{ __('المحصَّل') }}</th><th>{{ __('رسوم الشحن') }}</th></tr></thead>
                <tbody>
                    @foreach ($shipments as $s)
                        <tr>
                            <td><a class="underline" href="{{ route('courier.shipments.show', $s) }}" dir="ltr">{{ $s->number }}</a></td>
                            <td dir="ltr">{{ $s->reference ?? '—' }}</td>
                            <td class="whitespace-nowrap">{{ $s->receiver_name }} · {{ $s->receiver_city }}</td>
                            <td>{{ $s->statusLabel() }}</td>
                            <td class="tabular-nums">{{ $s->status === 'delivered' ? $money($s->cod_collected) : '—' }}</td>
                            <td class="tabular-nums">{{ $s->payer === 'sender' ? $money($s->price) : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    @if ($r->status === 'draft')
        <x-form-dialog id="dlg-pay" :label="__('الدفع')" :title="$r->net >= 0 ? __('تأكيد الدفع للتاجر') : __('تأكيد القبض من التاجر')" :action="route('courier.remittances.pay', $r)" :submit="__('تأكيد')">
            <div class="sm:col-span-2"><label class="label" for="py-acc">{{ $r->net >= 0 ? __('دُفع من حساب') : __('قُبض في حساب') }}</label>
                <select id="py-acc" name="financial_account_id" class="input" required>@foreach ($accounts as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select></div>
            <div class="sm:col-span-2"><label class="label" for="py-ref">{{ __('رقم التحويل أو المرجع') }}</label><input id="py-ref" name="reference" class="input" maxlength="60" dir="ltr"></div>
            <p class="text-xs text-slate-500 sm:col-span-2">{{ __('يُقيَّد المحصَّل في الحساب المختار، ويخرج منه الصافي للتاجر، وتُسجَّل رسوم الشحن إيراد خدمات.') }}</p>
        </x-form-dialog>
    @endif
</x-layouts.app>
