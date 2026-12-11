{{-- تجار شركة الشحن (TAS-3370، المرحلة 6): ربط متجر التاجر على لفين بمفتاح، وما ينتظر الاستلام وما في الطريق والمحصَّل لكل تاجر --}}
@php $money = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.'); @endphp
<x-layouts.app :title="__('التجار')">
    <x-slot:actions>
        <button type="button" class="btn btn-primary" onclick='openForm("dlg-merchant", {is_active: 1})'>+ {{ __('تاجر') }}</button>
    </x-slot:actions>
    @include('courier._nav')

    @if (session('merchant_key'))
        <div class="card mb-4 space-y-1 text-sm">
            <div class="font-bold">{{ __('مفتاح الربط') }}</div>
            <div class="text-slate-500">{{ __('أرسله للتاجر ليضعه في متجره على لفين: الإعدادات ← الشحن ← «شركة شحن على لفين». لن يظهر مرة أخرى.') }}</div>
            <code class="block select-all break-all rounded-lg border border-slate-200 p-2 dark:border-slate-700" dir="ltr" data-merchant-key>{{ session('merchant_key') }}</code>
        </div>
    @endif

    <div class="card !p-0">
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>{{ __('التاجر') }}</th><th>{{ __('المتجر على لفين') }}</th><th>{{ __('بانتظار الاستلام') }}</th><th>{{ __('في الطريق') }}</th><th>{{ __('المحصَّل') }}</th><th></th></tr></thead>
                <tbody>
                    @forelse ($links as $l)
                        @php $st = $stats[$l->party_id] ?? null; @endphp
                        <tr @class(['opacity-60' => ! $l->is_active])>
                            <td class="min-w-44"><div class="font-semibold">{{ $l->party?->name }} @unless ($l->is_active)<span class="badge">{{ __('موقوف') }}</span>@endunless</div>
                                <div class="text-xs text-slate-500">{{ $l->type?->displayName() ?? __('أول نوع مناسب') }} · <span dir="ltr">…{{ $l->key_hint }}</span></div></td>
                            <td class="min-w-40">@if ($l->merchant){{ $l->merchant->displayName() }}<div class="text-xs text-slate-500">{{ __('آخر شحنة :t', ['t' => $l->last_used_at?->diffForHumans() ?? '—']) }}</div>@else<span class="text-slate-500">{{ __('لم يُربط بعد') }}</span>@endif</td>
                            <td class="tabular-nums">@if ($st?->waiting)<a class="underline" href="{{ route('courier.shipments.index', ['status' => 'created', 'party' => $l->party_id]) }}">{{ (int) $st->waiting }}</a>@else 0 @endif</td>
                            <td class="tabular-nums">{{ (int) ($st?->moving ?? 0) }}</td>
                            <td class="tabular-nums">{{ $money($st?->collected ?? 0) }} {{ $cur }}</td>
                            <td class="whitespace-nowrap text-end">
                                <button type="button" class="btn btn-ghost !py-1.5" onclick='openForm("dlg-merchant-edit", @json(["shipment_type_id" => $l->shipment_type_id, "is_active" => $l->is_active ? 1 : 0]), @json(route("courier.merchants.update", $l)))'>{{ __('تعديل') }}</button>
                                <form method="POST" action="{{ route('courier.merchants.key', $l) }}" class="inline" onsubmit="return confirm(@js(__('إنشاء مفتاح جديد يوقف المفتاح الحالي في متجر التاجر حتى يضع الجديد. متابعة؟')))">@csrf<button class="btn btn-ghost !py-1.5">{{ __('مفتاح جديد') }}</button></form>
                                <form method="POST" action="{{ route('courier.merchants.destroy', $l) }}" class="inline" onsubmit="return confirm(@js(__('حذف ربط التاجر؟')))">@csrf @method('DELETE')<button class="btn btn-ghost !py-1.5 !text-rose-600">{{ __('حذف') }}</button></form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-10 text-center text-sm text-slate-500">{{ __('لا تجار مرتبطون بعد. أضف التاجر عميلًا، واكتب له عقد أسعار، ثم أنشئ له مفتاح ربط.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <p class="border-t border-slate-200 px-5 py-3 text-xs text-slate-500 dark:border-slate-800">{{ __('يضع التاجر المفتاح في إعدادات الشحن بمتجره، فتصل شحنات طلباته إلى «الشحنات» بانتظار الاستلام بسعر عقده، وتصل حالتها إلى طلبه فور تغيّرها.') }}</p>
    </div>

    <x-form-dialog id="dlg-merchant" :label="__('تاجر')" :action="route('courier.merchants.store')">
        <div class="sm:col-span-2"><label class="label" for="mr-party">{{ __('التاجر') }}</label>
            <select id="mr-party" name="party_id" class="input" required data-picker="customer"><option value="">{{ __('اختر') }}</option>@foreach ($parties as $p)<option value="{{ $p->id }}">{{ $p->name }}{{ $p->phone ? ' · '.$p->phone : '' }}</option>@endforeach</select></div>
        @include('courier._merchant-fields', ['p' => 'mr'])
    </x-form-dialog>

    <x-form-dialog id="dlg-merchant-edit" :label="__('تاجر')" :action="route('courier.merchants.store')">
        @include('courier._merchant-fields', ['p' => 'me'])
    </x-form-dialog>
</x-layouts.app>
