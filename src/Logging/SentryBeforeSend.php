<?php

declare(strict_types=1);

namespace App\Logging;

use Sentry\Event;
use Sentry\EventHint;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final readonly class SentryBeforeSend
{
    public function __construct(
        private SentryEventScrubber $scrubber,
    ) {
    }

    public function __invoke(Event $event, ?EventHint $hint = null): ?Event
    {
        $exception = $hint?->exception;
        if ($exception instanceof HttpExceptionInterface && $exception->getStatusCode() < 500) {
            return null;
        }

        return ($this->scrubber)($event);
    }
}
