<?php

declare(strict_types=1);

namespace App\Account;

use App\Entity\User;

final readonly class DeletionJournalEntry
{
    public function __construct(
        public int $id,
        public \DateTimeImmutable $createdAt,
        public \DateTimeImmutable $deletedAt,
    ) {
    }

    public function designates(User $user): bool
    {
        return $user->getId() === $this->id
            && $user->getCreatedAt()->getTimestamp() === $this->createdAt->getTimestamp();
    }
}
