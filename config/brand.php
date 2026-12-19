<?php

// هوية المنصة ونطاقاتها الافتراضية (TAS-2915): الاسم والشعار والألوان من هنا لا من نصوص ثابتة.
// النطاقات فارغة في التطوير (يعمل كل شيء على مضيف APP_URL)، وتُضبط في الإنتاج:
// pos للوحة ونقطة البيع، وadmin للوحة المنصة، وstore وmenu للمتجر والمنيو بلا نطاق خاص، وmcp لخادم المساعدات الذكية.
return [
    'name' => env('BRAND_NAME', 'لفين'),
    'name_en' => env('BRAND_NAME_EN', 'LFEEN'),
    // اسم المساعد الذكي للتاجر (TAS-3627): يظهر في Claude وChatGPT وأول سطر من تعليماته وصفحة «المساعدات الذكية»، ويتغير من هنا وحده
    'assistant' => env('BRAND_ASSISTANT', 'المساعد الذكي'),
    'assistant_en' => env('BRAND_ASSISTANT_EN', 'AI Assistant'),
    // نطاق الموقع التعريفي في التذييل وحقوق النشر
    'site' => env('BRAND_SITE', 'lfeen.com'),
    // لون العلامة (شريط المتصفح ونافذة التطبيق المثبّت): أسود في الفاتح وأبيض في الداكن
    'color' => '#0a0a0a',
    'color_dark' => '#ffffff',
    'hosts' => [
        'pos' => env('BRAND_HOST_POS'),
        'admin' => env('BRAND_HOST_ADMIN'),
        'store' => env('BRAND_HOST_STORE'),
        'menu' => env('BRAND_HOST_MENU'),
        'mcp' => env('BRAND_HOST_MCP'),
        // بوابة «لفين الطبي» (TAS-3064): القسم الطبي والمختبر والمواعيد وحدها، ويخرج القسم الطبي من قائمة pos
        'med' => env('BRAND_HOST_MED'),
        // نطاق قصير لروابط الدفع المرسلة للعميل، مثل lfn.sa (TAS-3099)
        'pay' => env('BRAND_HOST_PAY'),
        // صفحات فروع المنشآت (TAS-3204): maps.lfeen.com/{رابط المنشأة}
        'maps' => env('BRAND_HOST_MAPS'),
        'fit' => env('BRAND_HOST_FIT'),
    ],
    // اسم بوابة لفين الطبي في صفحة الدخول وعنوان التبويب على نطاقها
    'med_name' => env('BRAND_MED_NAME', 'لفين الطبي'),
    'med_name_en' => env('BRAND_MED_NAME_EN', 'LFEEN Medical'),
    // النطاقات القديمة (pos.roydigi.com): صفحاتها تُحوَّل 301 إلى النطاق الجديد المقابل، والواجهات البرمجية
    // وخدمة بطاقات المحفظة وMCP وكل طلب غير GET تبقى تعمل عليها كما هي
    'legacy_hosts' => env('BRAND_LEGACY_HOSTS', ''),
];
