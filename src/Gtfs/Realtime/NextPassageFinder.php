<?php

declare(strict_types=1);

namespace App\Gtfs\Realtime;

use App\Display\DisplayPage;
use App\Dto\GtfsRt\NextPassage;
use App\Entity\Quay;
use Psr\Clock\ClockInterface;

final readonly class NextPassageFinder
{
    public function __construct(
        private PassageIndexStore $store,
        private TripUpdatesFeed $tripUpdatesFeed,
        private ClockInterface $clock,
        private int $limit = DisplayPage::PASSAGES_PER_SCREEN,
    ) {
    }

    /**
     * @param Quay[] $quays
     *
     * @return array<string, NextPassage[]>
     *
     * @throws InvalidGtfsRealtimeFeedException
     */
    public function forQuays(array $quays): array
    {
        if ([] === $quays) {
            return [];
        }

        $index = $this->store->load() ?? throw InvalidGtfsRealtimeFeedException::notIndexed();
        $this->tripUpdatesFeed->assertIndexFresh($index);

        $now = $this->clock->now();
        $passagesByStopId = [];

        foreach ($quays as $quay) {
            $stopId = $quay->getGtfsStopId();
            $upcoming = array_filter($index->passagesByStopId[$stopId] ?? [], static fn (NextPassage $passage): bool => $passage->isStillExpectedAt($now));
            $passagesByStopId[$stopId] = \array_slice(array_values($upcoming), 0, $this->limit);
        }

        return $passagesByStopId;
    }
}
