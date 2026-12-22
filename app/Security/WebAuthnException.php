<?php

namespace App\Security;

/**
 * رفض في التحقق من مفتاح المرور (TAS-3783). $reason للواجهة: expired (التحدي انتهى أو استُعمل)، unknown (مفتاح غير مسجّل هنا)،
 * counter (عدّاد التوقيع لم يتقدّم)، flagged (مفتاح موقوف)، invalid (أي خلل آخر). التفاصيل التقنية في رسالة الاستثناء للسجل فقط.
 */
class WebAuthnException extends \RuntimeException
{
    public function __construct(public readonly string $reason, string $detail = '')
    {
        parent::__construct($detail ?: $reason);
    }

    /** رسالة للمستخدم بلغة الواجهة */
    public function userMessage(): string
    {
        return match ($this->reason) {
            'expired' => __('انتهت مهلة الطلب — حاول مرة أخرى.'),
            'unknown' => __('مفتاح المرور هذا غير مسجّل هنا — ادخل بطريقة أخرى.'),
            'counter', 'flagged' => __('أُوقف مفتاح المرور هذا لحماية حسابك. احذفه وأضفه من جديد.'),
            'duplicate' => __('مفتاح المرور هذا مسجّل من قبل.'),
            default => __('تعذّر التحقق من مفتاح المرور.'),
        };
    }
}
