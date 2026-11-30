<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * الرسائل النصية (رمز دخول عميل المتجر). المزوّد من SMS_DRIVER: ‏taqnyat أو unifonic،
 * و log (الافتراضي) يكتب الرسالة في السجل فقط، فيعمل في التطوير ويتوقف على الإنتاج حتى يُضبط مزوّد.
 */
class Sms
{
    public static function driver(): string
    {
        return (string) config('services.sms.driver', 'log');
    }

    /** يمكن إرسال رمز فعلي (مزوّد مضبوط)، أو بيئة تطوير تعرض الرمز */
    public static function available(): bool
    {
        return self::driver() !== 'log' || ! app()->isProduction();
    }

    /** بيئة التطوير بلا مزوّد: الرمز يُرجع في الرد ليُجرَّب الدخول */
    public static function exposesCode(): bool
    {
        return self::driver() === 'log' && ! app()->isProduction();
    }

    /** يرسل إلى جوال سعودي بصيغة 05xxxxxxxx، ويرجع نجاح الإرسال */
    public static function send(string $phone, string $text): bool
    {
        $intl = '966'.substr($phone, 1);
        $key = (string) config('services.sms.key');
        $sender = (string) config('services.sms.sender');

        try {
            return match (self::driver()) {
                'taqnyat' => Http::withToken($key)->timeout(10)->post('https://api.taqnyat.sa/v1/messages', ['recipients' => [$intl], 'body' => $text, 'sender' => $sender])->successful(),
                'unifonic' => Http::asForm()->timeout(10)->post('https://el.cloud.unifonic.com/rest/SMS/messages', ['AppSid' => $key, 'SenderID' => $sender, 'Recipient' => $intl, 'Body' => $text])->successful(),
                default => tap(true, fn () => Log::info('SMS to '.$phone.': '.$text)),
            };
        } catch (\Throwable $e) {
            Log::warning('SMS failed: '.$e->getMessage());

            return false;
        }
    }
}
