@extends('store.layout')
@php $f = fn ($v) => number_format((float) $v, 2); @endphp
@section('title', __('حسابي').' — '.$store->title())

@section('content')
    <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold">{{ __('حسابي') }}</h1>
            <p class="mt-1 text-sm text-slate-500">{{ $customer->name }} · <span dir="ltr">{{ $customer->phone }}</span></p>
        </div>
        <form method="post" action="{{ \App\Support\StoreDomain::route('store.logout', $store->slug) }}">@csrf<button class="btn btn-ghost text-sm">{{ __('تسجيل الخروج') }}</button></form>
    </div>

    {{-- حسابي: طلباتي وعناويني وبياناتي (TAS-2772)، والتبويب من رابط الصفحة (#addresses، #profile) --}}
    <div class="mb-5 flex gap-1 overflow-x-auto border-b border-slate-200 dark:border-slate-800" role="tablist" data-account-tabs>
        @foreach (['orders' => __('طلباتي'), 'addresses' => __('عناويني'), 'profile' => __('بياناتي')] as $key => $name)
            <button type="button" role="tab" id="tab-{{ $key }}" aria-controls="{{ $key }}" aria-selected="false" data-tab="{{ $key }}" class="-mb-px shrink-0 border-b-2 border-transparent px-4 py-2.5 text-sm font-medium text-slate-500 hover:text-slate-900 aria-selected:border-slate-900 aria-selected:text-slate-900 dark:hover:text-white dark:aria-selected:border-white dark:aria-selected:text-white">{{ $name }}@if ($key === 'addresses')<span class="ms-1 text-xs text-slate-400" data-addr-count>{{ count($addresses) ?: '' }}</span>@endif</button>
        @endforeach
        @if ($hasDigital)<a href="{{ \App\Support\StoreDomain::route('store.digital', $store->slug) }}" class="-mb-px shrink-0 border-b-2 border-transparent px-4 py-2.5 text-sm font-medium text-slate-500 hover:text-slate-900 dark:hover:text-white">{{ __('مشترياتي الرقمية') }}</a>@endif
    </div>

    <section id="addresses" role="tabpanel" aria-labelledby="tab-addresses" class="hidden" data-panel>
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
    <section id="profile" role="tabpanel" aria-labelledby="tab-profile" class="card hidden" data-panel>
        <h2 class="font-bold">{{ __('بياناتي') }}</h2>
        <form method="post" action="{{ \App\Support\StoreDomain::route('store.profile', $store->slug) }}" class="mt-4 grid gap-4 sm:grid-cols-3">@csrf
            <div><label class="label" for="pf-name">{{ __('الاسم') }}</label><input id="pf-name" name="name" class="input" required minlength="2" maxlength="120" value="{{ old('name', $customer->name) }}">@error('name')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror</div>
            <div><label class="label" for="pf-email">{{ __('البريد الإلكتروني') }} <span class="font-normal text-slate-400">({{ __('اختياري') }})</span></label><input id="pf-email" name="email" type="email" class="input" dir="ltr" maxlength="190" value="{{ old('email', $customer->email) }}">@error('email')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror</div>
            <div><label class="label" for="pf-phone">{{ __('رقم الجوال') }}</label><input id="pf-phone" class="input bg-slate-50 dark:bg-slate-800" dir="ltr" value="{{ $customer->phone }}" disabled></div>
            <div class="sm:col-span-3"><button class="btn btn-primary">{{ __('حفظ البيانات') }}</button></div>
        </form>
    </section>

    <section id="orders" role="tabpanel" aria-labelledby="tab-orders" data-panel>

    @if ($orders->isEmpty())
        <div class="card py-12 text-center">
            <div class="text-lg font-bold">{{ __('لا توجد طلبات بعد') }}</div>
            <a href="{{ \App\Support\StoreDomain::route('store.products', $store->slug) }}" class="btn btn-primary mt-5">{{ __('تسوّق الآن') }}</a>
        </div>
    @else
        <div class="space-y-3" data-orders>
            @foreach ($orders as $o)
                @php $open = ! in_array($o->status, ['completed', 'cancelled'], true); @endphp
                <a href="{{ \App\Support\StoreDomain::route('store.track', $o->public_token) }}" class="flex flex-wrap items-center gap-4 rounded-2xl border border-slate-200 bg-white p-4 transition hover:shadow-md dark:border-slate-800 dark:bg-slate-900" data-order="{{ $o->number }}">
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2"><span class="font-bold" dir="ltr">{{ $o->number }}</span>
                            <span class="rounded-full px-2.5 py-0.5 text-xs font-medium {{ $o->status === 'cancelled' ? 'bg-slate-100 text-slate-500 dark:bg-slate-800' : ($open ? 'bg-brand-600 text-on-brand' : 'bg-slate-900 text-white dark:bg-white dark:text-slate-900') }}">{{ isset(\App\Models\OnlineOrder::STATUSES[$o->status]) ? __(\App\Models\OnlineOrder::STATUSES[$o->status]) : $o->status }}</span>
                        </div>
                        <div class="mt-1 text-sm text-slate-500">{{ $o->created_at->format('Y-m-d H:i') }} · {{ $o->items_count }} {{ app()->getLocale() === 'en' ? ($o->items_count === 1 ? 'item' : 'items') : ($o->items_count > 2 && $o->items_count < 11 ? 'منتجات' : 'منتج') }} · {{ $o->fulfilment === 'delivery' ? __('توصيل') : __('استلام من الفرع') }}@if ($o->store && $o->store->id !== $store->id) · {{ $o->store->name }}@endif</div>
                    </div>
                    <div class="text-end"><div class="text-lg font-bold tabular-nums">{{ $f($o->total) }} <span class="text-xs font-normal text-slate-500">{{ $cur }}</span></div><div class="text-xs font-medium underline">{{ $open ? __('تتبع الطلب') : __('التفاصيل') }}</div></div>
                </a>
            @endforeach
        </div>
        <div class="mt-6">{{ $orders->links() }}</div>
    @endif
    </section>
    @include('store.address-dialog', ['mapsKey' => $mapsKey])
@endsection

@push('scripts')
<script>
(() => {
    const tabs = document.querySelectorAll('[data-tab]'), panels = document.querySelectorAll('[data-panel]');
    const show = key => {
        if (![...tabs].some(t => t.dataset.tab === key)) key = 'orders';
        tabs.forEach(t => t.setAttribute('aria-selected', String(t.dataset.tab === key)));
        panels.forEach(p => p.classList.toggle('hidden', p.id !== key));
    };
    tabs.forEach(t => t.addEventListener('click', () => { history.replaceState(null, '', t.dataset.tab === 'orders' ? location.pathname + location.search : '#' + t.dataset.tab); show(t.dataset.tab); }));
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
        document.querySelector('[data-addr-count]').textContent = list.length || '';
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
