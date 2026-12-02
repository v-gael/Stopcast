<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\Device;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;

trait ScreenPairingTrait
{
    use WebTestTrait;

    private function displayedCode(): string
    {
        $crawler = $this->browser()->request('GET', '/display');

        self::assertResponseIsSuccessful();

        return $crawler->filter('.pairing__code')->text();
    }

    private function enterCode(string $code, Device $device): void
    {
        $crawler = $this->browser()->request('GET', \sprintf('/devices/%d/pair', $device->getId()));
        self::assertResponseIsSuccessful();

        $this->browser()->submit($crawler->selectButton('Appairer')->form(['pair_screen[code]' => $code]));
    }

    private function pairScannedCode(string $code, Device $device): void
    {
        $crawler = $this->browser()->request('GET', $this->scannedPairingPath($code));
        self::assertResponseIsSuccessful();

        $form = $crawler->selectButton('Appairer')->form();
        $choice = $form['scanned_pairing[device]'];
        self::assertInstanceOf(ChoiceFormField::class, $choice);
        $choice->select((string) $device->getId());

        $this->browser()->submit($form);
    }

    private function scannedPairingPath(string $code): string
    {
        return '/devices/pair?code='.str_replace('-', '', $code);
    }

    private function receiveScreenCookie(): void
    {
        $this->browser()->request('GET', '/display/pairing');

        self::assertResponseStatusCodeSame(205);
    }

    private function storedDevice(Device $device): Device
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $entityManager->clear();

        $stored = $entityManager->find(Device::class, $device->getId());
        self::assertInstanceOf(Device::class, $stored);

        return $stored;
    }
}
