<?php

// بوابة دفع لفين (Lfeen Payments API v1، TAS-2851 / TAS-3023 لدى لفين). الشرح في docs/PAYMENTS.md
return [
    // mock = محاكي داخل التطبيق بلا اتصال بالشبكة (حتى يُفتح الـ Sandbox)، test = pay-test، live = الإنتاج.
    // المحفوظ من لوحة المنصة يتقدّم على هذا
    'mode' => env('LFEEN_PAY_MODE', 'mock'),

    // جذر الـ API لكل بيئة (يمكن تغييره من لوحة المنصة). LFEEN_PAY_BASE_URL بديل مركزي لبيئتي test وlive
    'base_url' => env('LFEEN_PAY_BASE_URL'),
    'urls' => [
        'mock' => 'https://lfeen-payments.mock/v1',
        'test' => env('LFEEN_PAY_TEST_URL', 'https://test-api.lfeen.com/api/lfeen-payments/v1'),
        'live' => env('LFEEN_PAY_LIVE_URL', 'https://api.lfeen.com/api/lfeen-payments/v1'),
    ],

    // بيانات العميل (client_credentials): cli_test_… للتجربة وcli_live_… للإنتاج
    'client_id' => env('LFEEN_PAY_CLIENT_ID'),
    'client_secret' => env('LFEEN_PAY_CLIENT_SECRET'),
    'scope' => env('LFEEN_PAY_SCOPE'),
    // سر توقيع الإشعارات (Lfeen-Signature: t=…,v1=HMAC-SHA256(t.body)). يصل من لفين عند تسجيل رابط الإشعارات
    // (PUT webhook_endpoint) أو تبديل السر، ويُحفظ مشفّرًا من اللوحة؛ هذا للإعداد اليدوي فقط
    'webhook_secret' => env('LFEEN_PAY_WEBHOOK_SECRET'),
    // منشأة المنصة نفسها لدى لفين (mer_…): تستلم دفعات الاشتراكات والإضافات من صفحة الدفع لدى لفين (TAS-3042)
    'billing_merchant' => env('LFEEN_PAY_BILLING_MERCHANT'),

    // رابط الإشعارات العام الذي يُسجَّل لدى لفين (PUT webhook_endpoint). فارغ = مسار payments.lfeen.webhook على نطاق النظام
    'webhook_url' => env('LFEEN_PAY_WEBHOOK_URL'),

    // مفتاح تشفير مستقل لأسرار لفين المحفوظة من اللوحة (base64:… بطول 32 بايت). إن لم يُضبط يُشتق من APP_KEY بـ HKDF
    // فيبقى مختلفًا عن مفتاح التطبيق نفسه
    'encryption_key' => env('LFEEN_PAY_KEY'),

    // يُجدَّد التوكن قبل انتهائه بهذه المدة
    'refresh_before' => 120,

    'timeout' => 20,

    // إعادة المحاولة التلقائية لطلبات القراءة عند 429/503 إذا كانت Retry-After لا تتجاوز هذا (بالثواني)
    'max_auto_retry_after' => 3,

    // المحاكي: بيانات دخوله الثابتة ومدة توكنه
    'mock' => [
        'client_id' => 'cli_test_sabeel_mock',
        'client_secret' => 'sec_test_sabeel_mock',
        'token_ttl' => 3600,
        'webhook_secret' => 'whsec_test_sabeel_mock',
        // بعد إدخال البطاقة تبقى الدفعة processing هذه المدة ثم تصير succeeded (لصفحة «جارٍ التأكيد»)
        'confirm_seconds' => 3,
        // رفض البنك لا يُنهي الدفعة (TAS-3423 لدى لفين): تعود requires_payment مع last_payment_error، وتصير failed بعد هذا العدد من الرفض
        'max_attempts' => 3,
    ],

    // الدفع داخل الصفحة (TAS-3193): ورقة لفين (lfeen-pay.js من أصل checkout_url نفسه، ‎/c/v1/‎) تُفتح على صفحتنا بدل التحويل.
    // تُستعمل فقط إن كان checkout_url على أحد هذه الأصول، وإلا التحويل كما كان (المحاكي مثلًا). LFEEN_PAY_EMBED=false يوقفها
    'embed' => (bool) env('LFEEN_PAY_EMBED', true),
    'embed_hosts' => ['pay.lfeen.com', 'pay-test.lfeen.com'],

    // مهلة صفحة الدفع لدى لفين بالدقائق (تُرسل expires_in)، وتوقيع الإشعارات يُرفض إن كان أقدم من tolerance ثانية
    'checkout_minutes' => 30,
    'webhook_tolerance' => 300,
];
