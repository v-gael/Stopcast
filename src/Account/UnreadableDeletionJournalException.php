<?php

declare(strict_types=1);

namespace App\Account;

final class UnreadableDeletionJournalException extends \RuntimeException
{
    public function __construct(
        public readonly int $lineNumber,
    ) {
        parent::__construct(\sprintf('Line %d of the deletion journal cannot be read.', $lineNumber));
    }
}
