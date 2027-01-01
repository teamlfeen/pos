<?php

// التحقق الآلي من الآيبان عند مزوّد vIBAN (TAS-2960)، بالطريقة نفسها في باك إند لفين/إقامتك:
// يُرسل الآيبان مع رقم المالك (الرقم الموحد للمنشأة، أو هوية صاحب وثيقة العمل الحر)، فيؤكد البنك أن الحساب له ويعيد اسمه.
// off = بلا تحقق آلي (تراجع المنصة الشهادة يدويًا)، live = المزوّد الحقيقي، mock = نجاح دائم للتجربة (لا يعمل على الإنتاج).
// ما يُحفظ من لوحة المنصة («مدفوعات المتاجر» ← «الإعداد») يتقدّم على هذه القيم.
return [
    'mode' => env('IBAN_VERIFY_MODE', 'off'),
    'base_url' => env('IBAN_VERIFY_URL'),
    'endpoint' => env('IBAN_VERIFY_ENDPOINT', '/api/validate'),
    'app_id' => env('IBAN_VERIFY_APP_ID'),
    'app_key' => env('IBAN_VERIFY_APP_KEY'),
    'timeout' => (int) env('IBAN_VERIFY_TIMEOUT', 20),
    // محاولات التحقق لكل منشأة في الساعة (كل محاولة طلب مدفوع عند المزوّد)
    'attempts_per_hour' => (int) env('IBAN_VERIFY_ATTEMPTS', 5),
];
