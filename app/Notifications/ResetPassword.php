<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** رابط إعادة تعيين كلمة المرور (بالعربية) */
class ResetPassword extends Notification
{
    public function __construct(public string $token) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $minutes = config('auth.passwords.users.expire');

        return (new MailMessage)
            ->subject('إعادة تعيين كلمة المرور — '.config('app.name'))
            ->greeting('مرحبًا '.$notifiable->name)
            ->line('وصلنا طلب لإعادة تعيين كلمة المرور لحسابك.')
            ->action('تعيين كلمة مرور جديدة', route('password.reset', ['token' => $this->token, 'email' => $notifiable->getEmailForPasswordReset()]))
            ->line('ينتهي الرابط بعد '.$minutes.' دقيقة.')
            ->line('إذا لم تطلب ذلك، فتجاهل هذه الرسالة، ولن يتغير شيء.')
            ->salutation('فريق '.config('app.name'));
    }
}
