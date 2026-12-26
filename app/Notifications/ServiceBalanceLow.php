<?php

namespace App\Notifications;

use App\Models\ServiceWallet;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** تنبيه المالك بانخفاض رصيد الخدمات (TAS-3762): تحت حده، أو أقل مما يلزم لتجديد قريب. مرة حتى يُشحن */
class ServiceBalanceLow extends Notification
{
    use Concerns\LocalizedTexts;

    public function __construct(public ServiceWallet $wallet, public float $needed = 0) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function title(): string
    {
        return __('رصيد الخدمات منخفض');
    }

    public function body(): string
    {
        $balance = number_format((float) $this->wallet->balance, 2);

        return $this->needed > (float) $this->wallet->balance
            ? __('رصيدك :balance ريال، وتجديدك القادم :needed ريال. اشحن الرصيد حتى يتجدد اشتراكك دون انقطاع.', ['balance' => $balance, 'needed' => number_format($this->needed, 2)])
            : __('رصيدك :balance ريال، وهو أقل من حد التنبيه :alert ريال. اشحنه لتستمر الخدمات وبوالص الشحن.', ['balance' => $balance, 'alert' => number_format((float) $this->wallet->low_alert, 2)]);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title().' — '.\App\Support\Brand::name())
            ->greeting(__('مرحبًا :name', ['name' => $notifiable->name]))
            ->line($this->body())
            ->action(__('شحن الرصيد'), route('service-wallet.show'))
            ->salutation(__('فريق :app', ['app' => \App\Support\Brand::name()]));
    }

    public function toArray(object $notifiable): array
    {
        return ['kind' => 'service_balance_low', 'title' => $this->title(), 'body' => $this->body(), 'i18n' => $this->texts(), 'ref_type' => 'service_wallet', 'ref_id' => $this->wallet->id, 'tone' => 'warn'];
    }
}
