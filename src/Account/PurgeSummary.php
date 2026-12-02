<?php

declare(strict_types=1);

namespace App\Account;

final readonly class PurgeSummary
{
    public function __construct(
        public int $pendingAccounts,
        public int $inactivityWarnings,
        public int $inactiveAccounts,
        public int $resetPasswordRequests,
        public int $deletionJournalEntries,
        public int $failedMessages,
        public int $accessRequests,
    ) {
    }
}
