<?php

declare(strict_types=1);

namespace App\Account;

use App\Entity\AccessRequest;
use App\Entity\User;
use App\Repository\AccessRequestRepository;
use App\Repository\UserRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Mailer\MailerInterface;

final readonly class AccessRequester
{
    public function __construct(
        private AccessRequestRepository $accessRequestRepository,
        private UserRepository $userRepository,
        private UserInviter $userInviter,
        private EntityManagerInterface $entityManager,
        private MailerInterface $mailer,
        private ClockInterface $clock,
    ) {
    }

    public function request(string $email, ?string $message): void
    {
        if ($this->hasAccount($email)) {
            return;
        }

        $now = $this->clock->now();

        $accessRequest = $this->accessRequestRepository->findOneByEmail($email);
        if (!$accessRequest instanceof AccessRequest) {
            $accessRequest = new AccessRequest($email, $message, $now);
            $this->entityManager->persist($accessRequest);
        } else {
            $accessRequest->renew($message, $now);
        }

        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException) {
            return;
        }

        $this->notifyAdmins($accessRequest);
    }

    public function invite(AccessRequest $accessRequest): bool
    {
        if ($this->hasAccount($accessRequest->getEmail())) {
            $this->entityManager->remove($accessRequest);
            $this->entityManager->flush();

            return false;
        }

        $this->userInviter->invite(new User($accessRequest->getEmail()));

        return true;
    }

    private function hasAccount(string $email): bool
    {
        return $this->userRepository->loadUserByIdentifier($email) instanceof User;
    }

    private function notifyAdmins(AccessRequest $accessRequest): void
    {
        foreach ($this->userRepository->findActiveAdminEmails() as $adminEmail) {
            $this->mailer->send(new TemplatedEmail()
                ->to($adminEmail)
                ->subject(\sprintf("Demande d'accès de %s", $accessRequest->getEmail()))
                ->htmlTemplate('email/access_request.html.twig')
                ->textTemplate('email/access_request.txt.twig')
                ->context(['accessRequest' => $accessRequest])
            );
        }
    }
}
