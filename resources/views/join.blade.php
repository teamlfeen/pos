{{-- صفحة عامة من رمز QR على شاشة العميل: الاسم والجوال (والجنس وتاريخ الميلاد اختياريًا) فيصير عميلًا للمتجر ويُربط بفاتورته الحالية --}}
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Support\Locales::dir() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('سجّل لدى :store', ['store' => \App\Support\BranchBrand::name($register->branch, $est)]) }}</title>
    <script>if ((localStorage.theme || (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : '')) === 'dark') document.documentElement.classList.add('dark');</script>
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-slate-50 font-sans text-slate-900 antialiased dark:bg-slate-950 dark:text-slate-100">
<main class="mx-auto flex min-h-screen max-w-md flex-col justify-center p-5">
    @php
        // علامة الفرع إن كانت له، وإلا علامة المنشأة (BranchBrand)؛ ولا يظهر الاسم القانوني في صفحة عامة
        $brand = \App\Support\BranchBrand::name($register->branch, $est);
        $logo = \App\Support\BranchBrand::logoUrl($register->branch);
        $logoDark = $logo && \App\Support\BranchBrand::ownLogo($register->branch) ? \App\Support\BranchBrand::logoUrl($register->branch, true) : null;
        $logoMono = $logo && ! \App\Support\BranchBrand::ownLogo($register->branch) && $est->logoMono();
        // الشعار الفاتح (كريمي أو أبيض على شفاف) يُرسم أسود فوق البطاقة البيضاء، كما في رأس المتجر
        $logoInk = $logo && ! $logoMono ? \App\Models\Establishment::logoInk(\App\Support\BranchBrand::logoPath($register->branch, false, $est)) : null;
    @endphp
    <form method="POST" action="{{ route('locale') }}" class="-mt-1 mb-3 flex justify-end">@csrf
        <input type="hidden" name="locale" value="{{ app()->getLocale() === 'en' ? 'ar' : 'en' }}">
        <button class="rounded-full border border-slate-200 px-4 py-1.5 text-sm font-medium hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800" lang="{{ app()->getLocale() === 'en' ? 'ar' : 'en' }}">{{ app()->getLocale() === 'en' ? 'العربية' : 'English' }}</button>
    </form>
    <header class="mb-6 flex flex-col items-center gap-3 text-center">
        @if ($logo)
            <div class="grid h-20 min-w-20 max-w-56 place-items-center rounded-3xl bg-white px-4 py-3 shadow-sm ring-1 ring-slate-200 dark:bg-slate-900 dark:ring-slate-800">
                <img src="{{ $logo }}" alt="{{ $brand }}" @class(['max-h-14 w-auto max-w-48 object-contain', 'logo-mono' => $logoMono, 'logo-ink-'.$logoInk => $logoInk, 'dark:hidden' => $logoDark])>
                @if ($logoDark)<img src="{{ $logoDark }}" alt="{{ $brand }}" class="hidden max-h-14 w-auto max-w-48 object-contain dark:block">@endif
            </div>
        @else
            <div class="grid size-16 place-items-center rounded-3xl bg-brand-600 text-3xl font-bold text-on-brand">{{ mb_substr($brand, 0, 1) }}</div>
        @endif
        <div><div class="text-lg font-bold">{{ $brand }}</div>@if ($register->branch->label() !== $brand)<div class="text-sm text-slate-500">{{ $register->branch->label() }}</div>@endif</div>
    </header>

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
            @php $field = 'pointer-events-none absolute inset-y-0 start-3 my-auto size-5 text-slate-400'; @endphp
            <div><label class="label" for="j-name">{{ __('الاسم') }}</label>
                <div class="relative"><x-icon name="user" :class="$field"/><input id="j-name" name="name" class="input ps-10 text-base" value="{{ old('name') }}" required minlength="2" maxlength="120" autocomplete="name" autofocus></div>
                @error('name')<p class="mt-1 text-sm text-rose-600">{{ $message }}</p>@enderror</div>
            <div><label class="label" for="j-phone">{{ __('الجوال') }}</label>
                <div class="relative"><x-icon name="phone" :class="$field"/><input id="j-phone" name="phone" class="input text-base {{ \App\Support\Locales::dir() === 'rtl' ? 'pl-3 pr-10 text-right' : 'pl-10 pr-3' }}" dir="ltr" inputmode="tel" value="{{ old('phone') }}" required placeholder="05xxxxxxxx" autocomplete="tel"></div>
                @error('phone')<p class="mt-1 text-sm text-rose-600">{{ $message }}</p>@enderror</div>
            {{-- الجنس: بطاقتان بأيقونة (اختياري) --}}
            <fieldset><legend class="label">{{ __('الجنس') }} <span class="text-xs font-normal text-slate-400">({{ __('اختياري') }})</span></legend>
                <div class="grid grid-cols-2 gap-3">
                    @foreach (['male' => 'ذكر', 'female' => 'أنثى'] as $g => $gl)
                        <label class="flex cursor-pointer items-center justify-center gap-2 rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-base font-medium transition-colors hover:border-slate-400 has-[:checked]:border-slate-900 has-[:checked]:bg-slate-900 has-[:checked]:text-white dark:border-slate-700 dark:bg-slate-950 dark:hover:border-slate-500 dark:has-[:checked]:border-white dark:has-[:checked]:bg-white dark:has-[:checked]:text-slate-900">
                            <input type="radio" name="gender" value="{{ $g }}" class="sr-only" @checked(old('gender') === $g)><x-icon :name="$g" class="size-5"/>{{ __($gl) }}
                        </label>
                    @endforeach
                </div>
                @error('gender')<p class="mt-1 text-sm text-rose-600">{{ $message }}</p>@enderror</fieldset>
            {{-- تاريخ الميلاد بثلاث قوائم: مظهر واحد على سفاري iOS وأندرويد، ولا يخرج عن عرض البطاقة، والسنة قريبة بلا تمرير طويل في منتقي التاريخ --}}
            <fieldset><legend class="label">{{ __('تاريخ الميلاد') }} <span class="text-xs font-normal text-slate-400">({{ __('اختياري — لهدية عيد ميلادك') }})</span></legend>
                @php
                    $months = ['يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'];
                    $thisYear = (int) now(config('app.display_timezone'))->year;
                @endphp
                <div class="grid grid-cols-[1fr_1.4fr_1.2fr] gap-2">
                    <select name="birth_day" class="input text-base" aria-label="{{ __('Birth day') }}" autocomplete="bday-day"><option value="">{{ __('Birth day') }}</option>@for ($d = 1; $d <= 31; $d++)<option value="{{ $d }}" @selected((int) old('birth_day') === $d)>{{ $d }}</option>@endfor</select>
                    <select name="birth_month" class="input text-base" aria-label="{{ __('Birth month') }}" autocomplete="bday-month"><option value="">{{ __('Birth month') }}</option>@foreach ($months as $i => $m)<option value="{{ $i + 1 }}" @selected((int) old('birth_month') === $i + 1)>{{ __($m) }}</option>@endforeach</select>
                    <select name="birth_year" class="input text-base" aria-label="{{ __('Birth year') }}" autocomplete="bday-year"><option value="">{{ __('Birth year') }}</option>@for ($y = $thisYear; $y >= 1920; $y--)<option value="{{ $y }}" @selected((int) old('birth_year') === $y)>{{ $y }}</option>@endfor</select>
                </div>
                @error('birth_date')<p class="mt-1 text-sm text-rose-600">{{ $message }}</p>@enderror</fieldset>
            <input type="text" name="website" class="hidden" tabindex="-1" autocomplete="off" aria-hidden="true">
            <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="consent" value="1" class="mt-1" required @checked(old('consent'))> <span>{{ __('أوافق على أن يحفظ :store اسمي وجوالي لفواتيري وبرنامج الولاء، وأقر أن عمري 18 عامًا أو أكثر أو أني أسجّل بموافقة وليّ أمري.', ['store' => $brand]) }}</span></label>
            @error('consent')<p class="-mt-2 text-sm text-rose-600">{{ $message }}</p>@enderror
            <button class="btn btn-primary w-full py-3 text-base">{{ __('أكمل التسجيل') }}</button>
            <p class="text-center text-xs text-slate-500">{{ __('بياناتك لدى المتجر ولا تُستخدم لغير فواتيرك وبرنامج الولاء.') }} <a class="underline" href="{{ route('privacy') }}" target="_blank">{{ __('سياسة الخصوصية') }}</a> · <a class="underline" href="{{ route('data-request') }}" target="_blank">{{ __('طلب حذف البيانات') }}</a></p>
        </form>
    @endif
</main>
</body>
</html>
