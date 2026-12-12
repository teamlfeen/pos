<?php

namespace App\Console\Commands;

use App\Models\WalletPass;
use App\Wallet\ApplePass;
use Illuminate\Console\Command;

/**
 * بعد نشر تغيير في شكل بطاقات Apple (كأزرار iOS 27، TAS-3368): يتغير وقت البطاقات ويصل إشعار لكل جهاز سجّلها،
 * فيجلب الآيفون النسخة الجديدة دون أن يعيد العميل إضافتها.
 */
class RefreshWalletPasses extends Command
{
    protected $signature = 'wallet:refresh {--establishment= : منشأة واحدة}';

    protected $description = 'تحديث بطاقات Apple Wallet المضافة على أجهزة العملاء';

    public function handle(): int
    {
        $passes = WalletPass::query()->when($this->option('establishment'), fn ($q, $id) => $q->where('establishment_id', $id));
        $touched = (clone $passes)->update(['updated_at' => now()]);
        $sent = 0;
        (clone $passes)->whereHas('devices')->chunkById(200, function ($chunk) use (&$sent) {
            foreach ($chunk as $pass) {
                $sent += rescue(fn () => ApplePass::push($pass), 0, false);
            }
        });
        $this->info("passes {$touched}, devices notified {$sent}");

        return self::SUCCESS;
    }
}
