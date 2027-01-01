<?php

/*
 * نير باي (NearPay Terminal SDK): الدفع بالبطاقة على جوال الموظف نفسه (SoftPOS، TAS-4030).
 *
 * تطبيق «لفين — الموظف» على أندرويد يقرأ البطاقة بـ NFC عبر Terminal SDK، ثم يرجع النتيجة إلى الخادم
 * كما ترجعها أجهزة الشبكة المربوطة (TerminalPaymentService::bridgeResult)، فتعتمد عليها الفاتورة.
 *
 * ما يخص المنصة هنا (من حساب المنصة في نير باي وGoogle Cloud)، وما يخص التاجر في إعداد جهاز الشبكة:
 * رقم الجهاز TID، وبيئة الحساب، وطريقة الدخول، ومفتاح توقيع JWT من لوحة نير باي (مشفّر في connection).
 */

return [
    // بيئة الحساب الافتراضية للجهاز الجديد: sandbox للتجربة، وproduction للحساب الحقيقي
    'environment' => env('NEARPAY_ENVIRONMENT', 'sandbox'),

    // رقم مشروع Google Cloud المفعّل فيه Play Integrity (إلزامي عند نير باي)، ومفتاح Huawei Safety Detect (اختياري)
    'google_cloud_project_number' => env('NEARPAY_GCP_PROJECT_NUMBER') ? (int) env('NEARPAY_GCP_PROJECT_NUMBER') : null,
    'huawei_safety_detect_key' => env('NEARPAY_HUAWEI_KEY'),

    // ثوانٍ ينتظرها التطبيق حتى يقرّب العميل بطاقته ويُدخل الرقم السري إن طُلب
    'timeout' => (int) env('NEARPAY_TIMEOUT', 120),

    // نير باي تقبل عكس العملية (reverse) خلال 60 ثانية فقط (الخطأ 5004)، وبعدها يلزم الاسترداد
    'reverse_seconds' => 60,
];
