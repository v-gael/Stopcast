<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\Device;
use Symfony\Component\Security\Core\User\UserInterface;

final readonly class DeviceUser implements UserInterface
{
    public function __construct(
        public Device $device,
    ) {
    }

    public function getRoles(): array
    {
        return ['ROLE_DEVICE'];
    }

    public function getUserIdentifier(): string
    {
        return \sprintf('device-%d', $this->device->getId());
    }
}
