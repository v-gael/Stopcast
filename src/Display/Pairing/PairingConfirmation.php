<?php

declare(strict_types=1);

namespace App\Display\Pairing;

enum PairingConfirmation
{
    case Confirmed;

    case UnknownCode;

    case TooManyAttempts;
}
