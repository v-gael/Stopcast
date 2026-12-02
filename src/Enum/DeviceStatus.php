<?php

declare(strict_types=1);

namespace App\Enum;

enum DeviceStatus
{
    case Disabled;

    case Unpaired;

    case Pairing;

    case NeverSeen;

    case Offline;

    case NothingToShow;

    case QuayGone;

    case Online;

    public function label(): string
    {
        return match ($this) {
            self::Disabled => 'Désactivé',
            self::Unpaired => 'Non appairé',
            self::Pairing => 'Appairage en cours',
            self::NeverSeen => 'Jamais connecté',
            self::Offline => 'Hors ligne',
            self::NothingToShow => 'Rien à afficher',
            self::QuayGone => 'Quai disparu',
            self::Online => 'En ligne',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Disabled, self::Unpaired => 'neutral',
            self::Pairing => 'info',
            self::NeverSeen, self::NothingToShow, self::QuayGone => 'warning',
            self::Offline => 'danger',
            self::Online => 'success',
        };
    }
}
