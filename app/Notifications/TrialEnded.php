<?php

namespace App\Notifications;

use App\Models\Subscription;
use App\Support\Brand;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** انتهت التجربة المجانية ولم يُدفع الاشتراك (TAS-3386): طلب الدفع بالبريد وفي جرس التطبيق */
class TrialEnded extends Notification
{
    use Concerns\LocalizedTexts;

    public function __construct(public Subscription $sub) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function title(): string
    {
        return 'انتهت تجربتك المجانية';
    }

    public function body(): string
    {
        return 'ادفع الاشتراك من صفحة «الاشتراك» لتعود إلى العمل فورًا، وبياناتك محفوظة كما هي. ومعك ضمان استرداد كامل لمدة شهر من أول دفعة.';
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title().' — '.Brand::name())
            ->greeting(__('مرحبًا :name', ['name' => $notifiable->name]))
            ->line(__('انتهت التجربة المجانية لمتجر «:store» على باقة «:plan».', ['store' => $this->sub->establishment->displayName(), 'plan' => $this->sub->plan->name]))
            ->line($this->body())
            ->action(__('الاشتراك والدفع'), route('subscription.show'))
            ->salutation(__('فريق :app', ['app' => Brand::name()]));
    }

    public function toArray(object $notifiable): array
    {
        return ['kind' => 'trial_ended', 'title' => $this->title(), 'body' => $this->body(), 'i18n' => $this->texts(), 'ref_type' => 'subscription', 'ref_id' => $this->sub->id, 'tone' => 'bad'];
    }
}
