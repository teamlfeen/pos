<?php

namespace App\PublicApi;

use RuntimeException;

/** خطأ موحّد في الواجهة البرمجية العامة: النوع والرمز والرسالة والحقل المعني */
class ApiError extends RuntimeException
{
    public function __construct(public int $status, public string $type, public string $errorCode, string $message, public ?string $param = null, public array $headers = [])
    {
        parent::__construct($message);
    }

    public static function notFound(string $what = 'resource'): self
    {
        return new self(404, 'invalid_request_error', 'resource_missing', __('العنصر غير موجود.'), $what);
    }
}
