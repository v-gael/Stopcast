<?php

declare(strict_types=1);

namespace App\Logging;

use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

final readonly class PersonalDataMaskingProcessor implements ProcessorInterface
{
    public function __construct(
        private PersonalDataMasker $masker,
    ) {
    }

    public function __invoke(LogRecord $record): LogRecord
    {
        return $record->with(
            message: $this->masker->mask($record->message),
            context: $this->masker->maskValues($record->context),
            extra: $this->masker->maskValues($record->extra),
        );
    }
}
