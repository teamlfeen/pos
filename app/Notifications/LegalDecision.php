<?php

namespace App\Notifications;

use App\Models\Establishment;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** قرار المنصة في توثيق المنشأة (TAS-2787): اعتماد الشارات أو رفضها بسبب. بالبريد وفي الجرس */
class LegalDecision extends Notification
{
    use Concerns\LocalizedTexts;

    /** @param  string  $status  approved | rejected */
    public function __construct(public Establishment $est, public string $status, public ?string $reason = null) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function title(): string
    {
        return $this->status === 'approved' ? __('اعتُمد توثيق منشأتك') : __('لم يُعتمد توثيق منشأتك');
    }

    public function body(): string
    {
        return $this->status === 'approved'
            ? __('تظهر شارات التوثيق المعتمدة الآن في تذييل متجرك الإلكتروني.')
            : __('السبب: :reason. صحّح الطلب من «بيانات المنشأة ← التوثيق» وأرسله فيُراجع من جديد.', ['reason' => $this->reason]);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title().' — '.\App\Support\Brand::name())
            ->greeting(__('مرحبًا :name', ['name' => $notifiable->name]))
            ->line($this->title().'.')
            ->line($this->body())
            ->action(__('بيانات المنشأة'), route('structure').'#legal')
            ->salutation(__('فريق :app', ['app' => \App\Support\Brand::name()]));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'legal_'.$this->status, 'title' => $this->title(), 'body' => $this->body(), 'i18n' => $this->texts(),
            'ref_type' => 'legal', 'ref_id' => $this->est->id,
            'tone' => $this->status === 'approved' ? 'good' : 'bad',
        ];
    }
}
