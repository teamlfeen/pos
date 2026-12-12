<?php

namespace App\Jobs;

use App\Models\ApiWebhookDelivery;
use App\PublicApi\Webhooks;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** المحاولة الأولى لإرسال حدث إلى نقطة استقبال (TAS-3371)، وإعادة المحاولة يتولاها webhooks:retry */
class DeliverWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $deliveryId) {}

    public function handle(Webhooks $webhooks): void
    {
        if ($d = ApiWebhookDelivery::find($this->deliveryId)) {
            $webhooks->deliver($d);
        }
    }
}
