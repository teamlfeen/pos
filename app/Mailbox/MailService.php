<?php

namespace App\Mailbox;

use App\Jobs\SendMailMessage;
use App\Models\MailAccount;
use App\Models\MailMessage;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Throwable;

/**
 * الإرسال من بريد المنشأة أو الفرع: كل رسالة تُحفظ أولًا في السجل ثم تُرسل عبر الطابور (مع إعادة المحاولة)،
 * ويُولَّد مرفق PDF وقت الإرسال، وتحمل Message-ID خاصًا بها لتُربط ردود العميل أو المورد بها عند الاستقبال.
 */
class MailService
{
    /** للاختبارات: ناقل SMTP بديل، ومصنع اتصال IMAP بديل */
    public static ?TransportInterface $transport = null;

    public static ?Closure $imapFactory = null;

    /** يوقف الإرسال التلقائي أثناء إرسال يدوي للمستند نفسه */
    public static bool $paused = false;

    public static function transport(MailAccount $a): TransportInterface
    {
        if (self::$transport) {
            return self::$transport;
        }
        $t = new EsmtpTransport($a->smtp_host, (int) $a->smtp_port, $a->smtp_encryption === 'ssl');
        if ($a->smtp_encryption === 'none') {
            $t->setAutoTls(false);
        } elseif ($a->smtp_encryption === 'tls') {
            $t->setRequireTls(true);
        }
        $t->setUsername($a->username)->setPassword((string) $a->secret);
        $stream = $t->getStream();
        if ($stream instanceof SocketStream) {
            $stream->setTimeout(20);
        }

        return $t;
    }

    public static function imap(MailAccount $a): ImapConnection
    {
        return self::$imapFactory ? (self::$imapFactory)($a) : new ImapClient((string) $a->imap_host, (int) $a->imap_port, $a->imap_encryption);
    }

    /**
     * يحفظ الرسالة ويضعها في الطابور.
     *
     * @param  array{kind?: string, to: list<string>, cc?: list<string>, subject: string, body: string, party_id?: ?int, document?: ?Model, attachments?: list<array>, parent?: ?MailMessage}  $data
     */
    public function queue(MailAccount $account, array $data, ?User $user = null, bool $automatic = false): MailMessage
    {
        $parent = $data['parent'] ?? null;
        $doc = $data['document'] ?? $parent?->document;
        $m = MailMessage::create([
            'establishment_id' => $account->establishment_id,
            'mail_account_id' => $account->id,
            'direction' => 'out',
            'status' => 'queued',
            'kind' => $data['kind'] ?? ($parent ? 'reply' : 'other'),
            'party_id' => $data['party_id'] ?? $parent?->party_id,
            'document_type' => $doc?->getMorphClass(),
            'document_id' => $doc?->getKey(),
            'from_address' => $account->from_address,
            'from_name' => $account->from_name,
            'recipients' => array_values(array_unique(array_map('mb_strtolower', $data['to']))),
            'cc' => array_values(array_unique(array_map('mb_strtolower', $data['cc'] ?? []))) ?: null,
            'subject' => mb_substr($data['subject'], 0, 255),
            'body' => $data['body'],
            'attachments' => $data['attachments'] ?? null,
            'in_reply_to' => $parent?->message_id,
            'reference_ids' => $parent ? trim(($parent->reference_ids ? $parent->reference_ids.' ' : '').'<'.$parent->message_id.'>') : null,
            'thread_id' => $parent?->thread_id,
            'automatic' => $automatic,
            'user_id' => $user?->id,
        ]);
        $m->forceFill([
            'thread_id' => $m->thread_id ?? $m->id,
            // نطاق النظام الذي ولّد المعرّف لا نطاق المرسل: معرّف ينتهي بـ ‎@gmail.com لم يولّده Google علامة انتحال تدفع الرسالة إلى غير المرغوب فيها (BUG-5113)
            'message_id' => $m->public_id.'.'.Str::lower(Str::random(8)).'@'.(parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost'),
        ])->save();
        SendMailMessage::dispatch($m->id)->afterCommit();

        return $m;
    }

    /** إرسال مستند (فاتورة، عرض سعر، أمر شراء، كشف حساب) بمسودته أو بما عدّله المستخدم */
    public function sendDocument(Model $doc, array $input, ?User $user, bool $automatic = false): MailMessage
    {
        $draft = Documents::draft($doc, true);
        $account = MailAccount::for($doc->establishment_id, $draft['branch_id']);
        if (! $account) {
            throw ValidationException::withMessages(['to' => __('لا يوجد بريد مربوط بالمنشأة أو بهذا الفرع. اربطه من الإعدادات ← البريد الإلكتروني.')]);
        }

        return $this->queue($account, [
            'kind' => $draft['kind'],
            'to' => $input['to'] ?? $draft['to'],
            'cc' => $input['cc'] ?? [],
            'subject' => strtr(($input['subject'] ?? '') ?: $draft['subject'], $draft['values']),
            'body' => strtr(($input['body'] ?? '') ?: $draft['body'], $draft['values']),
            'party_id' => $draft['party']?->id,
            'document' => $draft['document'],
            'attachments' => ($input['attach'] ?? true) ? [$draft['attachment']] : null,
        ], $user, $automatic);
    }

    /**
     * الإرسال التلقائي حسب إعداد المنشأة (settings.mail_auto): مرة واحدة لكل مستند، ولطرف له بريد، ومن حساب مفعّل.
     */
    public function auto(string $kind, Model $doc): ?MailMessage
    {
        $est = \App\Models\Establishment::find($doc->establishment_id);
        if (! $est || empty($est->settings['mail_auto'][$kind])) {
            return null;
        }
        $draft = Documents::draft($doc);
        if (! $draft['to'] || ! MailAccount::for($est->id, $draft['branch_id'])
            || MailMessage::where('document_type', $doc->getMorphClass())->where('document_id', $doc->getKey())->where('direction', 'out')->exists()) {
            return null;
        }

        return rescue(fn () => $this->sendDocument($doc, [], null, true), null);
    }

    /** يرسل فعليًا (من المهمة). يرمي استثناءً عند الفشل */
    public function deliver(MailMessage $m): void
    {
        $a = $m->account;
        if (! $a || ! $a->is_active) {
            throw new RuntimeException(__('حساب البريد محذوف أو موقوف.'));
        }
        $est = \App\Models\Establishment::find($m->establishment_id);
        // مشتريات رقمية (BUG-5113): الملف مرفق بالرسالة، والرمز في بطاقة داخلها يُقرأ وقت الإرسال فلا يُحفظ في السجل
        $digital = DigitalMail::items($m);
        $email = (new Email)
            ->from(new Address($a->from_address, $a->from_name))
            ->subject($m->subject)
            ->text($m->body.DigitalMail::text($digital).($a->signature ? "\n\n-- \n".$a->signature : ''));
        // الشعار مضمَّن في الرسالة (cid) لا رابطًا خارجيًا، فيظهر ولو منع البريد تحميل الصور
        $logo = self::logoPart($est);
        if ($logo) {
            $email->embed($logo['content'], 'logo', $logo['mime']);
        }
        $email->html(view('mail.outbound', ['message' => $m, 'account' => $a, 'est' => $est, 'logo' => $logo ? 'cid:logo' : null, 'digital' => $digital])->render());
        foreach ($m->recipients as $to) {
            $email->addTo($to);
        }
        foreach ($m->cc ?? [] as $cc) {
            $email->addCc($cc);
        }
        if ($a->reply_to) {
            $email->replyTo($a->reply_to);
        }
        $headers = $email->getHeaders();
        $headers->addIdHeader('Message-ID', $m->message_id);
        if ($m->in_reply_to) {
            $headers->addIdHeader('In-Reply-To', $m->in_reply_to);
            preg_match_all('/<([^>]+)>/', (string) $m->reference_ids, $refs);
            $headers->addIdHeader('References', $refs[1] ?: [$m->in_reply_to]);
        }
        foreach ($m->attachments ?? [] as $spec) {
            if (($spec['type'] ?? null) === 'digital') {
                continue;
            }
            $file = Documents::render($spec);
            if (! $file) {
                throw new RuntimeException(__('تعذّر إنشاء المرفق :name.', ['name' => $spec['name'] ?? '']));
            }
            $email->attach($file['content'], $file['name'], 'application/pdf');
        }
        foreach ($digital as $item) {
            if ($item['file']) {
                $email->attach($item['file']['content'], $item['file']['name'], $item['file']['mime']);
            }
        }
        self::transport($a)->send($email);
    }

    /**
     * شعار المنشأة صورةً تعرضها برامج البريد (PNG أو JPEG أو GIF، وغيرها يُحوَّل إلى PNG)، وإلا null فيظهر الاسم وحده.
     *
     * @return array{content: string, mime: string}|null
     */
    public static function logoPart(?\App\Models\Establishment $est): ?array
    {
        $path = $est?->settings['invoice']['logo'] ?? null;
        if (! $path || ! \Illuminate\Support\Facades\Storage::disk('local')->exists($path)) {
            return null;
        }
        $raw = \Illuminate\Support\Facades\Storage::disk('local')->get($path);
        $mime = @getimagesizefromstring($raw)['mime'] ?? null;
        if (in_array($mime, ['image/png', 'image/jpeg', 'image/gif'], true)) {
            return ['content' => $raw, 'mime' => $mime];
        }
        $img = $mime ? @imagecreatefromstring($raw) : false;
        if (! $img) {
            return null;
        }
        imagesavealpha($img, true);
        ob_start();
        imagepng($img);

        return ['content' => (string) ob_get_clean(), 'mime' => 'image/png'];
    }

    /**
     * فحص الاتصال: الدخول إلى SMTP، ثم IMAP إن كان الاستقبال مفعّلًا.
     *
     * @return array{smtp: ?string, imap: ?string} null = نجح
     */
    public function check(MailAccount $a): array
    {
        $result = ['smtp' => null, 'imap' => null];
        try {
            $t = self::transport($a);
            if ($t instanceof EsmtpTransport) {
                $t->start();
                $t->stop();
            }
        } catch (Throwable $e) {
            $result['smtp'] = self::explain($e);
        }
        if ($a->imap_enabled) {
            try {
                $c = self::imap($a);
                $c->connect($a->username, (string) $a->secret);
                $c->selectInbox();
                $c->logout();
            } catch (Throwable $e) {
                $result['imap'] = self::explain($e);
            }
        }
        $error = trim(($result['smtp'] ? __('الإرسال:').' '.$result['smtp'] : '').($result['imap'] ? ' '.__('الاستقبال:').' '.$result['imap'] : ''));
        $a->forceFill(['status' => $error ? 'error' : 'ok', 'last_error' => $error ?: null, 'tested_at' => now()])->save();

        return $result;
    }

    /** رسالة خطأ مفهومة لصاحب المنشأة بدل نص الخادم الخام */
    public static function explain(Throwable $e): string
    {
        $msg = $e->getMessage();

        return match (true) {
            (bool) preg_match('/\b535\b|authentication failed|Username and Password not accepted|AUTHENTICATIONFAILED|Invalid credentials/i', $msg) => __('رفض الخادم اسم المستخدم أو كلمة المرور. استخدم كلمة مرور التطبيق إن كان التحقق بخطوتين مفعّلًا.'),
            (bool) preg_match('/Connection could not be established|getaddrinfo|php_network_getaddresses|Connection refused|timed out/i', $msg) => __('تعذّر الوصول إلى الخادم. تحقق من اسم الخادم والمنفذ ونوع التشفير.'),
            (bool) preg_match('/certificate|SSL|TLS/i', $msg) => __('فشل التشفير مع الخادم. جرّب نوع التشفير الآخر أو المنفذ المناسب له (465 لـ SSL و587 لـ STARTTLS).'),
            (bool) preg_match('/\b550\b|\b553\b|not allowed to send|SendAsDenied/i', $msg) => __('رفض الخادم الإرسال من هذا العنوان. يجب أن يطابق عنوان المرسل الحساب أو يكون مسموحًا له.'),
            default => Str::limit($msg, 300),
        };
    }
}
