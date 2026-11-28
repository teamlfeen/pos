<?php

namespace App\Payments;

use RuntimeException;

/** رفضت بوابة الدفع الطلب أو تعذّر الوصول إليها */
class GatewayException extends RuntimeException
{
    public function __construct(string $message, public ?string $resultCode = null)
    {
        parent::__construct($message);
    }
}
