<?php

namespace App\Payments\LfeenPayments;

use RuntimeException;

/** رد خطأ من بوابة دفع لفين: الحالة، وcode من العقد (نعتمد عليه لا على النص)، وRequest-Id، وRetry-After، والحقل المخالف */
class LfeenPaymentsException extends RuntimeException
{
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message = '',
        public readonly ?string $requestId = null,
        public readonly ?int $retryAfter = null,
        public readonly ?string $param = null,
    ) {
        parent::__construct($message !== '' ? $message : $errorCode);
    }
}
