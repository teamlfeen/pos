{{-- مقاسات العميل في محل الخياطة: مقاس لكل قطعة وصاحبها (العميل أو أحد أفراد أسرته)، تُختار في أمر التفصيل، وأوامر التفصيل الأخيرة --}}
@php $tz = config('app.display_timezone'); @endphp
<section data-panel="measurements" role="tabpanel" hidden class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="text-sm text-slate-500">{{ __('بالسنتيمتر. تُختار في أمر التفصيل، وتُحدَّث منه أيضًا.') }}</div>
        <div class="flex gap-2"><a href="{{ route('work-orders.index') }}" class="btn btn-ghost">{{ __('أوامر التفصيل') }}</a><button type="button" class="btn btn-primary" onclick="pmOpen()">+ {{ __('مقاس') }}</button></div>
    </div>
    @forelse ($measurements as $mm)
        <div class="rounded-xl border border-slate-200 p-3 dark:border-slate-700">
            <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                <div><span class="font-semibold">{{ $mm->person ?: $party->name }}</span> <span class="badge">{{ __($mm->template_label) }}</span>
                    <span class="text-xs text-slate-500">{{ __('حُدّث :date', ['date' => $mm->updated_at->timezone($tz)->format('Y-m-d')]) }}</span></div>
                <div class="flex gap-1">
                    <button type="button" class="btn btn-ghost !px-3 !py-1 text-xs" onclick='pmOpen(@json($mm->toForm()), @json(route('work-orders.measurements.update', $mm)))'>{{ __('تعديل') }}</button>
                    <form method="POST" action="{{ route('work-orders.measurements.destroy', $mm) }}" onsubmit="return confirm(@js(__('حذف هذا المقاس؟')))">@csrf @method('DELETE')<button class="btn btn-ghost !px-3 !py-1 text-xs !text-rose-600">{{ __('حذف') }}</button></form>
                </div>
            </div>
            <dl class="grid grid-cols-3 gap-2 sm:grid-cols-5 lg:grid-cols-8">
                @foreach (\App\Support\Tailoring::ordered($mm->measures, $mm->template, auth()->user()->establishment) as $k => $v)
                    <div class="min-w-0 rounded-lg bg-slate-50 px-2 py-1.5 text-center dark:bg-slate-800/60"><dt class="truncate text-xs text-slate-500" title="{{ __($k) }}">{{ __($k) }}</dt><dd class="font-bold tabular-nums">{{ \App\Support\Tailoring::cm($v) }}</dd></div>
                @endforeach
            </dl>
            @if ($mm->notes)<p class="mt-2 text-sm text-slate-600 dark:text-slate-300">{{ $mm->notes }}</p>@endif
        </div>
    @empty
        <p class="rounded-xl border border-dashed border-slate-300 p-6 text-center text-sm text-slate-500 dark:border-slate-700">{{ __('لا مقاسات محفوظة لهذا العميل.') }} <button type="button" class="font-semibold underline" onclick="pmOpen()">{{ __('أضف أول مقاس') }}</button></p>
    @endforelse

    @if ($tailorOrders->isNotEmpty())
        <div class="overflow-x-auto">
            <div class="mb-2 font-semibold">{{ __('أوامر التفصيل') }}</div>
            <table class="table">
                <thead><tr><th>{{ __('الرقم') }}</th><th>{{ __('القطعة') }}</th><th>{{ __('البروفة') }}</th><th>{{ __('التسليم') }}</th><th>{{ __('الحالة') }}</th></tr></thead>
                <tbody>
                @foreach ($tailorOrders as $o)
                    <tr>
                        <td dir="ltr" class="whitespace-nowrap text-start"><a href="{{ route('work-orders.show', $o) }}" class="font-semibold hover:underline">{{ $o->number }}</a></td>
                        <td>{{ $o->item }}@if (! empty($o->intake['measure']['person']))<div class="text-xs text-slate-500">{{ $o->intake['measure']['person'] }}</div>@endif</td>
                        <td class="whitespace-nowrap tabular-nums">{{ $o->intake['fitting_on'] ?? '—' }}</td>
                        <td class="whitespace-nowrap tabular-nums">{{ $o->promised_on?->format('Y-m-d') ?? '—' }}</td>
                        <td><span @class(['badge', 'badge-warn' => $o->status === 'new', 'badge-good' => $o->status === 'ready', 'badge-bad' => $o->status === 'cancelled'])>{{ __(\App\Models\WorkOrder::STATUSES[$o->status]) }}</span></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>

<x-form-dialog id="dlg-measure" :label="__('مقاس')" :action="route('work-orders.measurements.store', $party)" :hint="__('بالسنتيمتر، والحقل الفارغ لا يُحفظ.')" wide>
    <div><label class="label" for="pm-tpl">{{ __('القطعة') }}</label><select id="pm-tpl" name="template" class="input" required>@foreach ($templates as $k => $t)<option value="{{ $k }}">{{ __($t['label']) }}</option>@endforeach</select></div>
    <div><label class="label" for="pm-person">{{ __('صاحب المقاس') }}</label><input id="pm-person" name="person" class="input" maxlength="80" placeholder="{{ __('العميل نفسه، أو اكتب الاسم: الابن محمد') }}"></div>
    <div class="sm:col-span-2 grid grid-cols-2 gap-2 sm:grid-cols-4" id="pm-fields"></div>
    @error('measures')<p class="sm:col-span-2 text-sm text-rose-600">{{ $message }}</p>@enderror
    <div class="sm:col-span-2"><label class="label" for="pm-notes">{{ __('ملاحظات المقاس') }}</label><input id="pm-notes" name="notes" class="input" maxlength="1000"></div>
</x-form-dialog>
<script>
    // حقول المقاس حسب القطعة (measures[اسم المقاس])، والقيم تبقى عند تغيير القطعة، والمقاسات بأسماء خارج القالب تظهر أيضًا
    const pmT = @json(collect($templates)->map(fn ($t) => array_map(fn ($f) => ['k' => $f, 'l' => __($f)], $t['fields'])));
    let pmVals = {};
    function pmDraw() {
        const esc = (x) => String(x ?? '').replace(/[&<>"]/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
        const box = document.getElementById('pm-fields'), f = pmT[document.getElementById('pm-tpl').value] || [];
        box.querySelectorAll('input').forEach((i) => { if (i.value.trim()) pmVals[i.dataset.f] = i.value.trim(); else delete pmVals[i.dataset.f]; });
        const extra = Object.keys(pmVals).filter((k) => !f.some((x) => x.k === k)).map((k) => ({k, l: k}));
        box.innerHTML = [...f, ...extra].map((x) => `<label class="block min-w-0"><span class="label truncate" title="${esc(x.l)}">${esc(x.l)}</span><input class="input tabular-nums" dir="ltr" inputmode="decimal" maxlength="10" data-f="${esc(x.k)}" name="measures[${esc(x.k)}]" value="${esc(pmVals[x.k] ?? '')}" placeholder="${__('سم')}"></label>`).join('');
    }
    function pmOpen(m = null, url = null) {
        openForm('dlg-measure', m ? {template: m.template, person: m.person ?? '', notes: m.notes ?? ''} : {}, url);
        pmVals = {...(m?.measures || {})}; document.getElementById('pm-fields').innerHTML = ''; pmDraw();
    }
    document.getElementById('pm-tpl').addEventListener('change', pmDraw);
    pmDraw();
</script>
