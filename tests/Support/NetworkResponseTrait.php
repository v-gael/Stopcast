<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

trait NetworkResponseTrait
{
    /**
     * @param array<string, mixed> $options
     */
    private function networkResponse(string $method, string $url, array $options): MockResponse
    {
        $response = HttpClient::create()->request($method, $url, $options);

        return new MockResponse($response->getContent(false), [
            'http_code' => $response->getStatusCode(),
            'response_headers' => $response->getHeaders(false),
        ]);
    }
}
