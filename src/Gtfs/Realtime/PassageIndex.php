<?php

declare(strict_types=1);

namespace App\Gtfs\Realtime;

use App\Dto\GtfsRt\NextPassage;

final readonly class PassageIndex
{
    /**
     * @param array<string, list<NextPassage>> $passagesByStopId
     */
    public function __construct(
        public ?int $feedTimestamp,
        public int $builtAt,
        public array $passagesByStopId,
    ) {
    }

    public function publishedAt(): int
    {
        return $this->feedTimestamp ?? $this->builtAt;
    }

    public function truncated(int $passagesPerQuay): self
    {
        return new self(
            $this->feedTimestamp,
            $this->builtAt,
            array_map(static fn (array $passages): array => \array_slice($passages, 0, $passagesPerQuay), $this->passagesByStopId),
        );
    }
}
