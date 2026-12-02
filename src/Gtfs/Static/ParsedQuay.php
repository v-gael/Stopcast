<?php

declare(strict_types=1);

namespace App\Gtfs\Static;

final readonly class ParsedQuay
{
    public function __construct(
        public string $gtfsStopId,
        public string $name,
        public float $latitude,
        public float $longitude,
        public string $parentStopId,
    ) {
    }
}
