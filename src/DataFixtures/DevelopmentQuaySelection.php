<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\Quay;

final readonly class DevelopmentQuaySelection
{
    /**
     * @param list<Quay> $quays
     */
    public function __construct(
        public array $quays,
        public ?string $fallbackReason = null,
    ) {
    }
}
