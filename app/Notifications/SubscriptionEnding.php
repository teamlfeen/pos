<?php

namespace App\Notifications;

use App\Models\Subscription;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** تنبيه المالك قبل انتهاء التجربة أو الفترة المدفوعة: بالبريد وفي جرس التطبيق */
class SubscriptionEnding extends Notification
{
    use Concerns\LocalizedTexts;

    /** @param  bool  $lastCall  التذكير الأخير يوم نهاية التجربة (TAS-3778) */
    public function __construct(public Subscription $sub, public bool $lastCall = false) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function title(): string
    {
        // بالأيام في التقويم لا بالساعات (TAS-3778): ما ينتهي غدًا الساعة 15:00 «غدًا» حتى لو بقيت 30 ساعة
        $tz = config('app.display_timezone');
        $days = (int) now($tz)->startOfDay()->diffInDays($this->sub->endsOn()->timezone($tz)->startOfDay());
        $what = match ($this->sub->status) {
            'pending' => 'مهلة دفع الاشتراك',
            'trial' => 'فترة التجربة المجانية',
            default => 'اشتراكك',
        };
        $when = match (true) {
            $this->lastCall => 'اليوم الساعة '.$this->sub->endsOn()->timezone(config('app.display_timezone'))->format('H:i'),
            $days <= 0 => 'اليوم',
            $days === 1 => 'غدًا',
            $days === 2 => 'بعد يومين',
            default => 'بعد '.Subscription::daysText($days),
        };

        return 'تنتهي '.$what.' '.$when;
    }

    public function body(): string
    {
        $end = $this->sub->endsOn()->timezone(config('app.display_timezone'))->format('d/m/Y');
        // التجربة (TAS-3778): ما يتوقف وما يبقى، فلا يفاجأ المالك
        if ($this->sub->status === 'trial') {
            return 'تاريخ الانتهاء '.$end.'. بعدها تتوقف لوحة التحكم ونقطة البيع حتى تدفع الاشتراك، بلا مهلة إضافية، ويبقى متجرك الإلكتروني ظاهرًا للعملاء وبياناتك محفوظة كما هي. ادفع من صفحة «الاشتراك والدفع» فتبدأ الفترة المدفوعة عند نهاية التجربة.';
        }
        $grace = $this->sub->status === 'pending' ? 'ويتوقف الدخول إلى النظام بعدها' : 'ويتوقف الدخول بعد مهلة '.config('platform.grace_days').' أيام';

        return 'تاريخ الانتهاء '.$end.'، '.$grace.'. '.($this->sub->status === 'pending' ? 'أكمل الدفع' : 'جدّد').' من صفحة «الاشتراك».';
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title().' — '.\App\Support\Brand::name())
            ->greeting(__('مرحبًا :name', ['name' => $notifiable->name]))
            ->line(__(':title لمتجر «:store» على باقة «:plan».', ['title' => $this->title(), 'store' => $this->sub->establishment->displayName(), 'plan' => $this->sub->plan->name]))
            ->line($this->body())
            ->action(__('الاشتراك والدفع'), route('subscription.show'))
            ->line(__('بياناتك محفوظة كما هي، وتعود كاملة عند التجديد.'))
            ->salutation(__('فريق :app', ['app' => \App\Support\Brand::name()]));
    }

    public function toArray(object $notifiable): array
    {
        return ['kind' => 'subscription_ending', 'title' => $this->title(), 'body' => $this->body(), 'i18n' => $this->texts(), 'ref_type' => 'subscription', 'ref_id' => $this->sub->id, 'tone' => 'bad'];
    }
}
