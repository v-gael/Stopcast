<?php

declare(strict_types=1);

namespace App\Tests\Browser;

use App\Tests\Support\BrowserTestTrait;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Panther\PantherTestCase;

#[Group('browser')]
final class BrowserTestIsolationTest extends PantherTestCase
{
    use BrowserTestTrait;

    public function testTheEndOfATestLeavesThePageAndItsPendingRequests(): void
    {
        $client = $this->anonymousClient();
        $this->visitWithCleanConsole($client, '/mentions-legales');
        $client->executeScript("setTimeout(() => fetch('/after-the-test'), 500);");

        $this->assertNoBrowserErrorsAtTheEnd();
        usleep(1_000_000);

        self::assertSame([], $client->getWebDriver()->manage()->getLog('browser'));
        self::assertSame('about:blank', $client->getCurrentURL());
    }
}
