<?php

declare(strict_types=1);

namespace App\Enum;

enum ShowcaseScreenMode: string
{
    case Rotation = 'rotation';

    case Still = 'fixe';

    case Driven = 'pilote';

    case WalkthroughDevice = 'maison';

    public function isWalkthroughDevice(): bool
    {
        return self::Driven === $this || self::WalkthroughDevice === $this;
    }

    public function rotates(): bool
    {
        return self::Rotation === $this || self::WalkthroughDevice === $this;
    }
}
