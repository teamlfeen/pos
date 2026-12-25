@php
    use App\Models\RestaurantOrder;
    use App\Http\Controllers\MenuOrderController;
    $f = fn ($v) => number_format((float) $v, 2);
    $tz = config('app.display_timezone');
    $shopless = $branches->contains(fn ($b) => ! $b->hasChannel('shop'));
    $banks = $shopless ? MenuOrderController::banks(auth()->user()->establishment_id) : collect();
    $pos = \App\Platform\PosControls::sellsPos(auth()->user()->establishment);
    // حالة الطلب المغلق (TAS-3930): المرتجع كاملًا والمرفوض لا يظهران «مكتملين»
    $states = ['returned' => ['bad', __('مرتجع بالكامل')], 'rejected' => ['warn', __('مرفوض — بانتظار المرتجع')], 'partial' => ['warn', __('مكتمل — مرتجع جزئيًا')], 'paid' => ['good', __('مكتمل')], 'cancelled' => ['', __('ملغى')]];
@endphp
<x-layouts.app :title="__('الطلبات')" :subtitle="__('طلبات المنيو والهاتف والطاولات: اقبل طلب المنيو ليصل المطبخ، وتابع المفتوح حتى تسليمه وتحصيله.')">
    <x-slot:actions>
        <button type="button" class="btn btn-primary" onclick="openForm('menu-order')" data-menu-new>+ {{ __('طلب جديد') }}</button>
        @can('kitchen')<a href="{{ route('kitchen.index') }}" class="btn btn-ghost">{{ __('شاشة المطبخ') }}</a>@endcan
        @can('settings')<a href="{{ route('menu-settings.index') }}" class="btn btn-ghost">{{ __('إعدادات المنيو') }}</a>@endcan
    </x-slot:actions>

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat :label="__('بانتظار القبول')" :value="$counts['pending'] ?? 0" :tone="($counts['pending'] ?? 0) ? 'warn' : null" :hint="__('من المنيو الإلكتروني')" />
        <x-stat :label="__('الطلبات المفتوحة')" :value="$counts['open'] ?? 0" :hint="__('في المطبخ أو بانتظار التسليم')" />
        <x-stat :label="__('طلبات اليوم')" :value="$today['count']" />
        <x-stat :label="__('مبيعات اليوم من الطلبات')" :value="$today['sales']" money />
    </div>

    <form method="GET" class="card mb-4 flex flex-wrap items-end gap-3 !p-3">
        <div class="min-w-64 flex-1"><label class="label !text-xs" for="mo-q">{{ __('رقم الطلب أو الجوال') }}</label><input id="mo-q" name="q" value="{{ request('q') }}" class="input" autocomplete="off"></div>
        <div><label class="label !text-xs" for="mo-service">{{ __('نوع الطلب') }}</label><select id="mo-service" name="service" class="input !w-44"><option value="">{{ __('الكل') }}</option>@foreach (RestaurantOrder::SERVICES as $k => $l)<option value="{{ $k }}" @selected($service === $k)>{{ __($l) }}</option>@endforeach</select></div>
        <input type="hidden" name="tab" value="{{ $tab }}">
        <button class="btn btn-primary">{{ __('بحث') }}</button>
    </form>

    <div class="mb-3 flex flex-wrap gap-1 border-b border-slate-200 dark:border-slate-800">
        @foreach (MenuOrderController::TABS as $k => $l)
            <a href="{{ request()->fullUrlWithQuery(['tab' => $k, 'page' => null]) }}" @class(['-mb-px border-b-2 px-3 py-2 text-sm', 'border-slate-900 font-semibold dark:border-white' => $tab === $k, 'border-transparent text-slate-500 hover:text-slate-900 dark:hover:text-white' => $tab !== $k])>
                {{ __($l) }} <span class="text-xs text-slate-400 tabular-nums">{{ $counts[$k] ?? 0 }}</span></a>
        @endforeach
    </div>

    @if ($tab === 'board')
        @include('menu-orders.board')
    @else
    <div class="card overflow-x-auto">
        @if ($tab === 'pending')
            <table class="table">
                <thead><tr><th>{{ __('الطلب') }}</th><th>{{ __('النوع') }}</th><th>{{ __('العميل') }}</th><th>{{ __('الأصناف') }}</th><th class="text-end">{{ __('الإجمالي') }}</th><th></th></tr></thead>
                <tbody>
                @forelse ($requests as $r)
                    <tr data-menu-request>
                        <td class="whitespace-nowrap text-sm">{{ $r->created_at->timezone($tz)->format('H:i') }}<div class="text-xs text-slate-500">{{ $r->created_at->locale(app()->getLocale())->diffForHumans(short: true) }}@if ($branches->count() > 1) · {{ $r->branch?->name }}@endif</div></td>
                        <td class="text-sm">{{ $r->service ? __(\App\Services\MenuOrdering::requestLabel($r)) : __('محلي') }}@if ($r->diningTable)<div class="text-xs text-slate-500">{{ $r->diningTable->name }}</div>@endif @if ($r->paid_at)<span class="badge badge-good">{{ __('مدفوع') }}</span>@endif</td>
                        <td class="text-sm">{{ $r->contact['name'] ?? '—' }}@if ($r->contact['phone'] ?? null)<div class="text-xs text-slate-500" dir="ltr" style="text-align:right">{{ $r->contact['phone'] }}</div>@endif</td>
                        <td class="max-w-72 text-sm">{{ collect($r->items)->take(3)->map(fn ($i) => (float) $i['quantity'].' × '.($i['name'] ?? ''))->implode('، ') }}@if (count($r->items ?? []) > 3)<span class="text-slate-500"> +{{ count($r->items) - 3 }}</span>@endif</td>
                        <td class="text-end font-bold tabular-nums">{{ $f($r->total) }}</td>
                        <td class="whitespace-nowrap text-end">
                            <form method="POST" action="{{ route('menu-orders.requests', [$r, 'accept']) }}" class="inline">@csrf<button class="btn btn-primary !py-1 text-sm">{{ __('قبول') }}</button></form>
                            <form method="POST" action="{{ route('menu-orders.requests', [$r, 'reject']) }}" class="inline" onsubmit="return confirm(@js(__('رفض هذا الطلب؟')))">@csrf<button class="btn btn-ghost !py-1 text-sm text-rose-600">{{ __('رفض') }}</button></form>
                        </td>
                    </tr>
                @empty
                    <x-empty-row cols="6">{{ __('لا توجد طلبات بانتظار القبول') }}</x-empty-row>
                @endforelse
                </tbody>
            </table>
        @else
            <table class="table">
                <thead><tr><th>{{ __('الطلب') }}</th><th>{{ __('النوع') }}</th><th>{{ __('العميل') }}</th><th>{{ __('الأصناف') }}</th><th class="text-end">{{ __('الإجمالي') }}</th><th>{{ __('الحالة') }}</th><th></th></tr></thead>
                <tbody>
                @forelse ($orders as $o)
                    @php $b = $branches->firstWhere('id', $o->branch_id); $contact = $o->contact(); @endphp
                    <tr data-menu-order="{{ $o->public_id }}">
                        <td class="whitespace-nowrap"><span class="font-semibold tabular-nums">#{{ $o->number }}</span>@if ($o->menuRequest || $o->online_order_id){{-- طلبه العميل من القناة، ومن قبِله ليس منشئه (TAS-3935) --}} <span class="badge" title="{{ $o->user ? __('طلبه العميل، وقبله :name', ['name' => $o->user->name]) : __('طلبه العميل، وقُبل تلقائيًا') }}">{{ $o->menuRequest ? __('المنيو') : __('المتجر الإلكتروني') }}</span>@elseif ($o->user) <span class="badge" title="{{ __('أدخله :name', ['name' => $o->user->name]) }}">{{ $o->user->name }}</span>@endif
                            <div class="text-xs text-slate-500 tabular-nums">{{ $o->created_at->timezone($tz)->format('Y-m-d H:i') }}@if ($branches->count() > 1) · {{ $b?->name }}@endif</div>
                            {{-- الحالة تحت الرقم على الجوال، فعمود الحالة خارج العرض --}}
                            @if ($o->status !== 'open')@php [$tone, $label] = $states[$st = $o->closedState()]; @endphp<div class="mt-1 sm:hidden"><span class="badge {{ $tone ? 'badge-'.$tone : '' }}">{{ $label }}</span></div>@endif</td>
                        <td class="text-sm">{{ $o->serviceLabel() }}@if ($o->place())<div class="text-xs text-slate-500">{{ $o->place() }}</div>@endif</td>
                        <td class="text-sm">{{ $contact['name'] ?? $o->party?->name ?? '—' }}@if ($contact['phone'] ?? $o->party?->phone)<div class="text-xs text-slate-500" dir="ltr" style="text-align:right">{{ $contact['phone'] ?? $o->party?->phone }}</div>@endif @if ($o->deliveryLine())<div class="max-w-56 truncate text-xs text-slate-500">{{ $o->deliveryLine() }}</div>@endif</td>
                        <td class="max-w-72 text-sm">{{ collect($o->items)->take(3)->map(fn ($i) => (float) $i['quantity'].' × '.($i['name'] ?? ''))->implode('، ') }}@if (count($o->items ?? []) > 3)<span class="text-slate-500"> +{{ count($o->items) - 3 }}</span>@endif</td>
                        <td class="text-end font-bold tabular-nums">{{ $f($o->total) }}</td>
                        <td class="whitespace-nowrap text-sm">
                            @if ($o->status === 'open')
                                <span class="badge {{ $o->held ? 'badge-warn' : '' }}">{{ $o->held ? ($o->release_at?->isFuture() ? __('مجدول') : __('بانتظار الدفع')) : ($o->awaitsDelivery() ? __('مدفوع — بانتظار التسليم') : __('في المطبخ')) }}</span>
                            @else
                                <span class="badge {{ $tone ? 'badge-'.$tone : '' }}" data-order-state="{{ $st }}">{{ $label }}</span>
                                @if ($o->invoice)<a href="{{ route('invoices.show', $o->invoice) }}" class="ms-1 text-xs text-slate-500 underline tabular-nums" dir="ltr">{{ $o->invoice->number }}</a>@endif
                            @endif
                        </td>
                        <td class="whitespace-nowrap text-end">
                            @if ($o->status === 'open')
                                @if ($o->awaitsDelivery())
                                    <form method="POST" action="{{ route('menu-orders.action', [$o, 'deliver']) }}" class="inline">@csrf<button class="btn btn-primary !py-1 text-sm">{{ __('تسليم') }}</button></form>
                                @elseif ($b && ! $b->hasChannel('shop'))
                                    <button type="button" class="btn btn-primary !py-1 text-sm" onclick="openForm('menu-collect', {}, @js(route('menu-orders.action', [$o, 'complete'])))" data-menu-collect>{{ __('تحصيل') }} · {{ $f($o->total) }}</button>
                                @elseif ($pos)
                                    <a href="{{ route('pos') }}" class="btn btn-ghost !py-1 text-sm">{{ __('التحصيل في نقطة البيع') }}</a>
                                @endif
                                <button type="button" class="btn btn-ghost !py-1 text-sm text-rose-600" onclick="openForm('menu-cancel', {}, @js(route('menu-orders.action', [$o, 'cancel'])))" data-menu-cancel>{{ __('إلغاء') }}</button>
                            @elseif ($st === 'rejected' && $o->invoice && auth()->user()->can('return'))
                                {{-- رفضه المطبخ وهو مدفوع: يُرد المبلغ بمرتجع كامل من فاتورته (TAS-3929) --}}
                                <a href="{{ route('invoices.show', [$o->invoice, 'return' => 1, 'all' => 1]) }}" class="btn btn-primary !py-1 text-sm" data-menu-return>{{ __('إصدار المرتجع') }}</a>
                            @elseif (in_array($st, ['paid', 'partial'], true) && $o->invoice && auth()->user()->can('return'))
                                {{-- استرجاع صنف أو بعض الأصناف أو كلها بإشعار دائن، كمرتجع نقطة البيع (TAS-3928) --}}
                                <a href="{{ route('invoices.show', [$o->invoice, 'return' => 1]) }}" class="btn btn-ghost !py-1 text-sm" data-menu-return>{{ __('مرتجع') }}</a>
                            @endif
                            <button type="button" class="btn btn-ghost !py-1 text-sm" data-history="{{ route('menu-orders.timeline', $o) }}">{{ __('السجل') }}</button>
                        </td>
                    </tr>
                @empty
                    <x-empty-row cols="7">{{ __('لا توجد طلبات في هذا التبويب') }}</x-empty-row>
                @endforelse
                </tbody>
            </table>
            <div class="mt-4">{{ $orders->links() }}</div>
        @endif
    </div>
    @endif

    @if ($shopless)
        {{-- التحصيل في فرع بلا محل: فاتورة على صندوق القناة، نقدًا في نقدية الفرع أو تحويلًا إلى حسابه البنكي --}}
        <x-form-dialog id="menu-collect" :label="__('تحصيل')" :title="__('تحصيل الطلب')" :action="route('menu-orders.index')" :submit="__('تحصيل وإصدار الفاتورة')">
            <div class="sm:col-span-2"><label class="label" for="mc-method">{{ __('طريقة الدفع') }}</label><select id="mc-method" name="method" class="input" onchange="this.form.querySelectorAll('[data-mc-transfer]').forEach(e => e.hidden = this.value !== 'transfer')"><option value="cash">{{ __('نقد') }}</option>@if ($banks->isNotEmpty())<option value="transfer">{{ __('تحويل بنكي') }}</option>@endif</select></div>
            <div data-mc-transfer hidden><label class="label" for="mc-acc">{{ __('الحساب البنكي') }}</label><select id="mc-acc" name="financial_account_id" class="input">@foreach ($banks as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select></div>
            <div data-mc-transfer hidden><label class="label" for="mc-ref">{{ __('رقم التحويل') }}</label><input id="mc-ref" name="reference" maxlength="60" dir="ltr" class="input"></div>
        </x-form-dialog>
    @endif

    <x-form-dialog id="menu-cancel" :label="__('إلغاء')" :title="__('إلغاء الطلب')" :action="route('menu-orders.index')" :submit="__('إلغاء الطلب')" :close="__('رجوع')">
        <p class="text-sm text-slate-600 sm:col-span-2 dark:text-slate-300">{{ __('تخرج تذاكره من المطبخ، ويُرد المبلغ إن كان مدفوعًا، ويُسجَّل السبب في سجل الطلب.') }}</p>
        <div class="sm:col-span-2"><label class="label" for="mx-reason">{{ __('سبب الإلغاء') }}</label>
            <input id="mx-reason" name="reason" class="input" maxlength="200" required list="mx-reasons">
            <datalist id="mx-reasons">@foreach (['نفد أحد الأصناف', 'طلب العميل الإلغاء', 'تأخر التحضير', 'طلب مكرر', 'خطأ في الطلب'] as $r)<option value="{{ __($r) }}">@endforeach</datalist></div>
    </x-form-dialog>

    {{-- سجل الطلب (TAS-3928) --}}
    <dialog id="mo-history" class="m-auto w-full max-w-lg rounded-2xl bg-white p-0 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="mo-history-title">
        <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-5 py-3 dark:border-slate-800">
            <h3 id="mo-history-title" class="text-lg font-bold">{{ __('سجل الطلب') }}</h3>
            <button type="button" class="grid size-8 place-items-center rounded-full text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button>
        </div>
        <ol id="mo-history-list" class="m-5 max-h-[65vh] space-y-3 overflow-y-auto border-s-2 border-slate-200 ps-4 dark:border-slate-700"></ol>
    </dialog>
    <script>
    (() => {
        const dlg = document.getElementById('mo-history'), list = document.getElementById('mo-history-list');
        const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
        const when = iso => new Date(iso).toLocaleString('en-GB', {year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hour12: false}).replace(',', ''); // «25/12/2026 13:30» كما في تذكرة المطبخ، فلا ينقلب ترتيبه على الجوال
        document.addEventListener('click', async e => {
            const b = e.target.closest('[data-history]'); if (!b) return;
            list.innerHTML = `<li class="text-sm text-slate-500">${__('جارٍ التحميل…')}</li>`; dlg.showModal();
            try {
                const r = await fetch(b.dataset.history, {headers: {Accept: 'application/json'}}); if (!r.ok) throw 0;
                const d = await r.json();
                document.getElementById('mo-history-title').textContent = `${__('سجل الطلب')} — ${d.title}`;
                list.innerHTML = d.rows.map(h => `<li class="relative text-sm"><span class="absolute -start-[1.4rem] top-1.5 size-2.5 rounded-full bg-slate-900 dark:bg-white"></span>
                    <div class="flex flex-wrap items-baseline justify-between gap-x-3"><b>${esc(h.title)}</b><span class="whitespace-nowrap text-xs tabular-nums text-slate-500" dir="ltr">${when(h.at)}</span></div>
                    ${h.by || h.note ? `<div class="text-xs text-slate-500">${esc(h.by || '')}${h.by && h.note ? ' — ' : ''}${esc(h.note || '')}</div>` : ''}</li>`).join('');
            } catch { list.innerHTML = `<li class="text-sm">${__('تعذّر تحميل السجل. أعد المحاولة.')}</li>`; }
        });
    })();
    </script>

    @include('menu-orders.new-dialog')
    @if (in_array($tab, ['pending', 'open'], true))<script>setTimeout(() => { if (!document.querySelector('dialog[open]')) location.reload(); }, 60000);</script>@endif
</x-layouts.app>
