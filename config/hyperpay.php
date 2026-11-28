<?php

// الدفع الإلكتروني لاشتراك المنصة والإضافات المدفوعة عبر HyperPay (واجهة COPYandPAY). الشرح في docs/PAYMENTS.md
return [
    // test = بيئة الاختبار (eu-test.oppwa.com)، live = الإنتاج (eu-prod.oppwa.com)،
    // simulator = محاكي محلي بلا اتصال بـ HyperPay (يعمل في APP_ENV=local أو testing فقط) لتجربة المسار كاملًا قبل وصول المفاتيح
    'mode' => env('HYPERPAY_MODE', 'test'),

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

    // في بيئة الاختبار فقط: testMode لبطاقات فيزا وماستركارد (تطلبه HyperPay)، ومحاكاة 3DS2
    'test_mode' => env('HYPERPAY_TEST_MODE', 'EXTERNAL'),

    // اسم المتجر في نافذة Apple Pay
    'display_name' => env('HYPERPAY_DISPLAY_NAME', env('APP_NAME', 'Sabeel')),

    // التجديد التلقائي: أول محاولة قبل نهاية الفترة بكذا ساعة، ثم إعادة المحاولة بعد كذا ساعة من كل فشل
    'renew_before_hours' => (int) env('HYPERPAY_RENEW_BEFORE_HOURS', 24),
    'retry_hours' => [24, 24, 24],
];
