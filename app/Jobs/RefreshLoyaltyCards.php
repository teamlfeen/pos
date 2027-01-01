<?php

namespace App\Jobs;

use App\Models\WalletPass;
use App\Wallet\GoogleWallet;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * تغيّر تصميم بطاقة العميل (TAS-2874): يتغير وقت كل بطاقات العملاء فيجلبها الآيفون من جديد،
 * وتُحدَّث فئة Google مرة واحدة، ثم بطاقة كل عميل أضافها إلى محفظته (إشعار APNs وPATCH لكائن Google).
 * و$kind = null لكل أنواع البطاقات (الهدية والخصم أيضًا) بعد تغيّر بيانات المتجر في ظهرها: الفروع وصفحتها (TAS-3218).
 */
class RefreshLoyaltyCards implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(public int $establishmentId, public ?string $kind = 'member') {}

    public function handle(): void
    {
        $passes = WalletPass::where('establishment_id', $this->establishmentId)->when($this->kind, fn ($q) => $q->where('kind', $this->kind));
        (clone $passes)->update(['updated_at' => now()]);
        // فئة Google واحدة لكل نوع
        foreach ((clone $passes)->whereNotNull('google_issued_at')->distinct()->pluck('kind') as $kind) {
            GoogleWallet::updateClass((clone $passes)->where('kind', $kind)->whereNotNull('google_issued_at')->first());
        }
        (clone $passes)->where(fn ($q) => $q->whereNotNull('google_issued_at')->orWhereHas('devices'))
            ->select('id')->chunkById(200, fn ($chunk) => $chunk->each(fn ($p) => RefreshWalletPass::dispatch($p->id)));
    }
}
