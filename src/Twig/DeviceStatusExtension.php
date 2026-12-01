<?php

declare(strict_types=1);

namespace App\Twig;

use App\Display\Pairing\ScreenPairing;
use App\Entity\Device;
use App\Enum\DeviceStatus;
use Symfony\Component\Clock\ClockInterface;
use Twig\Attribute\AsTwigFunction;

final readonly class DeviceStatusExtension
{
    public function __construct(
        private ClockInterface $clock,
        private ScreenPairing $screenPairing,
    ) {
    }

    #[AsTwigFunction('device_status')]
    public function deviceStatus(Device $device): DeviceStatus
    {
        $status = $device->status($this->clock->now());

        return DeviceStatus::Disabled !== $status && $this->screenPairing->isAwaitingScreen($device) ? DeviceStatus::Pairing : $status;
    }

    #[AsTwigFunction('device_status_settling')]
    public function deviceStatusSettling(Device $device): bool
    {
        return match ($this->deviceStatus($device)) {
            DeviceStatus::Pairing => true,
            DeviceStatus::NeverSeen => $this->screenPairing->isAwaitingFirstContact($device),
            default => false,
        };
    }
}
