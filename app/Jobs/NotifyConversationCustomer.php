<?php

namespace App\Jobs;

use App\Models\Conversation;
use App\Services\Messaging;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** إبلاغ العميل برد المتجر بعد مهلة قصيرة، إن لم يقرأه في صفحة المحادثة (Messaging::NOTIFY_DELAY) */
class NotifyConversationCustomer implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public function __construct(public int $conversationId, public string $preview) {}

    public function handle(): void
    {
        if ($c = Conversation::with('establishment', 'party', 'order', 'store')->find($this->conversationId)) {
            Messaging::deliverToCustomer($c, $this->preview);
        }
    }
}
