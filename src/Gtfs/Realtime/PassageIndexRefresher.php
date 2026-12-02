<?php

declare(strict_types=1);

namespace App\Gtfs\Realtime;

use App\Display\DisplayPage;
use App\Monitoring\HealthcheckPinger;
use App\Monitoring\RealtimeFeedFailureLogger;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Scheduler\Attribute\AsPeriodicTask;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientExceptionInterface;

#[AsPeriodicTask(frequency: '%env(int:GTFS_REALTIME_REFRESH_INTERVAL)%', schedule: 'realtime')]
final class PassageIndexRefresher
{
    public const int INDEX_DEPTH_PER_SCREEN = 3;

    private const int PING_INTERVAL = 60;

    private ?int $lastPingAt = null;

    public function __construct(
        private readonly PassageIndexBuilder $builder,
        private readonly PassageIndexStore $store,
        private readonly TripUpdatesFeed $tripUpdatesFeed,
        private readonly RealtimeFeedFailureLogger $feedFailureLogger,
        private readonly HealthcheckPinger $pinger,
        private readonly ClockInterface $clock,
        #[Autowire(env: 'HEALTHCHECKS_REALTIME_URL')]
        private readonly string $healthcheckUrl,
        private readonly int $limit = DisplayPage::PASSAGES_PER_SCREEN,
    ) {
    }

    public function __invoke(): void
    {
        try {
            $index = $this->builder->build();
        } catch (HttpClientExceptionInterface|InvalidGtfsRealtimeFeedException $failure) {
            $this->feedFailureLogger->log($failure);

            return;
        }

        $this->store->save($index->truncated(self::INDEX_DEPTH_PER_SCREEN * $this->limit));

        try {
            $this->tripUpdatesFeed->assertIndexFresh($index);
        } catch (InvalidGtfsRealtimeFeedException $invalidGtfsRealtimeFeedException) {
            $this->feedFailureLogger->log($invalidGtfsRealtimeFeedException);

            return;
        }

        $this->pingAtMostEveryMinute();
    }

    private function pingAtMostEveryMinute(): void
    {
        $now = $this->clock->now()->getTimestamp();

        if (null !== $this->lastPingAt && $now - $this->lastPingAt < self::PING_INTERVAL) {
            return;
        }

        $this->lastPingAt = $now;
        $this->pinger->ping($this->healthcheckUrl);
    }
}
