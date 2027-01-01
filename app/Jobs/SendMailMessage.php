<?php

namespace App\Jobs;

use App\Mailbox\MailService;
use App\Models\MailMessage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** إرسال رسالة من سجل البريد: عند الفشل يُحفظ السبب، وتُعاد المحاولة بعد دقيقة ثم بعد خمس دقائق */
class SendMailMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $messageId) {}

    public function handle(MailService $mail): void
    {
        $m = MailMessage::with('account')->find($this->messageId);
        if (! $m || $m->status === 'sent') {
            return;
        }
        $m->increment('attempts');
        try {
            $mail->deliver($m);
            $m->forceFill(['status' => 'sent', 'sent_at' => now(), 'error' => null])->save();
        } catch (Throwable $e) {
            $m->forceFill(['status' => 'failed', 'error' => MailService::explain($e)])->save();
            if ($this->job && $this->job->getConnectionName() !== 'sync' && $this->attempts() < $this->tries) {
                $this->release($this->attempts() === 1 ? 60 : 300);
            }
        }
    }
}
