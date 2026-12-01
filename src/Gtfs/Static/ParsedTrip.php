<?php

declare(strict_types=1);

namespace App\Gtfs\Static;

final readonly class ParsedTrip
{
    public function __construct(
        public string $gtfsTripId,
        public string $gtfsRouteId,
        public ?string $headsign,
        public ?string $terminusStopId,
        public ?int $terminusStopSequence,
    ) {
    }
}
