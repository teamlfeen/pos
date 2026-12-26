<?php

// إعدادات المنصة (الاشتراكات والتسجيل الذاتي)
return [
    // التسجيل الذاتي من /signup يبدأ بتجربة مجانية بلا دفع (TAS-3386)، ثم يدفع المالك عند نهايتها ليستمر الدخول.
    // صفر يعيد السلوك القديم: اشتراك بانتظار الدفع الأول خلال payment_days
    'signup_trial_days' => (int) env('PLATFORM_SIGNUP_TRIAL_DAYS', 3),
    // مهلة الدفع الأول لاشتراك بانتظار الدفع (طلب من المشرف، أو تسجيل بلا تجربة)
    'payment_days' => (int) env('PLATFORM_PAYMENT_DAYS', 3),
    // ضمان الاسترداد: يسترد المالك كامل ما دفعه إن ألغى خلال هذه المدة من أول دفعة (شهر، طلب حسن 07/12)
    'guarantee_days' => (int) env('PLATFORM_GUARANTEE_DAYS', 30),
    // مكافأة إحالة التاجر النقدية عن كل متجر يدفع أول اشتراك (TAS-3951)
    'referral_cash' => (float) env('PLATFORM_REFERRAL_CASH', 50),
    'refund_days' => (int) env('PLATFORM_REFUND_DAYS', 14), // مدة تحويل المبلغ المسترد بعد الطلب (أيام عمل)
    'trial_days' => (int) env('PLATFORM_TRIAL_DAYS', 14), // مهلة يمنحها المشرف يدويًا عند إنشاء متجر من لوحة المنصة
    'grace_days' => (int) env('PLATFORM_GRACE_DAYS', 3), // بعد انتهاء الفترة المدفوعة قبل إيقاف الدخول
    'signup_enabled' => (bool) env('PLATFORM_SIGNUP', true),
    // بيئة التجربة (staging، TAS-3100): كل بوابات الدفع على بيئة التجربة مهما كان الإعداد المحفوظ، وشارة ظاهرة وnoindex.
    // لا تُضبط في الإنتاج أبدًا.
    'sandbox' => (bool) env('PLATFORM_SANDBOX', false),
    // اسم حساب العميل الموحّد في نافذة الدخول وصفحة «حسابي» (TAS-2926)
    'customer_brand' => env('PLATFORM_CUSTOMER_BRAND', 'لفين'),
    'customer_brand_en' => env('PLATFORM_CUSTOMER_BRAND_EN', 'LFEEN'),
    // بيانات تواصل الدعم في الصفحات العامة (تُخفى إن لم تُضبط، فلا تظهر قيمة تجريبية)
    'support_email' => env('PLATFORM_SUPPORT_EMAIL'),
    'support_phone' => env('PLATFORM_SUPPORT_PHONE'),
    // بيانات الجهة المشغّلة للمنصة في تذييل الصفحات العامة والسياسات (يظهر المضبوط منها فقط)
    'company' => [
        'name' => env('PLATFORM_COMPANY_NAME', 'LFEEN'),
        'cr' => env('PLATFORM_COMPANY_CR'),
        'vat' => env('PLATFORM_COMPANY_VAT'),
        'address' => env('PLATFORM_COMPANY_ADDRESS'),
        // الاسم النظامي لمزوّد الخدمة في الشروط والسياسات (طلب حسن 03/12)
        'legal' => env('PLATFORM_COMPANY_LEGAL', 'شركة حلول المسافر الذكي'),
        'legal_en' => env('PLATFORM_COMPANY_LEGAL_EN', 'Smart Traveler Solutions Company'),
    ],
    // النطاق الخاص للمتجر: سجل A إلى عنوان الخادم (domain_ip، أكثر من عنوان بفواصل)، أو CNAME إلى domain_cname
    // (مضيف بلا وكيل Cloudflare). main_hosts نطاقات المنصة نفسها (إضافة إلى مضيف APP_URL)، ولا تُقبل نطاقًا لمتجر.
    'domain_ip' => env('POS_DOMAIN_IP'),
    'domain_cname' => env('POS_DOMAIN_CNAME'),
    'main_hosts' => env('POS_MAIN_HOSTS', ''),
    'reserved_suffix' => env('POS_RESERVED_SUFFIX', 'lfeen.com,roydigi.com'),
    'bank' => [
        'name' => env('PLATFORM_BANK_NAME', 'مصرف الراجحي'),
        'holder' => env('PLATFORM_BANK_HOLDER', 'LFEEN'),
        'iban' => env('PLATFORM_BANK_IBAN', 'SA0000000000000000000000'),
    ],
];
