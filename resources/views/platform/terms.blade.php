@php
    $en = app()->getLocale() === 'en';
    $app = \App\Support\Brand::name();
    // التواصل: بريد الدعم، وإلا جواله، وإلا صفحة طلب البيانات
    $email = config('platform.support_email') ?: (config('platform.support_phone') ?: route($en ? 'data-request.en' : 'data-request'));
    $legal = $en ? config('platform.company.legal_en') : config('platform.company.legal'); // مزوّد الخدمة النظامي
    $unified = \App\Platform\ServicePricing::unified() && \App\Platform\ServicePricing::activeKeys(); // السعر الأساسي الموحد (TAS-3635)
    // الأقسام: [المعرّف، العنوان، الفقرات]. النص الرسمي بالعربية، والإنجليزي ترجمة له
    $sections = $en ? [
        ['subscription', 'Subscription and payment', [
            $unified
                ? "{$app} has one base price for every type of business. It covers its core services for one branch with the registers and users included in it, and is paid monthly or yearly: the first year has its price, and each yearly renewal after it costs less. Extra branches, registers and users beyond what is included, and paid add-ons, are charged at the prices published on the pricing page. Prices are in Saudi riyals and exclude VAT."
                : "{$app} is offered as one subscription that includes every feature of the system, paid monthly, yearly or every two years; the longer the period, the lower the monthly price. Prices are in Saudi riyals and exclude VAT.",
            "A store registered on the website starts with a free trial of {$trialText} from the moment of registration, with every feature and no payment. We remind you one day before it ends; when it ends, access stops until you pay the subscription online (mada, Visa or Mastercard), and your data stays saved. The free trial is offered once per establishment.",
            'If you pay before the trial ends, the paid period starts when the trial ends, so you lose none of it.',
            'Each payment extends the subscription for the period you chose, starting from the end of the current period.',
        ]],
        ['renewal', 'Online payment and automatic renewal', [
            'Online payments are processed by HyperPay, a payment gateway licensed by the Saudi Central Bank. Card details are entered on HyperPay’s secure form; we never receive or store the card number, only a token and the last four digits.',
            'Automatic renewal applies only if you choose to save your card when paying. The same amount for the same period is then charged to the saved card shortly before each period ends (up to 24 hours before), and you are notified by e-mail and in the system after every charge.',
            'If a renewal charge fails, we retry once a day up to three times and notify you each time. If all attempts fail, automatic renewal stops and you can pay with another card before the grace period ends.',
            'You can stop automatic renewal or delete the saved card at any time from the Subscription page. Stopping it does not cancel the subscription: it stays active until the end of the paid period. Cancelling the subscription stops automatic renewal.',
            'All subscription payments are made online by card; we do not accept bank transfers.',
        ]],
        ['addons', 'Paid add-ons', [
            'Some add-ons may carry a separate monthly or yearly fee shown in the Add-ons section before you subscribe. Each paid add-on has its own period and renews automatically from the saved card like the subscription, and you can stop its renewal at any time.',
            'When a paid add-on expires its screens are hidden and its data is kept, and they return as soon as you renew it.',
        ]],
        ['refund', 'Full refund guarantee (one month)', [
            "If you cancel within one month ({$guaranteeDays} days) of your first payment, we refund every subscription fee you have paid, including VAT, whatever the subscription period you chose. After that month the guarantee ends, even if the paid period is longer.",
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
            "The merchant may provide the service provider, the {$app} platform operated by {$legal}, with the data of its customers and their orders as far as needed to run the store and fulfil orders, payments and deliveries. The platform processes it on the merchant's behalf under the privacy policy.",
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
            $unified
                ? "لـ{$app} سعر أساسي واحد لكل الأنشطة، يشمل خدماته الأساسية لفرع واحد بما فيه من صناديق ومستخدمين، ويُدفع شهريًا أو سنويًا: للسنة الأولى سعرها، ولكل تجديد سنوي بعدها سعر أقل. وتُحسب الفروع والصناديق والمستخدمون فوق المشمول، والإضافات المدفوعة، بأسعارها المعلنة في صفحة الأسعار. والأسعار بالريال السعودي ولا تشمل ضريبة القيمة المضافة."
                : "يُقدَّم {$app} اشتراكًا واحدًا يشمل كل مزايا النظام، ويُدفع شهريًا أو سنويًا أو كل سنتين، وكلما طالت المدة قلّ سعر الشهر. والأسعار بالريال السعودي ولا تشمل ضريبة القيمة المضافة.",
            "يبدأ المتجر الذي يُسجَّل من الموقع بتجربة مجانية مدتها {$trialText} من لحظة التسجيل، بكل المزايا ودون دفع. نذكّرك قبل نهايتها بيوم، وعند نهايتها يتوقف الدخول حتى تدفع الاشتراك إلكترونيًا (مدى أو فيزا أو ماستركارد)، وتبقى بياناتك محفوظة. والتجربة المجانية مرة واحدة لكل منشأة.",
            'إن دفعت قبل نهاية التجربة تبدأ الفترة المدفوعة عند نهايتها، فلا يضيع منها شيء.',
            'كل دفعة تمدّد الاشتراك للمدة التي اخترتها، بدءًا من نهاية الفترة الحالية.',
        ]],
        ['renewal', 'الدفع الإلكتروني والتجديد التلقائي', [
            'تُعالَج المدفوعات الإلكترونية عبر HyperPay، وهي بوابة دفع مرخّصة من البنك المركزي السعودي. تُدخل بيانات البطاقة في نموذج HyperPay الآمن، ولا نستلم رقم البطاقة ولا نحفظه، وإنما نحفظ رمزًا لها وآخر أربعة أرقام منها.',
            'لا يعمل التجديد التلقائي إلا إذا اخترت حفظ البطاقة عند الدفع. وعندها يُخصم المبلغ نفسه للمدة نفسها من البطاقة المحفوظة قبيل نهاية كل فترة (حتى 24 ساعة قبلها)، ونبلغك بالبريد وداخل النظام بعد كل خصم.',
            'إن تعذّر خصم التجديد نعيد المحاولة مرة كل يوم حتى ثلاث مرات ونبلغك في كل مرة. فإن فشلت كلها توقف التجديد التلقائي، ولك أن تدفع ببطاقة أخرى قبل انتهاء مهلة السداد.',
            'لك أن توقف التجديد التلقائي أو تحذف البطاقة المحفوظة في أي وقت من صفحة «الاشتراك». وإيقافه لا يلغي الاشتراك، بل يبقى فعالًا حتى نهاية الفترة المدفوعة. وإلغاء الاشتراك يوقف التجديد التلقائي.',
            'تُدفع كل دفعات الاشتراك إلكترونيًا بالبطاقة، ولا نقبل التحويل البنكي.',
        ]],
        ['addons', 'الإضافات المدفوعة', [
            'قد تكون لبعض الإضافات رسوم شهرية أو سنوية مستقلة تظهر في قسم «الإضافات» قبل الاشتراك فيها. ولكل إضافة مدفوعة مدتها الخاصة، وتتجدد تلقائيًا من البطاقة المحفوظة كالاشتراك، ولك أن توقف تجديدها في أي وقت.',
            'إذا انتهت مدة إضافة مدفوعة أُخفيت شاشاتها وبقيت بياناتها محفوظة، وتعود فور تجديدها.',
        ]],
        ['refund', 'ضمان الاسترداد الكامل (شهر واحد)', [
            "إن ألغيت اشتراكك خلال شهر ({$guaranteeDays} يومًا) من أول دفعة، نردّ لك كامل رسوم الاشتراك التي دفعتها، شاملة ضريبة القيمة المضافة، أيًّا كانت مدة الاشتراك التي اخترتها. وينتهي الضمان بانتهاء هذا الشهر ولو كانت المدة المدفوعة أطول.",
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
            "يحق للتاجر تزويد طرف ثالث هو مزوّد الخدمة، منصة {$app} التي تشغّلها {$legal}، ببيانات عملائه وطلباتهم بالقدر اللازم لتشغيل المتجر وتنفيذ الطلبات والدفع والتوصيل، وتعالجها المنصة نيابة عنه وفق سياسة الخصوصية.",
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
@include('platform.legal', [
    'title' => __('الشروط والأحكام'),
    'intro' => __('تنظّم هذه الشروط اشتراكك في :app، وفيها سياسة الاسترداد والإلغاء.', ['app' => $app]),
    'route' => 'terms', 'boxed' => 'refund',
])
