<?php

declare(strict_types=1);

namespace App\Tests\Support;

use DAMA\DoctrineTestBundle\Doctrine\DBAL\StaticDriver;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use Facebook\WebDriver\WebDriverBy;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use Symfony\Component\Panther\Client;
use Symfony\Component\Panther\DomCrawler\Crawler;
use Symfony\Component\Panther\PantherTestCase;
use Symfony\Component\Panther\ServerExtensionLegacy;

/**
 * @phpstan-require-extends PantherTestCase
 */
trait BrowserTestTrait
{
    #[Before]
    protected function assertRunningWithoutDama(): void
    {
        self::assertFalse(
            StaticDriver::isKeepStaticConnections(),
            'Test navigateur lancé sous DAMA, dont le serveur de Panther ne voit pas la transaction : le lancer par php bin/phpunit -c phpunit.browser.dist.xml (make test-browser).',
        );
    }

    private function anonymousClient(): Client
    {
        $client = self::createPantherClient();
        $client->getCookieJar()->clear();

        return $client;
    }

    private function visitWithCleanConsole(Client $client, string $path): Crawler
    {
        $crawler = $client->request('GET', $path);
        $this->assertNoBrowserErrors($client, $path);

        return $crawler;
    }

    private function assertNoBrowserErrors(Client $client, string $step): void
    {
        $errors = [];
        foreach ($client->getWebDriver()->manage()->getLog('browser') as $entry) {
            if (\is_array($entry) && 'SEVERE' === ($entry['level'] ?? null) && \is_string($entry['message'] ?? null)) {
                $errors[] = $entry['message'];
            }
        }

        self::assertSame([], $errors, \sprintf('Erreurs dans la console de Chrome sur « %s » (%s).', $step, $client->getCurrentURL()));
    }

    private function logInFromShowcase(Client $client, string $email, string $password): void
    {
        $crawler = $this->visitWithCleanConsole($client, '/');
        $this->openLoginPanel($client);
        $this->waitForTurnstileToken($client);

        $client->submit($crawler->filter('#connexion')->selectButton('Se connecter')->form([
            '_username' => $email,
            '_password' => $password,
        ]));
        $client->waitFor('header nav');
        $this->assertNoBrowserErrors($client, 'connexion');
    }

    #[After]
    protected function assertNoBrowserErrorsAtTheEnd(): void
    {
        $client = self::$pantherClient;
        if (!$client instanceof Client) {
            return;
        }

        try {
            $this->assertNoBrowserErrors($client, 'fin du test');
        } catch (AssertionFailedError $assertionFailedError) {
            ServerExtensionLegacy::takeScreenshots('failure', $this->toString());

            throw $assertionFailedError;
        } finally {
            $driver = $client->getWebDriver();
            $driver->get('about:blank');
            $driver->manage()->getLog('browser');
        }
    }

    private function openLoginPanel(Client $client): void
    {
        $this->driver($client)->findElement(WebDriverBy::cssSelector('header button[popovertarget="connexion"]'))->click();
        $client->wait(5)->until(static fn (RemoteWebDriver $driver): bool => true === $driver->executeScript('return document.getElementById("connexion").matches(":popover-open");'));
    }

    private function waitForTurnstileToken(Client $client): void
    {
        $client->wait(15)->until(static fn (RemoteWebDriver $driver): bool => '' !== $driver->executeScript(
            'return document.querySelector(\'input[name="cf-turnstile-response"]\')?.value ?? "";',
        ));
    }

    private function driver(Client $client): RemoteWebDriver
    {
        $driver = $client->getWebDriver();
        self::assertInstanceOf(RemoteWebDriver::class, $driver);

        return $driver;
    }

    private function widthOf(Client $client, string $selector): int
    {
        $width = $client->executeScript(\sprintf('return Math.round(document.querySelector(%s).getBoundingClientRect().width);', json_encode($selector, \JSON_THROW_ON_ERROR)));
        self::assertIsInt($width);

        return $width;
    }
}
