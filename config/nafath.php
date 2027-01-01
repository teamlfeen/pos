<?php

// نفاذ عند طلب التوثيق (TAS-2961) بالطريقة نفسها في باك إند لفين/إقامتك (NafathGateway):
// POST {base_url}/api/v1/mfa/request?local=ar&requestId=<uuid> بجسم {nationalId, service} → {transId, random}،
// والحالة من api/v1/mfa/request/status، وبيانات المالك من رمز JWT موقّع يصل إلى رابط الاستدعاء /nafath/callback (مفاتيحه من api/v1/mfa/jwk).
// off = بلا نفاذ (السلوك الحالي: الاسم يُكتب يدويًا)، live = نفاذ الحقيقي، mock = نجاح تلقائي للتجربة (لا يعمل على الإنتاج).
return [
    'mode' => env('NAFATH_MODE', 'off'),
    'base_url' => env('NAFATH_BASE_URL'),
    'app_id' => env('NAFATH_APP_ID'),
    'app_key' => env('NAFATH_APP_KEY'),
    'service' => env('NAFATH_SERVICE', 'RequestDigitalServicesEnrollment'),
    'locale' => env('NAFATH_LOCALE', 'ar'),
    // عنوان IP الخادم الذي سجّلته نفاذ، ويُرسل في X-Forwarded-For بعد IP المستخدم
    'platform_ip' => env('NAFATH_PLATFORM_IP'),
    // خادم الخروج (TAS-3073): نفاذ لا يقبل إلا العنوان المسجَّل في قائمته البيضاء، وهو خادم لفين، فتمرّ الطلبات عبر وسيط عليه
    // (http://user:pass@host:port، نفق CONNECT إلى نفاذ فقط). وrequire_proxy يوقف الوضع الحقيقي إن لم يُضبط الوسيط.
    'proxy' => env('NAFATH_PROXY'),
    'require_proxy' => (bool) env('NAFATH_REQUIRE_PROXY', true),
    // التحقق من توقيع الرمز إلزامي خارج بيئة التطوير
    'verify_jwt' => (bool) env('NAFATH_VERIFY_JWT', true),
    'timeout' => (int) env('NAFATH_TIMEOUT', 20),
    // مهلة الطلب في تطبيق نفاذ (ثوانٍ)
    'expires' => (int) env('NAFATH_EXPIRES', 180),
    // طلبات نفاذ لكل منشأة في الساعة (كل طلب يصل جوال صاحب الهوية)
    'per_hour' => (int) env('NAFATH_PER_HOUR', 5),
    // موديول Lfeen Identity (TAS-3228): لفين تكلّم نفاذ من عنوانها المسجّل، ونحن عميل OAuth2 لديها (معرّف وسر منفصلان عن بوابة الدفع).
    // متى ضُبط المعرّف والسر صار هو المسار، ولا حاجة إلى مفاتيح نفاذ ولا إلى الوسيط. التيست: https://test-api.lfeen.com/api/lfeen-identity/v1
    'identity_url' => env('LFEEN_IDENTITY_URL', 'https://api.lfeen.com/api/lfeen-identity/v1'),
    'identity_client_id' => env('LFEEN_IDENTITY_CLIENT_ID'),
    'identity_client_secret' => env('LFEEN_IDENTITY_CLIENT_SECRET'),
    'identity_webhook_secret' => env('LFEEN_IDENTITY_WEBHOOK_SECRET'),
];
