<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web;

use App\Factory\UserFactory;
use App\Tests\Support\TurnstileSiteverifyMock;
use App\Tests\Support\WebTestTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Attribute\ResetDatabase;

#[ResetDatabase]
final class ResetPasswordThrottlingTest extends WebTestCase
{
    use WebTestTrait;

    private const string EMAIL = 'lea@example.com';

    private const string OTHER_EMAIL = 'paul@example.com';

    private const string TOO_MANY_REQUESTS = 'Trop de demandes. Réessayez plus tard.';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();

        UserFactory::createOne(['email' => self::EMAIL]);
        UserFactory::createOne(['email' => self::OTHER_EMAIL]);
    }

    public function testSixthRequestFromTheSameIpIsRefused(): void
    {
        for ($i = 1; $i <= 4; ++$i) {
            $this->requestPasswordReset(\sprintf('inconnu%d@example.com', $i));
            $this->assertConfirmationPage();
        }

        $this->requestPasswordReset(self::EMAIL);
        self::assertQueuedEmailCount(1);
        $this->assertConfirmationPage();

        $this->requestPasswordReset(self::OTHER_EMAIL);

        $this->assertRefused();
    }

    public function testFailedTurnstileChecksDoNotCountTowardsTheLimit(): void
    {
        for ($i = 1; $i <= 5; ++$i) {
            $this->requestPasswordReset(self::OTHER_EMAIL, TurnstileSiteverifyMock::INVALID_TOKEN);
            self::assertResponseStatusCodeSame(422);
        }

        $this->requestPasswordReset(self::EMAIL);

        self::assertQueuedEmailCount(1);
        $this->assertConfirmationPage();
    }

    public function testRefusalIsTheSameForAnUnknownAndAnExistingAccount(): void
    {
        $this->exhaustTheLimit();

        $this->requestPasswordReset('inconnu@example.com');
        $this->assertRefused();
        $unknownAccountPage = $this->mainContent();

        $this->requestPasswordReset(self::EMAIL);
        $this->assertRefused();
        self::assertSame($unknownAccountPage, $this->mainContent());
    }

    public function testAnotherIpIsNotConcerned(): void
    {
        $this->exhaustTheLimit();

        $this->client->setServerParameter('REMOTE_ADDR', '203.0.113.7');
        $this->requestPasswordReset(self::EMAIL);

        self::assertQueuedEmailCount(1);
        $this->assertConfirmationPage();
    }

    private function exhaustTheLimit(): void
    {
        for ($i = 1; $i <= 5; ++$i) {
            $this->requestPasswordReset(\sprintf('inconnu%d@example.com', $i));
            $this->assertConfirmationPage();
        }
    }

    private function assertRefused(): void
    {
        self::assertResponseStatusCodeSame(422);
        self::assertQueuedEmailCount(0);
        self::assertSelectorTextContains('main form [role="alert"]', self::TOO_MANY_REQUESTS);
    }

    private function assertConfirmationPage(): void
    {
        self::assertResponseRedirects('/reset-password/check-email');
    }

    private function mainContent(): string
    {
        return $this->client->getCrawler()->filter('main')->text();
    }
}
