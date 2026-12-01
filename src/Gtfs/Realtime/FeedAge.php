<?php

declare(strict_types=1);

namespace App\Gtfs\Realtime;

final readonly class FeedAge
{
    public function __construct(
        public ?\DateTimeImmutable $publishedAt,
        public int $seconds,
        public bool $fresh,
    ) {
    }
}
