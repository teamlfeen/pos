<?php

// رمز التحقق عبر أبشر (TAS-3220) بالطريقة نفسها في باك إند لفين/إقامتك (AbsherGateway):
// خدمة SOAP من وزارة الداخلية: POST {base_url}{endpoint} بالعملية sendOTPWithDynamicTemplate وشهادة عميل (mTLS).
// الخادم يولّد الرمز ويرسله مع رقم الهوية، فيصل برسالة إلى الجوال المسجّل في أبشر لصاحب الهوية (لا إلى جوال يكتبه المستخدم).
// أبشر يرد بـ status 0 ورقم العملية عند النجاح، ولا يعيد أي بيانات شخصية.
// off = بلا أبشر، live = أبشر الحقيقي، mock = الرمز يظهر في الصفحة للتجربة (لا يعمل على الإنتاج).
// ما يُحفظ من لوحة المنصة («التكاملات» ← «أبشر») يتقدّم على هذه القيم.
return [
    'mode' => env('ABSHER_MODE', 'off'),
    'base_url' => env('ABSHER_BASE_URL', 'https://otp.absher.sa/'),
    'endpoint' => env('ABSHER_ENDPOINT', 'AbsherOTPService'),
    'soap_action' => env('ABSHER_SOAP_ACTION', 'http://www.moi.gov.sa/absher/otp/AbsherOTP/sendOTPWithDynamicTemplate'),
    'client_id' => env('ABSHER_CLIENT_ID'),
    'client_authorization' => env('ABSHER_CLIENT_AUTHORIZATION'),
    // قالب الرسالة المسجّل لدى أبشر، ونصه في Param1
    'template_id' => env('ABSHER_TEMPLATE_ID'),
    'reason' => env('ABSHER_REASON', 'IDENTITY_VERIFICATION'),
    'message_ar' => env('ABSHER_MESSAGE_AR', 'التحقق من هوية التاجر في نظام لفين'),
    'message_en' => env('ABSHER_MESSAGE_EN', 'LFEEN merchant identity verification'),
    // شهادة العميل (‎.p12 أو ‎.pfx أو PEM) وكلمة مرورها
    'cert_path' => env('ABSHER_CERT_PATH'),
    'cert_password' => env('ABSHER_CERT_PASSWORD'),
    // خادم الخروج إن كان أبشر يقبل عنوانًا مسجّلًا فقط (http://user:pass@host:port، نفق CONNECT)
    'proxy' => env('ABSHER_PROXY'),
    'timeout' => (int) env('ABSHER_TIMEOUT', 20),
    // صلاحية الرمز (دقائق)، والمحاولات الخاطئة قبل القفل، ومدة القفل (دقائق)
    'ttl' => (int) env('ABSHER_OTP_TTL', 5),
    'max_attempts' => (int) env('ABSHER_MAX_ATTEMPTS', 5),
    'lock_minutes' => (int) env('ABSHER_LOCK_MINUTES', 15),
    // رسائل لكل منشأة في الساعة (كل رسالة طلب مدفوع لدى أبشر)
    'per_hour' => (int) env('ABSHER_PER_HOUR', 6),
];
