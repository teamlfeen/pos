@php
    $en = app()->getLocale() === 'en';
    $app = \App\Support\Brand::name();
    // التواصل: بريد الدعم، وإلا جواله، وإلا صفحة طلب البيانات
    $email = config('platform.support_email') ?: (config('platform.support_phone') ?: route($en ? 'data-request.en' : 'data-request'));
    $co = config('platform.company')['name'] ?: $app;
    $legal = $en ? config('platform.company.legal_en') : config('platform.company.legal'); // مزوّد الخدمة النظامي
    // الأقسام: [المعرّف، العنوان، الفقرات]. النص الرسمي بالعربية، والإنجليزي ترجمة له
    $sections = $en ? [
        ['who', 'Who we are', [
            "{$app} is a point-of-sale and business management system operated by {$co}. This policy explains what personal data we collect when you use the platform, why, and who can see it.",
            "For any privacy question or request: {$email}.",
        ]],
        ['collect', 'What we collect', [
            'Account data: the name, email, mobile number and password (stored hashed, never readable) of the owner and of every user the owner adds.',
            'Business data: store name, commercial registration, VAT number, branch addresses, and the e-invoicing (ZATCA) details you enter.',
            'Payment data: online payments are made on HyperPay’s secure form. We never receive the card number; we keep only a token, the card brand and its last four digits, plus the payment record (amount, date, result).',
            'Technical data needed for security: IP address, browser type, sign-in times and an activity log of sensitive actions (such as cancelling an invoice), to protect your account and investigate misuse.',
            'Data you enter about your customers, employees and suppliers (names, mobile numbers, invoices, balances…). See «Your customers’ data» below.',
            'We do not collect data we do not need: every field has a purpose, and optional fields are marked as optional.',
        ]],
        ['why', 'Why we use it', [
            'To provide the service: sign-in, running your store, printing invoices and reports.',
            'Billing: collecting the subscription, issuing its tax invoices and processing refunds.',
            'Legal obligations: e-invoicing with ZATCA when you enable it, and keeping records as required by law.',
            'Security: preventing unauthorised access and fraud.',
            'Service messages: payment receipts, renewal reminders, password resets and important changes. We do not send marketing emails.',
        ]],
        ['customers', 'Your customers’ data', [
            'The data you enter about your customers and employees belongs to you, and you are responsible for having a lawful basis to collect it and for informing them.',
            'We process it only on your behalf to run the service, and we do not use it for any other purpose, do not contact your customers, and do not sell or share it.',
            "Store customers: the merchant may provide the service provider, the {$app} platform operated by {$legal}, with their name, phone, address and order details as far as needed to fulfil their orders, payments and deliveries.",
            'Customers who join your loyalty program through the QR code on your screen enter their own data, and you control what is collected.',
        ]],
        ['share', 'Who can see it', [
            'Only authorised staff of the platform, when needed to provide support or fix a problem.',
            'Service providers we rely on, only to the extent needed: hosting, the HyperPay payment gateway, the email provider, and ZATCA when you link e-invoicing.',
            'Competent authorities when required by law.',
            'We do not sell personal data and do not use it for advertising.',
        ]],
        ['retention', 'How long we keep it', [
            'While your subscription is active.',
            'After cancellation or expiry we keep your data for 90 days so you can return to it, then delete it on your request or at the end of that period.',
            'Payment and tax invoice records we issued to you are kept for the period required by law. Tax invoices that you issued to your customers are your responsibility to keep.',
        ]],
        ['security', 'How we protect it', [
            'Encrypted connections (HTTPS), hashed passwords, encrypted secrets (such as ZATCA keys), role-based permissions, and regular backups.',
            'Every store is isolated: a user cannot see another store’s data.',
        ]],
        ['rights', 'Your rights', [
            'Under the Saudi Personal Data Protection Law you have the right to know about the processing of your data, to obtain a copy, to correct it, and to request its deletion.',
            'Send your request from the «Data deletion request» page or by email. We reply within 30 days. Some data may be kept where the law requires it, and we will tell you which.',
        ]],
        ['children', 'Children', [
            'The platform is for businesses and for users aged 18 or over. We do not knowingly collect data from children. If you believe a child’s data was entered, contact us to delete it.',
        ]],
        ['cookies', 'Cookies', [
            'We use only cookies that are necessary for sign-in and form protection, and no advertising or tracking cookies. Details are in the Cookie policy.',
        ]],
        ['changes', 'Changes to this policy', [
            'We notify owners of any material change before it applies, and the date of the last update appears at the top of this page.',
        ]],
    ] : [
        ['who', 'من نحن', [
            "{$app} نظام نقاط بيع وإدارة منشآت تشغّله {$co}. توضح هذه السياسة البيانات الشخصية التي نجمعها عند استخدامك المنصة، وسبب جمعها، ومن يطّلع عليها.",
            "لأي سؤال أو طلب يتعلق بالخصوصية: {$email}.",
        ]],
        ['collect', 'البيانات التي نجمعها', [
            'بيانات الحساب: اسم المالك وكل مستخدم يضيفه، وبريده، وجواله، وكلمة المرور (تُحفظ مشفّرة ولا يمكن قراءتها).',
            'بيانات المنشأة: اسم المتجر، والسجل التجاري، والرقم الضريبي، وعناوين الفروع، وبيانات الربط مع الفوترة الإلكترونية (هيئة الزكاة) التي تدخلها.',
            'بيانات الدفع: يتم الدفع الإلكتروني في نموذج HyperPay الآمن، ولا نستلم رقم البطاقة، وإنما نحفظ رمزًا لها ونوعها وآخر أربعة أرقام منها، وسجل الدفعة (المبلغ والتاريخ والنتيجة).',
            'بيانات تقنية لازمة للأمان: عنوان IP، ونوع المتصفح، وأوقات الدخول، وسجل بالإجراءات الحساسة (مثل إلغاء فاتورة)، لحماية حسابك والتحقق من أي إساءة.',
            'البيانات التي تدخلها عن عملائك وموظفيك ومورديك (الأسماء، والجوالات، والفواتير، والأرصدة…)، وانظر «بيانات عملائك» أدناه.',
            'لا نجمع بيانات لا نحتاجها: لكل خانة غرض، والخانات الاختيارية موضّحة بأنها اختيارية.',
        ]],
        ['why', 'لماذا نستخدمها', [
            'تقديم الخدمة: الدخول، وتشغيل متجرك، وطباعة الفواتير والتقارير.',
            'الفوترة: تحصيل الاشتراك، وإصدار فواتيره الضريبية، ومعالجة الاسترداد.',
            'الالتزامات النظامية: الفوترة الإلكترونية مع هيئة الزكاة عند تفعيلها، وحفظ السجلات كما تطلب الأنظمة.',
            'الأمان: منع الدخول غير المصرّح به والاحتيال.',
            'رسائل الخدمة: إيصالات الدفع، وتذكير التجديد، واستعادة كلمة المرور، والتغييرات المهمة. ولا نرسل رسائل تسويقية.',
        ]],
        ['customers', 'بيانات عملائك', [
            'البيانات التي تدخلها عن عملائك وموظفيك ملك لك، وأنت المسؤول عن وجود مسوّغ نظامي لجمعها وعن إبلاغهم بذلك.',
            'نعالجها نيابة عنك فقط لتشغيل الخدمة، ولا نستخدمها لأي غرض آخر، ولا نتواصل مع عملائك، ولا نبيعها ولا نشاركها.',
            "عملاء المتاجر: يحق للتاجر تزويد مزوّد الخدمة، منصة {$app} التي تشغّلها {$legal}، بأسمائهم وجوالاتهم وعناوينهم وتفاصيل طلباتهم بالقدر اللازم لتنفيذ طلباتهم والدفع والتوصيل.",
            'العملاء الذين ينضمون إلى برنامج ولائك عبر رمز QR على شاشتك يدخلون بياناتهم بأنفسهم، وأنت من يحدد ما يُجمع.',
        ]],
        ['share', 'من يطّلع عليها', [
            'موظفو المنصة المخوّلون فقط، عند الحاجة لتقديم الدعم أو إصلاح مشكلة.',
            'مزوّدو الخدمات الذين نعتمد عليهم، بقدر الحاجة فقط: الاستضافة، وبوابة الدفع HyperPay، ومزوّد البريد، وهيئة الزكاة عند ربط الفوترة الإلكترونية.',
            'الجهات المختصة عندما يطلب النظام ذلك.',
            'لا نبيع البيانات الشخصية ولا نستخدمها للإعلان.',
        ]],
        ['retention', 'مدة الاحتفاظ', [
            'طوال مدة اشتراكك.',
            'بعد الإلغاء أو الانتهاء نحتفظ ببياناتك 90 يومًا لتعود إليها، ثم نحذفها بطلبك أو بانتهاء المدة.',
            'سجلات الدفع والفواتير الضريبية التي أصدرناها لك تُحفظ المدة التي يطلبها النظام. أما الفواتير الضريبية التي أصدرتها لعملائك فحفظها مسؤوليتك.',
        ]],
        ['security', 'كيف نحميها', [
            'اتصال مشفّر (HTTPS)، وكلمات مرور مشفّرة، وأسرار مشفّرة (مثل مفاتيح هيئة الزكاة)، وصلاحيات حسب الدور، ونسخ احتياطية منتظمة.',
            'كل متجر معزول: لا يرى مستخدم بيانات متجر آخر.',
        ]],
        ['rights', 'حقوقك', [
            'لك وفق نظام حماية البيانات الشخصية في المملكة الحق في العلم بمعالجة بياناتك، والحصول على نسخة منها، وتصحيحها، وطلب حذفها.',
            'أرسل طلبك من صفحة «طلب حذف البيانات» أو بالبريد، ونرد خلال 30 يومًا. وقد نحتفظ ببعض البيانات إذا أوجب النظام ذلك، ونبيّنها لك.',
        ]],
        ['children', 'الأطفال', [
            'المنصة للمنشآت ولمن بلغ 18 عامًا. ولا نجمع عن قصد بيانات الأطفال، وإن رأيت أن بيانات طفل أُدخلت فتواصل معنا لحذفها.',
        ]],
        ['cookies', 'الكوكيز', [
            'نستخدم كوكيز ضرورية فقط لتسجيل الدخول وحماية النماذج، ولا نستخدم كوكيز إعلانية أو تتبع. التفاصيل في سياسة الكوكيز.',
        ]],
        ['changes', 'تعديل السياسة', [
            'نُشعر المالكين بأي تعديل جوهري قبل تطبيقه، ويظهر تاريخ آخر تحديث أعلى هذه الصفحة.',
        ]],
    ];
@endphp
@include('platform.legal', [
    'title' => __('سياسة الخصوصية'),
    'intro' => __('ما البيانات التي نجمعها، ولماذا، ومن يطّلع عليها، وحقوقك فيها.'),
    'updated' => '2026-11-29',
    'route' => 'privacy', 'boxed' => 'rights',
])
