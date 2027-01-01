<?php

/*
 * الدفع اللاتلامسي (SoftPOS) من خلف شاشة العميل (TAS-3614).
 *
 * المنصة تتعاقد مع المزوّد، والتاجر يختاره في إعداد جهاز الشبكة. شاشة العميل (تطبيق لفين على أندرويد)
 * تستدعي تطبيق SoftPOS للمزوّد على الجهاز نفسه بـ Intent (app-to-app)، فيلمس العميل بطاقته أو جواله
 * خلف الشاشة، ثم يرجع التطبيق النتيجة إلى شاشة العميل فالخادم فالفاتورة.
 *
 * عقد الـ Intent لكل مزوّد يأتي من وثائق الربط التي يسلّمها مع العقد، فيُضبط هنا بمتغيرات البيئة
 * بلا نسخة جديدة من التطبيق. المزوّد بلا action يبقى «غير مفعّل بعد» ولا يُرسل إليه شيء.
 *
 * extras: أسماء الحقول التي يرسلها التطبيق (amount بالهللة أو بالريال حسب amount_unit).
 * result: أسماء حقول النتيجة في الـ Intent الراجع، وapproved_codes رموز الموافقة في حقل الحالة.
 */

$profile = fn (string $p, array $defaults = []) => [
    'package' => env("{$p}_SOFTPOS_PACKAGE", $defaults['package'] ?? null),
    'action' => env("{$p}_SOFTPOS_ACTION", $defaults['action'] ?? null),
    'amount_unit' => env("{$p}_SOFTPOS_AMOUNT_UNIT", 'minor'), // minor = هللة، major = ريال
    'extras' => [
        'amount' => env("{$p}_SOFTPOS_EXTRA_AMOUNT", 'amount'),
        'currency' => env("{$p}_SOFTPOS_EXTRA_CURRENCY", 'currency'),
        'reference' => env("{$p}_SOFTPOS_EXTRA_REFERENCE", 'reference'),
        'terminal_id' => env("{$p}_SOFTPOS_EXTRA_TID", 'terminal_id'),
    ],
    'result' => [
        'status' => env("{$p}_SOFTPOS_RESULT_STATUS", 'status'),
        'approved_codes' => array_filter(explode(',', (string) env("{$p}_SOFTPOS_APPROVED", 'approved,00,000,success'))),
        'rrn' => env("{$p}_SOFTPOS_RESULT_RRN", 'rrn'),
        'auth_code' => env("{$p}_SOFTPOS_RESULT_AUTH", 'auth_code'),
        'card_scheme' => env("{$p}_SOFTPOS_RESULT_SCHEME", 'card_scheme'),
        'masked_pan' => env("{$p}_SOFTPOS_RESULT_PAN", 'masked_pan'),
        'response_code' => env("{$p}_SOFTPOS_RESULT_CODE", 'response_code'),
        'message' => env("{$p}_SOFTPOS_RESULT_MESSAGE", 'message'),
        'amount' => env("{$p}_SOFTPOS_RESULT_AMOUNT", 'amount'),
    ],
];

return [
    'providers' => [
        'hala' => $profile('HALA'),
        'surepay' => $profile('SUREPAY'),
    ],

    // ثوانٍ ينتظرها الكاشير قبل أن تُعد العملية منتهية المهلة (العميل يقرّب البطاقة، وقد يُطلب الرقم السري)
    'timeout' => (int) env('SOFTPOS_TIMEOUT', 120),

    // شاشة لم تطلب حالتها منذ هذه الثواني تُعد غير متصلة، فلا يُرسل إليها مبلغ
    'screen_online_seconds' => 90,
];
