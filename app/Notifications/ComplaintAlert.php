<?php

namespace App\Notifications;

use App\Models\Complaint;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** بريد لفريق المنصة عن شكوى (TAS-3766): شكوى جديدة مؤكدة، أو رد من مقدّمها على شكوى مسندة */
class ComplaintAlert extends Notification
{
    /** @param  list<string>  $lines */
    public function __construct(public Complaint $complaint, public string $subject, public array $lines) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject($this->subject)->greeting(__('مرحبًا :name', ['name' => $notifiable->name]));
        foreach ($this->lines as $line) {
            $mail->line($line);
        }

        return $mail->action(__('فتح الشكوى في لوحة المنصة'), route('admin.complaints.show', $this->complaint))->salutation(\App\Support\Brand::name());
    }
}
