<?php

declare(strict_types=1);

namespace EugeneErg\Jobs;

use DateTimeImmutable;

/** A job that waits for a person. */
final readonly class FailedJob
{
    /** @param string $arguments JSON */
    public function __construct(
        public string $id,
        public string $name,
        public string $arguments,
        public ?string $key,
        public int $attempts,
        public string $error,
        public DateTimeImmutable $failedAt,
    ) {}
}
