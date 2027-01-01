<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;

/**
 * الاتصال الآلي (IVR) للتذكير (TAS-2883): يقرأ نص التذكير على العميل بصوت آلي.
 * لا مزوّد مربوط بعد، فالمشغّل log يكتب المكالمة في السجل، فيعمل في التطوير ويتوقف على الإنتاج حتى يُضبط مزوّد.
 */
class Calls
{
    public static function driver(): string
    {
        return (string) config('services.calls.driver', 'log');
    }

    /** يمكن إجراء مكالمة فعلية، أو بيئة تطوير تكتبها في السجل */
    public static function available(): bool
    {
        return self::driver() !== 'log' || ! app()->isProduction();
    }

    /** يتصل بالجوال ويقرأ النص، ويرجع نجاح المكالمة */
    public static function call(string $phone, string $script): bool
    {
        if (! self::available()) {
            return false;
        }
        Log::info('CALL to '.$phone.': '.$script);

        return true;
    }
}
