<?php

declare(strict_types=1);

namespace EugeneErg\Jobs\Tests;

use Override;
use Psr\Log\AbstractLogger;
use Stringable;

final class Log extends AbstractLogger
{
    /** @var list<string> */
    public array $lines = [];

    /** @var list<array<mixed>> */
    public array $contexts = [];

    /** @param mixed[] $context */
    #[Override]
    public function log($level, string|Stringable $message, array $context = []): void
    {
        $this->lines[] = (\is_string($level) ? $level : '') . ": {$message}";
        $this->contexts[] = $context;
    }
}
