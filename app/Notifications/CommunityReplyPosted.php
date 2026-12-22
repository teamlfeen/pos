<?php

namespace App\Notifications;

use App\Models\CommunityReply;
use App\Models\CommunityTopic;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/** إشعار في الجرس لمتابع موضوع في مجتمع التجار عند رد جديد (TAS-3768): ref_type = community_reply، وref_id = رقم الموضوع */
class CommunityReplyPosted extends Notification
{
    use Concerns\LocalizedTexts;

    public function __construct(public CommunityTopic $topic, public CommunityReply $reply) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function title(): string
    {
        return __('رد جديد على «:title»', ['title' => Str::limit($this->topic->title, 60)]);
    }

    public function body(): string
    {
        return __(':name: :text', ['name' => $this->reply->authorName(), 'text' => Str::limit(trim(preg_replace('/\s+/u', ' ', $this->reply->body)), 140)]);
    }

    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'community_reply', 'title' => $this->title(), 'body' => $this->body(), 'i18n' => $this->texts(),
            'ref_type' => 'community_reply', 'ref_id' => $this->topic->id, 'tone' => 'info',
        ];
    }
}
