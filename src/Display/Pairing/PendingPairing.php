<?php

declare(strict_types=1);

namespace App\Display\Pairing;

final readonly class PendingPairing
{
    public function __construct(
        #[\SensitiveParameter]
        public string $requestSecret,
        public string $code,
        public \DateTimeImmutable $expiresAt,
    ) {
    }

    public function remainingSeconds(\DateTimeImmutable $now): int
    {
        return max(0, $this->expiresAt->getTimestamp() - $now->getTimestamp());
    }
}
