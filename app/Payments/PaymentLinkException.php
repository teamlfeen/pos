<?php

namespace App\Payments;

use RuntimeException;

/** رفض فتح الدفع من رابط /pay/{token} برمز ثابت كما في باك إقامتك (TOKEN_EXPIRED، ALREADY_PROCESSED، METHOD_DISABLED…) */
class PaymentLinkException extends RuntimeException
{
    public function __construct(public readonly string $errorCode, string $message, public readonly int $status = 409)
    {
        parent::__construct($message);
    }
}
