<?php

declare(strict_types=1);

namespace App\Display;

use App\Dto\GtfsRt\NextPassage;
use App\Entity\Device;
use App\Entity\DisplayConfiguration;
use App\Entity\Quay;
use App\Gtfs\Realtime\InvalidGtfsRealtimeFeedException;
use App\Gtfs\Realtime\NextPassageFinder;
use Symfony\Component\Clock\ClockInterface;

final readonly class DisplayPage
{
    public const int PASSAGES_PER_SCREEN = 5;

    public function __construct(
        private NextPassageFinder $nextPassageFinder,
        private SamplePassages $samplePassages,
        private ClockInterface $clock,
    ) {
    }

    public function forDevice(Device $device): DisplayPageState
    {
        if (!$device->isActive()) {
            return DisplayPageState::disabled();
        }

        $configurations = $device->getActiveDisplayConfigurations();

        try {
            $passagesByStopId = $this->nextPassageFinder->forQuays(
                array_map(static fn (DisplayConfiguration $configuration): Quay => $configuration->getQuay(), $configurations),
            );
        } catch (InvalidGtfsRealtimeFeedException) {
            return DisplayPageState::feedUnavailable();
        }

        return $this->state($configurations, static fn (DisplayConfiguration $configuration): array => $passagesByStopId[$configuration->getQuay()->getGtfsStopId()]);
    }

    public function sampleForDevice(Device $device): DisplayPageState
    {
        return $this->sampleState($device->getDisplayedConfigurations());
    }

    public function sampleForConfiguration(DisplayConfiguration $configuration): DisplayPageState
    {
        return $this->sampleState([$configuration]);
    }

    /**
     * @param list<DisplayConfiguration> $configurations
     */
    private function sampleState(array $configurations): DisplayPageState
    {
        $samplePassages = $this->samplePassages->all();

        return $this->state($configurations, static fn (): array => $samplePassages);
    }

    /**
     * @param list<DisplayConfiguration>                    $configurations
     * @param \Closure(DisplayConfiguration): NextPassage[] $passagesOf
     */
    private function state(array $configurations, \Closure $passagesOf): DisplayPageState
    {
        $now = $this->clock->now();
        $screens = [];

        foreach ($configurations as $configuration) {
            $passages = array_map(
                static fn (NextPassage $passage): ScreenPassage => self::screenPassage($passage, $now),
                \array_slice(array_values($passagesOf($configuration)), 0, self::PASSAGES_PER_SCREEN),
            );

            if ([] !== $passages || $configuration->getQuay()->isActive()) {
                $screens[] = new Screen($configuration->getDisplayName(), $passages);
            }
        }

        return DisplayPageState::screens($screens);
    }

    private static function screenPassage(NextPassage $passage, \DateTimeImmutable $now): ScreenPassage
    {
        return new ScreenPassage(
            routeShortName: $passage->routeShortName,
            routeColor: self::color($passage->routeColor),
            routeTextColor: self::color($passage->routeTextColor),
            headsign: $passage->headsign ?? '',
            expectedAt: $passage->expectedAt,
            minutes: max(0, intdiv($passage->expectedAt->getTimestamp() - $now->getTimestamp(), 60)),
        );
    }

    private static function color(string $color): ?string
    {
        return 1 === preg_match('/^[0-9A-Fa-f]{6}$/', $color) ? strtoupper($color) : null;
    }
}
