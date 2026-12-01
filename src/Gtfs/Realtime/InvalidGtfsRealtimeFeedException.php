<?php

declare(strict_types=1);

namespace App\Gtfs\Realtime;

class InvalidGtfsRealtimeFeedException extends \RuntimeException
{
    public static function undecodable(string $url, \Throwable $previous): self
    {
        return new self(\sprintf('Flux GTFS-RT illisible : "%s".', $url), previous: $previous);
    }

    public static function missingHeader(string $url): self
    {
        return new self(\sprintf('Flux GTFS-RT sans header, flux invalide : "%s".', $url));
    }

    public static function notIndexed(): self
    {
        return new self("Index des passages temps réel absent : il n'a pas encore été rafraîchi.");
    }

    public static function stale(string $url, int $age, int $maxAge): self
    {
        return new self(\sprintf('Flux GTFS-RT périmé : "%s" (âge %d s, maximum %d s).', $url, $age, $maxAge));
    }
}
