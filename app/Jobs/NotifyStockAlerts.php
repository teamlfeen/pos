<?php

namespace App\Jobs;

use App\Services\StockAlerts;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** «نبّهني عند التوفر» (TAS-2781): يفحص طلبات الأصناف التي دخلت كميتها ويرسل ما صار متاحًا */
class NotifyStockAlerts implements ShouldQueue
{
    use Queueable;

    public function __construct(public array $productIds) {}

    public function handle(): void
    {
        StockAlerts::notify($this->productIds);
    }
}
