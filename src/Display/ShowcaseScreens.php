<?php

declare(strict_types=1);

namespace App\Display;

use Symfony\Component\Clock\ClockInterface;

final readonly class ShowcaseScreens
{
    public const int HOUR = 8;

    public const int MINUTE = 50;

    private const int WALKTHROUGH_DEVICE_QUAYS = 2;

    /**
     * @var list<array{string, list<array{string, string, string, string, int}>}>
     */
    private const array SCREENS = [
        ['BEURNONVILLE', [
            ['2', 'E20019', 'FFFFFF', 'BUCHERES PARC LOGISTIQUE', 128],
            ['4', 'F29400', '000000', 'HAMELET-DULOU', 277],
            ['N', 'CDDE8D', '000000', 'COEUR DE TROYES', 416],
            ['1', '009DE0', 'FFFFFF', 'CENTRE ADMINISTRATIF', 577],
            ['N', 'CDDE8D', '000000', 'COEUR DE TROYES', 896],
        ]],
        ['Direction travail', [
            ['N', 'CDDE8D', '000000', 'COEUR DE TROYES', 143],
            ['4', 'F29400', '000000', 'HAMELET-DULOU', 480],
            ['N', 'CDDE8D', '000000', 'COEUR DE TROYES', 623],
            ['5', '00509D', 'FFFFFF', 'FOUCHY', 720],
            ['1', '009DE0', 'FFFFFF', 'CENTRE ADMINISTRATIF', 780],
        ]],
        ['1ER RAM', []],
    ];

    public function __construct(
        private ClockInterface $clock,
    ) {
    }

    public function now(): \DateTimeImmutable
    {
        return $this->clock->now()->setTime(self::HOUR, self::MINUTE);
    }

    /**
     * @return list<Screen>
     */
    public function walkthroughDevice(): array
    {
        return \array_slice($this->all(), 0, self::WALKTHROUGH_DEVICE_QUAYS);
    }

    /**
     * @return list<Screen>
     */
    public function all(): array
    {
        $now = $this->now();

        return array_map(
            static fn (array $screen): Screen => new Screen($screen[0], array_map(
                static fn (array $passage): ScreenPassage => new ScreenPassage(
                    routeShortName: $passage[0],
                    routeColor: $passage[1],
                    routeTextColor: $passage[2],
                    headsign: $passage[3],
                    expectedAt: $now->modify(\sprintf('+%d seconds', $passage[4])),
                    minutes: intdiv($passage[4], 60),
                ),
                $screen[1],
            )),
            self::SCREENS,
        );
    }
}
