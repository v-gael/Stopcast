<?php

declare(strict_types=1);

namespace App\Display;

final readonly class Screen
{
    /**
     * @param list<ScreenPassage> $passages
     */
    public function __construct(
        public string $title,
        public array $passages,
    ) {
    }
}
