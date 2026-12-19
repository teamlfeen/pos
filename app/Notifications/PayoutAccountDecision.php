<?php

namespace App\Notifications;

use App\Models\StorePayoutAccount;
use App\Payments\IbanVerification;
use App\Support\Brand;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** قرار المنصة في حساب التسوية (TAS-2953): اعتماد أو رفض بسبب. بالبريد وفي الجرس */
class PayoutAccountDecision extends Notification
{
    use Concerns\LocalizedTexts;

    public function __construct(public StorePayoutAccount $account) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function title(): string
    {
        return $this->account->isApproved()
            ? __('اعتُمد حساب التسوية :iban', ['iban' => $this->account->ibanFormatted()])
            : __('لم يُعتمد حساب التسوية :iban', ['iban' => $this->account->ibanFormatted()]);
    }

    public function body(): string
    {
        return $this->account->isApproved()
            ? ($this->account->verify_status === IbanVerification::MANUAL ? __('وثّق فريق المنصة الآيبان يدويًا.').' ' : '').__('تُحوَّل إليه تسويات مدفوعات متجرك الإلكتروني من الآن.')
            : __('السبب: :reason. صحّح البيانات أو أرفق الشهادة الصحيحة من «بيانات المنشأة».', ['reason' => $this->account->reason]);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title().' — '.Brand::name())
            ->greeting(__('مرحبًا :name', ['name' => $notifiable->name]))
            ->line($this->title().'.')
            ->line($this->body())
            ->action(__('بيانات المنشأة'), route('structure').'#payout-account')
            ->salutation(__('فريق :app', ['app' => Brand::name()]));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'payout_account_'.$this->account->status, 'title' => $this->title(), 'body' => $this->body(), 'i18n' => $this->texts(),
            'ref_type' => 'payout_account', 'ref_id' => $this->account->id,
            'tone' => $this->account->isApproved() ? 'good' : 'bad',
        ];
    }
}
