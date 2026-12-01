<?php

declare(strict_types=1);

namespace App\Gtfs\Realtime;

use App\Dto\GtfsRt\NextPassage;
use App\Monitoring\RealtimeFeedMismatchLogger;
use App\Repository\QuayRepository;
use App\Repository\RouteRepository;
use App\Repository\TripRepository;
use Psr\Clock\ClockInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientExceptionInterface;

final readonly class PassageIndexBuilder
{
    private const string QUAY_PREFIX = '0:';

    public function __construct(
        private TripUpdatesFeed $tripUpdatesFeed,
        private QuayRepository $quayRepository,
        private RouteRepository $routeRepository,
        private TripRepository $tripRepository,
        private RealtimeFeedMismatchLogger $mismatchLogger,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws InvalidGtfsRealtimeFeedException
     * @throws HttpClientExceptionInterface
     */
    public function build(): PassageIndex
    {
        $feed = $this->tripUpdatesFeed->decode($this->tripUpdatesFeed->downloadRaw());
        $candidates = $this->withKnownStopIds($this->tripUpdatesFeed->upcomingStopTimes($feed));

        $routesByGtfsRouteId = [];
        $tripsByTripId = [];

        if ([] !== $candidates) {
            foreach ($this->routeRepository->findBy(['gtfsRouteId' => array_values(array_unique(array_column($candidates, 'routeId')))]) as $route) {
                $routesByGtfsRouteId[$route->getGtfsRouteId()] = $route;
            }

            $tripIds = array_values(array_unique(array_filter(array_column($candidates, 'tripId'), static fn (string $tripId): bool => '' !== $tripId)));
            $tripsByTripId = $this->tripRepository->findHeadsignsAndTerminiByGtfsTripIds($tripIds);
            $tripsByTripId += $this->tripRepository->findHeadsignsAndTerminiByCourseIds(
                array_values(array_filter($tripIds, static fn (string $tripId): bool => !isset($tripsByTripId[$tripId]))),
            );
        }

        $passagesByStopId = [];
        foreach ($candidates as $candidate) {
            $route = $routesByGtfsRouteId[$candidate['routeId']] ?? null;

            if (null === $route) {
                continue;
            }

            $trip = $tripsByTripId[$candidate['tripId']] ?? null;

            if (null !== $trip && $this->endsItsTrip($candidate, $trip)) {
                continue;
            }

            $passagesByStopId[$candidate['stopId']][] = new NextPassage(
                routeShortName: $route->getShortName(),
                routeColor: $route->getColor(),
                routeTextColor: $route->getTextColor(),
                headsign: $trip['headsign'] ?? $route->getLongName(),
                expectedAt: $candidate['expectedAt'],
            );
        }

        foreach ($passagesByStopId as &$passages) {
            usort($passages, static fn (NextPassage $a, NextPassage $b): int => $a->expectedAt <=> $b->expectedAt);
        }

        unset($passages);

        $feedTimestamp = TripUpdatesFeed::timestampOf($feed);

        return new PassageIndex(0 === $feedTimestamp ? null : $feedTimestamp, $this->clock->now()->getTimestamp(), $passagesByStopId);
    }

    /**
     * @param list<array{stopId: string, stopSequence: int|null, routeId: string, tripId: string, expectedAt: \DateTimeImmutable}> $candidates
     *
     * @return list<array{stopId: string, stopSequence: int|null, routeId: string, tripId: string, expectedAt: \DateTimeImmutable}>
     */
    private function withKnownStopIds(array $candidates): array
    {
        if ([] === $candidates) {
            return [];
        }

        $feedStopIds = array_values(array_unique(array_column($candidates, 'stopId')));
        $knownStopIds = $this->quayRepository->findKnownGtfsStopIds([
            ...$feedStopIds,
            ...array_map(static fn (string $stopId): string => self::QUAY_PREFIX.$stopId, $feedStopIds),
        ]);

        $onKnownQuay = false;
        foreach ($candidates as &$candidate) {
            if (!isset($knownStopIds[$candidate['stopId']]) && isset($knownStopIds[self::QUAY_PREFIX.$candidate['stopId']])) {
                $candidate['stopId'] = self::QUAY_PREFIX.$candidate['stopId'];
            }

            $onKnownQuay = $onKnownQuay || isset($knownStopIds[$candidate['stopId']]);
        }

        unset($candidate);

        if (!$onKnownQuay) {
            $this->mismatchLogger->log(\count($candidates), \array_slice($feedStopIds, 0, 5));
        }

        return $candidates;
    }

    /**
     * @param array{stopId: string, stopSequence: int|null}                      $candidate
     * @param array{terminusStopId: string|null, terminusStopSequence: int|null} $trip
     */
    private function endsItsTrip(array $candidate, array $trip): bool
    {
        if ($candidate['stopId'] !== $trip['terminusStopId']) {
            return false;
        }

        if (null === $candidate['stopSequence'] || null === $trip['terminusStopSequence']) {
            return true;
        }

        return $candidate['stopSequence'] === $trip['terminusStopSequence'];
    }
}
