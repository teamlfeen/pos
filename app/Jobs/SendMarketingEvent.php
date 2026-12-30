<?php

namespace App\Jobs;

use App\Marketing\ServerEvents;
use App\Models\OnlineOrder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** إرسال حدث طلب (شراء أو استرداد) إلى أدوات التسويق من الخادم (TAS-4162) */
class SendMarketingEvent implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $backoff = 60;

    public function __construct(public int $orderId, public string $event, public float $value) {}

    public function handle(ServerEvents $events): void
    {
        if ($order = OnlineOrder::with('store.establishment', 'items.product')->find($this->orderId)) {
            $events->send($order, $this->event, $this->value);
        }
    }
}
