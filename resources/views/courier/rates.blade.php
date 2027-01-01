{{-- قوائم الأسعار (TAS-3370): النطاق والوزن والنوع وعقود التجار، وفرق السعر لكل طريقة تسليم، وحاسبة السعر بالقائمة المختارة --}}
@php
    $money = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $methods = \App\Models\ShipmentType::METHODS;
    $form = fn ($r) => ['name' => $r->name, 'shipment_type_id' => $r->shipment_type_id, 'party_id' => $r->party_id, 'scope' => $r->scope, 'from_city' => $r->from_city,
        'to_city' => $r->to_city, 'base_weight' => $r->base_weight, 'base_price' => $r->base_price, 'extra_kg_price' => $r->extra_kg_price, 'cod_fee' => $r->cod_fee,
        'cod_percent' => $r->cod_percent, 'is_active' => $r->is_active ? 1 : 0]
        + collect($methods)->mapWithKeys(fn ($l, $m) => ["method_fees[$m]" => $r->method_fees[$m] ?? 0])->all();
@endphp
<x-layouts.app :title="__('قوائم الأسعار')">
    <x-slot:actions>
        <button type="button" class="btn btn-primary" onclick='openForm("dlg-rate", {scope: "any", base_weight: 5, base_price: 0, extra_kg_price: 0, cod_fee: 0, cod_percent: 0, is_active: 1})'>+ {{ __('قائمة أسعار') }}</button>
    </x-slot:actions>
    @include('courier._nav')

    <div class="grid items-start gap-4 lg:grid-cols-[1fr_22rem]">
        <div class="card !p-0">
            <div class="overflow-x-auto">
                <table class="table">
                    <thead><tr><th>{{ __('قائمة الأسعار') }}</th><th>{{ __('النطاق') }}</th><th>{{ __('السعر الأساسي') }}</th><th>{{ __('كل كيلو زائد') }}</th><th>{{ __('الدفع عند الاستلام') }}</th><th></th></tr></thead>
                    <tbody>
                        @forelse ($cards as $r)
                            <tr @class(['opacity-60' => ! $r->is_active])>
                                <td><div class="font-semibold">{{ $r->name }} @unless ($r->is_active)<span class="badge">{{ __('موقوفة') }}</span>@endunless</div>
                                    <div class="text-xs text-slate-500">{{ $r->type?->displayName() ?? __('كل الأنواع') }}@if ($r->party) · {{ __('عقد: :name', ['name' => $r->party->name]) }}@endif</div></td>
                                <td>{{ $r->scopeLabel() }}</td>
                                <td class="tabular-nums">{{ $money($r->base_price) }} {{ $cur }} <span class="text-xs text-slate-500">{{ __('حتى :n كجم', ['n' => $money($r->base_weight)]) }}</span></td>
                                <td class="tabular-nums">{{ $money($r->extra_kg_price) }} {{ $cur }}</td>
                                <td class="tabular-nums">{{ $money($r->cod_fee) }} {{ $cur }}@if ($r->cod_percent > 0) + {{ $money($r->cod_percent) }}%@endif</td>
                                <td class="whitespace-nowrap text-end">
                                    <button type="button" class="btn btn-ghost !py-1.5" onclick='openForm("dlg-rate", @json($form($r)), @json(route("courier.rates.update", $r)))'>{{ __('تعديل') }}</button>
                                    <form method="POST" action="{{ route('courier.rates.destroy', $r) }}" class="inline" onsubmit="return confirm(@js(__('حذف قائمة الأسعار؟')))">@csrf @method('DELETE')<button class="btn btn-ghost !py-1.5 !text-rose-600">{{ __('حذف') }}</button></form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="py-10 text-center text-sm text-slate-500">{{ __('لا قوائم أسعار بعد. أضف «داخل المدينة» و«بين المدن».') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <p class="border-t border-slate-200 px-5 py-3 text-xs text-slate-500 dark:border-slate-800">{{ __('تُطبَّق القائمة الأخص: عقد التاجر، ثم نوع الشحن، ثم المسار المحدد، ثم داخل المدينة أو بين المدن، ثم العامة.') }}</p>
        </div>

        <form method="GET" class="card space-y-3" id="quote">
            <div class="font-bold">{{ __('حاسبة السعر') }}</div>
            <div class="grid grid-cols-2 gap-2">
                <div><label class="label" for="q-f">{{ __('من') }}</label><input id="q-f" name="qf" class="input" required maxlength="80" list="cities" value="{{ request('qf') }}"></div>
                <div><label class="label" for="q-t">{{ __('إلى') }}</label><input id="q-t" name="qt" class="input" required maxlength="80" list="cities" value="{{ request('qt') }}"></div>
            </div>
            <datalist id="cities">@foreach ($cities as $c)<option value="{{ $c }}">@endforeach</datalist>
            <div class="grid grid-cols-2 gap-2">
                <div><label class="label" for="q-w">{{ __('الوزن (كجم)') }}</label><input id="q-w" name="qw" type="number" step="0.01" min="0" class="input tabular-nums" required value="{{ request('qw') }}"></div>
                <div><label class="label" for="q-c">{{ __('مبلغ التحصيل') }}</label><input id="q-c" name="qc" type="number" step="0.01" min="0" class="input tabular-nums" value="{{ request('qc') }}"></div>
            </div>
            <div><label class="label" for="q-type">{{ __('نوع الشحن') }}</label>
                <select id="q-type" name="qtype" class="input"><option value="">{{ __('بدون') }}</option>@foreach ($types->where('is_active', true) as $t)<option value="{{ $t->id }}" @selected((int) request('qtype') === $t->id)>{{ $t->displayName() }}</option>@endforeach</select></div>
            <div><label class="label" for="q-m">{{ __('طريقة التسليم') }}</label>
                <select id="q-m" name="qm" class="input">@foreach ($methods as $k => $l)<option value="{{ $k }}" @selected(request('qm', 'door') === $k)>{{ __($l) }}</option>@endforeach</select></div>
            <div><label class="label" for="q-p">{{ __('التاجر') }}</label>
                <select id="q-p" name="qp" class="input" data-picker="customer"><option value="">{{ __('بلا عقد') }}</option>@foreach ($parties as $p)<option value="{{ $p->id }}" @selected((int) request('qp') === $p->id)>{{ $p->name }}{{ $p->phone ? ' · '.$p->phone : '' }}</option>@endforeach</select></div>
            <button class="btn btn-primary w-full">{{ __('احسب') }}</button>
            @if ($quote === false)
                <p class="rounded-lg border border-slate-200 p-3 text-sm dark:border-slate-700">{{ __('لا قائمة أسعار تنطبق على هذه الشحنة.') }}</p>
            @elseif ($quote)
                <dl class="grid grid-cols-[1fr_auto] gap-x-3 gap-y-1 rounded-lg border border-slate-200 p-3 text-sm tabular-nums dark:border-slate-700" data-quote>
                    <dt class="text-slate-500">{{ __('قائمة الأسعار') }}</dt><dd>{{ $quote['card']->name }}</dd>
                    <dt class="text-slate-500">{{ __('السعر الأساسي') }}</dt><dd>{{ $money($quote['base']) }}</dd>
                    @if ($quote['extra'])<dt class="text-slate-500">{{ __('الوزن الزائد') }}</dt><dd>{{ $money($quote['extra']) }}</dd>@endif
                    @if ($quote['method'])<dt class="text-slate-500">{{ __('طريقة التسليم') }}</dt><dd><bdi dir="ltr">{{ $quote['method'] > 0 ? '+' : '' }}{{ $money($quote['method']) }}</bdi></dd>@endif
                    @if ($quote['cod'])<dt class="text-slate-500">{{ __('الدفع عند الاستلام') }}</dt><dd>{{ $money($quote['cod']) }}</dd>@endif
                    @if ($quote['surcharge'])<dt class="text-slate-500">{{ __('رسوم النوع') }}</dt><dd>{{ $money($quote['surcharge']) }}</dd>@endif
                    <dt class="font-bold">{{ __('الإجمالي') }}</dt><dd class="font-bold">{{ $money($quote['total']) }} {{ $cur }}</dd>
                </dl>
                @if (! empty($quote['blocked']))<p class="text-sm font-semibold">{{ __('تنبيه: طريقة التسليم هذه غير مسموحة لنوع الشحن المختار.') }}</p>@endif
            @endif
        </form>
    </div>

    <x-form-dialog id="dlg-rate" :label="__('قائمة أسعار')" :action="route('courier.rates.store')" wide :tabs="true">
        <div class="fd-sec">{{ __('النطاق') }}</div>
        <div class="sm:col-span-2"><label class="label" for="rt-name">{{ __('الاسم') }}</label><input id="rt-name" name="name" class="input" required maxlength="120"></div>
        <div><label class="label" for="rt-scope">{{ __('النطاق') }}</label>
            <select id="rt-scope" name="scope" class="input" required>@foreach (\App\Models\RateCard::SCOPES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
        <div><label class="label" for="rt-type">{{ __('نوع الشحن') }}</label>
            <select id="rt-type" name="shipment_type_id" class="input"><option value="">{{ __('كل الأنواع') }}</option>@foreach ($types as $t)<option value="{{ $t->id }}">{{ $t->displayName() }}</option>@endforeach</select></div>
        <div data-when="scope=route"><label class="label" for="rt-from">{{ __('من مدينة') }}</label><input id="rt-from" name="from_city" class="input" maxlength="80" list="cities" required></div>
        <div data-when="scope=route"><label class="label" for="rt-to">{{ __('إلى مدينة') }}</label><input id="rt-to" name="to_city" class="input" maxlength="80" list="cities" required></div>
        <div class="sm:col-span-2"><label class="label" for="rt-party">{{ __('عقد خاص لتاجر') }}</label>
            <select id="rt-party" name="party_id" class="input" data-picker="customer"><option value="">{{ __('للجميع') }}</option>@foreach ($parties as $p)<option value="{{ $p->id }}">{{ $p->name }}{{ $p->phone ? ' · '.$p->phone : '' }}</option>@endforeach</select></div>
        <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1"> {{ __('فعّالة') }}</label>

        <div class="fd-sec">{{ __('السعر') }}</div>
        <div><label class="label" for="rt-bw">{{ __('الوزن المشمول (كجم)') }}</label><input id="rt-bw" name="base_weight" type="number" step="0.01" min="0" class="input tabular-nums" required></div>
        <div><label class="label" for="rt-bp">{{ __('السعر الأساسي') }} ({{ $cur }})</label><input id="rt-bp" name="base_price" type="number" step="0.01" min="0" class="input tabular-nums" required></div>
        <div><label class="label" for="rt-kg">{{ __('كل كيلو زائد') }} ({{ $cur }})</label><input id="rt-kg" name="extra_kg_price" type="number" step="0.01" min="0" class="input tabular-nums"></div>
        <div><label class="label" for="rt-cod">{{ __('رسوم الدفع عند الاستلام') }} ({{ $cur }})</label><input id="rt-cod" name="cod_fee" type="number" step="0.01" min="0" class="input tabular-nums"></div>
        <div><label class="label" for="rt-codp">{{ __('ونسبة من مبلغ التحصيل (%)') }}</label><input id="rt-codp" name="cod_percent" type="number" step="0.01" min="0" max="100" class="input tabular-nums"></div>

        <div class="fd-sec">{{ __('طرق التسليم') }}</div>
        <p class="text-xs text-slate-500 sm:col-span-2">{{ __('فرق السعر لكل طريقة تسليم. اكتب رقمًا سالبًا للخصم، مثل -5 للخزانة.') }}</p>
        @foreach ($methods as $k => $l)
            <div><label class="label" for="rt-m{{ $k }}">{{ __($l) }} ({{ $cur }})</label><input id="rt-m{{ $k }}" name="method_fees[{{ $k }}]" type="number" step="0.01" class="input tabular-nums" dir="ltr" value="0"></div>
        @endforeach
    </x-form-dialog>
</x-layouts.app>
