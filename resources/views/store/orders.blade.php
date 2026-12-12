@extends('store.layout')
@php $f = fn ($v) => number_format((float) $v, 2); @endphp
@section('title', __('حسابي').' — '.$store->title())
@php $panelTitles = ['orders' => $tab === 'pending' ? __('بانتظار الدفع') : __('الطلبات'), 'addresses' => __('عناويني'), 'profile' => __('بياناتي')]; @endphp

@section('content')
    <x-store.account :store="$store" :customer="$customer" :active="$tab === 'pending' ? 'pending' : 'orders'" :title="$panelTitles['orders']" :has-digital="$hasDigital">
    <section id="addresses" class="hidden" data-panel>
        <div class="mb-3 flex items-center justify-between gap-3">
            <p class="text-sm text-slate-500">{{ __('عناوين التوصيل المحفوظة تظهر لك عند إتمام الطلب.') }}</p>
            <button type="button" class="btn btn-primary shrink-0 text-sm" data-addr-new>+ {{ __('إضافة عنوان') }}</button>
        </div>
        <div class="grid gap-3 sm:grid-cols-2" data-addr-list></div>
        <div class="card hidden py-10 text-center" data-addr-empty>
            <x-pin /><div class="mt-2 font-bold">{{ __('لا توجد عناوين محفوظة') }}</div>
            <p class="mt-1 text-sm text-slate-500">{{ __('أضف عنوانك مرة واحدة، واختره عند كل طلب.') }}</p>
        </div>
    </section>

    {{-- بياناتي: الاسم والبريد، والجوال ثابت لأنه هوية الدخول --}}
    <section id="profile" class="card hidden" data-panel>
        @php $acct = \App\Services\StoreCustomers::sandbox($store) ? null : \App\Services\CustomerAccounts::current(); @endphp
        <h2 class="font-bold">{{ __('بياناتي') }}</h2>
        @if ($acct)<p class="mt-1 text-xs text-slate-500">{{ __('بياناتك في حساب :brand الموحّد، وتتحدث في كل المتاجر.', ['brand' => \App\Services\CustomerAccounts::brand()]) }} <a class="underline" href="{{ \App\Services\CustomerAccounts::platformUrl('customer.account') }}">{{ __('حسابي في :brand', ['brand' => \App\Services\CustomerAccounts::brand()]) }}</a></p>@endif
        <form method="post" action="{{ \App\Support\StoreDomain::route('store.profile', $store->slug) }}" class="mt-4 grid gap-4 sm:grid-cols-3">@csrf
            <div><label class="label" for="pf-name">{{ __('الاسم') }}</label><input id="pf-name" name="name" class="input" required minlength="2" maxlength="120" value="{{ old('name', $customer->name) }}">@error('name')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror</div>
            <div><label class="label" for="pf-email">{{ __('البريد الإلكتروني') }} <span class="font-normal text-slate-400">({{ __('اختياري') }})</span></label><input id="pf-email" name="email" type="email" class="input" dir="ltr" maxlength="190" value="{{ old('email', $acct?->email ?? $customer->email) }}">@error('email')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror</div>
            <div><label class="label" for="pf-phone">{{ __('رقم الجوال') }}</label><input id="pf-phone" class="input bg-slate-50 dark:bg-slate-800" dir="ltr" value="{{ $customer->phone }}" disabled></div>
            <div class="sm:col-span-3"><button class="btn btn-primary">{{ __('حفظ البيانات') }}</button></div>
        </form>
        @include('partials.referral-share', ['party' => $customer, 'flat' => true, 'store' => $store])
    </section>

    <section id="orders" data-panel>
        {{-- تبويبات الحالة بعدّاداتها --}}
        @php
            $tabs = ['' => [__('الكل'), $counts->sum()], 'open' => [__('الجارية'), $counts->only(['preorder', 'new', 'accepted', 'ready', 'out_for_delivery'])->sum()], 'pending' => [__('بانتظار الدفع'), $counts['pending_payment'] ?? 0],
                'done' => [__('المكتملة'), $counts['completed'] ?? 0], 'cancelled' => [__('الملغاة'), $counts->only(['cancelled', 'unpaid'])->sum()]];
        @endphp
        <div class="mb-4 flex gap-2 overflow-x-auto [scrollbar-width:none]" role="tablist" data-order-tabs>
            @foreach ($tabs as $key => [$label, $n])
                <a href="{{ \App\Support\StoreDomain::route('store.orders', [$store->slug, ...($key !== '' ? ['status' => $key] : [])]) }}" role="tab" aria-selected="{{ $tab === $key ? 'true' : 'false' }}" data-order-tab="{{ $key ?: 'all' }}"
                   class="shrink-0 rounded-full border border-slate-200 px-3.5 py-1.5 text-sm text-slate-600 hover:border-slate-400 aria-selected:border-slate-900 aria-selected:bg-slate-900 aria-selected:text-white dark:border-slate-700 dark:text-slate-300 dark:aria-selected:border-white dark:aria-selected:bg-white dark:aria-selected:text-slate-900">{{ $label }} <span class="tabular-nums opacity-70">{{ $n }}</span></a>
            @endforeach
        </div>

        @if ($orders->isEmpty())
            <div class="card py-14 text-center" data-orders-empty>
                <span class="mx-auto grid h-24 w-24 place-items-center rounded-full bg-slate-100 text-slate-400 dark:bg-slate-800"><svg class="h-11 w-11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round" aria-hidden="true"><path d="M21 8 12 3 3 8v8l9 5 9-5V8z"/><path d="m3 8 9 5 9-5M12 13v8"/></svg></span>
                <div class="mt-4 text-lg font-bold">{{ $tab === '' ? __('لا توجد طلبات') : __('لا توجد طلبات في هذا التبويب') }}</div>
                <a href="{{ \App\Support\StoreDomain::route('store.products', $store->slug) }}" class="btn btn-primary mt-5">{{ __('تسوّق الآن') }}</a>
            </div>
        @else
            <div class="space-y-3" data-orders>
                @foreach ($orders as $o)
                    @php
                        $open = ! in_array($o->status, ['completed', 'cancelled', 'unpaid'], true);
                        $track = \App\Support\StoreDomain::route('store.track', $o->public_token);
                        $thumbs = $o->items->take(4);
                        $pieces = (float) $o->items_sum_quantity;
                        $reviewsOn ??= \App\Services\ProductReviews::on($store);
                    @endphp
                    <article class="card !p-0 transition hover:shadow-md" data-order="{{ $o->number }}">
                        <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 border-b border-slate-100 px-4 py-3 text-sm dark:border-slate-800">
                            <div class="flex flex-wrap items-center gap-x-3 gap-y-1"><a href="{{ $track }}" class="font-bold hover:underline" dir="ltr">{{ $o->number }}</a><span class="text-slate-500">{{ $o->created_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</span></div>
                            <span class="{{ \App\Models\OnlineOrder::TONES[$o->status] ?? 'badge' }}">{{ $o->statusLabel() }}</span>
                        </div>
                        <div class="flex flex-col gap-3 px-4 py-3 sm:flex-row sm:items-center sm:gap-4">
                            <div class="flex min-w-0 flex-1 items-center gap-4">
                            <a href="{{ $track }}" class="flex shrink-0 -space-x-3 rtl:space-x-reverse" aria-label="{{ __('تفاصيل الطلب') }}">
                                @foreach ($thumbs as $n => $i)
                                    @php $img = $i->product?->thumbUrl() ?? $i->product?->parent?->thumbUrl(); @endphp
                                    <span @class(['grid h-14 w-14 place-items-center overflow-hidden rounded-xl border-2 border-white bg-slate-100 dark:border-slate-900 dark:bg-slate-800', 'max-sm:hidden' => $n >= 3]) title="{{ $i->name }}">
                                        @if ($img)<img src="{{ $img }}" alt="" class="h-full w-full object-cover" loading="lazy">@else<span class="font-bold text-slate-400">{{ mb_substr(trim($i->name), 0, 1) }}</span>@endif
                                    </span>
                                @endforeach
                                @if ($o->items->count() > 3)<span class="grid h-14 w-14 place-items-center rounded-xl border-2 border-white bg-slate-200 text-sm font-bold text-slate-600 sm:hidden dark:border-slate-900 dark:bg-slate-700 dark:text-slate-200">+{{ $o->items->count() - 3 }}</span>@endif
                                @if ($o->items->count() > 4)<span class="grid h-14 w-14 place-items-center max-sm:hidden rounded-xl border-2 border-white bg-slate-200 text-sm font-bold text-slate-600 dark:border-slate-900 dark:bg-slate-700 dark:text-slate-200">+{{ $o->items->count() - 4 }}</span>@endif
                            </a>
                            <div class="min-w-0 flex-1 text-sm">
                                <div class="truncate font-medium">{{ $o->items->pluck('name')->take(2)->join('، ') }}@if ($o->items->count() > 2) {{ __('وغيرها') }}@endif</div>
                                <div class="mt-0.5 text-slate-500">{{ app()->getLocale() === 'en' ? rtrim(rtrim(number_format($pieces, 3), '0'), '.').' '.($pieces == 1 ? 'item' : 'items') : rtrim(rtrim(number_format($pieces, 3), '0'), '.').' '.($pieces > 2 && $pieces < 11 ? 'منتجات' : 'منتج') }} · {{ __(\App\Models\OnlineOrder::FULFILMENTS[$o->fulfilment] ?? $o->fulfilment) }}</div>
                            </div>
                            </div>
                            <div class="flex items-center justify-between gap-3 border-t border-slate-100 pt-3 sm:justify-end sm:border-0 sm:pt-0 dark:border-slate-800">
                                <div class="text-end"><div class="text-lg font-bold tabular-nums">{{ $f($o->total) }} <span class="text-xs font-normal text-slate-500">{{ $cur }}</span></div></div>
                                @if ($o->status === 'pending_payment')<a href="{{ \App\Support\StoreDomain::route('store.pay', $o->public_token) }}" class="btn btn-primary !py-2 text-sm" data-pay-link>{{ __('أكمل الدفع') }}</a>
                                @else
                                    @if ($o->status === 'completed' && ! $o->source && $reviewsOn)<a href="{{ \App\Support\StoreDomain::route('store.review', $o->public_token) }}" class="btn btn-ghost !py-2 text-sm" data-review-link><span aria-hidden="true">★</span> {{ __('قيّم') }}</a>@endif
                                    <a href="{{ $track }}" class="btn btn-ghost !py-2 text-sm">{{ $open ? __('تتبع الطلب') : __('التفاصيل') }}</a>
                                @endif
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>
            <div class="mt-6">{{ $orders->links() }}</div>
        @endif
    </section>
    </x-store.account>
    @include('store.address-dialog', ['mapsKey' => $mapsKey])
@endsection

@push('scripts')
<script>
(() => {
    // عناويني وبياناتي لوحتان في الصفحة نفسها (#addresses، #profile)، والقائمة الجانبية تتبعهما
    const panels = document.querySelectorAll('[data-panel]'), titles = {{ Illuminate\Support\Js::from($panelTitles) }}, base = @json($tab === 'pending' ? 'pending' : 'orders');
    const show = key => {
        if (!titles[key]) key = 'orders';
        panels.forEach(p => p.classList.toggle('hidden', p.id !== key));
        document.querySelectorAll('[data-nav]').forEach(a => a.dataset.nav === (key === 'orders' ? base : key) ? a.setAttribute('aria-current', 'page') : a.removeAttribute('aria-current'));
        document.querySelectorAll('[data-account-title], [data-crumb]').forEach(el => { el.textContent = titles[key]; });
    };
    document.querySelectorAll('[data-nav="orders"], [data-nav="pending"]').forEach(a => a.addEventListener('click', e => { if (location.hash && a.href.split('#')[0] === location.href.split('#')[0]) { e.preventDefault(); history.replaceState(null, '', location.pathname + location.search); show('orders'); } }));
    show(@json($errors->any() ? 'profile' : null) || location.hash.slice(1));
    addEventListener('hashchange', () => show(location.hash.slice(1)));

    // عناويني: إضافة وتعديل وحذف وتعيين الافتراضي
    let list = {{ Illuminate\Support\Js::from($addresses) }};
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'})[c]);
    const box = document.querySelector('[data-addr-list]'), URL_ONE = {{ Illuminate\Support\Js::from(route('store.addresses.destroy', [$store->slug, '__ID__'], false)) }};
    const call = async (method, url) => {
        const res = await fetch(url, {method, headers: {Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content}});
        const data = await res.json().catch(() => ({}));
        if (!res.ok) throw new Error(data.message || __('تعذّر الحفظ — حاول مرة أخرى'));
        return data.addresses;
    };
    function render() {
        box.innerHTML = list.map(a => `<div class="card flex flex-col gap-2" data-addr="${esc(a.id)}">
            <div class="flex items-center gap-2"><b>${esc(a.label)}</b>${a.is_default ? `<span class="rounded-full bg-slate-900 px-2 py-0.5 text-[11px] text-white dark:bg-white dark:text-slate-900">${__('الافتراضي')}</span>` : ''}</div>
            <p class="text-sm text-slate-600 dark:text-slate-300">${esc(a.line)}</p>
            ${a.lat ? `<a class="w-fit text-xs underline text-slate-500" target="_blank" rel="noopener" href="https://www.google.com/maps/search/?api=1&query=${a.lat},${a.lng}">${__('الموقع على الخريطة')}</a>` : ''}
            <div class="mt-auto flex flex-wrap gap-x-4 gap-y-1 border-t border-slate-100 pt-2 text-sm dark:border-slate-800">
                <button type="button" class="font-medium underline" data-act="edit">${__('تعديل')}</button>
                ${a.is_default ? '' : `<button type="button" class="underline" data-act="default">${__('تعيين كافتراضي')}</button>`}
                <button type="button" class="ms-auto text-rose-600 underline" data-act="delete">${__('حذف')}</button></div></div>`).join('');
        document.querySelector('[data-addr-empty]').classList.toggle('hidden', list.length > 0);
    }
    box.addEventListener('click', async e => {
        const b = e.target.closest('[data-act]'); if (!b) return;
        const a = list.find(x => x.id === b.closest('[data-addr]').dataset.addr), url = URL_ONE.replace('__ID__', a.id);
        try {
            if (b.dataset.act === 'edit') return AddrDlg.open(a, (_, l) => { list = l; render(); Cart.toast(__('حُفظ العنوان')); });
            if (b.dataset.act === 'default') { list = await call('POST', url + '/default'); render(); Cart.toast(__('صار العنوان الافتراضي')); }
            if (b.dataset.act === 'delete' && confirm(__('حذف العنوان «:name»؟').replace(':name', a.label))) { list = await call('DELETE', url); render(); Cart.toast(__('حُذف العنوان')); }
        } catch (err) { Cart.toast(err.message); }
    });
    document.querySelector('[data-addr-new]').addEventListener('click', () => AddrDlg.open(null, (_, l) => { list = l; render(); Cart.toast(__('حُفظ العنوان')); }));
    render();
})();
</script>
@endpush
