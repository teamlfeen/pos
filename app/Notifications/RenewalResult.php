<?php

namespace App\Notifications;

use App\Models\OnlinePayment;
use App\Support\Addons;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** نتيجة التجديد التلقائي للمالك: نجح، أو فشل وستُعاد المحاولة، أو توقفت المحاولات. بالبريد وفي الجرس */
class RenewalResult extends Notification
{
    use Concerns\LocalizedTexts;

    /** @param  string  $kind  renewed | failed | stopped */
    public function __construct(
        public ?OnlinePayment $payment,
        public string $kind,
        public string $error = '',
        public string $purpose = 'subscription',
        public ?CarbonInterface $nextAt = null,
        public ?Model $sub = null,
    ) {
        if ($payment) {
            $this->purpose = $payment->purpose;
        }
    }

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    private function what(): string
    {
        $key = $this->payment?->addon_key ?? $this->sub?->addon_key;

        return $this->purpose === 'addon' ? 'إضافة «'.Addons::name($key).'»' : 'اشتراكك';
    }

    public function title(): string
    {
        return match ($this->kind) {
            'renewed' => 'جُدِّد '.$this->what().' تلقائيًا',
            'failed' => 'تعذّر تجديد '.$this->what().' تلقائيًا',
            default => 'توقف التجديد التلقائي لـ'.$this->what(),
        };
    }

    public function body(): string
    {
        $tz = config('app.display_timezone');
        if ($this->kind === 'renewed') {
            $p = $this->payment;

            return $p->method === 'wallet'
                ? 'خُصم '.number_format((float) $p->amount, 2).' ريال من رصيد الخدمات. المرجع '.$p->merchant_reference.'.'
                : 'خُصم '.number_format((float) $p->amount, 2).' ريال من البطاقة المنتهية بـ '.$p->last4.'. المرجع '.$p->merchant_reference.'.';
        }
        $reason = 'السبب: '.($this->error !== '' ? $this->error : 'رفض البنك العملية').'.';
        if ($this->kind === 'failed') {
            return $reason.' سنعيد المحاولة '.($this->nextAt ? 'في '.$this->nextAt->timezone($tz)->format('d/m/Y H:i') : 'لاحقًا').'، أو ادفع الآن من صفحة «الاشتراك».';
        }

        return $reason.' اشحن رصيد الخدمات أو ادفع من صفحة «الاشتراك» ببطاقة أخرى أو بالتحويل البنكي حتى لا يتوقف الدخول بعد مهلة السداد.';
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title().' — '.\App\Support\Brand::name())
            ->greeting(__('مرحبًا :name', ['name' => $notifiable->name]))
            ->line($this->title().'.')
            ->line($this->body())
            ->action(__('الاشتراك والدفع'), route('subscription.show'))
            ->salutation(__('فريق :app', ['app' => \App\Support\Brand::name()]));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'renewal_'.$this->kind, 'title' => $this->title(), 'body' => $this->body(), 'i18n' => $this->texts(),
            'ref_type' => 'subscription', 'ref_id' => $this->sub?->id ?? $this->payment?->id,
            'tone' => $this->kind === 'renewed' ? 'good' : 'bad',
        ];
    }
}
