<?php

declare(strict_types=1);

namespace App\Enum;

enum DisplayTheme: string
{
    case Dark = 'dark';

    case Light = 'light';

    public function label(): string
    {
        return match ($this) {
            self::Dark => 'Sombre',
            self::Light => 'Clair',
        };
    }
}
