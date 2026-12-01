<?php

declare(strict_types=1);

namespace App\Display\Pairing;

final readonly class PairingRequest
{
    public function __construct(
        public string $code,
        public int $issuedAt,
        public ?string $previousCode = null,
        public ?int $deviceId = null,
    ) {
    }

    public function confirmedFor(int $deviceId): self
    {
        return new self($this->code, $this->issuedAt, $this->previousCode, $deviceId);
    }
}
