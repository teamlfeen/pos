<?php

namespace App\Notifications;

use App\Models\Subscription;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** إشعار المالك بتغيير سعر اشتراكه قبل تطبيقه (TAS-3164): بالبريد وفي جرس التطبيق */
class PriceChangeNotice extends Notification
{
    use Concerns\LocalizedTexts;

    public function __construct(public Subscription $sub, public float $from, public float $to, public ?\DateTimeInterface $at = null) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function title(): string
    {
        return $this->to > $this->from ? 'تغيّر سعر اشتراكك' : 'انخفض سعر اشتراكك';
    }

    public function body(): string
    {
        $cycle = Subscription::CYCLES[$this->sub->cycle] ?? $this->sub->cycle;
        $price = 'السعر '.$cycle.' من '.number_format($this->from, 2).' إلى '.number_format($this->to, 2).' ريال';

        return $this->at
            ? $price.' ابتداءً من التجديد في '.\Illuminate\Support\Carbon::instance($this->at)->timezone(config('app.display_timezone'))->format('d/m/Y').'، وتبقى على سعرك الحالي حتى ذلك الموعد.'
            : $price.' ابتداءً من دفعتك القادمة.';
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title().' — '.\App\Support\Brand::name())
            ->greeting(__('مرحبًا :name', ['name' => $notifiable->name]))
            ->line(__(':title لمتجر «:store» على باقة «:plan».', ['title' => $this->title(), 'store' => $this->sub->establishment->displayName(), 'plan' => $this->sub->plan->name]))
            ->line($this->body())
            ->action(__('الاشتراك والدفع'), route('subscription.show'))
            ->salutation(__('فريق :app', ['app' => \App\Support\Brand::name()]));
    }

    public function toArray(object $notifiable): array
    {
        return ['kind' => 'price_change', 'title' => $this->title(), 'body' => $this->body(), 'i18n' => $this->texts(), 'ref_type' => 'subscription', 'ref_id' => $this->sub->id, 'tone' => 'info'];
    }
}
