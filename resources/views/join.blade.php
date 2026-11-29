{{-- صفحة عامة من رمز QR على شاشة العميل: الاسم والجوال (وتاريخ الميلاد اختياريًا) فيصير عميلًا للمتجر ويُربط بفاتورته الحالية --}}
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Support\Locales::dir() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('سجّل لدى :store', ['store' => $est->name]) }}</title>
    <script>if (matchMedia('(prefers-color-scheme: dark)').matches) document.documentElement.classList.add('dark');</script>
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-slate-50 font-sans text-slate-900 antialiased dark:bg-slate-950 dark:text-slate-100">
<main class="mx-auto flex min-h-screen max-w-md flex-col justify-center p-5">
    <div class="mb-6 flex items-center gap-3">
        <div class="grid size-12 place-items-center rounded-2xl bg-brand-600 text-2xl font-bold text-on-brand">{{ mb_substr($est->name, 0, 1) }}</div>
        <div><div class="text-lg font-bold">{{ $est->name }}</div><div class="text-sm text-slate-500">{{ $register->branch->name }}</div></div>
    </div>

    @if (! empty($done))
        <div class="card space-y-3 text-center">
            <div class="mx-auto grid size-14 place-items-center rounded-full bg-emerald-100 text-2xl text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300">✓</div>
            <h1 class="text-2xl font-bold">{{ $isNew ? __('أهلًا :name!', ['name' => $party->name]) : __('أهلًا بعودتك يا :name!', ['name' => $party->name]) }}</h1>
            <p class="text-slate-600 dark:text-slate-300">{{ $isNew ? __('سُجّلت عميلًا لدينا، وستُسجَّل فاتورتك الحالية باسمك.') : __('وجدنا حسابك برقم جوالك، وستُسجَّل فاتورتك الحالية باسمك.') }}</p>
            @if ($loyalty)<p class="rounded-xl bg-slate-100 p-3 text-sm dark:bg-slate-800">{{ __('تكسب نقاطًا على كل شراء وتستبدلها خصمًا في زيارتك القادمة.') }}</p>@endif
            {{-- بطاقة العميل للمسجّل الجديد فقط (الرقم الموجود قد يكون لغيره، فلا تُعرض نقاطه) --}}
            @if ($isNew && (\App\Wallet\ApplePass::enabled() || \App\Wallet\GoogleWallet::enabled()))
                <p class="text-sm">{{ __('أضف بطاقتك إلى محفظة جوالك لتعرضها عند الدفع:') }}</p>
                @include('wallet.buttons', ['pass' => \App\Models\WalletPass::for($party)])
            @endif
            <p class="text-xs text-slate-500">{{ __('يمكنك إغلاق هذه الصفحة.') }}</p>
        </div>
    @else
        <form method="POST" action="{{ $action }}" class="card space-y-4">
            @csrf
            <div>
                <h1 class="text-2xl font-bold">{{ __('سجّل بياناتك') }}</h1>
                <p class="mt-1 text-sm text-slate-500">{{ $loyalty ? __('سجّل مرة واحدة واكسب نقاطًا على مشترياتك، وتُحفظ فواتيرك باسمك.') : __('سجّل مرة واحدة لتُحفظ فواتيرك باسمك.') }}</p>
            </div>
            <div><label class="label" for="j-name">{{ __('الاسم') }}</label><input id="j-name" name="name" class="input text-lg" value="{{ old('name') }}" required minlength="2" maxlength="120" autocomplete="name" autofocus>@error('name')<p class="mt-1 text-sm text-rose-600">{{ $message }}</p>@enderror</div>
            <div><label class="label" for="j-phone">{{ __('الجوال') }}</label><input id="j-phone" name="phone" class="input text-lg" dir="ltr" inputmode="tel" value="{{ old('phone') }}" required placeholder="05xxxxxxxx" autocomplete="tel">@error('phone')<p class="mt-1 text-sm text-rose-600">{{ $message }}</p>@enderror</div>
            <div><label class="label" for="j-bd">{{ __('تاريخ الميلاد') }} <span class="text-xs font-normal text-slate-400">({{ __('اختياري — لهدية عيد ميلادك') }})</span></label><input id="j-bd" name="birth_date" type="date" class="input" value="{{ old('birth_date') }}" max="{{ now(config('app.display_timezone'))->subDay()->toDateString() }}">@error('birth_date')<p class="mt-1 text-sm text-rose-600">{{ $message }}</p>@enderror</div>
            <input type="text" name="website" class="hidden" tabindex="-1" autocomplete="off" aria-hidden="true">
            <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="consent" value="1" class="mt-1" required @checked(old('consent'))> <span>{{ __('أوافق على أن يحفظ :store اسمي وجوالي لفواتيري وبرنامج الولاء، وأقر أن عمري 18 عامًا أو أكثر أو أني أسجّل بموافقة وليّ أمري.', ['store' => $est->name]) }}</span></label>
            @error('consent')<p class="-mt-2 text-sm text-rose-600">{{ $message }}</p>@enderror
            <button class="btn btn-primary w-full py-3 text-base">{{ __('تسجيل') }}</button>
            <p class="text-center text-xs text-slate-500">{{ __('بياناتك لدى المتجر ولا تُستخدم لغير فواتيرك وبرنامج الولاء.') }} <a class="underline" href="{{ route('privacy') }}" target="_blank">{{ __('سياسة الخصوصية') }}</a> · <a class="underline" href="{{ route('data-request') }}" target="_blank">{{ __('طلب حذف البيانات') }}</a></p>
        </form>
    @endif
</main>
</body>
</html>
