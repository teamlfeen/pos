{{-- أوامر الشغل: تابات بالحالة (المفتوحة افتراضيًا)، وبحث بالرقم أو الجهاز أو العميل، وأمر جديد من نافذة --}}
@php $st = collect(\App\Models\WorkOrder::STATUSES)->when(! $centers->contains('service_kind', 'home'), fn ($c) => $c->except(['confirmed', 'on_way']))->all(); $open = (int) collect($counts)->except(['delivered', 'cancelled'])->sum(); @endphp
<x-layouts.app :title="__('أوامر الشغل')">
    <x-slot:actions>@can('settings')<a href="{{ route('work-orders.home') }}" class="btn btn-ghost">{{ __('الصيانة المنزلية') }}</a><a href="{{ route('work-orders.print-settings') }}" class="btn btn-ghost">{{ __('أوراق أمر الشغل') }}</a>@endcan @if ($tailoring) @can('settings')<button type="button" class="btn btn-ghost" onclick='openForm("dlg-tpl", {}, "{{ route('work-orders.tailoring.templates') }}")'>{{ __('قوالب القطع') }}</button>@endcan @endif <a href="{{ \App\Support\Addons::on(auth()->user()->establishment, 'appointments') ? route('appointments.index') : route('work-orders.appointments') }}" class="btn btn-ghost">{{ __('المواعيد') }}</a><button type="button" class="btn btn-primary" onclick="openForm('dlg-wo')">+ {{ __('أمر شغل') }}</button></x-slot:actions>

    <div class="mb-4 grid grid-cols-2 gap-3 xl:grid-cols-4">
        <x-stat :label="__('جديد')" :value="(int) ($counts['new'] ?? 0)" :tone="($counts['new'] ?? 0) ? 'warn' : null" />
        <x-stat :label="__('قيد العمل')" :value="(int) ($counts['in_progress'] ?? 0)" />
        <x-stat :label="__('جاهز للتسليم')" :value="(int) ($counts['ready'] ?? 0)" :tone="($counts['ready'] ?? 0) ? 'good' : null" />
        <x-stat :label="__('مُسلَّم')" :value="(int) ($counts['delivered'] ?? 0)" />
    </div>

    <div class="card">
        <div class="mb-3 flex flex-wrap items-center gap-2">
            <div class="flex flex-wrap gap-1.5">
                @foreach (['open' => __('المفتوحة').' '.$open, 'all' => __('الكل')] + collect($st)->map(fn ($l) => __($l))->all() as $k => $l)
                    <a href="{{ request()->fullUrlWithQuery(['status' => $k, 'page' => null]) }}" data-ws="same" @class(['chip', 'chip-on' => $status === $k])>{{ $l }}</a>
                @endforeach
            </div>
            <form method="GET" class="ms-auto flex min-w-0 flex-1 basis-64 gap-2 sm:max-w-sm">
                <input type="hidden" name="status" value="{{ $status }}">
                <input name="q" value="{{ request('q') }}" class="input" type="search" placeholder="{{ __('رقم الأمر أو الجهاز أو العميل أو الجوال') }}" aria-label="{{ __('بحث') }}">
            </form>
        </div>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>{{ __('الرقم') }}</th><th>{{ __('العميل') }}</th><th>{{ __('الجهاز / المركبة') }}</th><th>{{ __('الفني') }}</th><th>{{ __('الموعد') }}</th><th>{{ __('الحالة') }}</th></tr></thead>
                <tbody>
                @forelse ($orders as $o)
                    <tr class="cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-800/50" onclick="if (!event.target.closest('a')) this.querySelector('a').click()">
                        <td dir="ltr" class="whitespace-nowrap text-start"><a href="{{ route('work-orders.show', $o) }}" class="font-semibold hover:underline">{{ $o->number }}</a><div class="text-xs text-slate-500">{{ $o->created_at->timezone(config('app.display_timezone'))->format('m-d H:i') }}@if ($o->queue_no) · {{ __('الدور :n', ['n' => $o->queue_no]) }}@endif</div></td>
                        <td>{{ $o->customerLabel() }}@if ($o->phone())<div class="text-xs text-slate-500" dir="ltr">{{ $o->phone() }}</div>@endif</td>
                        <td>{{ $o->item }}@if ($o->identifier)<div class="text-xs text-slate-500" dir="auto">{{ $o->identifier }}</div>@endif</td>
                        <td>{{ $o->technician?->name ?? '—' }}</td>
                        <td class="whitespace-nowrap">@if ($o->scheduled_at)<span class="tabular-nums">{{ $o->scheduled_at->timezone(config('app.display_timezone'))->format('m-d H:i') }}</span>@elseif ($o->promised_on)<span @class(['text-rose-600 font-semibold' => $o->isOpen() && $o->promised_on->isPast() && ! $o->promised_on->isToday()])>{{ $o->promised_on->format('Y-m-d') }}</span>@else — @endif</td>
                        <td><span @class(['badge whitespace-nowrap', 'badge-warn' => $o->status === 'new', 'badge-good' => $o->status === 'ready', 'badge-bad' => $o->status === 'cancelled'])>{{ \App\Models\WorkOrder::statusLabel($o->status, $o->kind) }}</span>@if ($o->source === 'store')<div class="text-xs text-slate-500">{{ __('من المتجر') }}</div>@endif
                            @if ($o->invoiceRequest?->status === 'accepted')<div class="text-xs text-emerald-700 dark:text-emerald-400">{{ __('مفوتر') }}</div>@elseif ($o->invoiceRequest?->status === 'pending')<div class="text-xs text-slate-500">{{ __('بانتظار الصندوق') }}</div>@endif
                        </td>
                    </tr>
                @empty
                    <x-empty-row cols="6">{{ __('لا توجد أوامر شغل.') }} <button type="button" class="font-semibold underline" onclick="openForm('dlg-wo')">{{ __('أنشئ أول أمر') }}</button></x-empty-row>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $orders->links() }}</div>
    </div>

    {{-- أمر جديد: العميل والمركز، ثم بيانات الاستلام حسب النوع، ورسمة السيارة، والمطلوب، والبنود والتكلفة، والموعد --}}
    <x-form-dialog id="dlg-wo" :label="__('أمر شغل')" :action="route('work-orders.store')" :hint="__('استلام سيارة أو جهاز للصيانة. الصور وتقرير الفني تُضاف من صفحة الأمر.')" wide :tabs="true">
        <div class="fd-sec">{{ __('العميل') }}</div>
        @if ($branches->count() > 1)
            <div><label class="label" for="wo-branch">{{ __('الفرع') }}</label><select required id="wo-branch" name="branch_id" class="input">@foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
        @else
            <input type="hidden" name="branch_id" id="wo-branch" value="{{ $branches->first()?->id }}">
        @endif
        @if ($centers->isNotEmpty())
            <div><label class="label" for="wo-center">{{ __('مركز الصيانة') }}</label><select id="wo-center" name="location_id" class="input"><option value="">{{ __('— بلا مركز —') }}</option>@foreach ($centers as $c)<option value="{{ $c->id }}" data-branch="{{ $c->branch_id }}" data-kind="{{ $c->service_kind }}">{{ $c->name }}</option>@endforeach</select></div>
        @endif
        <div class="sm:col-span-2"><div class="label">{{ __('النوع') }}</div>
            <div class="flex flex-wrap gap-1.5">@foreach (collect(\App\Models\WorkOrder::KINDS)->when(! $tailoring, fn ($c) => $c->except('tailoring')) as $k => $l)<label class="chip cursor-pointer"><input type="radio" name="kind" value="{{ $k }}" class="sr-only" @checked($k === $kind)>{{ __($l) }}</label>@endforeach</div></div>
        <div class="sm:col-span-2"><label class="label" for="wo-party">{{ __('العميل') }}</label>
            <select id="wo-party" name="party_id" class="input" data-picker="customer"><option value="">{{ __('عميل غير مسجل (اكتب اسمه وجواله)') }}</option>@foreach ($parties as $p)<option value="{{ $p->id }}" data-phone="{{ $p->phone }}" data-pid="{{ $p->public_id }}">{{ $p->name }}{{ $p->phone ? ' · '.$p->phone : '' }}</option>@endforeach</select></div>
        <div data-wo-walkin><label class="label" for="wo-cname">{{ __('اسم العميل') }}</label><input id="wo-cname" name="customer_name" class="input" maxlength="120"></div>
        <div data-wo-walkin><label class="label" for="wo-cphone">{{ __('جوال العميل') }}</label><input id="wo-cphone" name="customer_phone" class="input" dir="ltr" inputmode="tel" placeholder="05xxxxxxxx"></div>

        <div class="fd-sec">{{ __('الاستلام') }}</div>
        @include('work-orders._intake', ['p' => 'wo', 'order' => null, 'in' => [], 'templates' => $tailoring ? $templates : []])

        <div class="fd-sec" data-when="kind=vehicle|device">{{ __('الرسمة') }}</div>
        <div class="sm:col-span-2" id="wo-car-box">@include('work-orders._car', ['kind' => null, 'damage' => [], 'editable' => true])</div>

        <div class="fd-sec">{{ __('المطلوب') }}</div>
        <div class="sm:col-span-2"><label class="label" for="wo-problem">{{ __('طلب العميل كما وصفه') }}</label><textarea id="wo-problem" name="problem" rows="3" class="input" required maxlength="2000"></textarea></div>
        <div class="sm:col-span-2"><div class="label">{{ __('بنود العمل') }}</div><div id="wo-tasks" class="space-y-2"></div>
            <button type="button" class="btn btn-ghost mt-2" onclick="woTaskRow(document.getElementById('wo-tasks'))">+ {{ __('بند عمل') }}</button></div>

        <div class="fd-sec">{{ __('التكلفة') }}</div>
        <div class="sm:col-span-2">
            <div class="mb-1 grid grid-cols-[minmax(0,1fr)_5.5rem_4.5rem_5.5rem_5rem_1.5rem] gap-2 text-xs text-slate-500 max-sm:hidden"><span>{{ __('الصنف أو الخدمة') }}</span><span>{{ __('الوحدة') }}</span><span>{{ __('الكمية') }}</span><span>{{ __('السعر') }}</span><span class="text-end">{{ __('الإجمالي') }}</span><span></span></div>
            <div id="wo-lines" class="space-y-2"></div>
            <div class="mt-2 flex flex-wrap items-center justify-between gap-2"><button type="button" class="btn btn-ghost" onclick="woNewLines.add()">+ {{ __('قطعة أو خدمة') }}</button>
                <div class="text-sm">{{ __('الإجمالي') }} <span id="wo-lines-total" class="font-bold tabular-nums">0.00</span> <x-sar class="text-[0.85em] opacity-70" /></div></div>
            <p class="mt-1 text-xs text-slate-500">{{ __('اختياري عند الاستلام. الأجرة صنف من نوع «خدمة»، والسعر الفارغ يعني سعر الصنف.') }}</p>
        </div>
        <div><label class="label" for="wo-est">{{ __('قيمة أمر الشغل') }}</label><input id="wo-est" name="estimate" type="number" min="0" step="0.01" class="input tabular-nums" dir="ltr"></div>

        <div class="fd-sec">{{ __('الموعد') }}</div>
        <div><label class="label" for="wo-tech">{{ __('الفني') }}</label><select id="wo-tech" name="technician_id" class="input"><option value="">{{ __('— لاحقًا —') }}</option>@foreach ($technicians as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</select></div>
        <div><label class="label" for="wo-date">{{ __('موعد التسليم المتوقع') }}</label><input id="wo-date" name="promised_on" type="date" class="input" min="{{ now(config('app.display_timezone'))->toDateString() }}"></div>
        <div class="sm:col-span-2"><label class="label" for="wo-notes">{{ __('ملاحظات داخلية') }}</label><textarea id="wo-notes" name="notes" rows="2" class="input" maxlength="2000"></textarea></div>
    </x-form-dialog>
    @if ($tailoring)
        @can('settings')
            @include('work-orders._templates')
        @endcan
    @endif
    @include('work-orders._js')
    <script>
        const woTypes = @json(collect(\App\Models\WorkOrder::TASK_TYPES)->map(fn ($l) => __($l)));
        function woTaskRow(box, t = null) {
            const i = box.children.length, row = document.createElement('div'), esc = (x) => String(x ?? '').replace(/[&<>"]/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
            row.className = 'grid grid-cols-[8.5rem_minmax(0,1fr)_1.5rem] items-start gap-2';
            row.innerHTML = `<select name="tasks[${i}][type]" class="input" aria-label="${__('النوع')}">${Object.entries(woTypes).map(([k, l]) => `<option value="${k}" ${t?.type === k ? 'selected' : ''}>${esc(l)}</option>`).join('')}</select>
                <input name="tasks[${i}][text]" maxlength="500" class="input" value="${esc(t?.text)}" placeholder="${__('مثال: تغيير زيت المحرك والفلتر')}" aria-label="${__('الشرح')}">
                <button type="button" class="mt-2 text-slate-400 hover:text-rose-600" aria-label="${__('حذف')}" onclick="this.parentElement.remove()">✕</button>`;
            box.append(row);
        }
        const woNewLines = woLines(document.getElementById('wo-lines'), [], {products: @json($products), canPrice: @json($canPrice), total: document.getElementById('wo-lines-total')});
        (() => {
            const dlg = document.getElementById('dlg-wo'), form = dlg.querySelector('form'), p = document.getElementById('wo-party'), br = document.getElementById('wo-branch'), ctr = document.getElementById('wo-center');
            const kind = () => form.elements.kind.value || 'general';
            const sync = () => {
                document.querySelectorAll('[data-wo-walkin]').forEach((d) => d.hidden = !!p.value);
                ctr?.querySelectorAll('option[data-branch]').forEach((o) => { o.hidden = o.disabled = o.dataset.branch !== br.value; });
                if (ctr?.selectedOptions[0]?.disabled) ctr.value = '';
                woKind(form, kind());
                const tl = woTailor(form.querySelector('[data-tailor]')), pid = p.selectedOptions[0]?.dataset.pid || '';
                if (tl && tl.pid !== pid) { tl.pid = pid; tl.setParty(pid); }
            };
            p.addEventListener('change', sync); br.addEventListener('change', sync);
            ctr?.addEventListener('change', () => { const k = ctr.selectedOptions[0]?.dataset.kind; if (k) { form.elements.kind.value = k; form.dispatchEvent(new Event('change')); } sync(); });
            form.addEventListener('change', (e) => { if (e.target.name === 'kind') sync(); });
            woCar(document.querySelector('#wo-car-box [data-car]'));
            const fresh = () => { sync(); document.querySelector('#wo-car-box [data-car]').reset([]); woNewLines.clear(); woNewLines.add(); woTailor(form.querySelector('[data-tailor]'))?.reset(); const t = document.getElementById('wo-tasks'); t.innerHTML = ''; woTaskRow(t); };
            form.addEventListener('reset', () => setTimeout(fresh));
            fresh();
            // خطأ في الحفظ: تعود النافذة بكل ما كُتب فيها (البنود ونقاط الضرر والملحقات أيضًا)
            (window.FD_REOPEN ||= {})['dlg-wo'] = (v) => {
                const flat = {}, i = v.intake || {};
                ['branch_id', 'location_id', 'kind', 'party_id', 'customer_name', 'customer_phone', 'item', 'identifier', 'problem', 'estimate', 'technician_id', 'promised_on', 'notes'].forEach((k) => (flat[k] = v[k] ?? ''));
                Object.assign(flat, {'intake[odometer]': i.odometer ?? '', 'intake[passcode]': i.passcode ?? '', 'intake[condition]': i.condition ?? '', 'intake[accessories][]': i.accessories || []});
                openForm('dlg-wo', flat, null, 'POST');
                setTimeout(() => {
                    if (i.fuel != null) { const f = document.getElementById('wo-fuel'); f.value = i.fuel; f.dispatchEvent(new Event('input')); }
                    document.querySelector('#wo-car-box [data-car]').reset(Object.values(i.damage || {}));
                    const t = document.getElementById('wo-tasks'); t.innerHTML = ''; Object.values(v.tasks || {}).forEach((x) => woTaskRow(t, x)); if (!t.children.length) woTaskRow(t);
                    woNewLines.clear(); Object.values(v.items || {}).filter((x) => x.product_id).forEach((x) => woNewLines.add(x)); if (!document.querySelector('#wo-lines [data-line]')) woNewLines.add();
                    const other = (i.accessories || []).filter((a) => ![...form.querySelectorAll('[name="intake[accessories][]"][type=checkbox]')].some((c) => c.value === a)).join('، ');
                    document.getElementById('wo-acc').value = other;
                    sync();
                });
            };
        })();
    </script>
</x-layouts.app>
