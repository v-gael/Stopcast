<?php

declare(strict_types=1);

namespace App\Display\Pairing;

use App\Entity\Device;

final readonly class PairedScreen
{
    public function __construct(
        public Device $device,
        #[\SensitiveParameter]
        public string $screenSecret,
    ) {
    }
}
