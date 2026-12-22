<?php

namespace App\Support;

use App\Models\Establishment;

/**
 * نصوص الرسائل النصية للعملاء يكتبها التاجر (TAS-3280، البند 4): قالب لكل نوع بمتغيرات بين قوسين،
 * على نمط قوالب البريد. تُحفظ في establishments.settings.sms_templates، والفارغ يُبقي النص الافتراضي المترجم بلغة العميل.
 * رموز التحقق والدخول والشحنات (فيها رمز التسليم والمبلغ عند الاستلام) لا تُعدَّل.
 */
class MessageTexts
{
    /** النوع => [التسمية، النص الافتراضي بالمتغيرات، المتغيرات، الإضافات التي يظهر معها (فارغ = دائمًا)] */
    public const KINDS = [
        'pay_link' => ['رابط الدفع', 'مرحبًا {name}، رابط دفع {number} من {store} بمبلغ {amount}: {url}', ['{name}', '{store}', '{number}', '{amount}', '{url}'], []],
        'abandoned_cart' => ['تذكير السلة المتروكة', 'مرحبًا {name}، تركت في سلتك في {store} أصنافًا بقيمة {total}. أكمل طلبك من هنا: {url}', ['{name}', '{store}', '{total}', '{url}', '{code}'], ['online_store']],
        'review_request' => ['طلب التقييم', 'كيف كانت تجربتك مع طلبك {number} من {store}؟ قيّم مشترياتك: {url}', ['{store}', '{number}', '{url}'], ['online_store']],
        'preorder_ready' => ['وصول الطلب المسبق', 'وصل طلبك المسبق {number} من {store}، ونجهّزه لك الآن: {url}', ['{store}', '{number}', '{url}'], ['online_store']],
        'order_delivered' => ['تسليم عمل الطلب للعميل', 'سلّمك {store} عمل طلبك {number}، وتجده في صفحة الطلب: {url}', ['{store}', '{number}', '{url}'], ['online_store']],
        'back_in_stock' => ['عودة المنتج إلى المخزون', 'عاد «{product}» متوفرًا في {store}: {url}', ['{product}', '{store}', '{url}'], []],
        'store_open' => ['افتتاح المتجر', 'افتتح {store} من جديد، ويسعدنا طلبك: {url}', ['{store}', '{url}'], ['online_store']],
        'chat_reply' => ['إشعار الرد على المحادثة', 'رد {store} على رسالتك: {text} {url}', ['{store}', '{text}', '{url}'], ['messages']],
        'subscription_renewal' => ['تجديد الاشتراك', 'حان تجديد اشتراك {plan} في {store}. ادفع {amount} لتجديده: {url}', ['{plan}', '{store}', '{amount}', '{url}'], ['discount_cards', 'gym']],
        'appointment_booked' => ['تأكيد الموعد', 'حُجز موعدك في {store}: {service} مع {provider} يوم {date} الساعة {time}. التفاصيل: {link}', ['{store}', '{service}', '{provider}', '{date}', '{time}', '{link}'], ['appointments']],
        'appointment_rescheduled' => ['تغيير الموعد', 'تغيّر موعدك في {store}: {service} مع {provider} يوم {date} الساعة {time}. التفاصيل: {link}', ['{store}', '{service}', '{provider}', '{date}', '{time}', '{link}'], ['appointments']],
        'appointment_cancelled' => ['إلغاء الموعد', 'ألغي موعدك في {store} ({service}) يوم {date} الساعة {time}. التفاصيل: {link}', ['{store}', '{service}', '{provider}', '{date}', '{time}', '{link}'], ['appointments']],
        'appointment_reminder' => ['تذكير بالموعد', 'تذكير من {store}: موعدك ({service} مع {provider}) يوم {date} الساعة {time}. التفاصيل: {link}', ['{store}', '{service}', '{provider}', '{date}', '{time}', '{link}'], ['appointments']],
        'lab_result' => ['رابط نتيجة الفحص للمريض', 'نتيجة فحصك في {store} جاهزة (طلب {number}). اطّلع عليها وحمّلها من الرابط، وأدخل آخر 4 أرقام من جوالك: {link}', ['{store}', '{number}', '{link}'], ['lab']],
    ];

    /** المتغير الذي لا تكتمل الرسالة بدونه: النص المحفوظ بلا رابطه يُرفض */
    public const REQUIRED = ['{url}', '{link}'];

    /** الأنواع الظاهرة لهذه المنشأة حسب إضافاتها */
    public static function kindsFor(?Establishment $est): array
    {
        return array_filter(self::KINDS, fn ($k) => $k[3] === [] || collect($k[3])->contains(fn ($a) => Addons::on($est, $a)));
    }

    /** @return array<string, string> النصوص المحفوظة فقط */
    public static function saved(?Establishment $est): array
    {
        return array_filter(array_map(fn ($t) => is_string($t) ? trim($t) : '', (array) ($est?->settings['sms_templates'] ?? [])));
    }

    /** نص التاجر بمتغيرات الرسالة، وإلا النص الافتراضي كما هو */
    public static function apply(Establishment|int|null $est, string $kind, string $default, array $vars): string
    {
        $est = is_int($est) ? Establishment::find($est) : $est;
        $text = self::saved($est)[$kind] ?? null;
        if (! $text || ! isset(self::KINDS[$kind])) {
            return $default;
        }
        $map = [];
        foreach (self::KINDS[$kind][2] as $var) {
            $map[$var] = (string) ($vars[trim($var, '{}')] ?? '');
        }

        return trim(preg_replace('/[ \t]{2,}/u', ' ', strtr($text, $map)));
    }

    /** مدخلات الصفحة إلى ما يُحفظ: النص المطابق للافتراضي أو الفارغ يُحذف ليبقى مترجمًا */
    public static function clean(array $input, array $kinds, array $current): array
    {
        $out = $current;
        foreach ($kinds as $kind => $k) {
            if (! array_key_exists($kind, $input)) {
                continue;
            }
            $text = trim((string) $input[$kind]);
            if ($text === '' || $text === __($k[1])) {
                unset($out[$kind]);
            } else {
                $out[$kind] = $text;
            }
        }

        return $out;
    }
}
