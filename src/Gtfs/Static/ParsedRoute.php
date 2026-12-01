<?php

declare(strict_types=1);

namespace App\Gtfs\Static;

final readonly class ParsedRoute
{
    public function __construct(
        public string $gtfsRouteId,
        public string $shortName,
        public ?string $longName,
        public string $color,
        public string $textColor,
    ) {
    }
}
