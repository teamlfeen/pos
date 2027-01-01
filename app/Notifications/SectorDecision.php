<?php

namespace App\Notifications;

use App\Models\SectorRequest;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** قرار المنصة في طلب فتح فئة نشاط (TAS-2972) أو طلب إضافة نشاط أو تغييره أو إيقافه (TAS-3141): بالبريد وفي الجرس */
class SectorDecision extends Notification
{
    use Concerns\LocalizedTexts;

    public function __construct(public SectorRequest $req) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function title(): string
    {
        if ($this->req->type !== 'sector') {
            return $this->req->status === 'approved'
                ? __('قُبل طلبك: :what', ['what' => $this->req->summary()])
                : __('لم يُقبل طلبك: :what', ['what' => $this->req->summary()]);
        }

        return $this->req->status === 'approved'
            ? __('فُتحت فئة «:name» لمنشأتك', ['name' => $this->req->sectorLabel()])
            : __('لم يُقبل طلب فتح فئة «:name»', ['name' => $this->req->sectorLabel()]);
    }

    public function body(): string
    {
        if ($this->req->type !== 'sector' && $this->req->status === 'approved') {
            return __('طُبّق التغيير على نشاط منشأتك، وتجده في «بيانات المنشأة ← النشاط».');
        }

        return $this->req->status === 'approved'
            ? __('يمكنك الآن إضافة أنشطة هذه الفئة من «بيانات المنشأة ← النشاط».')
            : __('السبب: :reason', ['reason' => $this->req->note]);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title().' — '.\App\Support\Brand::name())
            ->greeting(__('مرحبًا :name', ['name' => $notifiable->name]))
            ->line($this->title().'.')
            ->line($this->body())
            ->action(__('بيانات المنشأة'), route('structure').'#activity-access')
            ->salutation(__('فريق :app', ['app' => \App\Support\Brand::name()]));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'sector_'.$this->req->status, 'title' => $this->title(), 'body' => $this->body(), 'i18n' => $this->texts(),
            'ref_type' => 'sector_request', 'ref_id' => $this->req->id,
            'tone' => $this->req->status === 'approved' ? 'good' : 'bad',
        ];
    }
}
