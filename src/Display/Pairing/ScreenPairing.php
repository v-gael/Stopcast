<?php

declare(strict_types=1);

namespace App\Display\Pairing;

use App\Entity\Device;
use App\Repository\DeviceRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

final readonly class ScreenPairing
{
    public const int CODE_DISPLAY_SECONDS = 60;

    public const int CODE_ACCEPT_SECONDS = 120;

    private const int REQUEST_IDLE_SECONDS = 600;

    private const int AWAITED_PAIRING_SECONDS = 60;

    private const int AWAITED_FIRST_CONTACT_SECONDS = 120;

    public function __construct(
        #[Target('display_pairing.cache')]
        private CacheItemPoolInterface $cache,
        #[Target('display_pairing_code')]
        private RateLimiterFactoryInterface $codeLimiter,
        #[Target('display_pairing_entry')]
        private RateLimiterFactoryInterface $entryLimiter,
        private DeviceRepository $deviceRepository,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    public function forScreen(#[\SensitiveParameter] ?string $requestSecret, string $clientIp): PendingPairing|PairedScreen|PairingThrottled
    {
        $request = null === $requestSecret ? null : $this->request($requestSecret);

        if (null !== $request?->deviceId) {
            $this->cache->deleteItem($this->requestKey((string) $requestSecret));
            $device = $this->deviceRepository->find($request->deviceId);

            if ($device instanceof Device) {
                return $this->pair($device);
            }

            $request = null;
        }

        $secret = $request instanceof PairingRequest ? (string) $requestSecret : bin2hex(random_bytes(32));
        $now = $this->clock->now()->getTimestamp();

        if ($request instanceof PairingRequest && $now - $request->issuedAt < self::CODE_DISPLAY_SECONDS) {
            $this->saveRequest($secret, $request);

            return $this->pending($secret, $request);
        }

        if (!$this->codeLimiter->create($clientIp)->consume()->isAccepted()) {
            return new PairingThrottled();
        }

        $request = new PairingRequest($this->unusedCode(), $now, $request?->code);
        $this->saveRequest($secret, $request);

        $codeItem = $this->cache->getItem($this->codeKey($request->code));
        $codeItem->set([$this->requestKey($secret), $now]);
        $codeItem->expiresAfter(self::CODE_ACCEPT_SECONDS);

        $this->cache->save($codeItem);

        return $this->pending($secret, $request);
    }

    public function confirm(string $input, Device $device): PairingConfirmation
    {
        $limiter = $this->entryLimiter->create((string) $device->getOwner()->getId());

        if (0 === $limiter->consume(0)->getRemainingTokens()) {
            return PairingConfirmation::TooManyAttempts;
        }

        $code = PairingCode::normalize($input);
        $requestKey = null === $code ? null : $this->acceptedRequestKey($code);
        $requestItem = null === $requestKey ? null : $this->cache->getItem($requestKey);
        $request = $requestItem?->get();

        if (!$requestItem instanceof \Psr\Cache\CacheItemInterface || !$request instanceof PairingRequest || null !== $request->deviceId) {
            $limiter->consume();

            return PairingConfirmation::UnknownCode;
        }

        $limiter->reset();

        $requestItem->set($request->confirmedFor((int) $device->getId()));
        $requestItem->expiresAfter(self::REQUEST_IDLE_SECONDS);

        $this->cache->save($requestItem);
        $this->cache->deleteItems(array_map($this->codeKey(...), array_filter([$request->code, $request->previousCode])));
        $this->recordProgress($device, PairingProgress::codeEntered($this->clock->now()->getTimestamp()));

        return PairingConfirmation::Confirmed;
    }

    public function isAwaitingScreen(Device $device): bool
    {
        $progress = $this->progress($device);

        return $progress instanceof PairingProgress && !$progress->screenPaired && $this->isWithin($progress->since, self::AWAITED_PAIRING_SECONDS);
    }

    public function isAwaitingFirstContact(Device $device): bool
    {
        $progress = $this->progress($device);

        return $progress instanceof PairingProgress && $progress->screenPaired && $this->isWithin($progress->since, self::AWAITED_FIRST_CONTACT_SECONDS);
    }

    private function acceptedRequestKey(string $code): ?string
    {
        $entry = $this->cache->getItem($this->codeKey($code))->get();

        if (!\is_array($entry) || !\is_string($entry[0] ?? null) || !\is_int($entry[1] ?? null)) {
            return null;
        }

        return $this->clock->now()->getTimestamp() - $entry[1] <= self::CODE_ACCEPT_SECONDS ? $entry[0] : null;
    }

    private function pair(Device $device): PairedScreen
    {
        $screenSecret = bin2hex(random_bytes(32));
        $device->pairScreen($screenSecret);
        $this->entityManager->flush();
        $this->recordProgress($device, PairingProgress::screenPaired($this->clock->now()->getTimestamp()));

        return new PairedScreen($device, $screenSecret);
    }

    private function recordProgress(Device $device, PairingProgress $progress): void
    {
        $item = $this->cache->getItem($this->deviceKey($device));
        $item->set($progress);
        $item->expiresAfter(max(self::AWAITED_PAIRING_SECONDS, self::AWAITED_FIRST_CONTACT_SECONDS));

        $this->cache->save($item);
    }

    private function progress(Device $device): ?PairingProgress
    {
        $progress = $this->cache->getItem($this->deviceKey($device))->get();

        return $progress instanceof PairingProgress ? $progress : null;
    }

    private function isWithin(int $since, int $seconds): bool
    {
        return $this->clock->now()->getTimestamp() - $since < $seconds;
    }

    private function pending(string $requestSecret, PairingRequest $request): PendingPairing
    {
        return new PendingPairing(
            $requestSecret,
            $request->code,
            $this->clock->now()->setTimestamp($request->issuedAt + self::CODE_DISPLAY_SECONDS),
        );
    }

    private function request(#[\SensitiveParameter] string $requestSecret): ?PairingRequest
    {
        $request = $this->cache->getItem($this->requestKey($requestSecret))->get();

        return $request instanceof PairingRequest ? $request : null;
    }

    private function saveRequest(#[\SensitiveParameter] string $requestSecret, PairingRequest $request): void
    {
        $item = $this->cache->getItem($this->requestKey($requestSecret));
        $item->set($request);
        $item->expiresAfter(self::REQUEST_IDLE_SECONDS);

        $this->cache->save($item);
    }

    private function unusedCode(): string
    {
        do {
            $code = PairingCode::generate();
        } while ($this->cache->hasItem($this->codeKey($code)));

        return $code;
    }

    private function requestKey(#[\SensitiveParameter] string $requestSecret): string
    {
        return 'request_'.hash('sha256', $requestSecret);
    }

    private function codeKey(string $code): string
    {
        return 'code_'.$code;
    }

    private function deviceKey(Device $device): string
    {
        return 'device_'.$device->getId();
    }
}
