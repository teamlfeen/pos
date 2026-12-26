<?php

namespace App\Notifications;

use App\Models\Establishment;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** بريد لمشرفي المنصة: متجر جديد سجّل بنفسه، أو طلب ترقية/تجديد من مالك متجر */
class PlatformEvent extends Notification
{
    /** @param  list<string>  $lines */
    public function __construct(public Establishment $store, public string $subject, public array $lines) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject($this->subject.' — '.$this->store->name)->greeting(__('مرحبًا :name', ['name' => $notifiable->name]));
        foreach ($this->lines as $line) {
            $mail->line($line);
        }

        return $mail->action(__('فتح المتجر في لوحة المنصة'), route('admin.stores.show', $this->store))->salutation(\App\Support\Brand::name());
    }
}
