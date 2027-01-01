<?php

// الدفع الإلكتروني لاشتراك المنصة والإضافات المدفوعة عبر HyperPay (واجهة COPYandPAY). الشرح في docs/PAYMENTS.md
return [
    // test = بيئة الاختبار (eu-test.oppwa.com)، live = الإنتاج (eu-prod.oppwa.com)،
    // simulator = محاكي محلي بلا اتصال بـ HyperPay (يعمل في APP_ENV=local أو testing فقط) لتجربة المسار كاملًا قبل وصول المفاتيح
    'mode' => env('HYPERPAY_MODE', 'test'),

    // دفع اشتراكات المنصة إلكترونيًا قبل أن يُضبط من لوحة المنصة (TAS-3067): مطفأ افتراضيًا
    'billing_online' => (bool) env('BILLING_ONLINE', false),

    'urls' => [
        'test' => 'https://eu-test.oppwa.com',
        'live' => 'https://eu-prod.oppwa.com',
        'simulator' => 'https://simulator.hyperpay.local',
    ],

    // Access Token (Bearer) من لوحة HyperPay
    'token' => env('HYPERPAY_TOKEN'),

    // Entity ID لكل وسيلة (تعطيها HyperPay منفصلة في السعودية). الوسيلة بلا Entity ID لا تظهر للمالك
    'entities' => [
        'mada' => env('HYPERPAY_ENTITY_MADA'),
        'card' => env('HYPERPAY_ENTITY_CARD'), // فيزا وماستركارد
        'applepay' => env('HYPERPAY_ENTITY_APPLEPAY'),
        'default' => env('HYPERPAY_ENTITY_DEFAULT'), // اختياري: نموذج متعدد العلامات، يُستخدم لفيزا وماستركارد إن لم يكن لها Entity خاص
    ],

    // Entity للخصم المتكرر من البطاقة المحفوظة (MIT) إن أعطتكم HyperPay واحدًا خاصًا به، وإلا يُستخدم Entity وسيلة البطاقة نفسها
    'recurring_entities' => [
        'mada' => env('HYPERPAY_ENTITY_MADA_RECURRING'),
        'card' => env('HYPERPAY_ENTITY_CARD_RECURRING'),
    ],

    // مفتاح فك تشفير الـ webhook (Secret بصيغة hex من لوحة HyperPay ← Webhooks)
    'webhook_secret' => env('HYPERPAY_WEBHOOK_SECRET'),

    'currency' => 'SAR',

    // نوع التعليمات الدائمة للخصم المتكرر: RECURRING (مبلغ ومدة ثابتان، وهو الاشتراك) أو UNSCHEDULED
    'standing_instruction_type' => env('HYPERPAY_SI_TYPE', 'RECURRING'),

    // في بيئة الاختبار فقط: testMode (INTERNAL = محاكي 3DS لدى HyperPay، وهو ما تعمل به إقامتك؛
    // EXTERNAL يوجّه 3DS إلى MIGS لدى Mastercard وقد توقف، فلا يكتمل الدفع)، ومحاكاة 3DS2 للبطاقات
    'test_mode' => env('HYPERPAY_TEST_MODE', 'INTERNAL'),

    // صفحة الدفع لدى HyperPay تنتهي بعد 30 دقيقة: بعد هذه المدة تُتابَع الدفعة المتروكة بالبحث بمرجعها
    'abandoned_after_minutes' => (int) env('HYPERPAY_ABANDONED_AFTER_MINUTES', 35),

    // بادئات بطاقات مدى (أول 6 أرقام، القائمة المنشورة لشبكة مدى): بها يعرف نموذج الدفع في المتصفح أن البطاقة مدى
    // فيُنشأ الـ checkout بـ Entity مدى، وما سواها بـ Entity البطاقات (TAS-3015). تُحدَّث هنا عند صدور بادئات جديدة
    'mada_bins' => [
        '400861', '401757', '406136', '406996', '407197', '407395', '409201', '410685', '410834', '412565', '417633', '419593', '420132', '421141',
        '422817', '422818', '422819', '428331', '428671', '428672', '428673', '431361', '432328', '434107', '439954', '440533', '440647', '440795',
        '445564', '446393', '446404', '446672', '455036', '455708', '457865', '457997', '458456', '462220', '468540', '468541', '468542', '468543',
        '474491', '483010', '483011', '483012', '484783', '486094', '486095', '486096', '489317', '489318', '489319', '493428', '504300', '506968',
        '508160', '513213', '520058', '521076', '524130', '524514', '529415', '529741', '530060', '530906', '531095', '531196', '532013', '535825',
        '535989', '536023', '537767', '539931', '543085', '543357', '549760', '554180', '555610', '557606', '558848', '585265', '588845', '588846',
        '588847', '588848', '588849', '588850', '588851', '588982', '588983', '589005', '589206', '604906', '605141', '636120', '968201', '968202',
        '968203', '968204', '968205', '968206', '968207', '968208', '968209', '968210', '968211',
    ],

    // اسم المتجر في نافذة Apple Pay
    'display_name' => env('HYPERPAY_DISPLAY_NAME', env('APP_NAME', 'LFEEN')),

    // التجديد التلقائي: أول محاولة قبل نهاية الفترة بكذا ساعة، ثم إعادة المحاولة بعد كذا ساعة من كل فشل
    'renew_before_hours' => (int) env('HYPERPAY_RENEW_BEFORE_HOURS', 24),
    'retry_hours' => [24, 24, 24],
];
