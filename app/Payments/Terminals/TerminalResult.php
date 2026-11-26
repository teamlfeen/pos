<?php

namespace App\Payments\Terminals;

final class TerminalResult
{
    public function __construct(
        public readonly string $status, // approved | declined | cancelled | timeout | failed
        public readonly ?string $rrn = null,
        public readonly ?string $authCode = null,
        public readonly ?string $cardScheme = null,
        public readonly ?string $maskedPan = null,
        public readonly ?string $responseCode = null,
        public readonly ?string $message = null,
        public readonly array $raw = [],
    ) {}

    public function approved(): bool
    {
        return $this->status === 'approved';
    }

    public static function failed(string $message): self
    {
        return new self('failed', message: $message);
    }
}
