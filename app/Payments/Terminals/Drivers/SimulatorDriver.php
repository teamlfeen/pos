<?php

namespace App\Payments\Terminals\Drivers;

use App\Models\PaymentTerminal;
use App\Models\TerminalTransaction;
use App\Payments\Terminals\TerminalDriver;
use App\Payments\Terminals\TerminalResult;

/**
 * جهاز وهمي للتجربة والاختبارات.
 * أي مبلغ هللاته .13 يُرفض، و.99 ينتهي وقته — والباقي يُقبل.
 */
class SimulatorDriver implements TerminalDriver
{
    public function purchase(PaymentTerminal $terminal, TerminalTransaction $transaction): TerminalResult
    {
        return $this->respond((float) $transaction->amount);
    }

    public function refund(PaymentTerminal $terminal, TerminalTransaction $transaction, TerminalTransaction $original): TerminalResult
    {
        return $this->respond((float) $transaction->amount);
    }

    public function ping(PaymentTerminal $terminal): bool
    {
        return true;
    }

    private function respond(float $amount): TerminalResult
    {
        $cents = (int) round(fmod($amount * 100, 100));

        return match ($cents) {
            13 => new TerminalResult('declined', responseCode: '51', message: 'الرصيد غير كافٍ'),
            99 => new TerminalResult('timeout', message: 'انتهت مهلة انتظار الجهاز'),
            default => new TerminalResult(
                'approved',
                rrn: (string) random_int(100000000000, 999999999999),
                authCode: (string) random_int(100000, 999999),
                cardScheme: 'mada',
                maskedPan: '446404******'.random_int(1000, 9999),
                responseCode: '00',
                message: 'تمت الموافقة',
            ),
        };
    }
}
