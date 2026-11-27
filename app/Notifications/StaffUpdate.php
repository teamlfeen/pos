<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Notification;

/**
 * إشعار للموظف عن طلبه (طلب فاتورة / طلب شراء) — يُقرأ من تطبيق الموظف (API notifications) ومن جرس الويب.
 * ref: {type: invoice_request|purchase_request, id}، tone: good|bad|info
 */
class StaffUpdate extends Notification
{
    public function __construct(
        public string $kind,
        public string $title,
        public string $body,
        public string $refType,
        public int $refId,
        public string $tone = 'info',
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return ['kind' => $this->kind, 'title' => $this->title, 'body' => $this->body, 'ref_type' => $this->refType, 'ref_id' => $this->refId, 'tone' => $this->tone];
    }

    /** ما نشعر الشخص عن شي سواه بنفسه */
    public static function send(?User $to, ?User $actor, self $n): void
    {
        if ($to && $to->id !== $actor?->id && $to->is_active !== false) {
            $to->notify($n);
        }
    }
}
