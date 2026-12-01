<?php

declare(strict_types=1);

namespace App\Gtfs\Realtime;

use App\Dto\GtfsRt\NextPassage;
use Google\Transit\Realtime\FeedMessage;
use Google\Transit\Realtime\TripDescriptor\ScheduleRelationship as TripScheduleRelationship;
use Google\Transit\Realtime\TripUpdate;
use Google\Transit\Realtime\TripUpdate\StopTimeEvent;
use Google\Transit\Realtime\TripUpdate\StopTimeUpdate;
use Google\Transit\Realtime\TripUpdate\StopTimeUpdate\ScheduleRelationship as StopScheduleRelationship;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class TripUpdatesFeed
{
    public function __construct(
        private HttpClientInterface $httpClient,
        private ClockInterface $clock,
        #[Autowire(env: 'GTFS_REALTIME_TRIP_UPDATES_URL')]
        private string $url,
        #[Autowire(env: 'int:GTFS_REALTIME_MAX_AGE')]
        private int $maxAge,
    ) {
    }

    /**
     * @throws HttpClientExceptionInterface
     */
    public function downloadRaw(): string
    {
        return $this->httpClient->request('GET', $this->url)->getContent();
    }

    /**
     * @throws InvalidGtfsRealtimeFeedException
     */
    public function decode(string $raw): FeedMessage
    {
        $feed = new FeedMessage();

        try {
            $feed->mergeFromString($raw);
        } catch (\Exception $exception) {
            throw InvalidGtfsRealtimeFeedException::undecodable($this->url, $exception);
        }

        if (!$feed->hasHeader()) {
            throw InvalidGtfsRealtimeFeedException::missingHeader($this->url);
        }

        return $feed;
    }

    /**
     * @throws InvalidGtfsRealtimeFeedException
     */
    public function assertFresh(int $headerTimestamp): void
    {
        $age = $this->ageAt($headerTimestamp);

        if (!$age->fresh) {
            throw InvalidGtfsRealtimeFeedException::stale($this->url, $age->seconds, $this->maxAge);
        }
    }

    /**
     * @throws InvalidGtfsRealtimeFeedException
     */
    public function assertIndexFresh(PassageIndex $index): void
    {
        $this->assertFresh($index->publishedAt());
    }

    public function ageOf(FeedMessage $feed): FeedAge
    {
        return $this->ageAt(self::timestampOf($feed));
    }

    public function ageAt(int $headerTimestamp): FeedAge
    {
        if (0 === $headerTimestamp) {
            return new FeedAge(publishedAt: null, seconds: 0, fresh: true);
        }

        $now = $this->clock->now();
        $seconds = max(0, $now->getTimestamp() - $headerTimestamp);

        return new FeedAge(publishedAt: $now->setTimestamp($headerTimestamp), seconds: $seconds, fresh: $seconds <= $this->maxAge);
    }

    /**
     * @param array<string, mixed>|null $stopIds
     *
     * @return list<array{stopId: string, stopSequence: int|null, routeId: string, tripId: string, expectedAt: \DateTimeImmutable}>
     */
    public function upcomingStopTimes(FeedMessage $feed, ?array $stopIds = null): array
    {
        $now = $this->clock->now();
        $headerTimestamp = self::timestampOf($feed);
        $stopTimes = [];

        foreach ($feed->getEntity() as $entity) {
            $tripUpdate = $entity->getTripUpdate();
            $trip = $tripUpdate?->getTrip();

            if (null === $tripUpdate || null === $trip) {
                continue;
            }

            if (\in_array($trip->getScheduleRelationship(), [TripScheduleRelationship::CANCELED, TripScheduleRelationship::DELETED], true)) {
                continue;
            }

            $routeId = $trip->getRouteId();

            if ('' === $routeId) {
                continue;
            }

            $tripId = $trip->getTripId();

            $settledStopIds = [];
            $provisional = $this->startsWithProvisionalTimes($tripUpdate, $headerTimestamp);

            foreach ($tripUpdate->getStopTimeUpdate() as $stopTimeUpdate) {
                $stopTimeStopId = $stopTimeUpdate->getStopId();
                $time = $this->timeOf($stopTimeUpdate);

                if ($provisional && $time === $headerTimestamp) {
                    continue;
                }

                if (0 !== $time) {
                    $provisional = false;
                }

                if ((null !== $stopIds && !\array_key_exists($stopTimeStopId, $stopIds)) || isset($settledStopIds[$stopTimeStopId])) {
                    continue;
                }

                if (StopScheduleRelationship::SKIPPED === $stopTimeUpdate->getScheduleRelationship()) {
                    $settledStopIds[$stopTimeStopId] = true;

                    continue;
                }

                if (0 === $time) {
                    continue;
                }

                $expectedAt = $now->setTimestamp($time);

                if (!NextPassage::isStillExpected($expectedAt, $now)) {
                    continue;
                }

                $stopTimes[] = [
                    'stopId' => $stopTimeStopId,
                    'stopSequence' => $stopTimeUpdate->hasStopSequence() ? $stopTimeUpdate->getStopSequence() : null,
                    'routeId' => $routeId,
                    'tripId' => $tripId,
                    'expectedAt' => $expectedAt,
                ];
                $settledStopIds[$stopTimeStopId] = true;
            }
        }

        return $stopTimes;
    }

    public static function timestampOf(FeedMessage $feed): int
    {
        return (int) ($feed->getHeader()?->getTimestamp() ?? 0);
    }

    public function url(): string
    {
        return $this->url;
    }

    private function startsWithProvisionalTimes(TripUpdate $tripUpdate, int $headerTimestamp): bool
    {
        $first = $tripUpdate->getStopTimeUpdate()[0] ?? null;

        return 0 !== $headerTimestamp
            && $first instanceof StopTimeUpdate
            && $first->hasStopSequence() && 1 === $first->getStopSequence()
            && $headerTimestamp === $this->timeOf($first);
    }

    private function timeOf(StopTimeUpdate $stopTimeUpdate): int
    {
        return $this->timeOfEvent($stopTimeUpdate->getDeparture()) ?: $this->timeOfEvent($stopTimeUpdate->getArrival());
    }

    private function timeOfEvent(?StopTimeEvent $event): int
    {
        return (int) ($event?->getTime() ?? 0);
    }
}
