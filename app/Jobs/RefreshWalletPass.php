<?php

namespace App\Jobs;

use App\Models\WalletPass;
use App\Wallet\ApplePass;
use App\Wallet\GoogleWallet;
use App\Wallet\StaffPass;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** تغيّر رصيد البطاقة أو نقاط العميل: يُحدَّث وقت البطاقة، ويُرسل إشعار Apple، ويُحدَّث كائن Google */
class RefreshWalletPass implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(public int $passId, public ?string $notice = null) {}

    public function handle(): void
    {
        $pass = WalletPass::find($this->passId);
        if (! $pass) {
            return;
        }
        $pass->touch();
        ApplePass::push($pass);
        // بطاقة الموظف (TAS-3938): الإشعار بآخر طلب وصل حتى وقت التنفيذ
        $notice = $this->notice === StaffPass::LATEST ? ($pass->notice ? StaffPass::notice($pass->notice) : null) : $this->notice;
        GoogleWallet::update($pass, $notice);
    }
}
