<?php

declare(strict_types=1);

namespace App\Tests\Integration\Server;

use PHPUnit\Framework\TestCase;

final class CaddyfileMetricsTest extends TestCase
{
    public function testMetricsAreServedByThePortDedicatedToThem(): void
    {
        $site = $this->siteBlock(':9180');

        self::assertMatchesRegularExpression('/handle \/metrics \{\s*metrics\s*\}/', $site);
        self::assertStringContainsString('respond 404', $site);
    }

    public function testMainSiteDoesNotServeMetrics(): void
    {
        self::assertDoesNotMatchRegularExpression('/^\s*metrics\b/m', $this->siteBlock('{$SERVER_NAME:localhost}'));
    }

    private function siteBlock(string $address): string
    {
        $caddyfile = (string) file_get_contents(\dirname(__DIR__, 3).'/frankenphp/Caddyfile');
        $pattern = '/^'.preg_quote($address, '/').' \{\n(.*?)^\}/ms';

        self::assertSame(1, preg_match($pattern, $caddyfile, $matches), \sprintf('Site « %s » introuvable dans le Caddyfile.', $address));

        return $matches[1];
    }
}
