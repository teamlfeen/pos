<?php

namespace App\Support;

use App\Models\PlatformSetting;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * الرسائل النصية (رمز دخول عميل المتجر). المزوّد يضبطه مدير المنصة من /admin/sms (platform_settings.sms)،
 * وإلا فمن SMS_DRIVER في .env. المزوّدون: ‏madar (المدار التقنية — app.mobile.net.sa، مثل باك إند إقامتك)،
 * وtaqnyat، وunifonic، وlog (الافتراضي) يكتب الرسالة في السجل فقط، فيعمل في التطوير ويتوقف على الإنتاج حتى يُضبط مزوّد.
 */
class Sms
{
    public const DRIVERS = ['madar' => 'المدار التقنية', 'taqnyat' => 'تقنيات', 'unifonic' => 'يونيفونك'];

    public const MADAR_URL = 'https://app.mobile.net.sa/api/v1/send';

    /** الإعداد الفعّال: من لوحة المنصة إن ضُبط فيها مزوّد، وإلا من .env. المفتاح هنا نص صريح */
    public static function settings(): array
    {
        $saved = PlatformSetting::get('sms');
        if (! empty($saved['driver'])) {
            $key = null;
            try {
                $key = filled($saved['key'] ?? null) ? Crypt::decryptString($saved['key']) : null;
            } catch (\Throwable) {
                // مفتاح لا يُفك (تغيّر APP_KEY): يعامل كغير مضبوط
            }

            return ['driver' => $saved['driver'], 'key' => $key, 'sender' => $saved['sender'] ?? null, 'url' => $saved['url'] ?? null, 'source' => 'admin'];
        }

        return ['driver' => (string) config('services.sms.driver', 'log'), 'key' => config('services.sms.key'), 'sender' => config('services.sms.sender'), 'url' => null, 'source' => 'env'];
    }

    /** المزوّد الفعّال لإعداد (المنصة افتراضيًا، أو مزوّد التاجر الخاص TAS-3868)، وlog إن نقص المفتاح أو اسم المرسل */
    public static function driver(?array $s = null): string
    {
        $s ??= self::settings();

        return ($s['driver'] ?? 'log') !== 'log' && isset(self::DRIVERS[$s['driver']]) && filled($s['key'] ?? null) && filled($s['sender'] ?? null) ? $s['driver'] : 'log';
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
        return self::attempt($phone, $text)['ok'];
    }

    /** الإرسال مع سبب الفشل (لرسالة التجربة): ['ok' => bool, 'error' => ?string]. $s إعداد غير المنصة (مزوّد التاجر) */
    public static function attempt(string $phone, string $text, ?array $s = null): array
    {
        $s ??= self::settings();
        $intl = Countries::intl($phone);

        try {
            $res = match (self::driver($s)) {
                // مثل SmsProviderClient في إقامتك: Bearer، والرقم ‎+9665…، والإرسال الآن
                'madar' => Http::withToken($s['key'])->acceptJson()->timeout(10)->post($s['url'] ?: self::MADAR_URL, [
                    'number' => '+'.$intl, 'senderName' => $s['sender'], 'sendAtOption' => 'NOW', 'messageBody' => $text, 'allow_duplicate' => true,
                ]),
                'taqnyat' => Http::withToken($s['key'])->timeout(10)->post('https://api.taqnyat.sa/v1/messages', ['recipients' => [$intl], 'body' => $text, 'sender' => $s['sender']]),
                'unifonic' => Http::asForm()->timeout(10)->post('https://el.cloud.unifonic.com/rest/SMS/messages', ['AppSid' => $s['key'], 'SenderID' => $s['sender'], 'Recipient' => $intl, 'Body' => $text]),
                default => null,
            };
            if ($res === null) {
                Log::info('SMS to '.$phone.': '.$text);

                return ['ok' => true, 'error' => null];
            }
            if ($res->successful()) {
                return ['ok' => true, 'error' => null];
            }
            $error = (string) ($res->json('message') ?? mb_strimwidth($res->body(), 0, 200, '…'));
            Log::warning('SMS failed ('.$res->status().'): '.$error);

            return ['ok' => false, 'error' => $error ?: 'HTTP '.$res->status()];
        } catch (\Throwable $e) {
            Log::warning('SMS failed: '.$e->getMessage());

            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /** رصيد الرسائل لدى المدار (null لغيره أو عند التعذر) */
    public static function balance(?array $s = null): ?float
    {
        $s ??= self::settings();
        if (self::driver($s) !== 'madar') {
            return null;
        }
        $url = $s['url'] ?: self::MADAR_URL;
        try {
            $res = Http::withToken($s['key'])->acceptJson()->timeout(8)->post(substr($url, 0, strrpos(rtrim($url, '/'), '/') + 1).'get-balance');

            return $res->successful() && is_numeric($res->json('data.balance')) ? (float) $res->json('data.balance') : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
