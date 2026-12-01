<?php

declare(strict_types=1);

namespace App\Gtfs\Static;

final class StaticFeedReader
{
    private const array REQUIRED_FILES = ['routes.txt', 'stops.txt', 'trips.txt', 'stop_times.txt'];

    /**
     * @throws InvalidGtfsFeedException
     */
    public function read(string $archivePath): StaticFeed
    {
        $zip = new \ZipArchive();
        if (true !== $zip->open($archivePath)) {
            throw InvalidGtfsFeedException::corruptedArchive();
        }

        try {
            $this->validate($zip);

            $trips = $this->readTrips($zip);
            [$terminusByTripId, $quayRouteLinks] = $this->readStopTimes($zip, $trips);

            $parsedTrips = [];
            foreach ($trips as $gtfsTripId => $trip) {
                $parsedTrips[] = new ParsedTrip(
                    gtfsTripId: (string) $gtfsTripId,
                    gtfsRouteId: $trip['routeId'],
                    headsign: $trip['headsign'],
                    terminusStopId: $terminusByTripId[$gtfsTripId]['stopId'] ?? null,
                    terminusStopSequence: $terminusByTripId[$gtfsTripId]['stopSequence'] ?? null,
                );
            }

            return new StaticFeed(
                routes: $this->readRoutes($zip),
                quays: $this->readQuays($zip),
                quayRouteLinks: $quayRouteLinks,
                trips: $parsedTrips,
            );
        } finally {
            $zip->close();
        }
    }

    private function validate(\ZipArchive $zip): void
    {
        foreach (self::REQUIRED_FILES as $filename) {
            $stat = $zip->statName($filename);

            if (false === $stat) {
                throw InvalidGtfsFeedException::missingFile($filename);
            }

            if (0 === $stat['size']) {
                throw InvalidGtfsFeedException::emptyFile($filename);
            }
        }
    }

    /**
     * @return list<ParsedRoute>
     */
    private function readRoutes(\ZipArchive $zip): array
    {
        $routes = [];

        foreach ($this->readCsv($zip, 'routes.txt') as $row) {
            $routes[] = new ParsedRoute(
                gtfsRouteId: $row['route_id'],
                shortName: $row['route_short_name'],
                longName: $this->nonEmpty($row['route_long_name'] ?? ''),
                color: $this->nonEmpty($row['route_color'] ?? '') ?? 'FFFFFF',
                textColor: $this->nonEmpty($row['route_text_color'] ?? '') ?? '000000',
            );
        }

        return $routes;
    }

    /**
     * @return list<ParsedQuay>
     */
    private function readQuays(\ZipArchive $zip): array
    {
        $quays = [];

        foreach ($this->readCsv($zip, 'stops.txt') as $row) {
            if (!\in_array($row['location_type'] ?? '', ['', '0'], true)) {
                continue;
            }

            $quays[] = new ParsedQuay(
                gtfsStopId: $row['stop_id'],
                name: $row['stop_name'],
                latitude: (float) $row['stop_lat'],
                longitude: (float) $row['stop_lon'],
                parentStopId: $row['parent_station'] ?? '',
            );
        }

        return $quays;
    }

    /**
     * @return array<string, array{routeId: string, headsign: string|null}>
     */
    private function readTrips(\ZipArchive $zip): array
    {
        $trips = [];

        foreach ($this->readCsv($zip, 'trips.txt') as $row) {
            $trips[$row['trip_id']] = [
                'routeId' => $row['route_id'],
                'headsign' => $this->nonEmpty($row['trip_headsign'] ?? ''),
            ];
        }

        return $trips;
    }

    /**
     * @param array<string, array{routeId: string, headsign: string|null}> $trips
     *
     * @return array{array<string, array{stopSequence: int, stopId: string}>, list<ParsedQuayRouteLink>}
     */
    private function readStopTimes(\ZipArchive $zip, array $trips): array
    {
        $lastStopByTripId = [];
        $destinationsByStopAndRoute = [];

        foreach ($this->readCsv($zip, 'stop_times.txt') as $row) {
            $trip = $trips[$row['trip_id']] ?? null;

            if (null === $trip) {
                continue;
            }

            $sequence = (int) $row['stop_sequence'];

            if ($sequence >= ($lastStopByTripId[$row['trip_id']]['stopSequence'] ?? \PHP_INT_MIN)) {
                $lastStopByTripId[$row['trip_id']] = ['stopSequence' => $sequence, 'stopId' => $row['stop_id']];
            }

            $key = $row['stop_id'].'|'.$trip['routeId'];
            $destinationsByStopAndRoute[$key] ??= [];

            if (null !== $trip['headsign']) {
                $destinationsByStopAndRoute[$key][$trip['headsign']] = true;
            }
        }

        $quayRouteLinks = [];
        foreach ($destinationsByStopAndRoute as $key => $destinations) {
            [$gtfsStopId, $gtfsRouteId] = explode('|', $key, 2);

            $quayRouteLinks[] = new ParsedQuayRouteLink(
                gtfsStopId: $gtfsStopId,
                gtfsRouteId: $gtfsRouteId,
                destinations: array_map(strval(...), array_keys($destinations)),
            );
        }

        return [$lastStopByTripId, $quayRouteLinks];
    }

    /**
     * @return \Generator<array<string, string>>
     */
    private function readCsv(\ZipArchive $zip, string $filename): \Generator
    {
        $handle = $zip->getStream($filename);

        if (false === $handle) {
            throw InvalidGtfsFeedException::emptyFile($filename);
        }

        try {
            $start = (string) fread($handle, 3);
            $headerLine = ("\xEF\xBB\xBF" === $start ? '' : $start).fgets($handle);

            if ('' === trim($headerLine)) {
                return;
            }

            $headers = array_map(
                static fn (?string $value): string => $value ?? '',
                str_getcsv(rtrim($headerLine, "\r\n"), escape: ''),
            );

            while (false !== ($row = fgetcsv($handle, escape: ''))) {
                if ([null] === $row) {
                    continue;
                }

                $row = array_map(static fn (?string $value): string => $value ?? '', $row);

                $row = \array_slice(array_pad($row, \count($headers), ''), 0, \count($headers));

                yield array_combine($headers, $row);
            }
        } finally {
            fclose($handle);
        }
    }

    private function nonEmpty(string $value): ?string
    {
        return '' !== $value ? $value : null;
    }
}
