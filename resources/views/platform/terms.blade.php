@php
    $en = app()->getLocale() === 'en';
    $app = config('app.name');
    $email = config('platform.support_email');
    // الأقسام: [المعرّف، العنوان، الفقرات]. النص الرسمي بالعربية، والإنجليزي ترجمة له
    $sections = $en ? [
        ['subscription', 'Subscription and payment', [
            "{$app} is offered as one subscription that includes every feature of the system, paid monthly, yearly or every two years; the longer the period, the lower the monthly price. Prices are in Saudi riyals and exclude VAT.",
            "There is no free trial. Your store is ready as soon as you register, and you complete the first payment within {$paymentDays} days, online (mada, Visa, Mastercard or Apple Pay) or by bank transfer; access stops after that if no payment is confirmed.",
            'Each payment extends the subscription for the period you chose, starting from the end of the current period.',
        ]],
        ['renewal', 'Online payment and automatic renewal', [
            'Online payments are processed by HyperPay, a payment gateway licensed by the Saudi Central Bank. Card details are entered on HyperPay’s secure form; we never receive or store the card number, only a token and the last four digits.',
            'Automatic renewal applies only if you choose to save your card when paying. The same amount for the same period is then charged to the saved card shortly before each period ends (up to 24 hours before), and you are notified by e-mail and in the system after every charge.',
            'If a renewal charge fails, we retry once a day up to three times and notify you each time. If all attempts fail, automatic renewal stops and you can pay with another card or by bank transfer before the grace period ends.',
            'You can stop automatic renewal or delete the saved card at any time from the Subscription page. Stopping it does not cancel the subscription: it stays active until the end of the paid period. Cancelling the subscription stops automatic renewal.',
            'Apple Pay payments are one-off and are not used for automatic renewal. Bank transfer remains available for every payment.',
        ]],
        ['addons', 'Paid add-ons', [
            'Some add-ons may carry a separate monthly or yearly fee shown in the Add-ons section before you subscribe. Each paid add-on has its own period and renews automatically from the saved card like the subscription, and you can stop its renewal at any time.',
            'When a paid add-on expires its screens are hidden and its data is kept, and they return as soon as you renew it.',
        ]],
        ['refund', 'Full refund guarantee (two years)', [
            "If you cancel within two years ({$guaranteeDays} days) from your first payment, we refund every subscription fee you have paid, including VAT.",
            'Request the cancellation from the Subscription page in the system (owner account), with the reason. The request can be withdrawn until the refund is made.',
            "We transfer the amount within {$refundDays} business days of the request, to the account it was paid from or by the same payment method. Access stops when the refund is made.",
            'The guarantee covers subscription fees only. It does not cover devices, printers or card terminals, nor fees of third parties such as payment gateways, text messages or integration providers.',
            'The guarantee applies once per establishment (commercial registration or VAT number). A new subscription after a refund is not covered.',
            'The guarantee does not apply when the subscription is suspended for breaching these terms, such as fraud, reselling the service, or deliberate misuse.',
        ]],
        ['cancel', 'Cancelling at any time', [
            'You may cancel at any time without a fee. After the guarantee period, the subscription stays active until the end of the paid period and then stops without renewal, and the paid period is not refunded.',
            'An unpaid subscription (awaiting the first payment) is cancelled immediately.',
        ]],
        ['data', 'Your data', [
            'Your data belongs to you. Export what you need (reports, invoices, customers) before access stops.',
            'After cancellation or expiry we keep your data for 90 days so you can return to it by subscribing again, then we delete it on your request or at the end of that period.',
            'Tax invoices that you issued are your responsibility to keep for the period required by ZATCA.',
        ]],
        ['use', 'Acceptable use', [
            'You are responsible for the accuracy of your data, invoices and prices, and for the users you add and their permissions.',
            'You may not use the system for unlawful activity or try to access other stores’ data. We may suspend a store that breaches this after notifying the owner.',
        ]],
        ['changes', 'Changes to these terms', [
            'We notify owners of any material change at least 30 days before it applies. Price changes apply from the next period and never to a period you have already paid for.',
            "Questions: {$email}",
        ]],
    ] : [
        ['subscription', 'الاشتراك والدفع', [
            "يُقدَّم {$app} اشتراكًا واحدًا يشمل كل مزايا النظام، ويُدفع شهريًا أو سنويًا أو كل سنتين، وكلما طالت المدة قلّ سعر الشهر. والأسعار بالريال السعودي ولا تشمل ضريبة القيمة المضافة.",
            "لا توجد تجربة مجانية. يُجهَّز متجرك فور التسجيل، وتكمل الدفعة الأولى خلال {$paymentDays} أيام، إلكترونيًا (مدى أو فيزا أو ماستركارد أو Apple Pay) أو بالتحويل البنكي، ويتوقف الدخول بعدها إن لم يُؤكَّد الدفع.",
            'كل دفعة تمدّد الاشتراك للمدة التي اخترتها، بدءًا من نهاية الفترة الحالية.',
        ]],
        ['renewal', 'الدفع الإلكتروني والتجديد التلقائي', [
            'تُعالَج المدفوعات الإلكترونية عبر HyperPay، وهي بوابة دفع مرخّصة من البنك المركزي السعودي. تُدخل بيانات البطاقة في نموذج HyperPay الآمن، ولا نستلم رقم البطاقة ولا نحفظه، وإنما نحفظ رمزًا لها وآخر أربعة أرقام منها.',
            'لا يعمل التجديد التلقائي إلا إذا اخترت حفظ البطاقة عند الدفع. وعندها يُخصم المبلغ نفسه للمدة نفسها من البطاقة المحفوظة قبيل نهاية كل فترة (حتى 24 ساعة قبلها)، ونبلغك بالبريد وداخل النظام بعد كل خصم.',
            'إن تعذّر خصم التجديد نعيد المحاولة مرة كل يوم حتى ثلاث مرات ونبلغك في كل مرة. فإن فشلت كلها توقف التجديد التلقائي، ولك أن تدفع ببطاقة أخرى أو بالتحويل البنكي قبل انتهاء مهلة السداد.',
            'لك أن توقف التجديد التلقائي أو تحذف البطاقة المحفوظة في أي وقت من صفحة «الاشتراك». وإيقافه لا يلغي الاشتراك، بل يبقى فعالًا حتى نهاية الفترة المدفوعة. وإلغاء الاشتراك يوقف التجديد التلقائي.',
            'الدفع بـ Apple Pay دفعة واحدة لا تُستخدم للتجديد التلقائي. ويبقى التحويل البنكي متاحًا لكل دفعة.',
        ]],
        ['addons', 'الإضافات المدفوعة', [
            'قد تكون لبعض الإضافات رسوم شهرية أو سنوية مستقلة تظهر في قسم «الإضافات» قبل الاشتراك فيها. ولكل إضافة مدفوعة مدتها الخاصة، وتتجدد تلقائيًا من البطاقة المحفوظة كالاشتراك، ولك أن توقف تجديدها في أي وقت.',
            'إذا انتهت مدة إضافة مدفوعة أُخفيت شاشاتها وبقيت بياناتها محفوظة، وتعود فور تجديدها.',
        ]],
        ['refund', 'ضمان الاسترداد الكامل (سنتان)', [
            "إن ألغيت اشتراكك خلال سنتين ({$guaranteeDays} يومًا) من أول دفعة، نردّ لك كامل رسوم الاشتراك التي دفعتها، شاملة ضريبة القيمة المضافة.",
            'يُقدَّم الطلب من صفحة «الاشتراك» داخل النظام (حساب المالك)، مع ذكر السبب. ويمكن التراجع عنه حتى تنفيذ التحويل.',
            "نحوّل المبلغ خلال {$refundDays} يوم عمل من الطلب، إلى الحساب الذي دُفع منه أو بوسيلة الدفع نفسها. ويتوقف الدخول عند تنفيذ الاسترداد.",
            'يشمل الضمان رسوم الاشتراك فقط، ولا يشمل الأجهزة والطابعات وأجهزة الدفع، ولا رسوم الأطراف الأخرى مثل بوابات الدفع والرسائل النصية ومزودي الربط.',
            'الضمان مرة واحدة لكل منشأة (سجل تجاري أو رقم ضريبي)، ولا يشمل اشتراكًا جديدًا بعد استرداد سابق.',
            'لا ينطبق الضمان على اشتراك أُوقف لمخالفة هذه الشروط، مثل الاحتيال أو إعادة بيع الخدمة أو إساءة الاستخدام المتعمدة.',
        ]],
        ['cancel', 'الإلغاء في أي وقت', [
            'لك أن تلغي اشتراكك في أي وقت دون رسوم. وبعد انتهاء مدة الضمان يبقى الاشتراك فعالًا حتى نهاية الفترة المدفوعة ثم يتوقف دون تجديد، ولا يُسترد ما دُفع عنها.',
            'الاشتراك الذي لم تُدفع أول دفعة منه يُلغى فورًا.',
        ]],
        ['data', 'بياناتك', [
            'بياناتك ملك لك. صدّر ما تحتاجه منها (التقارير والفواتير والعملاء) قبل توقف الدخول.',
            'بعد الإلغاء أو الانتهاء نحتفظ ببياناتك 90 يومًا لتعود إليها إن اشتركت من جديد، ثم نحذفها بطلبك أو بانتهاء المدة.',
            'حفظ الفواتير الضريبية التي أصدرتها للمدة التي تشترطها هيئة الزكاة والضريبة والجمارك مسؤوليتك.',
        ]],
        ['use', 'الاستخدام المقبول', [
            'أنت مسؤول عن صحة بياناتك وفواتيرك وأسعارك، وعن المستخدمين الذين تضيفهم وصلاحياتهم.',
            'لا يجوز استخدام النظام في نشاط مخالف للأنظمة، ولا محاولة الوصول إلى بيانات متاجر أخرى. ولنا إيقاف المتجر المخالف بعد إشعار مالكه.',
        ]],
        ['changes', 'تعديل الشروط', [
            'نُشعر المالكين بأي تعديل جوهري قبل تطبيقه بثلاثين يومًا على الأقل. وتعديل السعر يسري من الفترة التالية، ولا يمس فترة دفعت ثمنها.',
            "للاستفسار: {$email}",
        ]],
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $en ? 'ltr' : 'rtl' }}">
<head>
    <link rel="icon" type="image/png" href="{{ asset('brand/favicon.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('brand/apple-touch-icon.png') }}">
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('الشروط والأحكام') }} — {{ $app }}</title>
    <script>
        if (localStorage.theme === 'dark' || (!('theme' in localStorage) && matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        }
    </script>
    <link rel="alternate" hreflang="ar" href="{{ route('terms') }}">
    <link rel="alternate" hreflang="en" href="{{ route('terms.en') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-white font-sans text-slate-800 antialiased dark:bg-slate-950 dark:text-slate-100">
<header class="border-b border-slate-200 dark:border-slate-800">
    <div class="mx-auto flex max-w-3xl items-center gap-3 px-4 py-3">
        <a href="{{ route($en ? 'welcome.en' : 'welcome') }}" class="flex items-center gap-2 font-bold">
            <x-brand-mark class="grid size-9 place-items-center rounded-xl bg-brand-600 text-lg text-on-brand" />
            <span>{{ $app }}</span>
        </a>
        <a href="{{ route($en ? 'terms' : 'terms.en') }}" hreflang="{{ $en ? 'ar' : 'en' }}" lang="{{ $en ? 'ar' : 'en' }}" class="ms-auto rounded-full px-3 py-1.5 text-sm text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800">{{ $en ? 'العربية' : 'English' }}</a>
    </div>
</header>
<main class="mx-auto max-w-3xl px-4 py-10">
    <h1 class="text-3xl font-extrabold">{{ __('الشروط والأحكام') }}</h1>
    <p class="mt-2 text-sm text-slate-500">{{ __('تنظّم هذه الشروط اشتراكك في :app، وفيها سياسة الاسترداد والإلغاء.', ['app' => $app]) }}</p>
    <nav class="mt-6 flex flex-wrap gap-2 text-sm">
        @foreach ($sections as [$id, $title])
            <a href="#{{ $id }}" class="rounded-full bg-slate-100 px-3 py-1 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700">{{ $title }}</a>
        @endforeach
    </nav>
    @foreach ($sections as [$id, $title, $paras])
        <section id="{{ $id }}" @class(['mt-8 scroll-mt-6', 'rounded-2xl border border-slate-900 p-5 dark:border-white' => $id === 'refund'])>
            <h2 class="text-xl font-bold">{{ $title }}</h2>
            <ol class="mt-3 list-decimal space-y-2 ps-5 leading-relaxed text-slate-700 dark:text-slate-300">
                @foreach ($paras as $p)<li>{{ $p }}</li>@endforeach
            </ol>
        </section>
    @endforeach
</main>
<footer class="border-t border-slate-200 py-6 text-center text-sm text-slate-500 dark:border-slate-800">© {{ now()->year }} {{ $app }}</footer>
</body>
</html>
