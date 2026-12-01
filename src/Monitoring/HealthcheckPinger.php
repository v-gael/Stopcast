<?php

declare(strict_types=1);

namespace App\Monitoring;

use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class HealthcheckPinger
{
    private const float TIMEOUT = 10.0;

    public function __construct(
        private HttpClientInterface $httpClient,
        private LoggerInterface $logger,
    ) {
    }

    public function ping(string $url): void
    {
        if ('' === $url) {
            return;
        }

        try {
            $this->httpClient->request('GET', $url, ['timeout' => self::TIMEOUT, 'max_duration' => self::TIMEOUT])->getContent();
        } catch (ExceptionInterface $exception) {
            $this->logger->warning('Healthcheck ping failed: {error}', ['error' => $exception->getMessage()]);
        }
    }

    public function pingFailure(string $url): void
    {
        if ('' === $url) {
            return;
        }

        $this->ping($url.'/fail');
    }
}
