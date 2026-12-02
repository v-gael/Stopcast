<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Component\HttpClient\Response\MockResponse;

final class GithubApiMock
{
    use NetworkResponseTrait;

    public const string TOKEN = 'github-advisories-test-token';

    private const string API_URL = 'https://api.github.com/';

    private bool $offline = false;

    /**
     * @var list<array{url: string, authorization: ?string}>
     */
    private array $requests = [];

    /**
     * @param array<string, mixed> $options
     */
    public function __invoke(string $method, string $url, array $options): MockResponse
    {
        $headers = \is_array($options['normalized_headers'] ?? null) ? $options['normalized_headers'] : [];
        $authorization = \is_array($headers['authorization'] ?? null) ? $headers['authorization'][0] : null;
        $this->requests[] = ['url' => $url, 'authorization' => \is_string($authorization) ? $authorization : null];

        if (str_starts_with($url, self::API_URL)) {
            return new MockResponse('[]', ['response_headers' => ['content-type' => 'application/json']]);
        }

        if ($this->offline) {
            return new MockResponse('', ['http_code' => 404]);
        }

        return $this->networkResponse($method, $url, $options);
    }

    public function goOffline(): void
    {
        $this->offline = true;
    }

    /**
     * @return list<array{url: string, authorization: ?string}>
     */
    public function requests(): array
    {
        return $this->requests;
    }
}
