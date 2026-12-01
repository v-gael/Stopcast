<?php

declare(strict_types=1);

namespace App\Display;

final readonly class ScreenPassage
{
    public function __construct(
        public string $routeShortName,
        public ?string $routeColor,
        public ?string $routeTextColor,
        public string $headsign,
        public \DateTimeImmutable $expectedAt,
        public int $minutes,
    ) {
    }
}
