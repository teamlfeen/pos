{{-- المعدات وأسعارها: كل معدة بأسعار الساعة واليوم والأسبوع والشهر والتأمين، وقطعها التسلسلية أو كميتها، وإعدادات التأخير وشروط العقد --}}
@php
    $per = \App\Models\RentalItem::PERIODS;
    $rset = ['grace_hours' => $settings['grace_hours'], 'late_multiplier' => $settings['late_multiplier'], 'terms' => implode("\n", $settings['terms'])];
@endphp
<x-layouts.app :title="__('المعدات وأسعارها')">
    <x-slot:actions>
        <a href="{{ route('rentals.index') }}" class="btn btn-ghost">{{ __('عقود الإيجار') }}</a>
        <button type="button" class="btn btn-ghost" onclick='openForm("dlg-rset", @json($rset), "{{ route('rentals.settings') }}")'>{{ __('إعدادات الإيجار') }}</button>
        <button type="button" class="btn btn-primary" onclick="rentItemNew()">+ {{ __('معدة') }}</button>
    </x-slot:actions>

    <div class="card">
        <div class="overflow-x-auto">
            <table class="table" data-cols="off">
                <thead><tr><th>{{ __('المعدة') }}</th>@foreach ($per as $p => $l)<th class="text-end">{{ \App\Models\RentalItem::periodLabel($p) }}</th>@endforeach<th class="text-end">{{ __('التأمين') }}</th><th>{{ __('القطع') }}</th><th></th></tr></thead>
                <tbody>
                @forelse ($items as $i)
                    @php
                        $fleet = $i->fleet(); $rented = (int) ($out[$i->id] ?? 0);
                        $edit = $i->only(['name', 'name_en', 'category', 'tracking', 'quantity', 'rate_hour', 'rate_day', 'rate_week', 'rate_month', 'deposit', 'replacement_value', 'notes'])
                            + ['custom' => collect($i->custom_rates ?? [])->values(), 'is_active' => $i->is_active ? 1 : 0, 'serials' => $i->units->where('status', '!=', 'retired')->pluck('serial')->implode("\n"), 'units' => $i->units->map(fn ($u) => $u->only(['id', 'serial', 'status']))->values()];
                    @endphp
                    <tr @class(['opacity-60' => ! $i->is_active])>
                        <td><div class="font-semibold">{{ $i->displayName() }}</div><div class="text-xs text-slate-500">{{ $i->category ?: '—' }}@unless ($i->is_active) · {{ __('موقوفة') }}@endunless</div>
                            @foreach (collect($i->pricing())->where('custom', true) as $cr)<span class="badge mt-1 me-1 text-[11px]">{{ $cr['label'] }} · <span class="tabular-nums">{{ number_format($cr['price'], 2) }}</span></span>@endforeach</td>
                        @foreach (array_keys($per) as $p)<td class="text-end tabular-nums">{{ $i->{'rate_'.$p} ? number_format((float) $i->{'rate_'.$p}, 2) : '—' }}</td>@endforeach
                        <td class="text-end tabular-nums">{{ number_format((float) $i->deposit, 2) }}</td>
                        <td class="text-sm">
                            <span class="tabular-nums">{{ __(':n قطعة', ['n' => $fleet]) }}</span> · <span @class(['text-emerald-700 dark:text-emerald-400' => $rented < $fleet, 'text-rose-600' => $rented >= $fleet && $fleet > 0])>{{ __('مؤجَّر الآن :n', ['n' => $rented]) }}</span>
                            @if ($i->isSerial())
                                <div class="mt-1 flex max-w-72 flex-wrap gap-1">@foreach ($i->units as $u)<span @class(['badge text-[11px]', 'badge-warn' => $u->status === 'maintenance', 'badge-bad' => $u->status === 'retired']) dir="ltr" title="{{ __(\App\Models\RentalUnit::STATUSES[$u->status]) }}">{{ $u->serial }}</span>@endforeach</div>
                            @endif
                        </td>
                        <td class="text-end"><button type="button" class="btn btn-ghost" onclick='rentItemEdit(@json($edit), "{{ route('rentals.items.update', $i) }}")'>{{ __('تعديل') }}</button></td>
                    </tr>
                @empty
                    <x-empty-row cols="8">{{ __('لا توجد معدات بعد.') }} <button type="button" class="font-semibold underline" onclick="rentItemNew()">{{ __('أضف أول معدة') }}</button></x-empty-row>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <x-form-dialog id="dlg-item" :label="__('معدة')" :action="route('rentals.items.store')" :hint="__('اكتب سعرًا واحدًا على الأقل. «أوفر سعر» في العقد يجمع بين الأسعار.')" wide :tabs="true">
        <div class="fd-sec">{{ __('البيانات') }}</div>
        <div><label class="label" for="ri-name">{{ __('الاسم') }}</label><input id="ri-name" name="name" class="input" required maxlength="150" placeholder="{{ __('مثال: سقالة حديد 2م') }}"></div>
        <div><label class="label" for="ri-en">{{ __('الاسم بالإنجليزية') }}</label><input id="ri-en" name="name_en" class="input" dir="ltr" maxlength="150"></div>
        <div><label class="label" for="ri-cat">{{ __('التصنيف') }}</label><input id="ri-cat" name="category" class="input" maxlength="80" list="ri-cats">
            <datalist id="ri-cats">@foreach ($items->pluck('category')->filter()->unique() as $cat)<option value="{{ $cat }}">@endforeach</datalist></div>
        <label class="flex items-center gap-2 self-end pb-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked> {{ __('متاحة للتأجير') }}</label>

        <div class="fd-sec">{{ __('الأسعار') }}</div>
        @foreach ($per as $p => $l)
            <div><label class="label" for="ri-{{ $p }}">{{ __('سعر :period', ['period' => \App\Models\RentalItem::periodLabel($p)]) }}</label><input id="ri-{{ $p }}" name="rate_{{ $p }}" type="number" min="0" step="0.01" class="input tabular-nums" dir="ltr"></div>
        @endforeach
        {{-- وحدات مدة يعرّفها التاجر (TAS-3004): نصف يوم، نهاية أسبوع، موسم… بمدتها وسعرها، وتظهر في نقطة التأجير ويدخلها «أوفر سعر» --}}
        <div class="sm:col-span-2">
            <div class="mb-1 flex items-center justify-between gap-2"><span class="label !mb-0">{{ __('وحدات مدة أخرى') }}</span><button type="button" class="text-sm font-semibold hover:underline" onclick="riAddRate()">{{ __('+ وحدة') }}</button></div>
            <div id="ri-rates" class="space-y-2"></div>
            <p class="mt-1 text-xs text-slate-500">{{ __('مثل «نصف يوم» 12 ساعة، أو «نهاية الأسبوع» يومان، بسعر خاص.') }}</p>
        </div>
        <div><label class="label" for="ri-dep">{{ __('التأمين لكل قطعة') }}</label><input id="ri-dep" name="deposit" type="number" min="0" step="0.01" class="input tabular-nums" dir="ltr" value="0"></div>
        <div><label class="label" for="ri-rep">{{ __('قيمة الاستبدال') }}</label><input id="ri-rep" name="replacement_value" type="number" min="0" step="0.01" class="input tabular-nums" dir="ltr">
            <p class="mt-1 text-xs text-slate-500">{{ __('تُقترح رسمًا للقطعة المفقودة عند الإرجاع.') }}</p></div>

        <div class="fd-sec">{{ __('القطع') }}</div>
        <div class="sm:col-span-2 flex flex-wrap gap-1.5">@foreach (\App\Models\RentalItem::TRACKING as $k => $l)<label class="chip cursor-pointer"><input type="radio" name="tracking" value="{{ $k }}" class="sr-only" required @checked($k === 'quantity')>{{ __($l) }}</label>@endforeach</div>
        <div data-ri="quantity"><label class="label" for="ri-qty">{{ __('عدد القطع') }}</label><input id="ri-qty" name="quantity" type="number" min="0" class="input tabular-nums" dir="ltr" value="1"></div>
        <div class="sm:col-span-2" data-ri="serial"><label class="label" for="ri-ser">{{ __('الأرقام التسلسلية (رقم في كل سطر)') }}</label><textarea id="ri-ser" name="serials" rows="4" class="input" dir="ltr" placeholder="GEN-001&#10;GEN-002"></textarea></div>
        <div class="sm:col-span-2" data-ri="serial" id="ri-units"></div>
        <div class="sm:col-span-2"><label class="label" for="ri-notes">{{ __('ملاحظات') }}</label><textarea id="ri-notes" name="notes" rows="2" class="input" maxlength="2000"></textarea></div>
    </x-form-dialog>

    <x-form-dialog id="dlg-rset" :label="__('إعدادات الإيجار')" :action="route('rentals.settings')">
        <div><label class="label" for="rs-grace">{{ __('مهلة السماح بالتأخير (ساعة)') }}</label><input id="rs-grace" name="grace_hours" type="number" min="0" max="72" step="0.5" class="input tabular-nums" dir="ltr" required></div>
        <div><label class="label" for="rs-mult">{{ __('معامل رسوم التأخير') }}</label><input id="rs-mult" name="late_multiplier" type="number" min="0" max="10" step="0.05" class="input tabular-nums" dir="ltr" required>
            <p class="mt-1 text-xs text-slate-500">{{ __('1 = سعر الإيجار نفسه عن مدة التأخير، و1.5 = مرة ونصف.') }}</p></div>
        <div class="sm:col-span-2"><label class="label" for="rs-terms">{{ __('شروط العقد (بند في كل سطر)') }}</label><textarea id="rs-terms" name="terms" rows="7" class="input" maxlength="5000"></textarea></div>
    </x-form-dialog>

    <script>
        const riStatuses = @json(collect(\App\Models\RentalUnit::STATUSES)->map(fn ($l) => __($l)));
        function riSync() {
            const f = document.querySelector('#dlg-item form'), t = f.elements.tracking.value;
            f.querySelectorAll('[data-ri]').forEach((d) => { d.hidden = d.dataset.ri !== t; d.querySelectorAll('input, textarea, select').forEach((x) => (x.disabled = d.hidden)); });
        }
        let riN = 0;
        function riAddRate(r = {}) {
            const i = riN++, esc = (x) => String(x ?? '').replace(/[&<>"]/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
            const days = r.hours && r.hours % 24 === 0, count = r.hours ? (days ? r.hours / 24 : r.hours) : '';
            document.getElementById('ri-rates').insertAdjacentHTML('beforeend', `<div class="grid grid-cols-2 gap-2 rounded-xl border border-slate-200 p-2 sm:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)_4.5rem_5.5rem_6rem_auto] dark:border-slate-700" data-rate>
                ${r.key ? `<input type="hidden" name="custom_rates[${i}][key]" value="${esc(r.key)}">` : ''}
                <input name="custom_rates[${i}][name]" class="input" maxlength="40" value="${esc(r.name)}" placeholder="${__('الاسم: نصف يوم')}" aria-label="${__('اسم الوحدة')}">
                <input name="custom_rates[${i}][name_en]" class="input" dir="ltr" maxlength="40" value="${esc(r.name_en)}" placeholder="Half day" aria-label="${__('الاسم بالإنجليزية')}">
                <input name="custom_rates[${i}][count]" type="number" min="1" class="input tabular-nums" dir="ltr" value="${count}" aria-label="${__('المدة')}">
                <select name="custom_rates[${i}][per]" class="input" aria-label="${__('وحدة المدة')}"><option value="hour">${__('ساعات')}</option><option value="day" ${days ? 'selected' : ''}>${__('أيام')}</option></select>
                <input name="custom_rates[${i}][price]" type="number" min="0" step="0.01" class="input tabular-nums" dir="ltr" value="${r.price ?? ''}" placeholder="${__('السعر')}" aria-label="${__('السعر')}">
                <button type="button" class="text-slate-400 hover:text-rose-600" onclick="this.closest('[data-rate]').remove()" aria-label="${__('حذف')}">✕</button></div>`);
        }
        function rentItemNew() { openForm('dlg-item'); document.getElementById('ri-units').innerHTML = ''; document.getElementById('ri-rates').innerHTML = ''; riSync(); }
        function rentItemEdit(v, url) {
            openForm('dlg-item', v, url);
            document.getElementById('ri-rates').innerHTML = ''; (v.custom || []).forEach((r) => riAddRate(r));
            const box = document.getElementById('ri-units'), esc = (x) => String(x ?? '').replace(/[&<>"]/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
            box.innerHTML = v.units?.length ? `<div class="label">${__('حالة القطع')}</div><div class="grid gap-2 sm:grid-cols-2">` + v.units.map((u) => `<label class="flex items-center gap-2 text-sm"><span class="w-28 truncate" dir="ltr">${esc(u.serial)}</span><select name="unit_status[${u.id}]" class="input">${Object.entries(riStatuses).map(([k, l]) => `<option value="${k}" ${u.status === k ? 'selected' : ''}>${esc(l)}</option>`).join('')}</select></label>`).join('') + '</div>' : '';
            riSync();
        }
        (() => {
            const f = document.querySelector('#dlg-item form');
            f.addEventListener('change', (e) => { if (e.target.name === 'tracking') riSync(); });
            f.addEventListener('reset', () => setTimeout(riSync));
            riSync();
        })();
    </script>
</x-layouts.app>
