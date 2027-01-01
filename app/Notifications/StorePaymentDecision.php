<?php

namespace App\Notifications;

use App\Models\OnlineStore;
use App\Support\Brand;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** قرار المنصة في اعتماد المتجر للدفع الإلكتروني (TAS-2774): اعتماد أو رفض أو إيقاف. بالبريد وفي الجرس */
class StorePaymentDecision extends Notification
{
    use Concerns\LocalizedTexts;

    /** @param  string  $action  approved | rejected | suspended، وlive (بدأ يعمل) وenabled (فُعّل تلقائيًا بالتوثيق وينتظر خطوات) — TAS-3772 */
    public function __construct(public OnlineStore $store, public string $action, public ?string $reason = null) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function title(): string
    {
        return match ($this->action) {
            'approved' => __('اعتُمد متجر «:store» للدفع الإلكتروني', ['store' => $this->store->name]),
            'live' => __('يعمل الدفع الإلكتروني في متجر «:store»', ['store' => $this->store->name]),
            'enabled' => __('فُعّل الدفع الإلكتروني (مدى والبطاقات، Apple Pay) في متجر «:store»', ['store' => $this->store->name]),
            'rejected' => __('لم يُعتمد متجر «:store» للدفع الإلكتروني', ['store' => $this->store->name]),
            default => __('أُوقف الدفع الإلكتروني في متجر «:store»', ['store' => $this->store->name]),
        };
    }

    public function body(): string
    {
        return match ($this->action) {
            'approved', 'live' => __('تظهر طرق الدفع الإلكتروني المفعّلة لعملائك، وتصل المبالغ إلى محفظة مدفوعاتك.'),
            'enabled' => __('اعتُمد توثيق منشأتك ففعّلنا الدفع الإلكتروني بحساب المنصة. يظهر لعملائك حين تكتمل الخطوات المتبقية في صفحة الدفع الإلكتروني، ولك إيقاف أي وسيلة منها.'),
            'rejected' => __('السبب: :reason. عالج السبب ثم اطلب إعادة التشغيل من صفحة الدفع الإلكتروني.', ['reason' => $this->reason]),
            default => __('السبب: :reason. يبقى الدفع عند الاستلام متاحًا، وتطلب إعادة التشغيل بعد المعالجة.', ['reason' => $this->reason]),
        };
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title().' — '.Brand::name())
            ->greeting(__('مرحبًا :name', ['name' => $notifiable->name]))
            ->line($this->title().'.')
            ->line($this->body())
            ->action(__('الدفع الإلكتروني'), route('online-stores.payments', $this->store))
            ->salutation(__('فريق :app', ['app' => Brand::name()]));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'store_payments_'.$this->action, 'title' => $this->title(), 'body' => $this->body(), 'i18n' => $this->texts(),
            'ref_type' => 'store_payments', 'ref_id' => $this->store->id,
            'tone' => match ($this->action) { 'approved', 'live' => 'good', 'enabled' => 'info', default => 'bad' },
        ];
    }
}
