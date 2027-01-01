<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** دعوة مستخدم جديد ليفعّل حسابه ويعيّن كلمة مروره (أو رابط تعيين كلمة مرور جديدة لحساب مفعّل) */
class UserInvitation extends Notification
{
    public function __construct(public string $url, public ?string $by = null, public ?string $store = null) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $store = $this->store ?: \App\Support\Brand::name();
        $pending = $notifiable->password_set_at === null;

        return (new MailMessage)
            ->subject($pending ? __('دعوة للانضمام إلى :store', ['store' => $store]) : __('تعيين كلمة المرور — :store', ['store' => $store]))
            ->greeting(__('مرحبًا :name', ['name' => $notifiable->name]))
            ->line($pending
                ? ($this->by ? __(':by أضافك مستخدمًا في :store.', ['by' => $this->by, 'store' => $store]) : __('أُضفت مستخدمًا في :store.', ['store' => $store]))
                : __('أُرسل إليك رابط لتعيين كلمة مرور جديدة لحسابك في :store.', ['store' => $store]))
            ->line(__('اسم الدخول: :email', ['email' => $notifiable->email]))
            ->action($pending ? __('تفعيل الحساب وتعيين كلمة المرور') : __('تعيين كلمة المرور'), $this->url)
            ->line(__('الرابط صالح 7 أيام ولمرة واحدة.'))
            ->line(__('إذا لم تكن تتوقع هذه الرسالة، فتجاهلها، ولن يتغير شيء.'))
            ->salutation(__('فريق :app', ['app' => \App\Support\Brand::name()]));
    }
}
