<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\Device;
use App\Gtfs\Realtime\PassageIndexRefresher;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Cache\CacheItemPoolInterface;

trait DisplayTestTrait
{
    private function refreshPassageIndex(): void
    {
        $refresher = self::getContainer()->get(PassageIndexRefresher::class);
        self::assertInstanceOf(PassageIndexRefresher::class, $refresher);

        $refresher();
    }

    private function removePassageIndex(): void
    {
        $pool = self::getContainer()->get('realtime.cache');
        self::assertInstanceOf(CacheItemPoolInterface::class, $pool);

        $pool->clear();
    }

    private function disableDevice(Device $device): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        $stored = $entityManager->find(Device::class, $device->getId());
        self::assertInstanceOf(Device::class, $stored);
        $stored->setActive(false);
        $entityManager->flush();
        $entityManager->clear();
    }
}
