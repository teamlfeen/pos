{{-- نقطة التأجير (TAS-2881): على صندوق مفتوح مثل نقطة البيع — شبكة المعدات بتوفرها للفترة، وسلة العقد (العميل والفترة والمعدات
     والتسليم والتأمين)، و«تحصيل» للعربون والتأمين بطرق دفع نقطة البيع ثم يصدر العقد ويُطبع. والبحث برقم العقد يفتح عقدًا قائمًا
     للتسليم أو التمديد أو الإرجاع على الصندوق نفسه. --}}
@php
    $tz = config('app.display_timezone');
    $now = now($tz)->second(0);
    $start = $now->copy()->minute((int) (ceil($now->minute / 15) * 15) % 60)->addHours($now->minute > 45 ? 1 : 0);
    $st = \App\Models\RentalContract::STATUSES;
    $dt = fn ($d) => $d?->timezone($tz)->format('Y-m-d H:i');
    $cats = collect($items)->pluck('cat')->filter()->unique()->values();
@endphp
<x-layouts.app :title="__('نقطة التأجير')">
    <x-slot:subtitle>{{ $register->branch->name }} · {{ $register->name }}</x-slot:subtitle>
    <x-slot:actions>
        <form method="GET" action="{{ route('rentals.pos') }}" class="flex min-w-0 gap-2" role="search">
            <input type="hidden" name="register" value="{{ $register->id }}">
            <input name="q" value="{{ $q }}" class="input !h-10 w-44 sm:w-56" placeholder="{{ __('رقم العقد أو العميل') }}" aria-label="{{ __('بحث عن عقد للإرجاع أو التمديد') }}" dir="auto">
            <button class="btn btn-ghost shrink-0">{{ __('عقد قائم') }}</button>
        </form>
        <a href="{{ route('rentals.pos') }}" class="btn btn-ghost" title="{{ __('تغيير الصندوق') }}"><span class="size-2 rounded-full bg-emerald-500" aria-hidden="true"></span>{{ $register->name }}</a>
        <a href="{{ route('rentals.index') }}" class="btn btn-ghost max-sm:hidden">{{ __('عقود الإيجار') }}</a>
    </x-slot:actions>

    @if ($done)
        {{-- العقد الصادر للتو: الطباعة تُفتح تلقائيًا مرة واحدة، والأزرار تبقى --}}
        <div class="card mb-4 flex flex-wrap items-center justify-between gap-3" data-done>
            <div class="min-w-0"><div class="flex flex-wrap items-center gap-2"><b class="text-lg">{{ __('عقد :number', ['number' => $done->number]) }}</b><span class="badge {{ $done->badgeClass() }}">{{ __($st[$done->state()]) }}</span></div>
                <div class="text-sm text-slate-500">{{ $done->party?->name }} · <bdi dir="ltr">{{ $dt($done->starts_at) }} → {{ $dt($done->ends_at) }}</bdi></div></div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('rentals.print', $done) }}" target="_blank" class="btn btn-primary">{{ __('طباعة العقد') }}</a>
                <a href="{{ route('rentals.show', $done) }}" class="btn btn-ghost">{{ __('فتح العقد') }}</a>
                <a href="{{ route('rentals.pos', ['register' => $register->id]) }}" class="btn btn-ghost">{{ __('عقد جديد') }}</a>
            </div>
        </div>
    @endif
    @if (session('rental_print'))
        <script>addEventListener('load', () => window.open(@js(session('rental_print')), '_blank'));</script>
    @endif

    @if ($q !== '' && ! $c)
        <div class="card mb-4">
            <div class="mb-2 flex items-center justify-between gap-2"><h2 class="font-bold">{{ __('نتائج البحث') }}</h2><a href="{{ route('rentals.pos', ['register' => $register->id]) }}" class="text-sm text-slate-500 hover:underline">{{ __('رجوع للسلة') }}</a></div>
            @forelse ($found as $f)
                <a href="{{ route('rentals.pos', ['register' => $register->id, 'q' => $f->number]) }}" class="flex items-center justify-between gap-3 border-t border-slate-100 py-2 text-sm first:border-0 hover:bg-slate-50 dark:border-slate-800 dark:hover:bg-slate-800/50">
                    <span class="min-w-0"><b dir="ltr">{{ $f->number }}</b> · {{ $f->party?->name }}</span><span class="badge {{ $f->badgeClass() }}">{{ __($st[$f->state()]) }}</span></a>
            @empty
                <p class="text-sm text-slate-500">{{ __('لا يوجد عقد قائم بهذا الرقم في فرع الصندوق.') }}</p>
            @endforelse
        </div>
    @endif

    @if ($c)
        {{-- عقد قائم: ملخصه وإجراءاته على الصندوق نفسه --}}
        @php $state = $c->state(); $lateNow = round(array_sum($late), 2); @endphp
        <div class="card mb-4 !p-0 overflow-hidden" data-contract="{{ $c->number }}">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2"><b class="text-lg">{{ __('عقد :number', ['number' => $c->number]) }}</b><span class="badge {{ $c->badgeClass() }}">{{ __($st[$state]) }}</span></div>
                    <div class="mt-1 text-sm text-slate-500">{{ $c->party->name }}@if ($c->party->phone) · <bdi dir="ltr">{{ $c->party->phone }}</bdi>@endif · <bdi dir="ltr">{{ $dt($c->starts_at) }} → {{ $dt($c->ends_at) }}</bdi></div>
                </div>
                <div class="flex flex-wrap gap-2">
                    @if (in_array($c->status, ['reserved', 'active'], true))
                        <button type="button" class="btn btn-ghost" onclick="rentDialog('dlg-extend', @js(__('تمديد العقد')))">{{ __('تمديد') }}</button>
                    @endif
                    @if ($c->status === 'reserved')
                        <button type="button" class="btn btn-primary" onclick="rentDialog('dlg-pickup', @js(__('تسليم المعدات')))">{{ __('تسليم المعدات') }}</button>
                    @elseif ($c->status === 'active')
                        <button type="button" class="btn btn-primary" onclick="rentDialog('dlg-return', @js(__('إرجاع المعدات')))">{{ __('إرجاع المعدات') }}</button>
                    @endif
                    <a href="{{ route('rentals.print', $c) }}" target="_blank" class="btn btn-ghost">{{ __('طباعة العقد') }}</a>
                    <a href="{{ route('rentals.show', $c) }}" class="btn btn-ghost">{{ __('فتح') }}</a>
                </div>
            </div>
            <div class="grid gap-4 p-5 text-sm lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                    @foreach ($c->lines as $l)
                        <li class="flex items-center justify-between gap-3 py-2"><span class="min-w-0">{{ $l->label() }} × {{ $l->quantity }}<span class="block text-xs text-slate-500">{{ $l->periodText() }}</span></span><span class="tabular-nums">{{ number_format((float) $l->amount, 2) }}</span></li>
                    @endforeach
                </ul>
                <dl class="grid grid-cols-[minmax(0,1fr)_auto] gap-y-1.5 tabular-nums">
                    <dt>{{ __('الإيجار') }}</dt><dd>{{ number_format((float) $c->rent_total - (float) $c->discount, 2) }}</dd>
                    @if ($lateNow > 0)<dt class="text-rose-600">{{ __('تأخير حتى الآن') }}</dt><dd class="text-rose-600">{{ number_format($lateNow, 2) }}</dd>@endif
                    <dt>{{ __('العربون المدفوع') }}</dt><dd>{{ number_format((float) $c->down_payment, 2) }}</dd>
                    <dt>{{ __('التأمين المطلوب') }}</dt><dd>{{ number_format((float) $c->security_amount, 2) }}</dd>
                    <dt class="font-semibold">{{ __('التأمين لدينا') }}</dt><dd class="font-semibold">{{ number_format($c->securityHeld(), 2) }}</dd>
                </dl>
            </div>
        </div>
        @include('rentals._dialogs', ['pos' => $register->id])
    @else
    <div class="grid gap-4 max-lg:pb-24 lg:grid-cols-[minmax(0,1fr)_22rem] 2xl:grid-cols-[minmax(0,1fr)_26rem]" id="rpos">
        {{-- المعدات: بحث وباركود (الرقم التسلسلي يضيف القطعة نفسها) وتصنيفات، والتوفر للفترة المختارة --}}
        <div class="card min-w-0">
            <div class="mb-3 flex gap-2">
                <input id="rpSearch" class="input" type="search" placeholder="{{ __('ابحث بالاسم أو امسح الرقم التسلسلي') }}" aria-label="{{ __('بحث في المعدات') }}" autocomplete="off" dir="auto">
            </div>
            @if ($cats->count() > 1)
                <div class="mb-3 flex gap-2 overflow-x-auto pb-1" role="tablist" id="rpCats">
                    <button type="button" role="tab" data-cat="" class="tile-cat tile-cat-on" aria-selected="true">{{ __('الكل') }}</button>
                    @foreach ($cats as $cat)<button type="button" role="tab" data-cat="{{ $cat }}" class="tile-cat" aria-selected="false">{{ $cat }}</button>@endforeach
                </div>
            @endif
            <p class="mb-2 text-xs text-slate-500" id="rpAvailNote" aria-live="polite"></p>
            <div id="rpTiles" class="grid grid-cols-2 gap-2 sm:grid-cols-3 xl:grid-cols-4"></div>
            @if (! count($items))
                <div class="py-10 text-center text-sm text-slate-500">{{ __('لا توجد معدات للإيجار بعد.') }} @if (auth()->user()->can('stock') || auth()->user()->can('settings'))<a href="{{ route('rentals.items') }}" class="underline">{{ __('أضف المعدات وأسعارها') }}</a>@endif</div>
            @endif
        </div>

        {{-- سلة العقد --}}
        <form method="POST" action="{{ route('rentals.pos.checkout', $register) }}" id="rpForm" class="card space-y-4 lg:sticky lg:top-[calc(var(--stick,0px)+1rem)] lg:self-start">
            @csrf
            <div class="flex items-center justify-between"><h2 class="font-bold">{{ __('سلة العقد') }}</h2><button type="button" class="text-sm text-slate-500 hover:underline" id="rpClear">{{ __('تفريغ') }}</button></div>
            <div><label class="label" for="rp-party">{{ __('العميل') }}</label>
                <select id="rp-party" name="party_id" class="input" required data-picker="customer"><option value="">{{ __('اختر العميل') }}</option>@foreach ($parties as $p)<option value="{{ $p->id }}" @selected(old('party_id') == $p->id)>{{ $p->name }}{{ $p->phone ? ' · '.$p->phone : '' }}</option>@endforeach</select></div>
            <div>
                <div class="grid grid-cols-2 gap-2">
                    <div><label class="label" for="rp-from">{{ __('من') }}</label><input id="rp-from" name="starts_at" type="datetime-local" class="input" dir="ltr" required value="{{ old('starts_at', $start->format('Y-m-d\TH:i')) }}"></div>
                    <div><label class="label" for="rp-to">{{ __('إلى') }}</label><input id="rp-to" name="ends_at" type="datetime-local" class="input" dir="ltr" required value="{{ old('ends_at', $start->copy()->addDay()->format('Y-m-d\TH:i')) }}"></div>
                </div>
                <div class="mt-2 grid grid-cols-4 gap-1.5" id="rpQuick">
                    @foreach (['ساعة واحدة' => 1, 'يوم واحد' => 24, 'أسبوع واحد' => 168, 'شهر واحد' => 720] as $lab => $h)
                        <button type="button" class="btn btn-ghost !px-1 !py-1.5 whitespace-nowrap text-xs sm:text-sm" data-hours="{{ $h }}">{{ __($lab) }}</button>
                    @endforeach
                </div>
                <p class="mt-1 text-xs text-slate-500" id="rpSpan"></p>
            </div>

            <div>
                <div class="mb-1 text-sm font-semibold">{{ __('المعدات') }}</div>
                <ul id="rpLines" class="divide-y divide-slate-100 dark:divide-slate-800"></ul>
                <p id="rpEmpty" class="rounded-xl border border-dashed border-slate-300 p-4 text-center text-sm text-slate-500 dark:border-slate-700">{{ __('اختر المعدات من القائمة.') }}</p>
            </div>

            <div class="space-y-2">
                <div class="grid grid-cols-2 gap-1.5" role="radiogroup" aria-label="{{ __('التسليم') }}">
                    @foreach (\App\Models\RentalContract::FULFILMENT as $k => $lab)
                        <label class="chip cursor-pointer justify-center"><input type="radio" name="fulfilment" value="{{ $k }}" class="sr-only" @checked(old('fulfilment', 'pickup') === $k)>{{ __($lab) }}</label>
                    @endforeach
                </div>
                <div id="rpDelivery" class="grid grid-cols-[minmax(0,1fr)_6rem] gap-2" hidden>
                    <input name="delivery_address" class="input" maxlength="500" placeholder="{{ __('موقع التوصيل') }}" aria-label="{{ __('موقع التوصيل') }}" value="{{ old('delivery_address') }}" disabled>
                    <input name="delivery_fee" type="number" min="0" step="0.01" class="input tabular-nums" dir="ltr" placeholder="{{ __('الرسوم') }}" aria-label="{{ __('رسوم التوصيل') }}" value="{{ old('delivery_fee') }}" disabled>
                </div>
            </div>
            <div class="grid grid-cols-2 gap-2">
                <div><label class="label" for="rp-disc">{{ __('الخصم') }}</label><input id="rp-disc" name="discount" type="number" min="0" step="0.01" class="input tabular-nums" dir="ltr" value="{{ old('discount') }}" placeholder="0.00"></div>
                <div><label class="label" for="rp-sec">{{ __('التأمين') }}</label><input id="rp-sec" name="security_amount" type="number" min="0" step="0.01" class="input tabular-nums" dir="ltr" value="{{ old('security_amount') }}" placeholder="0.00"></div>
            </div>
            <details class="text-sm"><summary class="cursor-pointer text-slate-500">{{ __('ملاحظات العقد') }}</summary><textarea name="notes" rows="2" maxlength="2000" class="input mt-2">{{ old('notes') }}</textarea></details>

            <dl class="grid grid-cols-[minmax(0,1fr)_auto] gap-y-1 rounded-xl bg-slate-50 p-3 text-sm tabular-nums dark:bg-slate-800/60">
                <dt>{{ __('الإيجار') }}</dt><dd id="rpRent">0.00</dd>
                <dt>{{ __('الخصم') }}</dt><dd id="rpDisc">0.00</dd>
                <dt>{{ __('التوصيل') }}</dt><dd id="rpDel">0.00</dd>
                <dt class="text-base font-bold">{{ __('الإجمالي') }}</dt><dd class="text-base font-bold" id="rpTotal">0.00</dd>
                <dt class="text-slate-500">{{ __('التأمين المسترد') }}</dt><dd class="text-slate-500" id="rpSec">0.00</dd>
            </dl>
            <div id="rpHidden"></div>
            <button type="button" class="btn btn-primary w-full py-3 text-base" id="rpPay" disabled>{{ __('تحصيل') }} <span id="rpPayAmt" class="tabular-nums"></span></button>

            {{-- التحصيل: العربون والتأمين بطرق الدفع نفسها في نقطة البيع --}}
            <dialog id="rpDlg" class="m-auto w-full max-w-md rounded-2xl bg-white p-5 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="rpDlgTitle">
                <div class="space-y-4">
                    <div class="flex items-center justify-between"><h3 id="rpDlgTitle" class="text-lg font-bold">{{ __('تحصيل وإصدار العقد') }}</h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
                    <div><label class="label" for="rp-down">{{ __('العربون (من الإيجار)') }}</label>
                        <input id="rp-down" name="down_amount" type="number" min="0" step="0.01" class="input text-center text-xl font-bold tabular-nums" dir="ltr">
                        <div class="mt-1 flex gap-1.5 text-xs"><button type="button" class="chip" data-down="all">{{ __('الإيجار كاملًا') }}</button><button type="button" class="chip" data-down="half">50%</button><button type="button" class="chip" data-down="0">{{ __('بلا عربون') }}</button></div></div>
                    <label class="flex items-start gap-2 rounded-xl border border-slate-200 p-3 text-sm dark:border-slate-700"><input type="checkbox" name="pickup_now" value="1" id="rp-pickup" class="mt-0.5">
                        <span>{{ __('تسليم المعدات الآن') }}<span class="block text-xs text-slate-500" id="rpPickupNote"></span></span></label>
                    <div>
                        <div class="label">{{ __('طريقة الدفع') }}</div>
                        <div class="grid grid-cols-3 gap-1.5" role="radiogroup">
                            @foreach (\App\Models\CashMovement::METHODS as $k => $lab)
                                @continue($k === 'card' && $terminals->isEmpty())
                                <label class="chip cursor-pointer justify-center !py-2"><input type="radio" name="method" value="{{ $k }}" class="sr-only" @checked($k === 'cash')>{{ __($lab) }}</label>
                            @endforeach
                        </div>
                    </div>
                    <div data-rp-for="card"><label class="label" for="rp-tid">{{ __('جهاز الشبكة') }}</label>
                        <select id="rp-tid" name="payment_terminal_id" class="input">@foreach ($terminals as $t)<option value="{{ $t->id }}">{{ $t->name }} · TID {{ $t->terminal_id }}</option>@endforeach</select></div>
                    <div data-rp-for="transfer"><label class="label" for="rp-acc">{{ __('الحساب') }}</label>
                        <select id="rp-acc" name="financial_account_id" class="input">@foreach ($accounts as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select></div>
                    <div data-rp-for="card transfer"><label class="label" for="rp-ref">{{ __('رقم العملية / التحويل') }}</label><input id="rp-ref" name="reference" class="input" dir="auto" maxlength="100"></div>
                    <div class="flex items-center justify-between rounded-xl bg-slate-50 p-3 dark:bg-slate-800/60"><span class="text-sm">{{ __('يُحصَّل الآن') }}</span><b class="text-2xl tabular-nums" id="rpNow">0.00</b></div>
                    <div class="flex gap-2">
                        <button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">{{ __('رجوع') }}</button>
                        <button class="btn btn-primary flex-1 py-3 text-base" id="rpSubmit">{{ __('تحصيل وإصدار العقد') }}</button>
                    </div>
                </div>
            </dialog>
        </form>
    </div>
    {{-- الجوال: شريط سفلي بالإجمالي ينقل إلى السلة --}}
    <a href="#rpForm" class="fixed inset-x-3 bottom-3 z-30 flex items-center justify-between rounded-2xl bg-slate-900 px-4 py-3 text-white shadow-lg lg:hidden dark:bg-white dark:text-slate-900" id="rpBar">
        <span>{{ __('سلة العقد') }} <span id="rpBarCount" class="tabular-nums"></span></span><b class="tabular-nums" id="rpBarTotal">0.00</b></a>

    <script>
        (() => {
            const ITEMS = @js($items), REG = {{ $register->id }}, KEY = 'rentalCart:' + REG, HOURS = {hour: 1, day: 24, week: 168, month: 720};
            const PERIODS = {auto: __('أوفر سعر'), hour: __('بالساعة'), day: __('باليوم'), week: __('بالأسبوع'), month: __('بالشهر')};
            const $ = (id) => document.getElementById(id), form = $('rpForm');
            const money = (n) => (Math.round((+n || 0) * 100) / 100).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
            const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
            const byId = Object.fromEntries(ITEMS.map((i) => [i.id, i]));
            let cart = [], avail = {}, hours = 0, cat = '', term = '';
            @if ($done) sessionStorage.removeItem(KEY); @endif
            try { cart = (JSON.parse(sessionStorage.getItem(KEY) || '[]') || []).filter((l) => byId[l.id]); } catch { cart = []; }

            // سعر السطر للقطعة: «أوفر سعر» من الخادم، والمدة المحددة = عدد الوحدات مقربًا لأعلى × سعرها
            const unitRent = (l) => {
                const it = byId[l.id];
                if (l.period === 'auto' || !it.rates[l.period]) return avail[l.id]?.amount ?? null;
                return Math.ceil(hours / HOURS[l.period]) * it.rates[l.period];
            };
            const free = (id) => avail[id]?.available ?? byId[id].fleet;
            const inCart = (id) => cart.filter((l) => l.id === id).reduce((s, l) => s + (+l.qty || 1), 0);

            function renderTiles() {
                const t = term.trim().toLowerCase();
                $('rpTiles').innerHTML = ITEMS.filter((i) => (!cat || i.cat === cat) && (!t || i.name.toLowerCase().includes(t) || i.units.some((u) => u.serial.toLowerCase().includes(t)))).map((i) => {
                    const left = free(i.id) - inCart(i.id), price = avail[i.id]?.amount;
                    return `<button type="button" class="tile${left > 0 ? '' : ' opacity-50'}" data-add="${i.id}" ${left > 0 ? '' : 'aria-disabled="true"'}>
                        <span class="tile-name">${esc(i.name)}</span>
                        <span class="tile-meta"><span class="${left > 0 ? '' : 'text-rose-600'}">${left > 0 ? __('متاح :n').replace(':n', left) : __('غير متاح')}</span><b>${price != null ? money(price) : '—'}</b></span>
                        ${avail[i.id]?.breakdown ? `<span class="truncate text-xs text-slate-500">${esc(avail[i.id].breakdown)}</span>` : ''}</button>`;
                }).join('');
            }

            function render() {
                sessionStorage.setItem(KEY, JSON.stringify(cart));
                $('rpEmpty').hidden = cart.length > 0;
                $('rpLines').innerHTML = cart.map((l, i) => {
                    const it = byId[l.id], ur = unitRent(l), qty = it.serial ? 1 : (+l.qty || 1);
                    const periods = ['auto', ...Object.keys(it.rates)].map((p) => `<option value="${p}" ${l.period === p ? 'selected' : ''}>${PERIODS[p]}</option>`).join('');
                    const units = it.serial ? `<select class="input !h-8 !py-0 text-xs" data-f="unit" data-i="${i}" aria-label="${__('القطعة')}"><option value="">${__('أول قطعة متاحة')}</option>${it.units.filter((u) => !avail[it.id] || avail[it.id].units.includes(u.id)).map((u) => `<option value="${u.id}" ${+l.unit === u.id ? 'selected' : ''}>${esc(u.serial)}</option>`).join('')}</select>` : '';
                    return `<li class="space-y-1.5 py-2.5">
                        <div class="flex items-start justify-between gap-2"><b class="min-w-0 text-sm">${esc(it.name)}</b><button type="button" class="text-slate-400 hover:text-rose-600" data-del="${i}" aria-label="${__('حذف')}">✕</button></div>
                        <div class="grid grid-cols-[auto_minmax(0,1fr)] items-center gap-2">
                            ${it.serial ? '<span></span>' : `<div class="flex items-center rounded-lg border border-slate-200 dark:border-slate-700"><button type="button" class="px-2.5 py-1" data-step="-1" data-i="${i}" aria-label="−">−</button><span class="min-w-8 text-center tabular-nums">${qty}</span><button type="button" class="px-2.5 py-1" data-step="1" data-i="${i}" aria-label="+">+</button></div>`}
                            <select class="input !h-8 !py-0 text-xs" data-f="period" data-i="${i}" aria-label="${__('التسعير')}">${periods}</select>
                        </div>
                        ${units}
                        <div class="flex justify-between gap-2 text-xs text-slate-500 tabular-nums"><span class="flex flex-wrap gap-x-2"><bdi dir="ltr">${ur != null ? money(ur) + ' × ' + qty : '—'}</bdi>${it.deposit ? `<span>${__('تأمين')} <bdi dir="ltr">${money(it.deposit * qty)}</bdi></span>` : ''}</span><b class="text-sm text-slate-900 dark:text-white">${ur != null ? money(ur * qty) : '—'}</b></div>
                    </li>`;
                }).join('');
                totals();
                renderTiles();
            }

            function totals() {
                const rent = cart.reduce((s, l) => s + (unitRent(l) ?? 0) * (byId[l.id].serial ? 1 : (+l.qty || 1)), 0);
                const disc = Math.min(rent, +$('rp-disc').value || 0), del = delivery() ? +form.delivery_fee.value || 0 : 0;
                const depo = cart.reduce((s, l) => s + byId[l.id].deposit * (byId[l.id].serial ? 1 : (+l.qty || 1)), 0);
                $('rp-sec').placeholder = money(depo);
                const sec = $('rp-sec').value === '' ? depo : +$('rp-sec').value || 0, total = rent - disc + del;
                $('rpRent').textContent = money(rent); $('rpDisc').textContent = disc ? '−' + money(disc) : money(0); $('rpDel').textContent = money(del);
                $('rpTotal').textContent = $('rpBarTotal').textContent = $('rpPayAmt').textContent = money(total);
                $('rpSec').textContent = money(sec);
                $('rpBarCount').textContent = cart.length ? '(' + cart.length + ')' : '';
                $('rpPay').disabled = !cart.length || !hours;
                form.dataset.total = rent - disc; form.dataset.sec = sec;
                return {rent, disc, del, sec, total};
            }
            const delivery = () => form.querySelector('[name=fulfilment]:checked')?.value === 'delivery';

            // التوفر والأسعار للفترة كلها بطلب واحد
            let seq = 0;
            async function refresh() {
                const from = $('rp-from').value, to = $('rp-to').value, my = ++seq;
                if (!from || !to) return;
                const res = await fetch(@js(route('rentals.pos.availability')) + '?' + new URLSearchParams({from, to}), {headers: {Accept: 'application/json'}});
                const j = await res.json().catch(() => ({}));
                if (my !== seq) return;
                if (!res.ok) { hours = 0; avail = {}; $('rpSpan').textContent = j.error || __('تحقق من الفترة.'); $('rpSpan').classList.add('text-rose-600'); render(); return; }
                hours = j.hours; avail = j.items; $('rpSpan').classList.remove('text-rose-600');
                $('rpSpan').textContent = __('المدة :n ساعة').replace(':n', hours);
                $('rpAvailNote').textContent = __('التوفر والأسعار للفترة المختارة.');
                render();
            }
            const pad = (n) => String(n).padStart(2, '0');
            const local = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
            $('rpQuick').addEventListener('click', (e) => {
                const b = e.target.closest('[data-hours]'); if (!b) return;
                const f = new Date($('rp-from').value || Date.now());
                $('rp-to').value = local(new Date(f.getTime() + +b.dataset.hours * 3600e3)); refresh();
            });
            ['rp-from', 'rp-to'].forEach((id) => $(id).addEventListener('change', refresh));

            function add(id, unit = null) {
                const it = byId[id]; if (!it) return;
                if (free(id) - inCart(id) <= 0) return toast(__('لا توجد قطعة متاحة من «:name» في هذه الفترة.').replace(':name', it.name), 'warning');
                const same = !it.serial && cart.find((l) => l.id === id && l.period === 'auto');
                same ? same.qty = (+same.qty || 1) + 1 : cart.push({id, qty: 1, period: 'auto', unit});
                render();
            }
            $('rpTiles').addEventListener('click', (e) => { const b = e.target.closest('[data-add]'); if (b) add(+b.dataset.add); });
            $('rpCats')?.addEventListener('click', (e) => {
                const b = e.target.closest('[data-cat]'); if (!b) return;
                cat = b.dataset.cat; $('rpCats').querySelectorAll('[data-cat]').forEach((x) => { x.classList.toggle('tile-cat-on', x === b); x.setAttribute('aria-selected', x === b); });
                renderTiles();
            });
            // البحث، و Enter = الباركود: رقم تسلسلي مطابق يضيف القطعة نفسها، أو نتيجة واحدة تُضاف
            $('rpSearch').addEventListener('input', (e) => { term = e.target.value; renderTiles(); });
            $('rpSearch').addEventListener('keydown', (e) => {
                if (e.key !== 'Enter') return; e.preventDefault();
                const v = term.trim().toLowerCase(); if (!v) return;
                const hit = ITEMS.find((i) => i.units.some((u) => u.serial.toLowerCase() === v));
                if (hit) { const u = hit.units.find((x) => x.serial.toLowerCase() === v); cart.some((l) => +l.unit === u.id) || add(hit.id, u.id); }
                else { const list = ITEMS.filter((i) => i.name.toLowerCase().includes(v)); if (list.length === 1) add(list[0].id); else return; }
                e.target.value = term = ''; renderTiles();
            });
            $('rpLines').addEventListener('click', (e) => {
                const d = e.target.closest('[data-del]'), s = e.target.closest('[data-step]');
                if (d) { cart.splice(+d.dataset.del, 1); render(); }
                if (s) { const l = cart[+s.dataset.i]; const next = (+l.qty || 1) + +s.dataset.step;
                    if (+s.dataset.step > 0 && free(l.id) - inCart(l.id) <= 0) return toast(__('لا توجد قطعة متاحة من «:name» في هذه الفترة.').replace(':name', byId[l.id].name), 'warning');
                    next < 1 ? cart.splice(+s.dataset.i, 1) : l.qty = next; render(); }
            });
            $('rpLines').addEventListener('change', (e) => { const f = e.target.dataset.f; if (!f) return; cart[+e.target.dataset.i][f] = e.target.value; render(); });
            $('rpClear').addEventListener('click', () => { cart = []; render(); });
            form.addEventListener('input', (e) => { if (['discount', 'security_amount', 'delivery_fee'].includes(e.target.name)) totals(); });
            const syncDelivery = () => { $('rpDelivery').hidden = !delivery(); $('rpDelivery').querySelectorAll('input').forEach((i) => { i.disabled = !delivery(); i.required = delivery() && i.name === 'delivery_address'; }); totals(); };
            form.querySelectorAll('[name=fulfilment]').forEach((r) => r.addEventListener('change', syncDelivery));

            // نافذة التحصيل
            const dlg = $('rpDlg'), down = $('rp-down'), pick = $('rp-pickup');
            const method = () => form.querySelector('[name=method]:checked')?.value || 'cash';
            const syncPay = () => {
                const now = (+down.value || 0) + (pick.checked ? +form.dataset.sec || 0 : 0);
                $('rpNow').textContent = money(now);
                $('rpPickupNote').textContent = (+form.dataset.sec || 0) > 0 ? __('ويُحصَّل التأمين :amount كاملًا.').replace(':amount', money(form.dataset.sec)) : __('لا تأمين على هذا العقد.');
                dlg.querySelectorAll('[data-rp-for]').forEach((el) => { const on = now > 0 && el.dataset.rpFor.split(' ').includes(method()); el.hidden = !on; el.querySelectorAll('select, input').forEach((i) => { i.disabled = !on; i.required = on && (i.name !== 'reference' || method() === 'transfer'); }); });
                dlg.querySelectorAll('[name=method]').forEach((i) => i.disabled = now <= 0);
            };
            $('rpPay').addEventListener('click', () => {
                const t = totals();
                if (!form.party_id.value) { toast(__('اختر العميل.'), 'warning'); return; }
                if (cart.some((l) => unitRent(l) == null)) { toast(__('تحقق من المعدات.'), 'warning'); return; }
                if (delivery() && !form.delivery_address.value.trim()) { toast(__('اكتب موقع التوصيل.'), 'warning'); form.delivery_address.focus(); return; }
                if (down.value === '') down.value = (t.total).toFixed(2);
                pick.checked = new Date($('rp-from').value).getTime() - Date.now() < 3600e3; // الإيجار يبدأ الآن: يُسلَّم في الحال
                syncPay(); dlg.showModal();
            });
            dlg.addEventListener('click', (e) => { const b = e.target.closest('[data-down]'); if (!b) return; const t = totals().total; down.value = (b.dataset.down === 'all' ? t : b.dataset.down === 'half' ? t / 2 : 0).toFixed(2); syncPay(); });
            dlg.addEventListener('input', syncPay); dlg.addEventListener('change', syncPay);
            form.addEventListener('submit', (e) => {
                if (!dlg.open) { e.preventDefault(); return; }
                $('rpHidden').innerHTML = cart.map((l, i) => `<input type="hidden" name="lines[${i}][item_id]" value="${l.id}"><input type="hidden" name="lines[${i}][quantity]" value="${byId[l.id].serial ? 1 : (+l.qty || 1)}"><input type="hidden" name="lines[${i}][period]" value="${esc(l.period)}">${l.unit ? `<input type="hidden" name="lines[${i}][unit_id]" value="${+l.unit}">` : ''}`).join('');
                $('rpSubmit').disabled = true;
            });
            // شريط الجوال يختفي والسلة ظاهرة
            new IntersectionObserver(([e]) => { $('rpBar').hidden = e.isIntersecting; }).observe(form);
            syncDelivery(); render(); refresh();
        })();
    </script>
    @endif
</x-layouts.app>
