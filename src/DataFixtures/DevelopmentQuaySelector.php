<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\Quay;
use App\Gtfs\Realtime\InvalidGtfsRealtimeFeedException;
use App\Gtfs\Realtime\PassageIndexBuilder;
use App\Gtfs\Realtime\TripUpdatesFeed;
use App\Repository\QuayRepository;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientExceptionInterface;

final readonly class DevelopmentQuaySelector
{
    public function __construct(
        private PassageIndexBuilder $passageIndexBuilder,
        private TripUpdatesFeed $tripUpdatesFeed,
        private QuayRepository $quayRepository,
    ) {
    }

    public function select(int $count): DevelopmentQuaySelection
    {
        try {
            $index = $this->passageIndexBuilder->build();
            $this->tripUpdatesFeed->assertIndexFresh($index);
        } catch (HttpClientExceptionInterface|InvalidGtfsRealtimeFeedException $exception) {
            return new DevelopmentQuaySelection(
                $this->mostServed($count, []),
                \sprintf('flux temps réel indisponible (%s)', $exception->getMessage()),
            );
        }

        $passageCounts = array_map(\count(...), $index->passagesByStopId);
        $quays = $this->quayRepository->findActiveByGtfsStopIds(array_map(strval(...), array_keys($passageCounts)));

        usort($quays, static fn (Quay $a, Quay $b): int => [$passageCounts[$b->getGtfsStopId()], $a->getGtfsStopId()] <=> [$passageCounts[$a->getGtfsStopId()], $b->getGtfsStopId()]);

        $quays = \array_slice($quays, 0, $count);

        if (\count($quays) >= $count) {
            return new DevelopmentQuaySelection($quays);
        }

        return new DevelopmentQuaySelection(
            [...$quays, ...$this->mostServed($count - \count($quays), $quays)],
            \sprintf('%d quai(s) seulement avec des passages dans le flux temps réel', \count($quays)),
        );
    }

    /**
     * @param Quay[] $excluded
     *
     * @return list<Quay>
     */
    private function mostServed(int $count, array $excluded): array
    {
        return array_values($this->quayRepository->findActiveMostServed(
            $count,
            array_map(static fn (Quay $quay): string => $quay->getGtfsStopId(), $excluded),
        ));
    }
}
