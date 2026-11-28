<?php

// إعدادات المنصة (الاشتراكات والتسجيل الذاتي)
return [
    'trial_days' => (int) env('PLATFORM_TRIAL_DAYS', 14),
    'grace_days' => (int) env('PLATFORM_GRACE_DAYS', 3), // بعد انتهاء الفترة المدفوعة قبل إيقاف الدخول
    'signup_enabled' => (bool) env('PLATFORM_SIGNUP', true),
    'support_email' => env('PLATFORM_SUPPORT_EMAIL', 'support@sabeel.test'),
    'support_phone' => env('PLATFORM_SUPPORT_PHONE', '920000000'),
    'bank' => [
        'name' => env('PLATFORM_BANK_NAME', 'مصرف الراجحي'),
        'holder' => env('PLATFORM_BANK_HOLDER', 'شركة سبيل للتقنية'),
        'iban' => env('PLATFORM_BANK_IBAN', 'SA0000000000000000000000'),
    ],
];
