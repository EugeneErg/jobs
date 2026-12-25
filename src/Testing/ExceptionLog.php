<?php

declare(strict_types=1);

namespace EugeneErg\Jobs\Testing;

use Override;
use Psr\Log\AbstractLogger;
use Stringable;
use Throwable;

/** @internal */
final class ExceptionLog extends AbstractLogger
{
    /** @var list<Throwable> */
    public array $exceptions = [];

    /** @param array<mixed> $context */
    #[Override]
    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        $exception = $context['exception'] ?? null;

        if ($exception instanceof Throwable) {
            $this->exceptions[] = $exception;
        }
    }
}
