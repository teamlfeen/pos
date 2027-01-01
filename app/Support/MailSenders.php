<?php

namespace App\Support;

use App\Models\PlatformSetting;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * عناوين بريد الإرسال من لوحة المنصة (TAS-3942): النطاق والاسم الظاهر، وعنوان لكل غرض مع Reply-To،
 * ودخول SMTP من اللوحة لأن خادم البريد يرفض عنوانًا لا يملكه الحساب (553). بلا نطاق محفوظ يبقى MAIL_FROM_* كما هو.
 * الغرض يُعرف من صنف الرسالة (CLASSES)، أو من وسم tag() للرسائل النصية ورسائل المتاجر لعملائها.
 */
class MailSenders
{
    /** الغرض ← [الجزء قبل @ افتراضيًا، والوصف] */
    public const PURPOSES = [
        'account' => ['no-reply', 'الحساب والأمان', 'رموز التحقق، وكلمة المرور، والدعوات، وإشعارات المنصة'],
        'billing' => ['billing', 'الفواتير والاشتراك والدفع', 'التجديد، وانتهاء الاشتراك والإضافات، والرصيد، وقرارات الدفع والتسوية'],
        'support' => ['support', 'الدعم', 'الشكاوى وطلبات البيانات، ويُرد عليها إلى صندوق الدعم'],
        'orders' => ['orders', 'رسائل المتاجر لعملائها', 'تنبيهات المتجر وردوده لعملائه، باسم المتجر، ويُرد عليها إلى بريد المتجر'],
    ];

    /** صنف الرسالة أو الإشعار ← الغرض، وما لم يُذكر فهو الحساب والأمان */
    public const CLASSES = [
        \App\Notifications\AddonEnding::class => 'billing',
        \App\Notifications\PriceChangeNotice::class => 'billing',
        \App\Notifications\RenewalResult::class => 'billing',
        \App\Notifications\ServiceBalanceLow::class => 'billing',
        \App\Notifications\ServiceOrderUpdate::class => 'billing',
        \App\Notifications\StorePaymentDecision::class => 'billing',
        \App\Notifications\PayoutAccountDecision::class => 'billing',
        \App\Notifications\SubscriptionEnding::class => 'billing',
        \App\Notifications\TrialEnded::class => 'billing',
        \App\Notifications\ComplaintAlert::class => 'support',
        \App\Mail\BackInStock::class => 'orders',
    ];

    public const HEADER = 'X-Lfeen-Purpose';

    public const STORE_HEADER = 'X-Lfeen-Store';

    public const REPLY_HEADER = 'X-Lfeen-Reply-To';

    /** رسالة التجربة: لا رجوع إلى دخول ملف البيئة عند فشل دخول اللوحة */
    public const STRICT_HEADER = 'X-Lfeen-Strict';

    public const SCHEMES = ['smtps' => 'SSL/TLS (465)', 'smtp' => 'STARTTLS (587)'];

    /** خدمة DNS عبر HTTPS: لاستعلام بمهلة، فـ dns_get_record قد يعلق حتى تنتهي مهلة الطلب */
    public const DOH = 'https://cloudflare-dns.com/dns-query';

    /** الإعدادات بعد التطبيع: domain وname وpurposes[غرض]{local,name,reply_to,password} وsmtp{host,port,scheme,username,password} */
    public static function settings(): array
    {
        $s = PlatformSetting::get('mail');
        $purposes = [];
        foreach (self::PURPOSES as $p => [$local]) {
            $v = (array) ($s['purposes'][$p] ?? []);
            $purposes[$p] = ['local' => filled($v['local'] ?? null) ? $v['local'] : $local, 'name' => $v['name'] ?? null, 'reply_to' => $v['reply_to'] ?? null, 'password' => $v['password'] ?? null];
        }
        $smtp = (array) ($s['smtp'] ?? []);

        return [
            'domain' => $s['domain'] ?? null,
            'name' => $s['name'] ?? null,
            'dkim' => $s['dkim'] ?? 'mail',
            'purposes' => $purposes,
            'smtp' => filled($smtp['host'] ?? null) ? ['host' => $smtp['host'], 'port' => (int) ($smtp['port'] ?? 465), 'scheme' => $smtp['scheme'] ?? 'smtps', 'username' => $smtp['username'] ?? null, 'password' => $smtp['password'] ?? null] : null,
        ];
    }

    /** العناوين من اللوحة مفعّلة (نطاق محفوظ) */
    public static function on(): bool
    {
        return filled(self::settings()['domain']);
    }

    /** المرسل لغرض: [العنوان، والاسم، وReply-To] — بلا نطاق محفوظ: MAIL_FROM_* */
    public static function sender(string $purpose, ?string $store = null, ?string $replyTo = null): array
    {
        $s = self::settings();
        $p = $s['purposes'][$purpose] ?? $s['purposes']['account'];
        $address = filled($s['domain']) ? $p['local'].'@'.$s['domain'] : (string) config('mail.from.address');
        $name = filled($store) ? $store : ($p['name'] ?: ($s['name'] ?: (string) config('mail.from.name')));
        $reply = $replyTo ?: ($p['reply_to'] ?: ($purpose === 'support' ? config('platform.support_email') : null));

        return [$address, $name, filled($reply) && $reply !== $address ? $reply : null];
    }

    /** يسم الرسالة بغرضها (ولرسائل المتجر: اسمه وبريده للرد) قبل الإرسال */
    public static function tag(Message|Email $message, string $purpose, ?string $store = null, ?string $replyTo = null): void
    {
        $headers = ($message instanceof Message ? $message->getSymfonyMessage() : $message)->getHeaders();
        $headers->addTextHeader(self::HEADER, $purpose);
        if (filled($store)) {
            $headers->addTextHeader(self::STORE_HEADER, base64_encode($store)); // ترويسة نصية: الاسم العربي يُرمَّز
        }
        if (filled($replyTo) && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
            $headers->addTextHeader(self::REPLY_HEADER, $replyTo);
        }
    }

    /** بريد التواصل العام للمتجر (تذييله) للرد على رسائله لعملائه — لا يُكشف بريد المالك */
    public static function storeReplyTo(?\App\Models\OnlineStore $store): ?string
    {
        $email = $store ? rescue(fn () => $store->designed()['footer']['contact']['email'] ?? null, null, false) : null;

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

    /** مستمع MessageSending: يضبط From وReply-To حسب الغرض، ويحذف ترويسات الوسم */
    public static function apply(Email $email, array $data = []): void
    {
        $headers = $email->getHeaders();
        $read = function (string $name) use ($headers): ?string {
            $v = $headers->get($name)?->getBodyAsString();
            $headers->remove($name);

            return $v;
        };
        $purpose = $read(self::HEADER) ?? (self::CLASSES[$data['__laravel_mailable'] ?? $data['__laravel_notification'] ?? ''] ?? 'account');
        $store = ($b = $read(self::STORE_HEADER)) !== null ? (base64_decode($b, true) ?: null) : null;
        $reply = $read(self::REPLY_HEADER);
        if (config('mail.default') !== 'lfeen') {
            $headers->remove(self::STRICT_HEADER); // لا يقرؤها إلا ناقل المنصة
        }
        if (! self::on()) {
            return;
        }
        [$address, $name, $replyTo] = self::sender(isset(self::PURPOSES[$purpose]) ? $purpose : 'account', $store, $reply);
        $email->from(new Address($address, $name));
        if ($replyTo && ! $email->getReplyTo()) {
            $email->replyTo($replyTo);
        }
    }

    /** دخول SMTP لعنوان المرسل: كلمة مرور العنوان نفسه إن ضُبطت، وإلا الحساب العام. null = بلا SMTP في اللوحة (ملف البيئة) */
    public static function credentials(string $from): ?array
    {
        $s = self::settings();
        if (! $s['smtp']) {
            return null;
        }
        $user = $s['smtp']['username'];
        $pass = $s['smtp']['password'];
        foreach ($s['purposes'] as $p) {
            if (filled($s['domain']) && filled($p['password']) && strcasecmp($p['local'].'@'.$s['domain'], $from) === 0) {
                [$user, $pass] = [$from, $p['password']];
                break;
            }
        }

        return ['transport' => 'smtp', 'scheme' => $s['smtp']['scheme'], 'host' => $s['smtp']['host'], 'port' => $s['smtp']['port'], 'username' => $user,
            'password' => filled($pass) ? rescue(fn () => Crypt::decryptString($pass), null, false) : null, 'timeout' => 20];
    }

    /** سجلات النطاق: MX وSPF وDKIM (بالمحدد) وDMARC، باستعلامات متوازية بمهلة 4 ثوانٍ — تُخزَّن 10 دقائق (ودقيقة إن تعذّر الاستعلام) */
    public static function dns(string $domain, string $selector = 'mail', bool $fresh = false): array
    {
        $key = 'mail-dns:'.$domain.':'.$selector;
        if (! $fresh && is_array($hit = Cache::get($key))) {
            return $hit;
        }
        $q = ['mx' => [$domain, 'MX'], 'spf' => [$domain, 'TXT'], 'dkim' => [$selector.'._domainkey.'.$domain, 'TXT'], 'dmarc' => ['_dmarc.'.$domain, 'TXT']];
        $responses = Http::pool(fn (Pool $pool) => collect($q)->map(fn ($v, $k) => $pool->as($k)->timeout(4)->connectTimeout(3)->accept('application/dns-json')
            ->get(self::DOH, ['name' => $v[0], 'type' => $v[1]]))->all());
        $failed = false;
        $answers = collect($q)->map(function ($v, $k) use ($responses, &$failed) {
            $r = $responses[$k] ?? null;
            if (! $r instanceof Response || ! $r->successful()) {
                $failed = true;

                return collect();
            }

            return collect((array) $r->json('Answer'))->pluck('data')->map(fn ($d) => (string) $d);
        });
        // TXT مقسّم إلى سلاسل بين علامات تنصيص، وMX «الأولوية الخادم.»
        $txt = fn (string $k, string $prefix) => $answers[$k]->map(fn ($d) => preg_match_all('/"((?:[^"\\\\]|\\\\.)*)"/', $d, $m) ? implode('', $m[1]) : $d)->first(fn ($t) => stripos($t, $prefix) === 0);
        $result = [
            'mx' => $answers['mx']->map(fn ($d) => rtrim((string) last(explode(' ', $d)), '.'))->filter()->values()->all(),
            'spf' => $txt('spf', 'v=spf1'),
            'dkim' => $txt('dkim', 'v=DKIM1'),
            'dmarc' => $txt('dmarc', 'v=DMARC1'),
            'failed' => $failed,
        ];
        Cache::put($key, $result, $failed ? 60 : 600);

        return $result;
    }
}
