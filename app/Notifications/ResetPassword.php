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
            ->subject(__('إعادة تعيين كلمة المرور — :app', ['app' => \App\Support\Brand::name()]))
            ->greeting(__('مرحبًا :name', ['name' => $notifiable->name]))
            ->line(__('وصلنا طلب لإعادة تعيين كلمة المرور لحسابك.'))
            ->action(__('تعيين كلمة مرور جديدة'), route('password.reset', ['token' => $this->token, 'email' => $notifiable->getEmailForPasswordReset()]))
            ->line(__('ينتهي الرابط بعد :minutes دقيقة.', ['minutes' => $minutes]))
            ->line(__('إذا لم تطلب ذلك، فتجاهل هذه الرسالة، ولن يتغير شيء.'))
            ->salutation(__('فريق :app', ['app' => \App\Support\Brand::name()]));
    }
}
