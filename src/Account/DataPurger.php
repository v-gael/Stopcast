<?php

declare(strict_types=1);

namespace App\Account;

use App\Entity\AccessRequest;
use App\Entity\User;
use App\Repository\AccessRequestRepository;
use App\Repository\ResetPasswordRequestRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;
use Symfony\Component\Messenger\Stamp\TransportMessageIdStamp;
use Symfony\Component\Messenger\Transport\Receiver\ListableReceiverInterface;

final readonly class DataPurger
{
    public const string PENDING_ACCOUNT_RETENTION = '30 days';

    public const string INACTIVE_ACCOUNT_RETENTION = '2 years';

    public const string INACTIVITY_WARNING_NOTICE = '30 days';

    public const string DELETION_JOURNAL_RETENTION = '30 days';

    public const string FAILED_MESSAGE_RETENTION = '7 days';

    public function __construct(
        private UserRepository $userRepository,
        private AccessRequestRepository $accessRequestRepository,
        private ResetPasswordRequestRepository $resetPasswordRequestRepository,
        private AccountDeleter $accountDeleter,
        private DeletionJournal $deletionJournal,
        private EntityManagerInterface $entityManager,
        private MailerInterface $mailer,
        private ClockInterface $clock,
        private LoggerInterface $logger,
        #[Autowire(service: 'messenger.transport.failed')]
        private ListableReceiverInterface $failedTransport,
    ) {
    }

    public function purge(): PurgeSummary
    {
        $now = $this->clock->now();
        $invitationExpiredBefore = $now->modify('-'.self::PENDING_ACCOUNT_RETENTION);

        $pendingUsers = $this->userRepository->findPendingToPurge(
            $invitationExpiredBefore,
            $invitationExpiredBefore->modify(\sprintf('-%d seconds', UserInviter::INVITATION_LIFETIME)),
        );
        foreach ($pendingUsers as $user) {
            $this->accountDeleter->delete($user);
        }

        $summary = new PurgeSummary(
            pendingAccounts: \count($pendingUsers),
            inactivityWarnings: $this->warnInactiveAccounts($now),
            inactiveAccounts: $this->deleteInactiveAccounts($now),
            resetPasswordRequests: $this->resetPasswordRequestRepository->removeExpiredRequestsOfActiveUsers($now),
            deletionJournalEntries: $this->deletionJournal->purgeBefore($now->modify('-'.self::DELETION_JOURNAL_RETENTION)),
            failedMessages: $this->removeFailedMessages($now),
            accessRequests: $this->accessRequestRepository->removeRequestedBefore($now->modify(\sprintf('-%d days', AccessRequest::RETENTION_IN_DAYS))),
        );

        $this->logger->info('Purge: {pendingAccounts} pending accounts deleted, {inactivityWarnings} inactive accounts warned, {inactiveAccounts} inactive accounts deleted, {resetPasswordRequests} expired reset password requests deleted, {deletionJournalEntries} deletion journal lines removed, {failedMessages} failed messages removed and {accessRequests} access requests deleted.', [
            'pendingAccounts' => $summary->pendingAccounts,
            'inactivityWarnings' => $summary->inactivityWarnings,
            'inactiveAccounts' => $summary->inactiveAccounts,
            'resetPasswordRequests' => $summary->resetPasswordRequests,
            'deletionJournalEntries' => $summary->deletionJournalEntries,
            'failedMessages' => $summary->failedMessages,
            'accessRequests' => $summary->accessRequests,
        ]);

        return $summary;
    }

    private function warnInactiveAccounts(\DateTimeImmutable $now): int
    {
        $users = $this->userRepository->findInactiveToWarn(
            $now->modify('-'.self::INACTIVE_ACCOUNT_RETENTION)->modify('+'.self::INACTIVITY_WARNING_NOTICE),
        );

        foreach ($users as $user) {
            $this->mailer->send(new TemplatedEmail()
                ->to($user->getEmail())
                ->subject('Votre compte Stopcast va être supprimé')
                ->htmlTemplate('email/inactivity_warning.html.twig')
                ->textTemplate('email/inactivity_warning.txt.twig')
            );

            $user->markInactivityWarned($now);
            $this->entityManager->flush();
        }

        return \count($users);
    }

    private function deleteInactiveAccounts(\DateTimeImmutable $now): int
    {
        $users = $this->userRepository->findInactiveToDelete(
            $now->modify('-'.self::INACTIVE_ACCOUNT_RETENTION),
            $now->modify('-'.self::INACTIVITY_WARNING_NOTICE),
        );

        $deleted = 0;
        foreach ($users as $user) {
            if ($this->isLastAdmin($user)) {
                $this->logger->warning('Purge: inactive account {id} not deleted, it is the last administrator.', [
                    'id' => $user->getId(),
                ]);

                continue;
            }

            $this->accountDeleter->delete($user);
            ++$deleted;
        }

        return $deleted;
    }

    private function removeFailedMessages(\DateTimeImmutable $now): int
    {
        $failedBefore = $now->modify('-'.self::FAILED_MESSAGE_RETENTION);

        $removed = 0;
        foreach ($this->failedTransport->all() as $envelope) {
            $failedAt = $envelope->last(RedeliveryStamp::class)?->getRedeliveredAt();
            if (null === $failedAt) {
                $this->logger->warning('Purge: failed message {id} has no failure date, it is kept.', [
                    'id' => $envelope->last(TransportMessageIdStamp::class)?->getId(),
                ]);

                continue;
            }

            if ($failedAt < $failedBefore) {
                $this->failedTransport->reject($envelope);
                ++$removed;
            }
        }

        return $removed;
    }

    private function isLastAdmin(User $user): bool
    {
        return $user->isAdmin() && $this->userRepository->countActiveAdmins() <= 1;
    }
}
