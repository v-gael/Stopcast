<?php

declare(strict_types=1);

namespace App\Account;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;

final readonly class AccountDeleter
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private MailerInterface $mailer,
        private DeletionJournal $journal,
    ) {
    }

    public function delete(User $user): void
    {
        $email = $user->getEmail();
        $wasPending = $user->isPending();

        $this->journal->record($user);

        $this->entityManager->remove($user);
        $this->entityManager->flush();

        if ($wasPending) {
            return;
        }

        $this->mailer->send(new TemplatedEmail()
            ->to($email)
            ->subject('Votre compte Stopcast a été supprimé')
            ->htmlTemplate('email/account_deleted.html.twig')
            ->textTemplate('email/account_deleted.txt.twig')
        );
    }

    public function replay(User $user): void
    {
        $this->entityManager->remove($user);
        $this->entityManager->flush();
    }
}
