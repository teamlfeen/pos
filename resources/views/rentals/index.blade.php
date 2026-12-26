{{-- عقود الإيجار: تابات بالحالة (القائمة افتراضيًا: المحجوز والمؤجَّر والمتأخر)، وبحث، وعقد جديد من نافذة بسعر وتوفر فوري لكل سطر --}}
@php
    $st = \App\Models\RentalContract::STATUSES;
    $tz = config('app.display_timezone');
    $open = (int) ($counts['reserved'] + $counts['active'] + $counts['overdue']);
    $start = now($tz)->addHour()->startOfHour();
    $rcItems = $rentalItems->map(fn ($i) => ['id' => $i->id, 'name' => $i->displayName(), 'category' => $i->category, 'serial' => $i->isSerial(), 'rates' => $i->rates()])->values();
@endphp
<x-layouts.app :title="__('عقود الإيجار')">
    <x-slot:actions>
        <a href="{{ route('rentals.pos') }}" class="btn btn-ghost">{{ __('نقطة التأجير') }}</a>
        <a href="{{ route('rentals.calendar') }}" class="btn btn-ghost">{{ __('تقويم التوفر') }}</a>
        @if (auth()->user()->can('stock') || auth()->user()->can('settings'))<a href="{{ route('rentals.items') }}" class="btn btn-ghost">{{ __('المعدات وأسعارها') }}</a>@endif
        <button type="button" class="btn btn-primary" onclick="openForm('dlg-rent')" @disabled($rentalItems->isEmpty())>+ {{ __('عقد إيجار') }}</button>
    </x-slot:actions>

    <div class="mb-4 grid grid-cols-2 gap-3 xl:grid-cols-4">
        <x-stat :label="__('محجوز')" :value="$counts['reserved']" :tone="$counts['reserved'] ? 'warn' : null" :href="route('rentals.index', ['state' => 'reserved'])" />
        <x-stat :label="__('مؤجَّر')" :value="$counts['active']" :tone="$counts['active'] ? 'good' : null" :href="route('rentals.index', ['state' => 'active'])" />
        <x-stat :label="__('متأخر')" :value="$counts['overdue']" :tone="$counts['overdue'] ? 'bad' : null" :href="route('rentals.index', ['state' => 'overdue'])" />
        <x-stat :label="__('التأمينات لدينا')" :value="$held" money />
    </div>

    <div class="card">
        <div class="mb-3 flex flex-wrap items-center gap-2">
            <div class="flex flex-wrap gap-1.5">
                @foreach (['open' => __('القائمة').' '.$open] + collect($st)->map(fn ($l, $k) => __($l).' '.($counts[$k] ?? 0))->all() + ['all' => __('الكل')] as $k => $l)
                    <a href="{{ request()->fullUrlWithQuery(['state' => $k, 'page' => null]) }}" data-ws="same" @class(['chip', 'chip-on' => $state === $k])>{{ $l }}</a>
                @endforeach
            </div>
            <div data-cols-slot="rentals" class="ms-auto"></div>
            <form method="GET" class="flex min-w-0 flex-1 basis-64 gap-2 sm:max-w-sm">
                <input type="hidden" name="state" value="{{ $state }}">
                <input name="q" value="{{ request('q') }}" class="input" type="search" placeholder="{{ __('رقم العقد أو العميل أو الجوال أو الرقم التسلسلي') }}" aria-label="{{ __('بحث') }}">
            </form>
        </div>
        {{-- الفلاتر: الفترة على تاريخ الإصدار أو بداية الإيجار، والفرع، والتسليم، والترتيب (تُحفظ في الرابط) --}}
        @php $fOn = collect($filters)->except(['by', 'sort'])->filter()->isNotEmpty() || $filters['sort'] !== 'urgent'; @endphp
        <details class="mb-3 rounded-xl border border-slate-200 dark:border-slate-700" @if ($fOn) open @endif>
            <summary class="cursor-pointer select-none px-3 py-2 text-sm font-semibold">{{ __('تصفية وترتيب') }}@if ($fOn) <span class="badge ms-1">{{ __('مفعّلة') }}</span>@endif</summary>
            <form method="GET" class="grid gap-3 border-t border-slate-200 p-3 sm:grid-cols-2 lg:grid-cols-6 dark:border-slate-700">
                <input type="hidden" name="state" value="{{ $state }}">@if (request('q'))<input type="hidden" name="q" value="{{ request('q') }}">@endif
                <div><label class="label" for="rf-by">{{ __('التاريخ حسب') }}</label><select id="rf-by" name="by" class="input"><option value="issued" @selected($filters['by'] === 'issued')>{{ __('تاريخ الإصدار') }}</option><option value="starts" @selected($filters['by'] === 'starts')>{{ __('بداية الإيجار') }}</option></select></div>
                <div><label class="label" for="rf-from">{{ __('من') }}</label><input id="rf-from" name="from" type="date" class="input" value="{{ $filters['from'] }}"></div>
                <div><label class="label" for="rf-to">{{ __('إلى') }}</label><input id="rf-to" name="to" type="date" class="input" value="{{ $filters['to'] }}"></div>
                @if ($branches->count() > 1)
                    <div><label class="label" for="rf-branch">{{ __('الفرع') }}</label><select id="rf-branch" name="branch" class="input"><option value="">{{ __('كل الفروع') }}</option>@foreach ($branches as $b)<option value="{{ $b->id }}" @selected($filters['branch'] === $b->id)>{{ $b->name }}</option>@endforeach</select></div>
                @endif
                <div><label class="label" for="rf-ful">{{ __('التسليم') }}</label><select id="rf-ful" name="fulfilment" class="input"><option value="">{{ __('الكل') }}</option>@foreach (\App\Models\RentalContract::FULFILMENT as $k => $l)<option value="{{ $k }}" @selected($filters['fulfilment'] === $k)>{{ __($l) }}</option>@endforeach</select></div>
                <div><label class="label" for="rf-sort">{{ __('الترتيب') }}</label><select id="rf-sort" name="sort" class="input">@foreach (['urgent' => __('الأهم أولًا (المتأخر ثم المحجوز)'), 'newest' => __('الأحدث إصدارًا'), 'oldest' => __('الأقدم إصدارًا'), 'return' => __('الإرجاع الأقرب')] as $k => $l)<option value="{{ $k }}" @selected($filters['sort'] === $k)>{{ $l }}</option>@endforeach</select></div>
                <div class="flex items-end gap-2 sm:col-span-2 lg:col-span-6 lg:justify-end"><a href="{{ route('rentals.index', ['state' => $state]) }}" class="btn btn-ghost">{{ __('مسح') }}</a><button class="btn btn-primary">{{ __('تطبيق') }}</button></div>
            </form>
        </details>
        <div class="overflow-x-auto">
            <table class="table" data-cols="rentals">
                <thead><tr><th>{{ __('العقد') }}</th><th>{{ __('تاريخ الإصدار') }}</th><th>{{ __('العميل') }}</th><th>{{ __('المعدات') }}</th><th>{{ __('فترة الإيجار') }}</th><th class="text-end">{{ __('الإيجار') }}</th><th>{{ __('الحالة') }}</th></tr></thead>
                <tbody>
                @forelse ($contracts as $c)
                    @php $s = $c->state(); @endphp
                    <tr class="cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-800/50" onclick="if (!event.target.closest('a')) this.querySelector('a').click()">
                        <td dir="ltr" class="whitespace-nowrap text-start"><a href="{{ route('rentals.show', $c) }}" class="font-semibold hover:underline">{{ $c->number }}</a>
                            <div class="text-xs text-slate-500">{{ $c->fulfilment === 'delivery' ? __('توصيل') : __('استلام من الفرع') }}</div></td>
                        <td class="whitespace-nowrap text-sm tabular-nums"><bdi dir="ltr">{{ $c->created_at->timezone($tz)->format('Y-m-d') }}</bdi><div class="text-xs text-slate-500" dir="ltr">{{ $c->created_at->timezone($tz)->format('H:i') }}</div></td>
                        <td>{{ $c->party->name }}@if ($c->party->phone)<div class="text-xs text-slate-500" dir="ltr">{{ $c->party->phone }}</div>@endif</td>
                        <td class="max-w-64">
                            @foreach ($c->lines->groupBy('rental_item_id')->take(3) as $g)
                                <div class="truncate">{{ $g->first()->item->displayName() }} <span class="text-slate-500">× {{ $g->sum('quantity') }}</span></div>
                            @endforeach
                            @if ($c->lines->groupBy('rental_item_id')->count() > 3)<div class="text-xs text-slate-500">{{ __('و:n غيرها', ['n' => $c->lines->groupBy('rental_item_id')->count() - 3]) }}</div>@endif
                        </td>
                        <td class="whitespace-nowrap text-sm"><bdi dir="ltr">{{ $c->starts_at->timezone($tz)->format('Y-m-d H:i') }}</bdi> {{ app()->getLocale() === 'en' ? '→' : '←' }} <bdi dir="ltr" @class(['font-semibold text-rose-600' => $s === 'overdue'])>{{ $c->ends_at->timezone($tz)->format('Y-m-d H:i') }}</bdi>
                            <div class="text-xs text-slate-500">{{ $c->starts_at->diffForHumans($c->ends_at, ['syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE, 'parts' => 2, 'join' => [' '.__('و'), ' '.__('و')]]) }}</div>
                            @if ($s === 'overdue')<div class="text-xs text-rose-600">{{ __('متأخر :time', ['time' => $c->ends_at->diffForHumans(now(), ['syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE, 'parts' => 2, 'join' => [' '.__('و'), ' '.__('و')]])]) }}</div>@endif</td>
                        <td class="text-end tabular-nums">{{ number_format((float) $c->rent_total - (float) $c->discount, 2) }}</td>
                        <td><span class="badge whitespace-nowrap {{ $c->badgeClass() }}">{{ __($st[$s]) }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-10 text-center text-slate-500">
                        @if ($rentalItems->isEmpty())
                            {{ __('أضف المعدات وأسعارها أولًا.') }} @if (auth()->user()->can('stock') || auth()->user()->can('settings'))<a href="{{ route('rentals.items') }}" class="font-semibold underline">{{ __('المعدات وأسعارها') }}</a>@endif
                        @else
                            {{ __('لا توجد عقود.') }} <button type="button" class="font-semibold underline" onclick="openForm('dlg-rent')">{{ __('أنشئ أول عقد') }}</button>
                        @endif
                    </td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $contracts->links() }}</div>
    </div>

    {{-- عقد جديد: العميل والمدة، ثم المعدات (سعر وتوفر فوري)، ثم التسليم والتوصيل، ثم التأمين والعربون --}}
    <x-form-dialog id="dlg-rent" :label="__('عقد إيجار')" :action="route('rentals.store')" :hint="__('يُحجز العقد الآن، والتأمين يُحصَّل عند تسليم المعدات.')" wide :tabs="true">
        <div class="fd-sec">{{ __('العميل والمدة') }}</div>
        @if ($branches->count() > 1)
            <div><label class="label" for="rc-branch">{{ __('الفرع') }}</label><select required id="rc-branch" name="branch_id" class="input">@foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
        @else
            <input type="hidden" name="branch_id" value="{{ $branches->first()?->id }}">
        @endif
        <div @class(['sm:col-span-2' => $branches->count() <= 1])><label class="label" for="rc-party">{{ __('العميل') }}</label>
            <select id="rc-party" name="party_id" class="input" required data-picker="customer"><option value="">{{ __('اختر العميل') }}</option>@foreach ($parties as $p)<option value="{{ $p->id }}">{{ $p->name }}{{ $p->phone ? ' · '.$p->phone : '' }}</option>@endforeach</select></div>
        <div><label class="label" for="rc-from">{{ __('بداية الإيجار') }}</label><input id="rc-from" name="starts_at" type="datetime-local" class="input" dir="ltr" required value="{{ $start->format('Y-m-d\TH:i') }}" data-rc-when></div>
        <div><label class="label" for="rc-to">{{ __('موعد الإرجاع') }}</label><input id="rc-to" name="ends_at" type="datetime-local" class="input" dir="ltr" required value="{{ $start->copy()->addDay()->format('Y-m-d\TH:i') }}" data-rc-when></div>
        <div class="sm:col-span-2 flex flex-wrap gap-1.5" role="group" aria-label="{{ __('مدد سريعة') }}">
            @foreach (['1h' => __('ساعة'), '1d' => __('يوم'), '3d' => __('3 أيام'), '1w' => __('أسبوع'), '1m' => __('شهر')] as $k => $l)
                <button type="button" class="chip" data-rc-span="{{ $k }}">{{ $l }}</button>
            @endforeach
            <span id="rc-span" class="ms-auto self-center text-xs text-slate-500"></span>
        </div>

        @php
            $rcId = \App\Services\RentalIdentity::visible(auth()->user()->establishment);
            $rcSvc = \App\Services\Rentals::services(auth()->user()->establishment);
        @endphp
        @if ($rcId)
            {{-- بيانات هوية المستأجر (TAS-3005): تُملأ من ملف العميل عند اختياره، وتُحفظ فيه --}}
            <div class="fd-sec">{{ __('بيانات المستأجر') }}</div>
            @foreach ($rcId as $fd)
                <div>
                    <label class="label" for="rc-id-{{ $fd['key'] }}">{{ $fd['label'] }}</label>
                    @if ($fd['type'] === 'select')
                        <select id="rc-id-{{ $fd['key'] }}" name="identity[{{ $fd['key'] }}]" data-rc-id class="input" disabled @required($fd['required'])><option value="">—</option>@foreach ($fd['options'] as $i => $o)<option value="{{ $fd['values'][$i] }}">{{ $o }}</option>@endforeach</select>
                    @else
                        <input id="rc-id-{{ $fd['key'] }}" name="identity[{{ $fd['key'] }}]" data-rc-id class="input" type="{{ $fd['type'] === 'date' ? 'date' : 'text' }}" @if (in_array($fd['type'], ['number', 'date'], true) || $fd['key'] === 'national_id') dir="ltr" @endif maxlength="150" autocomplete="off" disabled @required($fd['required'])>
                    @endif
                </div>
            @endforeach
            <p class="text-xs text-slate-500 sm:col-span-2">{{ __('اختر العميل أولًا، فتُملأ بياناته المحفوظة.') }}</p>
        @endif

        <div class="fd-sec">{{ __('المعدات') }}</div>
        <div class="sm:col-span-2">
            <div id="rc-lines" class="space-y-2"></div>
            <div class="mt-2 flex flex-wrap items-center justify-between gap-2"><button type="button" class="btn btn-ghost" onclick="rcLine()">+ {{ __('معدة') }}</button>
                <div class="text-sm">{{ __('الإيجار') }} <span id="rc-rent" class="font-bold tabular-nums">0.00</span> <x-sar class="text-[0.85em] opacity-70" /></div></div>
            <p class="mt-1 text-xs text-slate-500">{{ __('«أوفر سعر» يختار أرخص تركيبة من أسعار المعدة (مثل أسبوع وثلاثة أيام). القطعة التسلسلية تُختار من المتاح في المدة، أو تلقائيًا.') }}</p>
        </div>

        <div class="fd-sec">{{ __('التسليم') }}</div>
        <div class="sm:col-span-2 flex flex-wrap gap-1.5">
            @foreach (\App\Models\RentalContract::FULFILMENT as $k => $l)<label class="chip cursor-pointer"><input type="radio" name="fulfilment" value="{{ $k }}" class="sr-only" required @checked($k === 'pickup')>{{ __($l) }}</label>@endforeach
        </div>
        <div class="sm:col-span-2" data-rc-delivery><label class="label" for="rc-addr">{{ __('موقع التوصيل') }}</label><textarea id="rc-addr" name="delivery_address" rows="2" class="input" maxlength="500" placeholder="{{ __('الحي والشارع ورابط الموقع') }}"></textarea></div>
        <div data-rc-delivery><label class="label" for="rc-dfee">{{ __('رسوم التوصيل والاستلام') }}</label><input id="rc-dfee" name="delivery_fee" type="number" min="0" step="0.01" class="input tabular-nums" dir="ltr" value="0"></div>
        @if ($rcSvc)
            <fieldset class="sm:col-span-2"><legend class="label">{{ __('خدمات التجهيز') }}</legend>
                <div class="flex flex-wrap gap-1.5">@foreach ($rcSvc as $x)<label class="chip cursor-pointer"><input type="checkbox" name="services[]" value="{{ $x['key'] }}" class="sr-only">{{ \App\Services\Rentals::serviceName($x) }} <span class="tabular-nums opacity-70">{{ number_format($x['price'], 2) }}</span></label>@endforeach</div>
            </fieldset>
        @endif

        <div class="fd-sec">{{ __('المبالغ') }}</div>
        <div><label class="label" for="rc-disc">{{ __('خصم على الإيجار') }}</label><input id="rc-disc" name="discount" type="number" min="0" step="0.01" class="input tabular-nums" dir="ltr" value="0"></div>
        <div><label class="label" for="rc-sec">{{ __('التأمين المسترد') }}</label><input id="rc-sec" name="security_amount" type="number" min="0" step="0.01" class="input tabular-nums" dir="ltr">
            <p class="mt-1 text-xs text-slate-500">{{ __('فارغ = مجموع تأمين القطع') }} (<span id="rc-sec-auto" class="tabular-nums">0.00</span>)</p></div>
        <div class="sm:col-span-2 rounded-xl border border-slate-200 p-3 text-sm dark:border-slate-800">
            <div class="flex justify-between"><span>{{ __('الإيجار بعد الخصم + التوصيل') }}</span><b id="rc-total" class="tabular-nums">0.00</b></div>
            <p class="mt-1 text-xs text-slate-500">{{ __('الضريبة تُحسب في الفاتورة عند الإرجاع حسب إعداد المنشأة، ويُضاف إليها التأخير والتلف إن وُجدا.') }}</p>
        </div>
        <div><label class="label" for="rc-down">{{ __('العربون الآن') }}</label><input id="rc-down" name="down_amount" type="number" min="0" step="0.01" class="input tabular-nums" dir="ltr" value="0"></div>
        <div class="max-sm:hidden"></div>
        <div class="contents" data-rc-down>@include('partials.pay-fields', ['prefix' => 'rcd'])</div>
        <div class="sm:col-span-2"><label class="label" for="rc-notes">{{ __('ملاحظات') }}</label><textarea id="rc-notes" name="notes" rows="2" class="input" maxlength="2000"></textarea></div>
    </x-form-dialog>

    <script>
        const rcItems = @json($rcItems);
        const rcPeriods = @json(collect(\App\Models\RentalItem::PERIODS)->map(fn ($l) => __($l)));
        const rcQuoteUrl = @json(route('rentals.quote'));
        const rcEsc = (x) => String(x ?? '').replace(/[&<>"]/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
        const rcMoney = (n) => (Math.round((+n || 0) * 100) / 100).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
        let rcSeq = 0;
        // بيانات هوية العميل المحفوظة تملأ الحقول عند اختياره (معطلة حتى تصل، فلا تُمسح قيمه)
        document.getElementById('rc-party')?.addEventListener('change', async (e) => {
            const els = document.querySelectorAll('[data-rc-id]'); els.forEach((i) => { i.disabled = true; i.value = ''; });
            if (!e.target.value || !els.length) return;
            const j = await fetch(@js(route('rentals.party-identity')) + '?party=' + e.target.value, {headers: {Accept: 'application/json'}}).then((r) => r.ok ? r.json() : null).catch(() => null);
            if (!j) return;
            els.forEach((i) => { i.value = j.values[i.name.slice(9, -1)] || ''; i.disabled = false; });
        });
        function rcLine(v = {}) {
            const i = rcSeq++, row = document.createElement('div');
            row.dataset.line = '';
            row.className = 'rounded-xl border border-slate-200 p-2 dark:border-slate-800';
            row.innerHTML = `<div class="grid grid-cols-2 gap-2 sm:grid-cols-[minmax(0,1fr)_8rem_5rem_9.5rem_1.5rem]">
                <select name="lines[${i}][item_id]" class="input max-sm:col-span-2" aria-label="${__('المعدة')}" data-item required><option value="">${__('اختر المعدة')}</option>${rcItems.map((it) => `<option value="${it.id}" ${+v.item_id === it.id ? 'selected' : ''}>${rcEsc(it.name)}${it.category ? ' · ' + rcEsc(it.category) : ''}</option>`).join('')}</select>
                <select name="lines[${i}][unit_id]" class="input invisible" aria-label="${__('القطعة')}" data-unit disabled><option value="">${__('تلقائي')}</option></select>
                <input name="lines[${i}][quantity]" type="number" min="1" value="${+v.quantity || 1}" class="input tabular-nums" dir="ltr" aria-label="${__('الكمية')}" data-qty>
                <select name="lines[${i}][period]" class="input" aria-label="${__('التسعير')}" data-period><option value="auto">${__('أوفر سعر')}</option></select>
                <button type="button" class="text-slate-400 hover:text-rose-600 max-sm:justify-self-end" aria-label="${__('حذف')}" onclick="this.closest('[data-line]').remove(); rcRefresh()">✕</button>
            </div><div class="mt-1 flex flex-wrap justify-between gap-2 px-1 text-xs"><span data-note class="text-slate-500"></span><b data-amount class="tabular-nums"></b></div>`;
            document.getElementById('rc-lines').append(row);
            const item = row.querySelector('[data-item]');
            item.addEventListener('change', () => { rcSetup(row, v); rcQuote(row); });
            row.querySelectorAll('[data-unit], [data-qty], [data-period]').forEach((el) => el.addEventListener('change', () => rcQuote(row)));
            if (v.item_id) rcSetup(row, v);
            rcQuote(row);
        }
        function rcSetup(row, v = {}) {
            const it = rcItems.find((x) => x.id === +row.querySelector('[data-item]').value), per = row.querySelector('[data-period]'), unit = row.querySelector('[data-unit]');
            per.innerHTML = `<option value="auto">${__('أوفر سعر')}</option>` + Object.entries(it?.rates || {}).map(([k, r]) => `<option value="${k}" ${v.period === k ? 'selected' : ''}>${rcEsc(rcPeriods[k])} · ${rcMoney(r)}</option>`).join('');
            // الخلية تبقى في الشبكة (invisible) حتى لا تنزاح الأعمدة
            unit.classList.toggle('invisible', !it?.serial); unit.disabled = !it?.serial;
        }
        function rcRefresh() {
            let rent = 0, dep = 0;
            document.querySelectorAll('#rc-lines [data-line]').forEach((r) => { rent += +r.dataset.amount || 0; dep += +r.dataset.deposit || 0; });
            const f = document.querySelector('#dlg-rent form'), delivery = f.elements.fulfilment.value === 'delivery';
            document.getElementById('rc-rent').textContent = rcMoney(rent);
            document.getElementById('rc-sec-auto').textContent = rcMoney(dep);
            document.getElementById('rc-sec').placeholder = rcMoney(dep);
            document.getElementById('rc-total').textContent = rcMoney(Math.max(0, rent - (+f.elements.discount.value || 0)) + (delivery ? +f.elements.delivery_fee.value || 0 : 0));
        }
        async function rcQuote(row) {
            const f = document.querySelector('#dlg-rent form'), item = row.querySelector('[data-item]').value, note = row.querySelector('[data-note]'), out = row.querySelector('[data-amount]');
            const unit = row.querySelector('[data-unit]'), qty = row.querySelector('[data-qty]');
            row.dataset.amount = 0; row.dataset.deposit = 0;
            if (!item || !f.elements.starts_at.value || !f.elements.ends_at.value) { note.textContent = ''; out.textContent = ''; rcRefresh(); return; }
            const p = new URLSearchParams({item, from: f.elements.starts_at.value, to: f.elements.ends_at.value, period: row.querySelector('[data-period]').value});
            const token = (row.dataset.req = String(Math.random()));
            const res = await fetch(rcQuoteUrl + '?' + p, {headers: {Accept: 'application/json'}});
            if (row.dataset.req !== token) return;
            const d = await res.json().catch(() => ({}));
            if (!res.ok) { note.textContent = d.error || d.message || __('تعذّر حساب السعر.'); note.className = 'text-rose-600'; out.textContent = ''; rcRefresh(); return; }
            if (!unit.disabled) {
                const keep = unit.value;
                unit.innerHTML = `<option value="">${__('تلقائي')}</option>` + d.units.map((u) => `<option value="${u.id}">${rcEsc(u.serial)}</option>`).join('');
                unit.value = d.units.some((u) => String(u.id) === keep) ? keep : '';
                qty.classList.toggle("invisible", !!unit.value); qty.disabled = !!unit.value;
            } else { qty.classList.remove("invisible"); qty.disabled = false; }
            const n = unit.value ? 1 : Math.max(1, +qty.value || 1), short = n > d.available;
            note.className = short ? 'text-rose-600 font-semibold' : 'text-slate-500';
            note.textContent = `${d.breakdown} · ${__('المتاح')} ${d.available}` + (short ? ` — ${__('غير متاح بهذه الكمية')}` : '');
            // كمية أكبر من المتاح: لا يُرسل الحفظ، ويُعلَّم الحقل وتبويبه (TAS-2755)
            qty.setCustomValidity(short && !qty.disabled ? __('المتاح :n فقط في هذه الفترة.').replace(':n', d.available) : '');
            row.dataset.amount = d.amount * n; row.dataset.deposit = d.deposit * n;
            out.textContent = rcMoney(d.amount * n);
            rcRefresh();
        }
        (() => {
            const dlg = document.getElementById('dlg-rent'), f = dlg.querySelector('form');
            const quoteAll = () => document.querySelectorAll('#rc-lines [data-line]').forEach(rcQuote);
            const sync = () => {
                const delivery = f.elements.fulfilment.value === 'delivery', down = +f.elements.down_amount.value > 0;
                dlg.querySelectorAll('[data-rc-delivery]').forEach((d) => { d.hidden = !delivery; d.querySelectorAll('input, textarea').forEach((x) => (x.disabled = !delivery)); });
                dlg.querySelectorAll('[data-rc-down] > div').forEach((d) => { d.hidden = !down || (d.dataset.payFor && !d.dataset.payFor.split(' ').includes(f.elements.method.value)); d.querySelectorAll('input, select').forEach((x) => (x.disabled = d.hidden)); });
                const a = new Date(f.elements.starts_at.value), b = new Date(f.elements.ends_at.value), h = Math.ceil((b - a) / 36e5);
                document.getElementById('rc-span').textContent = h > 0 ? (h >= 24 ? `${Math.floor(h / 24)} ${__('يوم')}` + (h % 24 ? ` ${h % 24} ${__('ساعة')}` : '') : `${h} ${__('ساعة')}`) : '';
                rcRefresh();
            };
            dlg.querySelectorAll('[data-rc-when]').forEach((el) => el.addEventListener('change', () => { sync(); quoteAll(); }));
            dlg.querySelectorAll('[data-rc-span]').forEach((b) => b.addEventListener('click', () => {
                const a = new Date(f.elements.starts_at.value || Date.now()), k = b.dataset.rcSpan, n = parseInt(k);
                ({h: () => a.setHours(a.getHours() + n), d: () => a.setDate(a.getDate() + n), w: () => a.setDate(a.getDate() + 7 * n), m: () => a.setDate(a.getDate() + 30 * n)})[k.slice(-1)]();
                const pad = (x) => String(x).padStart(2, '0');
                f.elements.ends_at.value = `${a.getFullYear()}-${pad(a.getMonth() + 1)}-${pad(a.getDate())}T${pad(a.getHours())}:${pad(a.getMinutes())}`;
                sync(); quoteAll();
            }));
            f.addEventListener('input', (e) => { if (['discount', 'delivery_fee', 'down_amount', 'fulfilment', 'method'].includes(e.target.name)) sync(); });
            // بعد مزامنة pay-fields (تُظهر حقول الطريقة) نخفي حقول الدفع حين لا عربون
            f.addEventListener('change', (e) => { if (['fulfilment', 'method', 'cash_register_id'].includes(e.target.name)) setTimeout(sync); });
            addEventListener('DOMContentLoaded', () => setTimeout(sync));
            const fresh = () => { document.getElementById('rc-lines').innerHTML = ''; rcLine(); sync(); };
            f.addEventListener('reset', () => setTimeout(fresh));
            fresh();
            // خطأ في الحفظ: تعود النافذة بما كُتب فيها والسطور
            (window.FD_REOPEN ||= {})['dlg-rent'] = (v) => {
                const flat = {};
                ['branch_id', 'party_id', 'starts_at', 'ends_at', 'fulfilment', 'delivery_address', 'delivery_fee', 'discount', 'security_amount', 'down_amount', 'cash_register_id', 'method', 'reference', 'notes'].forEach((k) => (flat[k] = v[k] ?? ''));
                openForm('dlg-rent', flat, null, 'POST');
                setTimeout(() => { document.getElementById('rc-lines').innerHTML = ''; Object.values(v.lines || {}).filter((x) => x.item_id).forEach((x) => rcLine(x)); if (!document.querySelector('#rc-lines [data-line]')) rcLine(); sync(); });
            };
        })();
    </script>
</x-layouts.app>
