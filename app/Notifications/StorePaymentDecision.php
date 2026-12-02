<?php

namespace App\Notifications;

use App\Models\OnlineStore;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** قرار المنصة في اعتماد المتجر للدفع الإلكتروني (TAS-2774): اعتماد أو رفض أو إيقاف. بالبريد وفي الجرس */
class StorePaymentDecision extends Notification
{
    /** @param  string  $action  approved | rejected | suspended */
    public function __construct(public OnlineStore $store, public string $action, public ?string $reason = null) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function title(): string
    {
        return match ($this->action) {
            'approved' => __('اعتُمد متجر «:store» للدفع الإلكتروني', ['store' => $this->store->name]),
            'rejected' => __('لم يُعتمد متجر «:store» للدفع الإلكتروني', ['store' => $this->store->name]),
            default => __('أُوقف الدفع الإلكتروني في متجر «:store»', ['store' => $this->store->name]),
        };
    }

    public function body(): string
    {
        return match ($this->action) {
            'approved' => __('تظهر الآن طرق الدفع الإلكتروني المفعّلة لعملائك، وتصل المبالغ إلى محفظة مدفوعاتك.'),
            'rejected' => __('السبب: :reason. عدّل ما يلزم ثم أعد طلب الاعتماد من صفحة إضافات المتجر.', ['reason' => $this->reason]),
            default => __('السبب: :reason. يبقى الدفع عند الاستلام متاحًا، ويمكنك إعادة طلب الاعتماد بعد المعالجة.', ['reason' => $this->reason]),
        };
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title().' — '.\App\Support\Brand::name())
            ->greeting(__('مرحبًا :name', ['name' => $notifiable->name]))
            ->line($this->title().'.')
            ->line($this->body())
            ->action(__('الدفع الإلكتروني'), route('online-stores.payments', $this->store))
            ->salutation(__('فريق :app', ['app' => \App\Support\Brand::name()]));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'store_payments_'.$this->action, 'title' => $this->title(), 'body' => $this->body(),
            'ref_type' => 'store_payments', 'ref_id' => $this->store->id,
            'tone' => $this->action === 'approved' ? 'good' : 'bad',
        ];
    }
}
