{{-- حساب عميل المتجر (TAS-2783): مسار التنقل على شريط بلون المتجر، وقائمة جانبية (شرائح أفقية على الجوال)، ثم المحتوى --}}
@props(['store', 'customer', 'active', 'title', 'subtitle' => null, 'hasDigital' => false])
@php
    $r = fn ($name, $params = []) => \App\Support\StoreDomain::route('store.'.$name, [$store->slug, ...$params]);
    $pending = \App\Models\OnlineOrder::where('establishment_id', $store->establishment_id)->where('party_id', $customer->id)->where('status', 'pending_payment')->count();
    $icon = fn ($d) => '<svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.$d.'</svg>';
    $items = [
        // عضويتي في النادي الرياضي (TAS-3615)
        ...(\App\Services\GymMemberships::on($store->establishment) ? ['membership' => [__('عضويتي'), $r('membership'), '<rect x="4" y="4" width="16" height="16" rx="2"/><path d="M8 8h3v3H8zM13 13h3v3h-3zM13 8h3M8 16h3"/>', null]] : []),
        'orders' => [__('الطلبات'), $r('orders'), '<path d="M21 8 12 3 3 8v8l9 5 9-5V8z"/><path d="m3 8 9 5 9-5M12 13v8"/>', null],
        'pending' => [__('بانتظار الدفع'), $r('orders', ['status' => 'pending']), '<path d="M6 7h12l-1 13H7L6 7z"/><path d="M9 7a3 3 0 0 1 6 0"/>', $pending ?: null],
        ...(\App\Services\Messaging::customersOn($store->establishment) ? ['messages' => [__('رسائلي'), $r('messages'), '<path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z"/><path d="M8 10h8M8 14h5"/>', \App\Models\Conversation::where('establishment_id', $store->establishment_id)->where('channel', 'customer')->where('party_id', $customer->id)->sum('other_unread') ?: null]] : []),
        // رصيدي ومكافآتي في المتجر (TAS-3369)
        'balance' => [__('رصيدي ومكافآتي'), $r('balance'), '<path d="M12 3l2.6 5.3 5.9.9-4.3 4.1 1 5.8L12 16.3 6.8 19.1l1-5.8L3.5 9.2l5.9-.9L12 3z"/>', null],
        'favorites' => [__('المفضلة'), $r('favorites'), '<path d="M12 20s-7-4.4-9.2-8.6C1.2 8.3 3 4.5 6.6 4.5c2.1 0 3.5 1.2 5.4 3.2 1.9-2 3.3-3.2 5.4-3.2 3.6 0 5.4 3.8 3.8 6.9C19 15.6 12 20 12 20z"/>', null],
        ...($hasDigital ? ['digital' => [__('مشترياتي الرقمية'), $r('digital'), '<path d="M12 4v11m0 0-4-4m4 4 4-4"/><path d="M5 19h14"/>', null]] : []),
        'addresses' => [__('عناويني'), $r('orders').'#addresses', '<path d="M12 21s-7-7.2-7-12a7 7 0 0 1 14 0c0 4.8-7 12-7 12z"/><circle cx="12" cy="9" r="2.5"/>', null],
        // بطاقة العميل في المحفظة (TAS-3364): طلباته وحالتها ورصيده بتحديث فوري
        ...(($walletUrl = \App\Models\WalletPass::offerUrl($customer)) ? ['wallet' => [__('بطاقتي في المحفظة'), $walletUrl, '<rect x="3" y="6" width="18" height="13" rx="2"/><path d="M3 10h18M16 15h2"/>', null]] : []),
        'profile' => [__('بياناتي'), $r('orders').'#profile', '<circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-4 4.5-6 8-6s6.5 2 8 6"/>', null],
    ];
@endphp
<div class="-mx-4 -mt-6 mb-6 bg-brand-600/10 px-4 pb-14 pt-5 lg:-mx-8 lg:px-8 2xl:-mx-12 2xl:px-12 dark:bg-brand-600/15" data-account-band>
    <nav class="flex flex-wrap items-center gap-1.5 text-sm text-slate-600 dark:text-slate-300" aria-label="{{ __('مسار التنقل') }}">
        <a href="{{ $store->url() }}" class="hover:underline">{{ __('الرئيسية') }}</a><span aria-hidden="true" class="rtl:rotate-180">›</span>
        <a href="{{ $r('orders') }}" class="hover:underline">{{ __('حسابي') }}</a><span aria-hidden="true" class="rtl:rotate-180">›</span>
        <span class="font-semibold text-slate-900 dark:text-white" data-crumb>{{ $title }}</span>
    </nav>
</div>
<div class="mx-auto -mt-14 grid max-w-6xl items-start gap-5 lg:grid-cols-[16rem_minmax(0,1fr)]">
    <aside class="card !p-2 lg:sticky lg:top-24" data-account-nav>
        <div class="hidden items-center gap-3 border-b border-slate-100 px-3 pb-3 pt-2 lg:flex dark:border-slate-800">
            <span class="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-slate-900 font-bold text-white dark:bg-white dark:text-slate-900">{{ mb_substr(trim($customer->name), 0, 1) }}</span>
            <div class="min-w-0"><div class="truncate font-bold">{{ $customer->name }}</div><div class="text-xs text-slate-500" dir="ltr">{{ $customer->phone }}</div></div>
        </div>
        <nav class="flex gap-1 overflow-x-auto [scrollbar-width:none] lg:mt-1 lg:flex-col" aria-label="{{ __('حسابي') }}">
            @foreach ($items as $key => [$label, $url, $path, $badge])
                <a href="{{ $url }}" data-nav="{{ $key }}" @if ($active === $key) aria-current="page" @endif
                   class="flex shrink-0 items-center gap-3 rounded-xl px-3 py-2.5 text-sm text-slate-600 hover:bg-slate-100 aria-[current=page]:bg-slate-900 aria-[current=page]:font-semibold aria-[current=page]:text-white dark:text-slate-300 dark:hover:bg-slate-800 dark:aria-[current=page]:bg-white dark:aria-[current=page]:text-slate-900">
                    {!! $icon($path) !!}<span class="flex-1">{{ $label }}</span>@if ($badge)<span class="rounded-full bg-brand-600 px-1.5 text-[11px] font-bold leading-5 text-on-brand tabular-nums">{{ $badge }}</span>@endif
                </a>
            @endforeach
            <form method="post" action="{{ $r('logout') }}" class="shrink-0 lg:mt-1 lg:border-t lg:border-slate-100 lg:pt-1 lg:dark:border-slate-800">@csrf
                <button class="flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-start text-sm text-rose-600 hover:bg-rose-50 dark:text-rose-400 dark:hover:bg-rose-950/40">{!! $icon('<path d="M15 3h3a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-3M10 17l-5-5 5-5M5 12h11"/>') !!}{{ __('تسجيل الخروج') }}</button>
            </form>
        </nav>
    </aside>
    <div class="min-w-0">
        <div class="card mb-5 !px-5 !py-4">
            <h1 class="text-xl font-bold" data-account-title>{{ $title }}</h1>
            @if ($subtitle)<p class="mt-0.5 text-sm text-slate-500" data-account-subtitle>{{ $subtitle }}</p>@endif
        </div>
        {{ $slot }}
    </div>
</div>
