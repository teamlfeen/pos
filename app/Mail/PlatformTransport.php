<?php

namespace App\Mail;

use App\Support\MailSenders;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Message;
use Symfony\Component\Mime\RawMessage;

/**
 * ناقل البريد الافتراضي (TAS-3942): دخول SMTP من لوحة المنصة حسب عنوان المرسل (MailSenders::credentials)،
 * وإلا ناقل ملف البيئة، وإليه يرجع إن فشل دخول اللوحة. يُقرأ الإعداد عند كل إرسال، فيسري تغييره على عامل الطوابير دون إعادة تشغيله.
 */
class PlatformTransport implements TransportInterface
{
    /** @var array<string, TransportInterface> */
    private array $smtp = [];

    public function __construct(private string $fallback) {}

    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
    {
        $headers = $message instanceof Message ? $message->getHeaders() : null;
        $strict = (bool) $headers?->has(MailSenders::STRICT_HEADER);
        $headers?->remove(MailSenders::STRICT_HEADER);
        $from = ($headers?->get('From')?->getAddresses()[0] ?? null)?->getAddress();
        $config = $from ? MailSenders::credentials($from) : null;
        if (! $config) {
            return $this->fallback($message, $envelope);
        }
        $key = md5(serialize($config));
        try {
            return ($this->smtp[$key] ??= app('mail.manager')->createSymfonyTransport($config))->send($message, $envelope);
        } catch (TransportExceptionInterface $e) {
            // ضبط خاطئ في اللوحة لا يوقف رموز الدخول (ومنها دخول المشرف الذي يصلحه): يُرسل بعنوان ملف البيئة ودخوله، ورسالة التجربة تُظهر الخطأ
            if ($strict || ! $message instanceof Message) {
                throw $e;
            }
            report($e);
            unset($this->smtp[$key]);
            $name = $headers->get('From')->getAddresses()[0]->getName();
            $headers->remove('From');
            // عنوان غرض بلا صندوق مستقل يرفضه الخادم («not owned by user»): يُرسل من الحساب العام نفسه قبل عنوان ملف البيئة
            $user = (string) ($config['username'] ?? '');
            if (filter_var($user, FILTER_VALIDATE_EMAIL) && strcasecmp($user, (string) $from) !== 0) {
                $headers->addMailboxListHeader('From', [new Address($user, $name)]);
                try {
                    return app('mail.manager')->createSymfonyTransport($config)->send($message, Envelope::create($message));
                } catch (TransportExceptionInterface $e) {
                    report($e);
                    $headers->remove('From');
                }
            }
            $headers->addMailboxListHeader('From', [new Address((string) config('mail.from.address'), $name)]);

            return $this->fallback($message, Envelope::create($message));
        }
    }

    private function fallback(RawMessage $message, ?Envelope $envelope): ?SentMessage
    {
        return app('mail.manager')->mailer($this->fallback)->getSymfonyTransport()->send($message, $envelope);
    }

    public function __toString(): string
    {
        return 'lfeen';
    }
}
