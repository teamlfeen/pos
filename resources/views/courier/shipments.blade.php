{{-- الشحنات (TAS-3370، المرحلة 2): الحالات بأعدادها، والبحث برقم البوليصة أو المستلم، وإنشاء شحنة بقطعها في نافذة --}}
@php
    $money = fn ($v) => number_format((float) $v, 2);
    $kg = fn ($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.');
    $methods = \App\Models\ShipmentType::METHODS;
    $pointsBy = $points->groupBy('type');
    $origins = $points->filter(fn ($p) => $p->offers('dropoff') || $p->type === 'hub');
    $typeMethods = $types->mapWithKeys(fn ($t) => [$t->id => $t->methods()]);
@endphp
<x-layouts.app :title="__('الشحنات')">
    <x-slot:actions>
        <button type="button" class="btn btn-primary" onclick='openForm("dlg-shipment", {method: "door", payer: "sender", shipment_type_id: @json($types->first()?->id), "pieces[0][weight]": ""})'>+ {{ __('شحنة') }}</button>
    </x-slot:actions>
    @include('courier._nav')

    <form method="GET" class="mb-3 flex flex-wrap items-center gap-2">
        <a href="{{ route('courier.shipments.index', array_filter(['q' => $q])) }}" @class(['chip', 'chip-on' => ! $status])>{{ __('الكل') }} <span class="tab-count">{{ number_format($counts->sum()) }}</span></a>
        @foreach (\App\Models\Shipment::STATUSES as $k => $label)
            @continue(! $counts->get($k) && $status !== $k)
            <a href="{{ route('courier.shipments.index', array_filter(['status' => $k, 'q' => $q])) }}" @class(['chip', 'chip-on' => $status === $k])>{{ __($label) }} <span class="tab-count">{{ number_format($counts->get($k, 0)) }}</span></a>
        @endforeach
        @if ($status)<input type="hidden" name="status" value="{{ $status }}">@endif
        <input type="search" name="q" value="{{ $q }}" class="input ms-auto max-w-xs" placeholder="{{ __('ابحث برقم البوليصة أو المرجع أو المستلم أو جواله') }}">
    </form>

    <div class="card !p-0">
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>{{ __('البوليصة') }}</th><th>{{ __('المستلِم') }}</th><th>{{ __('المسار') }}</th><th>{{ __('القطع والوزن') }}</th><th>{{ __('السعر') }}</th><th>{{ __('التحصيل') }}</th><th>{{ __('الحالة') }}</th></tr></thead>
                <tbody>
                    @forelse ($shipments as $s)
                        <tr>
                            <td><a href="{{ route('courier.shipments.show', $s) }}" class="font-semibold tabular-nums underline-offset-2 hover:underline" dir="ltr">{{ $s->number }}</a>
                                <div class="text-xs text-slate-500">{{ $s->type?->displayName() }}@if ($s->reference) · <bdi>{{ $s->reference }}</bdi>@endif</div></td>
                            <td><div>{{ $s->receiver_name }}</div><div class="text-xs text-slate-500"><bdi dir="ltr">{{ $s->receiver_phone }}</bdi></div></td>
                            <td class="whitespace-nowrap">{{ $s->sender_city }} {{ app()->getLocale() === 'ar' ? '←' : '→' }} {{ $s->receiver_city }}
                                <div class="text-xs text-slate-500">{{ $s->methodLabel() }}@if ($s->destination) · {{ $s->destination->displayName() }}@endif</div></td>
                            <td class="whitespace-nowrap tabular-nums">{{ $s->pieces_count }} · {{ $kg($s->chargeable_weight) }} {{ __('كجم') }}</td>
                            <td class="whitespace-nowrap tabular-nums">{{ $money($s->price) }} {{ $cur }}</td>
                            <td class="whitespace-nowrap tabular-nums">{{ $s->cod_amount > 0 ? $money($s->cod_amount).' '.$cur : '—' }}</td>
                            <td class="whitespace-nowrap"><span @class(['badge', '!bg-slate-900 !text-white dark:!bg-white dark:!text-slate-900' => $s->status === 'delivered'])>{{ $s->statusLabel() }}</span>
                                <div class="text-xs text-slate-500"><bdi dir="ltr">{{ $s->status_at?->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</bdi></div></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-10 text-center text-sm text-slate-500">{{ $q !== '' || $status ? __('لا شحنات تطابق البحث.') : __('لا شحنات بعد. أنشئ أول شحنة من زر «+ شحنة».') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="mt-4">{{ $shipments->links() }}</div>

    <x-form-dialog id="dlg-shipment" :label="__('شحنة')" :action="route('courier.shipments.store')" wide :tabs="true">
        <div class="fd-sec">{{ __('الشحنة') }}</div>
        <div><label class="label" for="sh-type">{{ __('نوع الشحن') }}</label>
            <select id="sh-type" name="shipment_type_id" class="input" required data-type-methods='@json($typeMethods)'>@foreach ($types as $t)<option value="{{ $t->id }}">{{ $t->displayName() }}@if ($t->surcharge > 0) (+{{ $money($t->surcharge) }})@endif</option>@endforeach</select></div>
        <div><label class="label" for="sh-method">{{ __('طريقة التسليم') }}</label>
            <select id="sh-method" name="method" class="input" required>@foreach ($methods as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
        @foreach (\App\Courier\Shipments::METHOD_POINT as $m => $pt)
            <div class="sm:col-span-2" data-when="method={{ $m }}"><label class="label" for="sh-dest-{{ $m }}">{{ __('نقطة التسليم') }}</label>
                <select id="sh-dest-{{ $m }}" name="destination_point_id" class="input" required>
                    <option value="">{{ __('اختر') }}</option>
                    @foreach ($pointsBy->get($pt, collect())->filter(fn ($p) => $p->offers('pickup')) as $p)<option value="{{ $p->id }}">{{ $p->displayName() }} · {{ $p->city }}{{ $p->district ? '، '.$p->district : '' }}</option>@endforeach
                </select></div>
        @endforeach
        <div><label class="label" for="sh-origin">{{ __('نقطة الإيداع') }}</label>
            <select id="sh-origin" name="origin_point_id" class="input"><option value="">{{ __('الاستلام من المرسل') }}</option>@foreach ($origins as $p)<option value="{{ $p->id }}">{{ $p->displayName() }}</option>@endforeach</select></div>
        <div><label class="label" for="sh-party">{{ __('التاجر') }}</label>
            <select id="sh-party" name="party_id" class="input" data-picker="customer"><option value="">{{ __('بلا عقد') }}</option>@foreach ($parties as $p)<option value="{{ $p->id }}">{{ $p->name }}{{ $p->phone ? ' · '.$p->phone : '' }}</option>@endforeach</select></div>
        <div><label class="label" for="sh-ref">{{ __('مرجع التاجر') }}</label><input id="sh-ref" name="reference" class="input" maxlength="60" dir="ltr"></div>
        <div><label class="label" for="sh-contents">{{ __('المحتوى') }}</label><input id="sh-contents" name="contents" class="input" maxlength="200"></div>
        <div><label class="label" for="sh-cod">{{ __('مبلغ التحصيل عند الاستلام') }} ({{ $cur }})</label><input id="sh-cod" name="cod_amount" type="number" step="0.01" min="0" class="input tabular-nums"></div>
        <div><label class="label" for="sh-value">{{ __('القيمة المصرّح بها') }} ({{ $cur }})</label><input id="sh-value" name="declared_value" type="number" step="0.01" min="0" class="input tabular-nums"></div>
        <div><label class="label" for="sh-payer">{{ __('يدفع أجرة الشحن') }}</label>
            <select id="sh-payer" name="payer" class="input">@foreach (\App\Models\Shipment::PAYERS as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
        <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="hidden" name="vet_certificate" value="0"><input type="checkbox" name="vet_certificate" value="1"> {{ __('للحيوانات: أرفق المرسل شهادة بيطرية سارية') }}</label>

        <div class="fd-sec">{{ __('المرسِل') }}</div>
        <div><label class="label" for="sh-sn">{{ __('الاسم') }}</label><input id="sh-sn" name="sender_name" class="input" required maxlength="120"></div>
        <div><label class="label" for="sh-sp">{{ __('الجوال') }}</label><input id="sh-sp" name="sender_phone" class="input" required maxlength="20" dir="ltr" inputmode="tel"></div>
        <div><label class="label" for="sh-sc">{{ __('المدينة') }}</label><input id="sh-sc" name="sender_city" class="input" required maxlength="80" list="sh-cities"></div>
        <div><label class="label" for="sh-sna">{{ __('العنوان الوطني المختصر') }}</label><input id="sh-sna" name="sender_national_address" class="input uppercase" maxlength="9" dir="ltr" placeholder="RRRD2929"></div>
        <div class="sm:col-span-2"><label class="label" for="sh-sa">{{ __('العنوان') }}</label><input id="sh-sa" name="sender_address" class="input" maxlength="250"></div>

        <div class="fd-sec">{{ __('المستلِم') }}</div>
        <div><label class="label" for="sh-rn">{{ __('الاسم') }}</label><input id="sh-rn" name="receiver_name" class="input" required maxlength="120"></div>
        <div><label class="label" for="sh-rp">{{ __('الجوال') }}</label><input id="sh-rp" name="receiver_phone" class="input" required maxlength="20" dir="ltr" inputmode="tel"></div>
        <div><label class="label" for="sh-rc">{{ __('المدينة') }}</label><input id="sh-rc" name="receiver_city" class="input" required maxlength="80" list="sh-cities"></div>
        <div><label class="label" for="sh-rd">{{ __('الحي') }}</label><input id="sh-rd" name="receiver_district" class="input" maxlength="80"></div>
        <div data-when="method=door"><label class="label" for="sh-rna">{{ __('العنوان الوطني المختصر') }}</label><input id="sh-rna" name="receiver_national_address" class="input uppercase" maxlength="9" dir="ltr" placeholder="RRRD2929" required pattern="\s*[A-Za-z]{4}\s*[0-9]{4}\s*"></div>
        <div class="sm:col-span-2"><label class="label" for="sh-ra">{{ __('العنوان') }}</label><input id="sh-ra" name="receiver_address" class="input" maxlength="250"></div>
        <datalist id="sh-cities">@foreach ($cities as $c)<option value="{{ $c }}">@endforeach</datalist>

        <div class="fd-sec">{{ __('القطع') }}</div>
        <p class="text-xs text-slate-500 sm:col-span-2">{{ __('الوزن بالكيلوجرام والأبعاد بالسنتيمتر. يُحتسب الأكبر من الوزن الفعلي والوزن الحجمي (الطول × العرض × الارتفاع ÷ 5000).') }}</p>
        <div class="space-y-2 sm:col-span-2" data-pieces>
            <div class="grid grid-cols-[2rem_repeat(4,minmax(0,1fr))_2rem] items-center gap-2 text-xs text-slate-500"><span>#</span><span>{{ __('الوزن') }}</span><span>{{ __('الطول') }}</span><span>{{ __('العرض') }}</span><span>{{ __('الارتفاع') }}</span><span></span></div>
            <template data-piece-row>
                <div class="grid grid-cols-[2rem_repeat(4,minmax(0,1fr))_2rem] items-center gap-2" data-piece>
                    <span class="text-sm tabular-nums" data-n></span>
                    <input data-f="weight" type="number" step="0.001" min="0" class="input tabular-nums" aria-label="{{ __('الوزن') }}">
                    <input data-f="length" type="number" step="0.1" min="0" class="input tabular-nums" aria-label="{{ __('الطول') }}">
                    <input data-f="width" type="number" step="0.1" min="0" class="input tabular-nums" aria-label="{{ __('العرض') }}">
                    <input data-f="height" type="number" step="0.1" min="0" class="input tabular-nums" aria-label="{{ __('الارتفاع') }}">
                    <button type="button" class="btn btn-ghost !px-1.5 !py-1" data-del aria-label="{{ __('حذف') }}">×</button>
                </div>
            </template>
            <div data-piece-list></div>
            <button type="button" class="btn btn-ghost !py-1.5" data-add-piece>+ {{ __('قطعة') }}</button>
        </div>
    </x-form-dialog>

    <script>
        (() => {
            const dlg = document.getElementById('dlg-shipment'), form = dlg.querySelector('form'), list = dlg.querySelector('[data-piece-list]'), tpl = dlg.querySelector('[data-piece-row]');
            const renumber = () => [...list.children].forEach((row, i) => {
                row.querySelector('[data-n]').textContent = i + 1;
                row.querySelectorAll('[data-f]').forEach((el) => { el.name = `pieces[${i}][${el.dataset.f}]`; el.required = el.dataset.f === 'weight'; });
                row.querySelector('[data-del]').hidden = list.children.length < 2;
            });
            const add = (v = {}) => { const row = tpl.content.firstElementChild.cloneNode(true); row.querySelectorAll('[data-f]').forEach((el) => (el.value = v[el.dataset.f] ?? '')); list.append(row); renumber(); };
            dlg.querySelector('[data-add-piece]').addEventListener('click', () => { add(); list.lastElementChild.querySelector('input').focus(); });
            list.addEventListener('click', (e) => { if (e.target.closest('[data-del]')) { e.target.closest('[data-piece]').remove(); renumber(); } });
            // طرق التسليم المسموحة لنوع الشحن المختار فقط
            const type = form.elements.shipment_type_id, method = form.elements.method, allowed = JSON.parse(type.dataset.typeMethods);
            const syncMethods = () => {
                const ok = allowed[type.value] || [];
                [...method.options].forEach((o) => (o.disabled = !ok.includes(o.value)));
                if (method.selectedOptions[0]?.disabled) { method.value = ok[0] || 'door'; method.dispatchEvent(new Event('change', { bubbles: true })); }
            };
            type.addEventListener('change', syncMethods);
            // كل فتح للنافذة: قطعة واحدة فارغة (أو ما رجع مع خطأ الحفظ)
            new MutationObserver(() => {
                if (!dlg.open) return;
                const old = @json(old('pieces', []));
                list.replaceChildren();
                (old.length ? old : [{}]).forEach(add);
                syncMethods();
            }).observe(dlg, { attributes: true, attributeFilter: ['open'] });
        })();
    </script>
</x-layouts.app>
