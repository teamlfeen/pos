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

    {{-- بياناتي (TAS-3761): بطاقات على نمط سلة — الملف، والإحالة، والأمان (الأجهزة والخروج من كلها)، والتفضيلات. الجوال ثابت لأنه هوية الدخول --}}
    <section id="profile" class="hidden space-y-5" data-panel data-customer-profile>
        @php
            $acct = \App\Services\StoreCustomers::sandbox($store) ? null : \App\Services\CustomerAccounts::current();
            $devices = $acct ? \App\Services\CustomerDevices::list($acct) : [];
            // مفاتيح المرور (TAS-3783): لهذا المتجر وحده
            $passkeys = $acct ? \App\Security\Passkeys::list(\App\Security\Passkeys::CUSTOMERS, ['customer_account_id' => $acct->id, 'establishment_id' => $store->establishment_id, 'online_store_id' => $store->id]) : collect();
            $pkPath = 'M9 12a4 4 0 100-8 4 4 0 000 8zM3 20a6 6 0 019.5-4.9M17 11a3 3 0 110 6 3 3 0 010-6zM17 17v4M17 19h2';
            $row = 'flex flex-wrap items-center gap-x-4 gap-y-3 px-5 py-4';
            $ib = 'grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200';
            $sv = fn ($d) => '<svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.$d.'</svg>';
            $btn = 'btn btn-ghost border border-slate-300 !py-1.5 text-sm dark:border-slate-700';
            $themeToggle = ($store->designed()['style']['mode'] ?? null) === 'toggle';
            $otherLang = app()->getLocale() === 'ar' ? 'en' : 'ar';
        @endphp
        <div class="card flex flex-wrap items-center gap-4" data-profile-head>
            <span class="grid h-14 w-14 shrink-0 place-items-center rounded-full bg-brand-600 text-xl font-bold text-on-brand" aria-hidden="true">{{ mb_substr(trim($customer->name), 0, 1) }}</span>
            <div class="min-w-0 flex-1 basis-40">
                <div class="text-lg font-bold">{{ $customer->name }}</div>
                <div class="mt-0.5 flex flex-wrap gap-x-4 text-sm text-slate-500"><bdi dir="ltr">{{ $customer->phone }}</bdi>@if ($e = $acct?->email ?? $customer->email)<bdi dir="ltr">{{ $e }}</bdi>@endif</div>
            </div>
            <button type="button" class="{{ $btn }}" onclick="document.getElementById('profileDlg').showModal()" data-profile-edit>{{ __('تعديل البيانات') }}</button>
        </div>
        @if ($acct)<p class="-mt-3 px-1 text-xs text-slate-500">{{ __('بياناتك في حساب :brand الموحّد، وتتحدث في كل المتاجر.', ['brand' => \App\Services\CustomerAccounts::brand()]) }} <a class="underline" href="{{ \App\Services\CustomerAccounts::platformUrl('customer.account') }}">{{ __('حسابي في :brand', ['brand' => \App\Services\CustomerAccounts::brand()]) }}</a></p>@endif

        {{-- برنامج الإحالة بنسخ الرمز والرابط وتحويل النقاط، في بطاقة مستقلة (لا يظهر إن لم يفعّله المتجر) --}}
        @if (\App\Services\Referrals::on($store->establishment))
            <div class="card [&>[data-referral]]:mt-0 [&>[data-referral]]:border-0 [&>[data-referral]]:pt-0">@include('partials.referral-share', ['party' => $customer, 'flat' => true, 'store' => $store])</div>
        @endif

        @if ($acct)
            <div>
                <h2 class="mb-2 px-1 text-sm font-semibold text-slate-500">{{ __('أمان الحساب') }}</h2>
                <div class="card divide-y divide-slate-100 !p-0 dark:divide-slate-800" data-customer-security>
                    <details class="group" data-customer-devices>
                        <summary class="{{ $row }} cursor-pointer list-none hover:bg-slate-50 dark:hover:bg-slate-800/40 [&::-webkit-details-marker]:hidden">
                            <span class="{{ $ib }}">{!! $sv('<rect x="3" y="5" width="18" height="11" rx="1"/><path d="M8 20h8M12 16v4"/>') !!}</span>
                            <span class="min-w-0 flex-1 basis-40"><span class="block font-semibold">{{ __('الأجهزة المسجّلة') }}</span><span class="mt-0.5 block text-sm text-slate-500">{{ __('الأجهزة التي دخلت منها حسابك، ويمكنك إزالة أي جهاز منها.') }}</span></span>
                            <span class="badge">{{ count($devices) }}</span>
                            <svg class="h-5 w-5 shrink-0 text-slate-400 transition group-open:rotate-180" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
                        </summary>
                        <ul class="divide-y divide-slate-100 border-t border-slate-100 px-5 dark:divide-slate-800 dark:border-slate-800">
                            @foreach ($devices as $d)
                                <li class="flex items-center gap-3 py-3" data-customer-device="{{ $d['current'] ? 'current' : 'other' }}">
                                    <div class="min-w-0 flex-1">
                                        <div class="text-sm font-medium">{{ $d['device'] }}</div>
                                        <div class="text-xs text-slate-500"><bdi dir="ltr">{{ $d['host'] }}</bdi> · {{ $d['at']->gt(now()->subMinutes(5)) ? __('الآن') : $d['at']->diffForHumans() }}</div>
                                    </div>
                                    @if ($d['current'])
                                        <span class="badge badge-good">{{ __('هذا الجهاز') }}</span>
                                    @else
                                        <form method="post" action="{{ \App\Support\StoreDomain::route('store.devices.end', [$store->slug, $d['id']]) }}" onsubmit="return confirm(@js(__('إزالة هذا الجهاز؟ سيُطلب منه تسجيل الدخول من جديد.')))">@csrf
                                            <button class="btn btn-ghost !px-2 !py-1 text-xs text-rose-600">{{ __('إزالة') }}</button></form>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </details>
                    <details class="group" data-customer-passkeys>
                        <summary class="{{ $row }} cursor-pointer list-none hover:bg-slate-50 dark:hover:bg-slate-800/40 [&::-webkit-details-marker]:hidden">
                            <span class="{{ $ib }}">{!! $sv('<path d="'.$pkPath.'"/>') !!}</span>
                            <span class="min-w-0 flex-1 basis-40"><span class="block font-semibold">{{ __('مفاتيح المرور') }}</span><span class="mt-0.5 block text-sm text-slate-500">{{ __('ادخل إلى هذا المتجر ببصمة الإصبع أو الوجه أو رمز قفل الجهاز بدل رمز التحقق.') }}</span></span>
                            <span class="badge">{{ $passkeys->count() }}</span>
                            <svg class="h-5 w-5 shrink-0 text-slate-400 transition group-open:rotate-180" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
                        </summary>
                        <div class="border-t border-slate-100 px-5 dark:border-slate-800">
                            <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                                @forelse ($passkeys as $k)
                                    <li class="flex flex-wrap items-center gap-x-3 gap-y-2 py-3" data-customer-passkey="{{ $k->public_id }}">
                                        <div class="min-w-0 flex-1 basis-40">
                                            <div class="flex flex-wrap items-center gap-2 text-sm font-medium"><span class="break-all">{{ $k->name }}</span>@if ($k->flagged_at)<span class="badge">{{ __('موقوف') }}</span>@endif</div>
                                            <div class="text-xs text-slate-500">{{ __('أُضيف :date', ['date' => \Illuminate\Support\Carbon::parse($k->created_at)->timezone(config('app.display_timezone'))->format('Y-m-d')]) }} · {{ $k->last_used_at ? __('آخر استخدام :at', ['at' => \Illuminate\Support\Carbon::parse($k->last_used_at)->diffForHumans()]) : __('لم يُستخدم بعد') }}</div>
                                        </div>
                                        <div class="flex gap-1">
                                            <button type="button" class="btn btn-ghost !px-2 !py-1 text-xs" onclick="StorePasskeys.rename(@js(\App\Support\StoreDomain::route('store.passkeys.update', [$store->slug, $k->public_id])), @js($k->name))">{{ __('تسمية') }}</button>
                                            <form method="post" action="{{ \App\Support\StoreDomain::route('store.passkeys.destroy', [$store->slug, $k->public_id]) }}" onsubmit="return confirm(@js(__('حذف مفتاح المرور؟ لن يُقبل للدخول بعد الآن.')))">@csrf
                                                <button class="btn btn-ghost !px-2 !py-1 text-xs text-rose-600">{{ __('حذف') }}</button></form>
                                        </div>
                                    </li>
                                @empty
                                    <li class="py-3 text-sm text-slate-500">{{ __('لا مفاتيح مرور بعد. أضف مفتاحًا لهذا الجهاز لتدخل به بلا رمز تحقق.') }}</li>
                                @endforelse
                            </ul>
                            <div class="hidden pb-4 pt-1" data-passkey-only>
                                <button type="button" class="{{ $btn }}" onclick="StorePasskeys.add()" data-customer-passkey-add>+ {{ __('إضافة مفتاح مرور لهذا الجهاز') }}</button>
                            </div>
                        </div>
                    </details>
                    <div class="{{ $row }}" data-customer-logout-all>
                        <span class="{{ $ib }}">{!! $sv('<path d="M15 4h3a2 2 0 012 2v12a2 2 0 01-2 2h-3M10 17l5-5-5-5M15 12H3"/>') !!}</span>
                        <span class="min-w-0 flex-1 basis-40"><span class="block font-semibold">{{ __('تسجيل الخروج من جميع الأجهزة') }}</span><span class="mt-0.5 block text-sm text-slate-500">{{ __('يُسجَّل خروجك من كل أجهزتك الأخرى، ويبقى هذا الجهاز.') }}</span></span>
                        <form method="post" action="{{ \App\Support\StoreDomain::route('store.devices.end-others', $store->slug) }}" onsubmit="return confirm(@js(__('تسجيل الخروج من كل أجهزتك الأخرى؟')))">@csrf
                            <button class="{{ $btn }} text-rose-600">{{ __('تسجيل الخروج') }}</button></form>
                    </div>
                </div>
            </div>
        @endif

        <div>
            <h2 class="mb-2 px-1 text-sm font-semibold text-slate-500">{{ __('التفضيلات') }}</h2>
            <div class="card divide-y divide-slate-100 !p-0 dark:divide-slate-800" data-customer-prefs>
                <div class="{{ $row }}">
                    <span class="{{ $ib }}">{!! $sv('<path d="M4 5h8M8 3v2m2 0c-.6 3.6-2.8 6.6-6 8.5M6.5 9c1 1.8 2.6 3.3 4.5 4.3M12.5 21l4-9 4 9m-6.8-3h5.6"/>') !!}</span>
                    <span class="min-w-0 flex-1 basis-40"><span class="block font-semibold">{{ __('اللغة') }}</span><span class="mt-0.5 block text-sm text-slate-500">{{ __('لغة المتجر على هذا الجهاز.') }}</span></span>
                    <div class="flex gap-1 rounded-xl bg-slate-100 p-1 dark:bg-slate-800" data-customer-lang>
                        @foreach (['ar' => 'العربية', 'en' => 'English'] as $l => $name)
                            <a href="{{ request()->fullUrlWithQuery(['lang' => $l]) }}#profile" lang="{{ $l }}" @class(['rounded-lg px-3 py-1 text-sm', 'bg-white font-semibold shadow-sm dark:bg-slate-900' => app()->getLocale() === $l, 'text-slate-500' => app()->getLocale() !== $l]) @if (app()->getLocale() === $l) aria-current="true" @endif>{{ $name }}</a>
                        @endforeach
                    </div>
                </div>
                @if ($themeToggle)
                    <div class="{{ $row }}">
                        <span class="{{ $ib }}">{!! $sv('<path d="M20 14.5A8 8 0 019.5 4a8 8 0 1010.5 10.5z"/>') !!}</span>
                        <span class="min-w-0 flex-1 basis-40"><span class="block font-semibold">{{ __('الوضع الداكن') }}</span><span class="mt-0.5 block text-sm text-slate-500">{{ __('ألوان داكنة مريحة في الإضاءة الخافتة.') }}</span></span>
                        <button type="button" role="switch" aria-label="{{ __('الوضع الداكن') }}" class="relative h-6 w-11 shrink-0 rounded-full bg-slate-300 transition dark:bg-brand-600" data-customer-theme
                                onclick="document.documentElement.classList.toggle('dark'); localStorage.theme = document.documentElement.classList.contains('dark') ? 'dark' : 'light'; this.setAttribute('aria-checked', localStorage.theme === 'dark')">
                            <span class="absolute top-0.5 h-5 w-5 rounded-full bg-white shadow transition-all start-0.5 dark:start-[1.375rem]"></span>
                        </button>
                        <script>document.querySelector('[data-customer-theme]')?.setAttribute('aria-checked', document.documentElement.classList.contains('dark'));</script>
                    </div>
                @endif
            </div>
        </div>

        <dialog id="profileDlg" aria-labelledby="profileDlgTitle" class="m-auto w-[min(32rem,calc(100%-1.5rem))] overflow-hidden rounded-2xl bg-white p-0 text-slate-900 shadow-2xl backdrop:bg-black/50 dark:bg-slate-900 dark:text-slate-100" @if ($errors->has('name') || $errors->has('email')) data-open @endif>
            <div class="flex items-center justify-between border-b border-slate-100 px-5 py-3 dark:border-slate-800"><h2 id="profileDlgTitle" class="font-bold">{{ __('تعديل البيانات') }}</h2>
                <button type="button" class="icon-btn" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
        <form method="post" action="{{ \App\Support\StoreDomain::route('store.profile', $store->slug) }}" class="grid gap-4 p-5 sm:grid-cols-2">@csrf
            <div class="sm:col-span-2"><label class="label" for="pf-name">{{ __('الاسم') }}</label><input id="pf-name" name="name" class="input" required minlength="2" maxlength="120" value="{{ old('name', $customer->name) }}">@error('name')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror</div>
            <div><label class="label" for="pf-email">{{ __('البريد الإلكتروني') }} <span class="font-normal text-slate-400">({{ __('اختياري') }})</span></label><input id="pf-email" name="email" type="email" class="input" dir="ltr" maxlength="190" value="{{ old('email', $acct?->email ?? $customer->email) }}">@error('email')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror</div>
            <div><label class="label" for="pf-phone">{{ __('رقم الجوال') }}</label><input id="pf-phone" class="input bg-slate-50 dark:bg-slate-800" dir="ltr" value="{{ $customer->phone }}" disabled></div>
            <div class="flex justify-end gap-2 sm:col-span-2"><button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">{{ __('إلغاء') }}</button><button class="btn btn-primary">{{ __('حفظ البيانات') }}</button></div>
        </form>
        </dialog>
        @if ($acct)
            {{-- اسم مفتاح المرور: عند الإضافة (ثم يطلب الجهاز البصمة) وعند التسمية --}}
            <dialog id="passkeyDlg" aria-labelledby="passkeyDlgTitle" class="m-auto w-[min(28rem,calc(100%-1.5rem))] overflow-hidden rounded-2xl bg-white p-0 text-slate-900 shadow-2xl backdrop:bg-black/50 dark:bg-slate-900 dark:text-slate-100">
                <div class="flex items-center justify-between border-b border-slate-100 px-5 py-3 dark:border-slate-800"><h2 id="passkeyDlgTitle" class="font-bold" data-pk-add="{{ __('إضافة مفتاح مرور') }}" data-pk-edit="{{ __('تسمية مفتاح المرور') }}"></h2>
                    <button type="button" class="icon-btn" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
                <form method="post" class="space-y-4 p-5">@csrf
                    <input type="hidden" name="_method" value="PUT" disabled>
                    <div><label class="label" for="pk-name">{{ __('اسم المفتاح') }}</label><input id="pk-name" name="name" class="input" required maxlength="{{ \App\Security\Passkeys::NAME_MAX }}" data-default="{{ \App\Security\Passkeys::defaultName(request()) }}">
                        <p class="mt-1 text-xs text-slate-500" data-add-hint>{{ __('بعد «متابعة» يطلب جهازك بصمة الإصبع أو الوجه أو رمز القفل.') }}</p></div>
                    <p class="hidden rounded-lg bg-rose-50 p-3 text-sm text-rose-700 dark:bg-rose-950 dark:text-rose-300" role="alert" data-pk-error></p>
                    <div class="flex justify-end gap-2"><button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">{{ __('إلغاء') }}</button><button class="btn btn-primary" data-pk-add="{{ __('متابعة') }}" data-pk-edit="{{ __('حفظ') }}"></button></div>
                </form>
            </dialog>
            @include('partials.passkey-js')
            <script>
            window.StorePasskeys = (() => {
                const dlg = document.getElementById('passkeyDlg'), form = dlg.querySelector('form'), err = dlg.querySelector('[data-pk-error]');
                let mode = 'add';
                function show(m, value) {
                    mode = m; err.classList.add('hidden');
                    dlg.querySelectorAll('[data-pk-add]').forEach(el => { el.textContent = el.dataset[m === 'add' ? 'pkAdd' : 'pkEdit']; });
                    dlg.querySelector('[data-add-hint]').classList.toggle('hidden', m !== 'add');
                    form.elements._method.disabled = m !== 'edit';
                    form.elements.name.value = value; dlg.showModal(); form.elements.name.focus();
                }
                form.addEventListener('submit', async (e) => {
                    if (mode === 'edit') return; // التسمية: إرسال عادي إلى رابط المفتاح
                    e.preventDefault();
                    const btn = form.querySelector('button:not([type=button])'); btn.disabled = true; err.classList.add('hidden');
                    try {
                        const r = await Passkey.register(@js(route('store.passkeys.options', $store->slug, false)), @js(route('store.passkeys.store', $store->slug, false)), form.elements.name.value);
                        if (r && r.ok) { location.hash = 'profile'; location.reload(); return; }
                    } catch (x) { err.textContent = x.message; err.classList.remove('hidden'); }
                    btn.disabled = false;
                });
                return {
                    add: () => { form.removeAttribute('action'); show('add', form.elements.name.dataset.default); },
                    rename: (url, name) => { form.action = url; show('edit', name); },
                };
            })();
            </script>
        @endif
        <script>document.querySelector('#profileDlg[data-open]')?.showModal();</script>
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
            <div class="mt-6">{{ $orders->links('pagination::tailwind') }}</div>
        @endif
    </section>
    </x-store.account>
    @include('partials.na-pin-js')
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
            <p class="text-sm text-slate-600 dark:text-slate-300">${naPin()} ${esc(a.line)}</p>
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
