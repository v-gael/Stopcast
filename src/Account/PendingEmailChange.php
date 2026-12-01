<?php

declare(strict_types=1);

namespace App\Account;

use App\Entity\User;

final readonly class PendingEmailChange
{
    public function __construct(
        public User $user,
        public string $newEmail,
    ) {
    }
}
