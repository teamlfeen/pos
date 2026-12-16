<?php

namespace App\Notifications;

use App\Models\AddonSubscription;
use App\Support\Addons;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** تذكير المالك قبل نهاية اشتراك إضافة أو تجربتها (TAS-2882): بالبريد وفي جرس التطبيق */
class AddonEnding extends Notification
{
    use Concerns\LocalizedTexts;

    public function __construct(public AddonSubscription $sub) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function title(): string
    {
        $days = max(1, (int) ceil(now()->diffInHours($this->sub->ends_at) / 24));
        $when = match (true) {
            $days <= 1 => __('غدًا'),
            $days === 2 => __('بعد يومين'),
            default => __('بعد :n أيام', ['n' => $days]),
        };
        $what = $this->sub->cycle === 'trial' ? __('تجربة «:name»', ['name' => __(Addons::name($this->sub->addon_key))]) : __('اشتراك «:name»', ['name' => __(Addons::name($this->sub->addon_key))]);

        return __(':what ينتهي :when', ['what' => $what, 'when' => $when]);
    }

    public function body(): string
    {
        $end = $this->sub->ends_at->timezone(config('app.display_timezone'))->format('d/m/Y');

        return match (true) {
            $this->sub->cycle === 'trial' => __('تنتهي التجربة في :date وتتوقف الإضافة. اشترك فيها من قسم «الإضافات» لتستمر، وبياناتها محفوظة.', ['date' => $end]),
            $this->sub->auto_renew => __('يتجدد تلقائيًا في :date بمبلغ :amount ريال من بطاقتك المحفوظة.', ['date' => $end, 'amount' => number_format((float) $this->sub->price, 2)]),
            default => __('ينتهي في :date، وتتوقف الإضافة بعد مهلة :days أيام إن لم تجدده من قسم «الإضافات».', ['date' => $end, 'days' => config('platform.grace_days')]),
        };
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title().' — '.\App\Support\Brand::name())
            ->greeting(__('مرحبًا :name', ['name' => $notifiable->name]))
            ->line($this->title().' — '.$this->sub->establishment->displayName())
            ->line($this->body())
            ->action(__('الإضافات'), route('addons.index'))
            ->salutation(__('فريق :app', ['app' => \App\Support\Brand::name()]));
    }

    public function toArray(object $notifiable): array
    {
        return ['kind' => 'addon_ending', 'title' => $this->title(), 'body' => $this->body(), 'i18n' => $this->texts(), 'ref_type' => 'addon', 'ref_id' => $this->sub->id, 'tone' => $this->sub->auto_renew ? 'warn' : 'bad'];
    }
}
