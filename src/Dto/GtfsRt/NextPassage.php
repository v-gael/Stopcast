<?php

declare(strict_types=1);

namespace App\Dto\GtfsRt;

final readonly class NextPassage
{
    public const int OVERDUE_GRACE_SECONDS = 300;

    public function __construct(
        public string $routeShortName,
        public string $routeColor,
        public string $routeTextColor,
        public ?string $headsign,
        public \DateTimeImmutable $expectedAt,
    ) {
    }

    public function isStillExpectedAt(\DateTimeImmutable $now): bool
    {
        return self::isStillExpected($this->expectedAt, $now);
    }

    public static function isStillExpected(\DateTimeImmutable $expectedAt, \DateTimeImmutable $now): bool
    {
        return $expectedAt->getTimestamp() >= $now->getTimestamp() - self::OVERDUE_GRACE_SECONDS;
    }
}
