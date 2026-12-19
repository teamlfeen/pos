<?php

namespace App\Notifications;

use App\Models\ServiceOrder;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** تحديث طلب خدمة من فريق المنصة (TAS-3147): بدء التنفيذ أو التنفيذ أو الرفض مع الاسترداد، بالبريد وفي الجرس */
class ServiceOrderUpdate extends Notification
{
    use Concerns\LocalizedTexts;

    public function __construct(public ServiceOrder $order) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function title(): string
    {
        $name = $this->order->service->label();

        return match ($this->order->status) {
            'in_progress' => __('بدأ تنفيذ طلبك «:name»', ['name' => $name]),
            'done' => __('نُفّذ طلبك «:name»', ['name' => $name]),
            'rejected' => __('لم يُقبل طلبك «:name»', ['name' => $name]),
            default => __('تحدّث طلبك «:name»', ['name' => $name]),
        };
    }

    public function body(): string
    {
        $note = (string) $this->order->result_note;
        $refund = match ($this->order->refund_status) {
            'refunded' => __('واستُرد المبلغ :amount ريال إلى وسيلة الدفع.', ['amount' => number_format((float) $this->order->refunded_amount, 2)]),
            'pending', 'manual' => __('ويُسترد المبلغ :amount ريال إلى وسيلة الدفع خلال أيام العمل.', ['amount' => number_format((float) $this->order->price, 2)]),
            default => '',
        };

        return trim(match ($this->order->status) {
            'in_progress' => __('يعمل فريق المنصة على طلبك الآن، ويصلك إشعار عند التنفيذ.'),
            'done' => $note !== '' ? $note : __('اكتمل تنفيذ الطلب. تجد التفاصيل في صفحة «الخدمات».'),
            'rejected' => __('السبب: :reason', ['reason' => $note]).' '.$refund,
            default => $note,
        });
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title().' — '.\App\Support\Brand::name())
            ->greeting(__('مرحبًا :name', ['name' => $notifiable->name]))
            ->line($this->title().'.')
            ->line($this->body())
            ->action(__('الخدمات'), route('platform-services.show', $this->order))
            ->salutation(__('فريق :app', ['app' => \App\Support\Brand::name()]));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'service_'.$this->order->status, 'title' => $this->title(), 'body' => $this->body(), 'i18n' => $this->texts(),
            'ref_type' => 'service_order', 'ref_id' => $this->order->id,
            'tone' => match ($this->order->status) { 'done' => 'good', 'rejected' => 'bad', default => 'warn' },
        ];
    }
}
