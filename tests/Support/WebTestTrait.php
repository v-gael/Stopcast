<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\User;
use App\Factory\UserFactory;
use App\Security\TurnstileVerifier;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Mime\Email;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

trait WebTestTrait
{
    private function logIn(string $email, string $password, bool $rememberMe = false, string $turnstileToken = TurnstileSiteverifyMock::VALID_TOKEN): void
    {
        $crawler = $this->browser()->request('GET', '/');
        $form = $crawler->filter('#connexion')->selectButton('Se connecter')->form([
            '_username' => $email,
            '_password' => $password,
        ]);

        if ($rememberMe) {
            $checkbox = $form['_remember_me'];
            self::assertInstanceOf(ChoiceFormField::class, $checkbox);
            $checkbox->tick();
        }

        $this->submitWithTurnstile($form, $turnstileToken);
    }

    private function requestPasswordReset(string $email, string $turnstileToken = TurnstileSiteverifyMock::VALID_TOKEN): void
    {
        $crawler = $this->browser()->request('GET', '/reset-password');
        self::assertResponseIsSuccessful();

        $this->submitWithTurnstile($crawler->selectButton('Envoyer le lien')->form([
            'reset_password_request[email]' => $email,
        ]), $turnstileToken);
    }

    private function requestAccess(string $email, string $message = '', string $turnstileToken = TurnstileSiteverifyMock::VALID_TOKEN): void
    {
        $crawler = $this->browser()->request('GET', '/demande-acces');
        self::assertResponseIsSuccessful();

        $this->submitWithTurnstile($crawler->selectButton('Envoyer la demande')->form([
            'access_request[email]' => $email,
            'access_request[message]' => $message,
        ]), $turnstileToken);
    }

    private function submitWithTurnstile(Form $form, string $turnstileToken = TurnstileSiteverifyMock::VALID_TOKEN): void
    {
        $this->browser()->request($form->getMethod(), $form->getUri(), [...$form->getPhpValues(), TurnstileVerifier::RESPONSE_FIELD => $turnstileToken]);
    }

    private function logOut(): void
    {
        $crawler = $this->browser()->request('GET', '/account');
        $this->browser()->submit($crawler->filter('header nav')->selectButton('Se déconnecter')->form());
    }

    private function footerNav(Crawler $crawler): Crawler
    {
        $nav = $crawler->filter('footer nav[aria-label="Informations légales"]');
        self::assertCount(1, $nav);

        return $nav;
    }

    private function accountRow(Crawler $crawler, string $email): Crawler
    {
        $row = $crawler->filter('main tbody tr')->reduce(static fn (Crawler $row): bool => str_starts_with(trim($row->filter('td')->text()), $email));
        self::assertCount(1, $row);

        return $row;
    }

    /**
     * @return list<list<string>>
     */
    private function accessRequestRows(Crawler $crawler): array
    {
        return $crawler->filter('#demandes-acces tbody tr')->each(
            static fn (Crawler $row): array => \array_slice($row->filter('td')->each(static fn (Crawler $cell): string => trim($cell->text())), 0, 3),
        );
    }

    private function requestEmailChange(string $email, string $password = UserFactory::DEFAULT_PASSWORD): void
    {
        $this->browser()->request('GET', '/account/email');
        $this->browser()->submitForm('Envoyer le lien', [
            'change_email[newEmail]' => $email,
            'change_email[currentPassword]' => $password,
        ]);
    }

    private function lastEmail(): Email
    {
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);

        return $email;
    }

    private function tokenFromEmail(string $pattern): string
    {
        if (1 !== preg_match($pattern, (string) $this->lastEmail()->getTextBody(), $matches)) {
            self::fail("Aucun lien dans l'email.");
        }

        return $matches[1];
    }

    private function csrfToken(string $tokenId): string
    {
        $session = $this->browser()->getRequest()->getSession();
        $request = new Request();
        $request->setSession($session);

        $requestStack = self::getContainer()->get(RequestStack::class);
        self::assertInstanceOf(RequestStack::class, $requestStack);
        $requestStack->push($request);

        $tokenManager = self::getContainer()->get(CsrfTokenManagerInterface::class);
        self::assertInstanceOf(CsrfTokenManagerInterface::class, $tokenManager);
        $token = $tokenManager->getToken($tokenId)->getValue();

        $session->save();
        $requestStack->pop();

        return $token;
    }

    private function storedUser(string $email): User
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $entityManager->clear();

        $user = $entityManager->getRepository(User::class)->findOneBy(['email' => $email]);
        self::assertInstanceOf(User::class, $user);

        return $user;
    }

    private function browser(): KernelBrowser
    {
        $client = self::getClient();
        self::assertInstanceOf(KernelBrowser::class, $client);

        return $client;
    }
}
