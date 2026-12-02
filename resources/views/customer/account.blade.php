{{-- «حسابي» على المنصة (TAS-2926): حساب العميل الموحّد — بياناته، وعناوينه، وطلباته في كل المتاجر، والمتاجر التي شاركها بياناته --}}
@php
    $en = app()->getLocale() === 'en';
    $brand = \App\Services\CustomerAccounts::brand();
    $money = fn ($v) => number_format((float) $v, 2);
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $en ? 'ltr' : 'rtl' }}">
<head>
    @include('partials.auth-head', ['title' => __('حسابي في :brand', ['brand' => $brand])])
    <meta name="robots" content="noindex">
    <meta name="csrf-token" content="{{ csrf_token() }}">
</head>
<body class="min-h-screen bg-slate-50 font-sans text-slate-800 antialiased dark:bg-slate-950 dark:text-slate-100">
@include('partials.toasts')
<header class="border-b border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
    <div class="mx-auto flex max-w-4xl items-center justify-between gap-3 px-4 py-3">
        <span class="flex items-center gap-2 font-bold"><span class="grid size-9 place-items-center rounded-xl bg-slate-950 text-white dark:bg-white dark:text-slate-950" aria-hidden="true"><svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg></span>{{ __('حساب :brand', ['brand' => $brand]) }}</span>
        <div class="flex items-center gap-2">
            <a href="?lang={{ $en ? 'ar' : 'en' }}" class="rounded-full border border-slate-200 px-3 py-1.5 text-xs font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800">{{ $en ? 'العربية' : 'English' }}</a>
            <button type="button" onclick="toggleTheme()" class="grid size-9 place-items-center rounded-full border border-slate-200 text-slate-600 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800" title="{{ __('تبديل الوضع الفاتح/الداكن') }}" aria-label="{{ __('تبديل الوضع الفاتح/الداكن') }}">
                <svg class="size-4 dark:hidden" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg>
                <svg class="hidden size-4 dark:block" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
            </button>
            @if ($account)
                <form method="POST" action="{{ route('customer.logout') }}">@csrf<button class="rounded-full border border-slate-200 px-3 py-1.5 text-xs font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800">{{ __('تسجيل الخروج') }}</button></form>
            @endif
        </div>
    </div>
</header>

<main class="mx-auto max-w-4xl px-4 py-6">
@if (! $account)
    <div class="mx-auto max-w-md rounded-2xl border border-slate-200 bg-white p-6 sm:p-8 dark:border-slate-800 dark:bg-slate-900" id="loginCard">
        @if ($enabled)
            @include('store.login-card', ['store' => null, 'next' => route('customer.account')])
        @else
            <h1 class="text-2xl font-bold">{{ __('تسجيل الدخول') }}</h1>
            <div class="mt-5 rounded-xl bg-slate-100 p-4 text-sm dark:bg-slate-800">{{ __('الدخول برقم الجوال غير متاح الآن.') }}</div>
        @endif
    </div>
@else
    <div class="mb-6">
        <h1 class="text-2xl font-bold">{{ __('أهلًا :name', ['name' => \Illuminate\Support\Str::words($account->name, 1, '')]) }}</h1>
        <p class="mt-1 text-sm text-slate-500">{{ __('حساب واحد تدخل به كل المتاجر. المتجر يرى اسمك ورقم جوالك فقط، وما يحتاجه كل طلب لتنفيذه.') }}</p>
    </div>

    <div class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.4fr)]">
        <div class="space-y-5">
            <section class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900" id="profile">
                <h2 class="text-lg font-bold">{{ __('بياناتي') }}</h2>
                <form method="POST" action="{{ route('customer.profile') }}" class="mt-4 space-y-3">@csrf
                    <div><label class="label" for="p-name">{{ __('الاسم') }}</label><input id="p-name" name="name" class="input" required minlength="2" maxlength="120" value="{{ old('name', $account->name) }}" autocomplete="name"></div>
                    <div><label class="label" for="p-phone">{{ __('رقم الجوال') }}</label><input id="p-phone" class="input bg-slate-50 dark:bg-slate-800" value="{{ $account->phone }}" dir="ltr" disabled><p class="mt-1 text-xs text-slate-500">{{ __('رقم الجوال هوية الدخول ولا يتغير.') }}</p></div>
                    <div><label class="label" for="p-email">{{ __('البريد الإلكتروني') }}</label><input id="p-email" name="email" type="email" class="input" dir="ltr" maxlength="190" value="{{ old('email', $account->email) }}" autocomplete="email"><p class="mt-1 text-xs text-slate-500">{{ __('يصل إلى المتجر مع طلبك لإرسال الفاتورة فقط.') }}</p></div>
                    @error('name')<p class="text-sm text-rose-600">{{ $message }}</p>@enderror
                    @error('email')<p class="text-sm text-rose-600">{{ $message }}</p>@enderror
                    <button class="btn btn-primary w-full">{{ __('حفظ') }}</button>
                </form>
            </section>

            <section class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900" id="addresses">
                <h2 class="text-lg font-bold">{{ __('عناويني') }}</h2>
                <p class="mt-1 text-xs text-slate-500">{{ __('تظهر في كل المتاجر عند إتمام الطلب، ولا يصل العنوان إلى المتجر إلا في طلب توصيل.') }}</p>
                <ul class="mt-3 divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($addresses as $a)
                        <li class="flex items-start justify-between gap-3 py-3" data-address>
                            <div class="min-w-0"><b>{{ $a->label }}</b> @if ($a->is_default)<span class="ms-1 rounded-full border border-slate-300 px-2 py-0.5 text-[11px] dark:border-slate-600">{{ __('الافتراضي') }}</span>@endif<p class="mt-0.5 text-sm text-slate-500">{{ $a->line() }}</p></div>
                            <div class="flex shrink-0 gap-1">
                                @unless ($a->is_default)
                                    <form method="POST" action="{{ route('customer.addresses.default', $a->public_id) }}">@csrf<button class="rounded-lg px-2 py-1 text-xs underline">{{ __('اجعله الافتراضي') }}</button></form>
                                @endunless
                                <form method="POST" action="{{ route('customer.addresses.destroy', $a->public_id) }}" onsubmit="return confirm(@js(__('حذف هذا العنوان؟')))">@csrf @method('DELETE')<button class="rounded-lg px-2 py-1 text-xs text-rose-600 underline">{{ __('حذف') }}</button></form>
                            </div>
                        </li>
                    @empty
                        <li class="py-3 text-sm text-slate-500">{{ __('لا توجد عناوين بعد — تضيفها عند إتمام أول طلب توصيل.') }}</li>
                    @endforelse
                </ul>
            </section>
        </div>

        <div class="space-y-5">
            <section class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900" id="orders">
                <h2 class="text-lg font-bold">{{ __('طلباتي في كل المتاجر') }}</h2>
                <ul class="mt-3 divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($orders as $o)
                        @php $est = $o->store?->establishment; @endphp
                        <li class="py-3" data-order>
                            <a href="{{ \App\Support\StoreDomain::route('store.track', $o->public_token, est: $est) }}" class="flex items-center justify-between gap-3 rounded-lg hover:bg-slate-50 dark:hover:bg-slate-800/60">
                                <span class="min-w-0"><b class="block truncate">{{ $o->store?->title() ?? $est?->name }}</b><span class="block text-xs text-slate-500"><span dir="ltr">{{ $o->number }}</span> · {{ $o->created_at->translatedFormat('j M Y') }}</span></span>
                                <span class="shrink-0 text-end"><b class="block tabular-nums">{{ $money($o->total) }} <x-sar /></b><span class="block text-xs text-slate-500">{{ $o->statusLabel() }}</span></span>
                            </a>
                        </li>
                    @empty
                        <li class="py-3 text-sm text-slate-500">{{ __('لا توجد طلبات بعد.') }}</li>
                    @endforelse
                </ul>
            </section>

            <section class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900" id="stores">
                <h2 class="text-lg font-bold">{{ __('المتاجر التي شاركتها بياناتي') }}</h2>
                <p class="mt-1 text-xs text-slate-500">{{ __('يرى كل متجر هنا اسمك ورقم جوالك. إيقاف المشاركة يمنعه من حسابك، ويسألك الدخول التالي فيه عن موافقتك من جديد.') }}</p>
                <ul class="mt-3 divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($links as $l)
                        @php $s = $stores[$l->establishment_id] ?? null; @endphp
                        <li class="flex items-center justify-between gap-3 py-3" data-link>
                            <span class="min-w-0">
                                @if ($s)<a href="{{ $s->url() }}" class="block truncate font-semibold hover:underline">{{ $s->title() }}</a>@else<b class="block truncate">{{ $l->establishment?->name }}</b>@endif
                                <span class="block text-xs text-slate-500">{{ __('منذ :date', ['date' => $l->consented_at->translatedFormat('j M Y')]) }}</span>
                            </span>
                            <form method="POST" action="{{ route('customer.unlink', $l->id) }}" onsubmit="return confirm(@js(__('إيقاف مشاركة بياناتك مع هذا المتجر؟')))">@csrf @method('DELETE')<button class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800">{{ __('إيقاف المشاركة') }}</button></form>
                        </li>
                    @empty
                        <li class="py-3 text-sm text-slate-500">{{ __('لم تشارك بياناتك مع أي متجر بعد.') }}</li>
                    @endforelse
                </ul>
            </section>
        </div>
    </div>
@endif
</main>
@stack('scripts')
</body>
</html>
