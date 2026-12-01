<?php

namespace App\Jobs;

use App\Models\WalletPass;
use App\Wallet\GoogleWallet;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * تغيّر تصميم بطاقة العميل (TAS-2874): يتغير وقت كل بطاقات العملاء فيجلبها الآيفون من جديد،
 * وتُحدَّث فئة Google مرة واحدة، ثم بطاقة كل عميل أضافها إلى محفظته (إشعار APNs وPATCH لكائن Google).
 */
class RefreshLoyaltyCards implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(public int $establishmentId) {}

    public function handle(): void
    {
        $passes = WalletPass::where('establishment_id', $this->establishmentId)->where('kind', 'member');
        (clone $passes)->update(['updated_at' => now()]);
        if ($sample = (clone $passes)->whereNotNull('google_issued_at')->first()) {
            GoogleWallet::updateClass($sample);
        }
        (clone $passes)->where(fn ($q) => $q->whereNotNull('google_issued_at')->orWhereHas('devices'))
            ->select('id')->chunkById(200, fn ($chunk) => $chunk->each(fn ($p) => RefreshWalletPass::dispatch($p->id)));
    }
}
