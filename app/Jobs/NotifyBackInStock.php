<?php

namespace App\Jobs;

use App\Services\BackInStock;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** أُتيح صنف كان «غير متاح حاليًا» (TAS-3409): إشعار واحد لكل من ينتظره */
class NotifyBackInStock implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(public int $productId) {}

    public function handle(): void
    {
        BackInStock::notify($this->productId);
    }
}
