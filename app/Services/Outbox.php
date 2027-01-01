<?php

namespace App\Services;

use App\Models\Establishment;
use App\Models\MessageLog;
use App\Support\Calls;
use App\Support\Sms;

/**
 * نقطة إرسال رسائل العملاء (TAS-2883). كل رسالة لها نوع، والنوع يحدد فئتها:
 * - أساسية (الدخول، والتحقق، وروابط الدفع): على المنصة حتى الحد اليومي للمنشأة، وما زاد عليه يُخصم من رصيدها.
 * - ثانوية (التذكير، والتنبيه، وطلب التقييم…): تُخصم من رصيد المنشأة، ولا تُرسل إن لم يكفِ.
 * رسائل المنصة نفسها (تسجيل متجر، ودخول المسوقين) بلا منشأة، فتُسجَّل على المنصة.
 */
class Outbox
{
    /** النوع => [الفئة، التسمية] */
    public const KINDS = [
        'login_code' => ['basic', 'رمز الدخول'],
        'verify_phone' => ['basic', 'تأكيد الجوال'],
        'pay_link' => ['basic', 'رابط الدفع'],
        'signup' => ['basic', 'تسجيل متجر'],
        'complaint' => ['basic', 'الشكاوى'],
        'marketer_login' => ['basic', 'دخول المسوقين'],
        'abandoned_cart' => ['secondary', 'تذكير السلة المتروكة'],
        'back_in_stock' => ['secondary', 'عودة المنتج إلى المخزون'],
        'review_request' => ['secondary', 'طلب التقييم'],
        'preorder_ready' => ['secondary', 'وصول الطلب المسبق'],
        'order_delivered' => ['basic', 'تسليم عمل الطلب للعميل'],
        'subscription_renewal' => ['secondary', 'تجديد الاشتراك'],
        'store_open' => ['secondary', 'افتتاح المتجر'],
        'chat_reply' => ['secondary', 'إشعار الرد على المحادثة'],
        'rental_pickup' => ['secondary', 'تذكير باستلام المؤجَّر'],
        'rental_return' => ['secondary', 'تذكير بإرجاع المؤجَّر'],
        'appointment' => ['basic', 'تأكيد الموعد وتغييره'],
        'appointment_reminder' => ['secondary', 'تذكير بالموعد'],
        'lab_result' => ['basic', 'رابط نتيجة الفحص للمريض'],
        'shipment_status' => ['secondary', 'حالة الشحنة للمستلم'],
        'order_status' => ['secondary', 'حالة طلب المتجر للعميل'],
        'back_in_stock' => ['secondary', 'تنبيه إتاحة الصنف'],
    ];

    /** سبب منع آخر رسالة أو فشلها (no_balance | daily_limit | send_failed)، وnull إن أُرسلت */
    public static ?string $lastReason = null;

    public const TIERS = ['basic' => 'أساسية', 'secondary' => 'ثانوية'];

    public const REASONS = ['no_balance' => 'الرصيد لا يكفي', 'daily_limit' => 'تجاوزت الحد اليومي والرصيد لا يكفي', 'phone_limit' => 'تجاوز الرقم حد الرموز في الساعة', 'send_failed' => 'تعذّر الإرسال'];

    public static function tier(string $kind): string
    {
        return self::KINDS[$kind][0] ?? 'secondary';
    }

    /** هل تُرسل رسالة من هذا النوع الآن: مزوّد متاح، والأساسية في حدها اليومي أو الرصيد يكفي */
    public static function canSend(Establishment|int|null $est, string $kind, string $channel = 'sms'): bool
    {
        // مزوّد التاجر الخاص (TAS-3868): يرسل بلا رصيد المنصة ولو لم يكن للمنصة مزوّد
        if ($channel === 'sms' && $est && OwnSms::active($est)) {
            return true;
        }
        if (! self::transportOn($channel)) {
            return false;
        }
        $estId = $est instanceof Establishment ? $est->id : $est;
        if (! $estId || (self::tier($kind) === 'basic' && MessageCredits::basicFree($estId))) {
            return true;
        }

        return MessageCredits::balance($estId) + 0.0005 >= MessageCredits::price($channel);
    }

    /** القناة متاحة: مزوّد الرسائل للنصية، ومزوّد الاتصال الآلي للمكالمات */
    public static function transportOn(string $channel): bool
    {
        return $channel === 'call' ? Calls::available() : Sms::available();
    }

    private static function deliver(string $channel, string $phone, string $text): bool
    {
        return $channel === 'call' ? Calls::call($phone, $text) : Sms::send($phone, $text);
    }

    /** يرسل الرسالة ويسجلها، ويرجع نجاح الإرسال (false إن مُنعت لنفاد الرصيد أو فشل المزوّد) */
    public static function send(Establishment|int|null $est, string $phone, string $text, string $kind, string $channel = 'sms'): bool
    {
        $estId = $est instanceof Establishment ? $est->id : $est;
        $tier = self::tier($kind);
        $s = MessageCredits::settings();
        $log = function (string $status, float $cost = 0, ?string $reason = null, ?string $provider = null) use ($estId, $kind, $tier, $channel, $phone, $s): void {
            self::$lastReason = $reason;
            MessageLog::create([
                'establishment_id' => $estId, 'kind' => $kind, 'tier' => $tier, 'channel' => $channel, 'provider' => $provider, 'phone' => mb_substr($phone, 0, 20),
                'cost' => $cost, 'platform_cost' => $status === 'sent' && ! $provider ? $s['cost'][$channel] ?? 0 : 0, 'status' => $status, 'reason' => $reason, 'created_at' => now(),
            ]);
        };

        // حساب التجربة (TAS-3182): لا يصل شيء إلى رقم حقيقي ولا يُخصم رصيد، ويبقى في السجل
        if (\App\Platform\Sandbox::on($estId)) {
            $log('sandbox', 0, 'sandbox');

            return true;
        }

        // حد الرقم الواحد من الأساسية في الساعة (TAS-3498): يمنع إغراق رقم بالرموز ولو بقي حد المنشأة أو رصيدها
        if ($tier === 'basic' && MessageCredits::phoneCapped($estId, $phone)) {
            $log('blocked', 0, 'phone_limit');

            return false;
        }

        // مزوّد التاجر الخاص (TAS-3868): من حسابه بلا خصم ولا حد يومي. إن تعذّر فعبر المنصة بقواعدها، ما لم يمنع التاجر ذلك
        if ($channel === 'sms' && $estId && ($own = OwnSms::active($est)) !== null) {
            if (Sms::attempt($phone, $text, $own)['ok']) {
                $log('sent', 0, null, 'own');

                return true;
            }
            $log('failed', 0, 'send_failed', 'own');
            if (! OwnSms::fallback($est instanceof Establishment ? $est : Establishment::find($estId))) {
                return false;
            }
        }

        // على المنصة: رسائلها، والأساسية حتى حد المنشأة اليومي والشهري (حسب خدماتها وفروعها)
        if (! $estId || ($tier === 'basic' && MessageCredits::basicFree($estId))) {
            $ok = self::deliver($channel, $phone, $text);
            $log($ok ? 'sent' : 'failed', 0, $ok ? null : 'send_failed');

            return $ok;
        }

        $price = $s['price'][$channel] ?? 0.0;
        if (! MessageCredits::charge($estId, $price)) {
            $log('blocked', 0, $tier === 'basic' ? 'daily_limit' : 'no_balance');

            return false;
        }
        $ok = self::deliver($channel, $phone, $text);
        if (! $ok) {
            MessageCredits::refund($estId, $price);
        }
        $log($ok ? 'sent' : 'failed', $ok ? $price : 0, $ok ? null : 'send_failed');

        return $ok;
    }
}
