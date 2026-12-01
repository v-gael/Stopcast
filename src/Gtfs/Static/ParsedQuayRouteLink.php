<?php

declare(strict_types=1);

namespace App\Gtfs\Static;

final readonly class ParsedQuayRouteLink
{
    /**
     * @param string[] $destinations
     */
    public function __construct(
        public string $gtfsStopId,
        public string $gtfsRouteId,
        public array $destinations,
    ) {
    }
}
