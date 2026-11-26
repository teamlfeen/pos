<?php

namespace App\Payments\Terminals\Drivers;

use App\Models\PaymentTerminal;
use App\Models\TerminalTransaction;
use App\Payments\Terminals\TerminalDriver;
use App\Payments\Terminals\TerminalResult;

/**
 * مكان driver مزود حقيقي (جيديا، نيوليب، ...) لحد ما توصل وثائق الـ ECR
 * وبيانات الربط من المزود. يرجّع failed بدل ما يرسل أي شيء.
 */
class PendingProviderDriver implements TerminalDriver
{
    public function __construct(private readonly string $provider) {}

    public function purchase(PaymentTerminal $terminal, TerminalTransaction $transaction): TerminalResult
    {
        return $this->notReady();
    }

    public function refund(PaymentTerminal $terminal, TerminalTransaction $transaction, TerminalTransaction $original): TerminalResult
    {
        return $this->notReady();
    }

    public function ping(PaymentTerminal $terminal): bool
    {
        return false;
    }

    private function notReady(): TerminalResult
    {
        return TerminalResult::failed("ربط {$this->provider} غير مفعّل بعد — استخدم الإدخال اليدوي.");
    }
}
