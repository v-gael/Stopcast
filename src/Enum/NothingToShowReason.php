<?php

declare(strict_types=1);

namespace App\Enum;

enum NothingToShowReason
{
    case NoQuay;

    case AllHidden;

    case AllQuaysGone;

    public function explanation(): string
    {
        return match ($this) {
            self::NoQuay => 'Aucun quai configuré.',
            self::AllHidden => 'Tous les quais sont masqués.',
            self::AllQuaysGone => 'Tous les quais affichés ont disparu du dernier import.',
        };
    }
}
