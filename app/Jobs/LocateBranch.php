<?php

namespace App\Jobs;

use App\Models\Branch;
use App\Support\GoogleMaps;
use App\Support\MapLink;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** إحداثيات الفرع حين لا تُستخرج من رابطه مباشرة (TAS-2777): الرابط المختصر يُتبع تحويله، وإلا يُبحث عن العنوان الوطني */
class LocateBranch implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public function __construct(public int $branchId) {}

    public function handle(): void
    {
        $b = Branch::with('establishment')->find($this->branchId);
        if (! $b || $b->lat !== null) {
            return;
        }
        $c = MapLink::resolve($b->map_url);
        if (! $c && ! $b->map_url) {
            $line = Branch::addressLine($b->sellerAddress());
            $c = $line ? GoogleMaps::geocode(trim($line.' '.__('السعودية'))) : null;
        }
        if ($c) {
            $b->forceFill(['lat' => $c[0], 'lng' => $c[1]])->saveQuietly();
        }
    }
}
