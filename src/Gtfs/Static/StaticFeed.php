<?php

declare(strict_types=1);

namespace App\Gtfs\Static;

final readonly class StaticFeed
{
    /**
     * @param list<ParsedRoute>         $routes
     * @param list<ParsedQuay>          $quays
     * @param list<ParsedQuayRouteLink> $quayRouteLinks
     * @param list<ParsedTrip>          $trips
     */
    public function __construct(
        public array $routes,
        public array $quays,
        public array $quayRouteLinks,
        public array $trips,
    ) {
    }
}
