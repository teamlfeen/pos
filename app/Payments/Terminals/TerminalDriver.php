<?php

namespace App\Payments\Terminals;

use App\Models\PaymentTerminal;
use App\Models\TerminalTransaction;

/**
 * ربط الصندوق بجهاز نقاط بيع (ECR / point-to-point).
 * كل مزود (جيديا، نيوليب، ...) له driver ينفّذ هذا العقد.
 */
interface TerminalDriver
{
    /** يرسل مبلغ الشراء للجهاز وينتظر النتيجة */
    public function purchase(PaymentTerminal $terminal, TerminalTransaction $transaction): TerminalResult;

    /** استرجاع مبلغ لعملية سابقة (بالـ RRN) */
    public function refund(PaymentTerminal $terminal, TerminalTransaction $transaction, TerminalTransaction $original): TerminalResult;

    /** فحص الاتصال بالجهاز */
    public function ping(PaymentTerminal $terminal): bool;
}
